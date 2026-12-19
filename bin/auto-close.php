<?php
declare(strict_types=1);

/**
 * Scheduled job (cron, hourly):
 *  - closes tickets that have been "resolved" longer than the auto_close_days setting
 *    without the requester confirming or reopening;
 *  - reminds ICT staff who have not sent today's plan by the daily_plan_cutoff time.
 *
 *   0 * * * *  php /var/www/crvs-ict-dms/bin/auto-close.php >> /var/www/crvs-ict-dms/storage/logs/cron.log 2>&1
 */

if (PHP_SAPI !== 'cli') {
    exit("Run from the command line.\n");
}
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Audit;
use App\Core\Database;
use App\Repositories\DailyRepository;

$days = max(1, (int) setting('auto_close_days', '3'));
$due = Database::all("SELECT id, ref FROM tickets WHERE status = 'resolved' AND resolved_at < NOW() - INTERVAL ? DAY", [$days]);
foreach ($due as $t) {
    Database::run("UPDATE tickets SET status = 'closed', closed_at = NOW() WHERE id = ? AND status = 'resolved'", [$t['id']]);
    Database::insert('entity_events', ['entity_type' => 'ticket', 'entity_id' => $t['id'], 'user_id' => null, 'event' => 'status', 'from_value' => 'resolved', 'to_value' => 'closed', 'note' => "Closed automatically after {$days} days without reply"]);
    Audit::log('ticket.autoclose', 'ticket', (int) $t['id'], null, null);
}

$sent = 0;
$cutoff = (string) setting('daily_plan_cutoff', '10:00');
if (DailyRepository::isWorkingDay(today()) && date('H:i') >= $cutoff && date('H:i') < date('H:i', strtotime($cutoff . ' +1 hour'))) {
    $missing = Database::column(
        "SELECT DISTINCT u.id FROM users u
           JOIN user_roles ur ON ur.user_id = u.id JOIN role_permissions rp ON rp.role_id = ur.role_id JOIN permissions p ON p.id = rp.permission_id
          WHERE u.is_active = 1 AND p.code = 'daily.submit'
            AND NOT EXISTS (SELECT 1 FROM daily_reports d WHERE d.user_id = u.id AND d.report_date = CURDATE() AND d.plan_submitted_at IS NOT NULL)"
    );
    foreach ($missing as $uid) {
        Database::insert('notifications', ['user_id' => (int) $uid, 'title' => 'Send your plan for today', 'body' => 'List what you are going to do today in My day.', 'link' => '/daily']);
        $sent++;
    }
}

echo date('c') . ' closed=' . count($due) . ' plan_reminders=' . $sent . PHP_EOL;
