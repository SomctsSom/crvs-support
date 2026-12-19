<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Paginator;

final class NotificationController extends Controller
{
    public function index(): void
    {
        $me = uid();
        $pager = new Paginator((int) Database::value('SELECT COUNT(*) FROM notifications WHERE user_id = ?', [$me]), 30);
        $rows = Database::all('SELECT * FROM notifications WHERE user_id = ? ORDER BY id DESC' . $pager->sql(), [$me]);
        $this->view('notifications/index', ['title' => 'Notifications', 'rows' => $rows, 'pager' => $pager]);
    }

    public function open(int $id): void
    {
        $n = Database::one('SELECT * FROM notifications WHERE id = ? AND user_id = ?', [$id, uid()]);
        if (!$n) {
            $this->notFound();
        }
        Database::run('UPDATE notifications SET is_read = 1 WHERE id = ?', [$id]);
        $link = (string) $n['link'];
        if ($link === '' || !str_starts_with($link, '/') || str_starts_with($link, '//')) {
            redirect('/notifications');
        }
        header('Location: ' . url($link), true, 303);
        exit;
    }

    public function readAll(): void
    {
        Database::run('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0', [uid()]);
        flash('success', 'All notifications marked as read.');
        redirect('/notifications');
    }
}
