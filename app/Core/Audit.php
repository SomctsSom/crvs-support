<?php
declare(strict_types=1);

namespace App\Core;

final class Audit
{
    /**
     * @param int|null|false $userId  false = current user
     */
    public static function log(string $action, ?string $entityType = null, ?int $entityId = null, ?array $details = null, int|null|false $userId = false): void
    {
        if ($userId === false) {
            $userId = isset($_SESSION['uid']) ? (int) $_SESSION['uid'] : null;
        }
        Database::insert('audit_log', [
            'user_id'     => $userId,
            'action'      => $action,
            'entity_type' => $entityType,
            'entity_id'   => $entityId,
            'details'     => $details === null ? null : json_encode($details, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR),
            'ip_address'  => PHP_SAPI === 'cli' ? 'cli' : client_ip(),
            'user_agent'  => PHP_SAPI === 'cli' ? 'cli' : substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
        ]);
    }

    /** Keys whose values differ between two rows, as [field => [old, new]]. */
    public static function diff(array $before, array $after): array
    {
        $out = [];
        foreach ($after as $k => $v) {
            $old = $before[$k] ?? null;
            if ((string) $old !== (string) $v) {
                $out[$k] = [$old, $v];
            }
        }
        return $out;
    }

    /** Record an entry on a record's timeline. */
    public static function event(string $entityType, int $entityId, string $event, ?string $from = null, ?string $to = null, ?string $note = null): void
    {
        Database::insert('entity_events', [
            'entity_type' => $entityType,
            'entity_id'   => $entityId,
            'user_id'     => isset($_SESSION['uid']) ? (int) $_SESSION['uid'] : null,
            'event'       => $event,
            'from_value'  => $from !== null ? mb_substr($from, 0, 200) : null,
            'to_value'    => $to !== null ? mb_substr($to, 0, 200) : null,
            'note'        => $note !== null ? mb_substr($note, 0, 500) : null,
        ]);
    }
}
