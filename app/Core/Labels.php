<?php
declare(strict_types=1);

namespace App\Core;

/** Display labels and colour tones for every enumerated value. */
final class Labels
{
    public const MAP = [
        'kind' => ['incident' => 'Issue', 'service_request' => 'Service request'],
        'ticket_status' => [
            'new' => 'New', 'assigned' => 'Assigned', 'in_progress' => 'In progress', 'pending_user' => 'Waiting for requester',
            'resolved' => 'Resolved', 'closed' => 'Closed', 'cancelled' => 'Cancelled', 'rejected' => 'Rejected',
        ],
        'priority' => ['P1' => 'P1 Urgent', 'P2' => 'P2 High', 'P3' => 'P3 Normal', 'P4' => 'P4 Low'],
        'channel' => ['portal' => 'Portal', 'phone' => 'Phone', 'whatsapp' => 'WhatsApp', 'email' => 'Email', 'walk_in' => 'Walk-in', 'radio' => 'Radio', 'other' => 'Other'],
        'resolution_code' => [
            'fixed' => 'Fixed', 'workaround' => 'Workaround applied', 'replaced' => 'Hardware replaced', 'configured' => 'Configured',
            'account_created' => 'Account created or changed', 'delivered' => 'Delivered / completed', 'referred' => 'Referred to vendor or other team',
            'no_fault' => 'No fault found', 'duplicate' => 'Duplicate',
        ],
        'change_status' => [
            'draft' => 'Draft', 'submitted' => 'Awaiting approval', 'approved' => 'Approved', 'rejected' => 'Rejected',
            'completed' => 'Awaiting verification', 'verified' => 'Verified', 'returned' => 'Returned for correction', 'cancelled' => 'Cancelled',
        ],
        'area' => [
            'firewall' => 'FortiGate / Firewall', 'network' => 'Network infrastructure', 'database' => 'Database administration',
            'github' => 'GitHub / source code', 'security' => 'Cyber security', 'servers' => 'Servers and systems',
            'apps' => 'Applications', 'other' => 'Other',
        ],
        'change_category' => ['standard' => 'Standard', 'normal' => 'Normal', 'major' => 'Major', 'emergency' => 'Emergency'],
        'result' => ['successful' => 'Successful', 'successful_with_issues' => 'Successful with issues', 'rolled_back' => 'Rolled back', 'failed' => 'Failed'],
        'daily_status' => ['planned' => 'Plan submitted', 'submitted' => 'Report submitted', 'reviewed' => 'Reviewed', 'returned' => 'Returned'],
        'item_status' => ['planned' => 'Planned', 'done' => 'Done', 'in_progress' => 'In progress', 'not_started' => 'Not started', 'carried_over' => 'Carried over'],
        'activity_type' => [
            'support' => 'Support / ticket', 'change' => 'Change', 'project' => 'Project work', 'meeting' => 'Meeting',
            'training' => 'Training', 'presentation' => 'Presentation', 'user_admin' => 'User administration',
            'maintenance' => 'Maintenance', 'admin' => 'Administration', 'other' => 'Other',
        ],
        'task_status' => ['todo' => 'To do', 'in_progress' => 'In progress', 'blocked' => 'Blocked', 'done' => 'Done', 'cancelled' => 'Cancelled'],
        'sprint_status' => ['planned' => 'Planned', 'active' => 'Active', 'completed' => 'Completed'],
        'task_source' => ['internal' => 'Internal', 'directive' => 'Directive', 'meeting' => 'Meeting action', 'ticket' => 'From ticket', 'change' => 'From change', 'project' => 'Project'],
        'scope' => ['own' => 'Own records', 'unit' => 'Own unit', 'district' => 'Own district', 'all' => 'All records', 'granted' => 'Granted reports only'],
        'restriction' => ['none' => 'All data', 'own_unit' => "User's own unit", 'own_district' => "User's own district"],
    ];

    private const TONES = [
        'ticket_status' => ['new' => 'info', 'assigned' => 'info', 'in_progress' => 'accent', 'pending_user' => 'warn', 'resolved' => 'good', 'closed' => 'muted', 'cancelled' => 'muted', 'rejected' => 'bad'],
        'priority' => ['P1' => 'bad', 'P2' => 'warn', 'P3' => 'info', 'P4' => 'muted'],
        'change_status' => ['draft' => 'muted', 'submitted' => 'warn', 'approved' => 'info', 'rejected' => 'bad', 'completed' => 'warn', 'verified' => 'good', 'returned' => 'bad', 'cancelled' => 'muted'],
        'change_category' => ['standard' => 'muted', 'normal' => 'info', 'major' => 'accent', 'emergency' => 'bad'],
        'result' => ['successful' => 'good', 'successful_with_issues' => 'warn', 'rolled_back' => 'bad', 'failed' => 'bad'],
        'daily_status' => ['planned' => 'info', 'submitted' => 'warn', 'reviewed' => 'good', 'returned' => 'bad'],
        'item_status' => ['planned' => 'info', 'done' => 'good', 'in_progress' => 'accent', 'not_started' => 'muted', 'carried_over' => 'warn'],
        'task_status' => ['todo' => 'info', 'in_progress' => 'accent', 'blocked' => 'bad', 'done' => 'good', 'cancelled' => 'muted'],
        'sprint_status' => ['planned' => 'info', 'active' => 'accent', 'completed' => 'good'],
        'kind' => ['incident' => 'accent', 'service_request' => 'info'],
    ];

    public static function get(string $group, ?string $key): string
    {
        if ($key === null || $key === '') {
            return '—';
        }
        return self::MAP[$group][$key] ?? ucfirst(str_replace('_', ' ', $key));
    }

    public static function tone(string $group, string $key): string
    {
        return self::TONES[$group][$key] ?? 'muted';
    }

    public static function of(string $group): array
    {
        return self::MAP[$group] ?? [];
    }

    public static function keys(string $group): array
    {
        return array_keys(self::MAP[$group] ?? []);
    }
}
