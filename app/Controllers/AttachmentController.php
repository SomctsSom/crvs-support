<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Database;
use App\Core\Gate;
use App\Core\Upload;

final class AttachmentController extends Controller
{
    public function download(int $id): void
    {
        $a = Database::one('SELECT * FROM attachments WHERE id = ?', [$id]);
        if (!$a) {
            $this->notFound();
        }
        [$table, $perm, $module] = match ($a['entity_type']) {
            'ticket' => ['tickets', 'tickets.view', 'tickets'],
            'change' => ['changes', 'changes.view', 'changes'],
            'task'   => ['tasks', 'tasks.view', 'tasks'],
            default  => $this->notFound(),
        };
        $row = Database::one("SELECT * FROM `{$table}` WHERE id = ?", [(int) $a['entity_id']]);
        $allowed = $row && Gate::allows($perm, $module, $row);
        if (!$allowed && $a['entity_type'] === 'ticket' && Gate::can('tasks.view')) {
            foreach (Database::all('SELECT * FROM tasks WHERE ticket_id = ?', [(int) $a['entity_id']]) as $tk) {
                if (Gate::allows('tasks.view', 'tasks', $tk)) {
                    $allowed = true;
                    break;
                }
            }
        }
        if (!$allowed) {
            $this->notFound();
        }
        $path = Upload::path($a);
        if (!is_file($path)) {
            $this->notFound();
        }
        Audit::log('attachment.download', $a['entity_type'], (int) $a['entity_id'], ['attachment_id' => $id]);
        header('Content-Type: ' . $a['mime']);
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: attachment; filename="' . str_replace(['"', "\r", "\n"], '', $a['original_name']) . '"; filename*=UTF-8\'\'' . rawurlencode($a['original_name']));
        header('X-Content-Type-Options: nosniff');
        readfile($path);
        exit;
    }
}
