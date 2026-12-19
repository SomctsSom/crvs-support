<?php
declare(strict_types=1);

namespace App\Core;

/** Validated file uploads, stored outside the web root under random names. */
final class Upload
{
    /**
     * @return string|null error message, or null on success (or when no file was sent)
     */
    public static function store(string $field, string $entityType, int $entityId): ?string
    {
        $f = $_FILES[$field] ?? null;
        if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if (is_array($f['name'])) {
            return 'Upload one file at a time.';
        }
        if ($f['error'] !== UPLOAD_ERR_OK) {
            return match ($f['error']) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'The file is too large.',
                default => 'The file could not be uploaded. Try again.',
            };
        }
        $max = (int) config('uploads.max_bytes', 10485760);
        if ($f['size'] <= 0 || $f['size'] > $max) {
            return 'Files must be smaller than ' . round($max / 1048576) . ' MB.';
        }
        if (!is_uploaded_file($f['tmp_name'])) {
            return 'The file could not be uploaded.';
        }
        $original = basename(str_replace('\\', '/', (string) $f['name']));
        $original = preg_replace('/[^\w.\- ()]+/u', '_', $original) ?: 'file';
        $ext = strtolower(pathinfo($original, PATHINFO_EXTENSION));
        $allowed = (array) config('uploads.allowed', []);
        if (!isset($allowed[$ext])) {
            return 'This file type is not allowed. Allowed: ' . implode(', ', array_keys($allowed)) . '.';
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']) ?: 'application/octet-stream';
        if (!in_array($mime, $allowed[$ext], true)) {
            return 'The file content does not match its .' . $ext . ' extension.';
        }
        $stored = bin2hex(random_bytes(20)) . '.' . $ext;
        $dir = STORAGE_DIR . '/uploads/' . date('Y/m');
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            return 'The upload folder is not writable. Tell the System Administrator.';
        }
        $target = $dir . '/' . $stored;
        if (!move_uploaded_file($f['tmp_name'], $target)) {
            return 'The file could not be saved.';
        }
        @chmod($target, 0640);
        $id = Database::insert('attachments', [
            'entity_type'   => $entityType,
            'entity_id'     => $entityId,
            'original_name' => mb_substr($original, 0, 255),
            'stored_name'   => date('Y/m') . '/' . $stored,
            'mime'          => $mime,
            'size_bytes'    => (int) $f['size'],
            'sha256'        => hash_file('sha256', $target),
            'uploaded_by'   => uid(),
        ]);
        Audit::log('attachment.upload', $entityType, $entityId, ['attachment_id' => $id, 'name' => $original, 'size' => (int) $f['size']]);
        return null;
    }

    public static function forEntity(string $entityType, int $entityId): array
    {
        return Database::all(
            'SELECT a.*, u.full_name AS uploader FROM attachments a JOIN users u ON u.id = a.uploaded_by
              WHERE a.entity_type = ? AND a.entity_id = ? ORDER BY a.created_at',
            [$entityType, $entityId]
        );
    }

    public static function path(array $attachment): string
    {
        return STORAGE_DIR . '/uploads/' . $attachment['stored_name'];
    }
}
