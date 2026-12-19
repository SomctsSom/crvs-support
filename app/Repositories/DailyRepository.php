<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Gate;

final class DailyRepository
{
    public static function forUser(int $userId, string $date): ?array
    {
        return Database::one('SELECT d.*, u.full_name AS reviewer_name FROM daily_reports d LEFT JOIN users u ON u.id = d.reviewed_by WHERE d.user_id = ? AND d.report_date = ?', [$userId, $date]);
    }

    public static function find(int $id): ?array
    {
        return Database::one(
            'SELECT d.*, o.full_name AS owner_name, o.unit_id AS owner_unit_id, o.job_title AS owner_title, un.name AS unit_name, r.full_name AS reviewer_name
               FROM daily_reports d
               JOIN users o ON o.id = d.user_id
          LEFT JOIN units un ON un.id = o.unit_id
          LEFT JOIN users r ON r.id = d.reviewed_by
              WHERE d.id = ?',
            [$id]
        );
    }

    public static function items(int $reportId): array
    {
        return Database::all('SELECT * FROM daily_items WHERE daily_report_id = ? ORDER BY sort_order, id', [$reportId]);
    }

    public static function recent(int $userId, int $limit = 14): array
    {
        return Database::all(
            'SELECT d.*, (SELECT COUNT(*) FROM daily_items i WHERE i.daily_report_id = d.id) AS item_count,
                    (SELECT COALESCE(SUM(hours),0) FROM daily_items i WHERE i.daily_report_id = d.id) AS hours
               FROM daily_reports d WHERE d.user_id = ? ORDER BY d.report_date DESC LIMIT ' . (int) $limit,
            [$userId]
        );
    }

    /** People expected to file daily reports, limited by the viewer's daily.view scope. */
    public static function team(string $date, ?int $unitFilter): array
    {
        $scopes = Gate::scopes('daily.view');
        $u = Auth::user();
        $where = ['u.is_active = 1', "u.id IN (SELECT ur.user_id FROM user_roles ur JOIN role_permissions rp ON rp.role_id = ur.role_id JOIN permissions p ON p.id = rp.permission_id WHERE p.code = 'daily.submit')"];
        $params = [$date];
        if (!in_array('all', $scopes, true)) {
            if (in_array('unit', $scopes, true) && !empty($u['unit_id'])) {
                $where[] = '(u.unit_id = ? OR u.id = ?)';
                array_push($params, (int) $u['unit_id'], (int) $u['id']);
            } else {
                $where[] = 'u.id = ?';
                $params[] = (int) $u['id'];
            }
        }
        if ($unitFilter) {
            $where[] = 'u.unit_id = ?';
            $params[] = $unitFilter;
        }
        return Database::all(
            'SELECT u.id AS user_id, u.full_name, u.job_title, un.name AS unit_name, d.id, d.status, d.plan_submitted_at, d.report_submitted_at, d.blockers,
                    (SELECT COUNT(*) FROM daily_items i WHERE i.daily_report_id = d.id) AS item_count,
                    (SELECT COUNT(*) FROM daily_items i WHERE i.daily_report_id = d.id AND i.is_urgent = 1) AS urgent_count,
                    (SELECT COALESCE(SUM(hours),0) FROM daily_items i WHERE i.daily_report_id = d.id) AS hours
               FROM users u
          LEFT JOIN units un ON un.id = u.unit_id
          LEFT JOIN daily_reports d ON d.user_id = u.id AND d.report_date = ?
              WHERE ' . implode(' AND ', $where) . '
           ORDER BY un.name, u.full_name',
            $params
        );
    }

    public static function canReview(array $report): bool
    {
        if ((int) $report['user_id'] === uid()) {
            return false;
        }
        $scopes = Gate::scopes('daily.review');
        if (in_array('all', $scopes, true)) {
            return true;
        }
        $u = Auth::user();
        return in_array('unit', $scopes, true) && !empty($u['unit_id']) && (int) $report['owner_unit_id'] === (int) $u['unit_id'];
    }

    public static function isWorkingDay(string $date): bool
    {
        $days = array_map('intval', explode(',', (string) setting('working_days', '6,7,1,2,3,4')));
        return in_array((int) date('N', strtotime($date)), $days, true);
    }
}
