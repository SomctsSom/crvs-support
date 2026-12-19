<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Csv;
use App\Core\Database;
use App\Core\Gate;
use App\Repositories\Lookups;
use App\Repositories\Reports;

final class ReportController extends Controller
{
    private const HTML_LIMIT = 1000;

    public function index(): void
    {
        $this->authorize('reports.view');
        $codes = Gate::reportCodes();
        $reports = $codes ? Database::all('SELECT * FROM reports WHERE code IN (' . Database::placeholders($codes) . ') ORDER BY sort_order', $codes) : [];
        $limits = [];
        foreach ($codes as $code) {
            $a = Gate::reportAccess($code);
            $limits[$code] = $this->describeAccess($a);
        }
        $this->view('reports/index', ['title' => 'Reports', 'reports' => $reports, 'limits' => $limits]);
    }

    public function show(string $code): void
    {
        $this->authorize('reports.view');
        $code = strtoupper($code);
        $report = Database::one('SELECT * FROM reports WHERE code = ?', [$code]);
        $access = $report ? Gate::reportAccess($code) : null;
        if (!$report || $access === null) {
            $this->notFound();
        }
        $from = query('from', date('Y-m-01'));
        $to = query('to', today());
        if (!is_valid_date($from)) {
            $from = date('Y-m-01');
        }
        if (!is_valid_date($to)) {
            $to = today();
        }
        if ($to < $from) {
            [$from, $to] = [$to, $from];
        }
        $f = ['from' => $from, 'to' => $to];
        foreach (['kind', 'ticket_status', 'priority', 'district_id', 'unit_id', 'department_id', 'area', 'change_status'] as $k) {
            $f[$k] = query($k);
        }
        $result = Reports::run($code, $f, $access);

        if (query('export') === 'csv') {
            Audit::log('report.export', 'report', (int) $report['id'], ['code' => $code, 'filters' => array_filter($f), 'rows' => count($result['rows'])]);
            Csv::download(strtolower($code) . '-' . preg_replace('/\W+/', '-', strtolower($report['name'])) . '-' . $from . '-to-' . $to . '.csv', $result['columns'], $result['rows']);
        }
        Audit::log('report.view', 'report', (int) $report['id'], ['code' => $code]);
        $this->view('reports/show', [
            'title'    => $code . ' ' . $report['name'],
            'report'   => $report,
            'result'   => $result,
            'f'        => $f,
            'filters'  => Reports::FILTERS[$code] ?? ['dates'],
            'limit'    => self::HTML_LIMIT,
            'access'   => $this->describeAccess($access),
            'districts'=> $access['all'] ? Lookups::districts() : array_intersect_key(Lookups::districts(), array_flip($access['district_ids'])) + ($access['unit_ids'] ? Lookups::districts() : []),
            'units'    => $access['all'] ? Lookups::units() : array_intersect_key(Lookups::units(), array_flip($access['unit_ids'])),
            'departments' => Lookups::departments(),
        ]);
    }

    private function describeAccess(?array $a): string
    {
        if (!$a || $a['all']) {
            return 'All data';
        }
        $parts = [];
        if ($a['unit_ids']) {
            $parts[] = implode(', ', array_values(array_intersect_key(Lookups::units(false), array_flip($a['unit_ids']))));
        }
        if ($a['district_ids']) {
            $parts[] = implode(', ', array_values(array_intersect_key(Lookups::districts(false), array_flip($a['district_ids']))));
        }
        return 'Limited to ' . implode(' and ', $parts);
    }
}
