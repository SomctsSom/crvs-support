<?php
declare(strict_types=1);

namespace App\Core;

/** In-app notifications. */
final class Notifier
{
    /** @param int[] $userIds */
    public static function send(array $userIds, string $title, ?string $body = null, ?string $link = null): void
    {
        $me = (int) ($_SESSION['uid'] ?? 0);
        foreach (array_unique(array_filter(array_map('intval', $userIds))) as $uid) {
            if ($uid === $me) {
                continue; // no notification for your own action
            }
            Database::insert('notifications', [
                'user_id' => $uid,
                'title'   => mb_substr($title, 0, 200),
                'body'    => $body !== null ? mb_substr($body, 0, 500) : null,
                'link'    => $link,
            ]);
        }
    }

    public static function unreadCount(int $userId): int
    {
        return (int) Database::value('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0', [$userId]);
    }
}
