<?php
use App\Repositories\TicketRepository as Tickets;

$resolved = (int) $k['resolved'];
$slaPct = $resolved ? round((int) $k['met'] * 100 / $resolved) : null;
$tone = static fn(int $n, bool $badWhenPositive = true) => $n > 0 ? ($badWhenPositive ? 'bad' : 'warn') : 'good';
$pairs = static fn(array $rows, string $labelKey = 'name') => array_map(static fn($r) => [$r[$labelKey], (int) $r['n']], $rows);

$sprintTotal = $activeSprint ? (int) $activeSprint['total_tasks'] : 0;
$sprintDone = $activeSprint ? (int) $activeSprint['done_tasks'] : 0;
$sprintBlocked = $activeSprint ? (int) $activeSprint['blocked_tasks'] : 0;
$sprintPct = $sprintTotal > 0 ? (int) round($sprintDone * 100 / $sprintTotal) : 0;
?>
<div class="page-head">
  <div>
    <p class="eyebrow">Executive overview · <?= e(setting('department_name', 'ICT Department')) ?></p>
    <h1>Support tickets &amp; ICT sprint progress</h1>
    <p class="lead"><?= e($periods[$period]) ?>: <?= e(fmt_date($from)) ?> to <?= e(fmt_date($to)) ?>. Live ticket status, resolution times, comments and ICT tasks.</p>
  </div>
  <div class="page-actions">
    <?php if (can('tasks.view')): ?><a class="btn primary" href="<?= e(url('/board')) ?>">Open sprint board</a><?php endif; ?>
    <form class="filters" method="get" action="<?= e(url('/executive')) ?>">
      <input type="hidden" name="tview" value="<?= e($ticketTab) ?>">
      <label class="field"><span>Period</span><select name="period" data-autosubmit><?= options($periods, $period) ?></select></label>
      <noscript><button class="btn" type="submit">Show</button></noscript>
    </form>
  </div>
</div>

<h2>Support tickets &amp; ICT tasks at a glance</h2>
<div class="kpis">
  <a class="kpi tone-info" href="<?= e(url('/tickets', ['tab' => 'open'])) ?>"><span class="n"><?= (int) $k['open_now'] ?></span><span class="l">open tickets now</span></a>
  <a class="kpi tone-good" href="<?= e(url('/tickets', ['status' => 'resolved'])) ?>"><span class="n"><?= $resolved ?></span><span class="l">tickets solved in period</span></a>
  <div class="kpi"><span class="n"><?= $k['avg_hours'] !== null ? e(fmt_hours($k['avg_hours'])) : '—' ?></span><span class="l">average time to solve</span></div>
  <div class="kpi tone-<?= $slaPct === null ? 'info' : ($slaPct >= 90 ? 'good' : ($slaPct >= 75 ? 'warn' : 'bad')) ?>"><span class="n"><?= $slaPct === null ? '—' : $slaPct . '%' ?></span><span class="l">solved within SLA</span></div>
  <a class="kpi tone-<?= $tone((int) $k['overdue']) ?>" href="<?= e(url('/tickets', ['tab' => 'open', 'status' => 'overdue'])) ?>"><span class="n"><?= (int) $k['overdue'] ?></span><span class="l">tickets past SLA</span></a>
  <a class="kpi tone-info" href="<?= e(url('/board')) ?>"><span class="n"><?= (int) $k['tasks_open'] ?></span><span class="l">open ICT tasks</span></a>
  <a class="kpi tone-<?= $tone((int) $k['tasks_overdue'] + $sprintBlocked) ?>" href="<?= e(url('/board')) ?>"><span class="n"><?= $sprintBlocked ?> / <?= (int) $k['tasks_overdue'] ?></span><span class="l">blocked / overdue tasks</span></a>
  <a class="kpi tone-good" href="<?= e(url('/board')) ?>"><span class="n"><?= (int) $k['tasks_done'] ?></span><span class="l">tasks done in period</span></a>
</div>

<section class="card flush" id="rg-tickets">
  <div class="card-head">
    <div>
      <h2>Support tickets — status, time to solve &amp; comments</h2>
      <p class="muted small">Click any ticket reference to read the full resolution, root cause, and complete comment thread.</p>
    </div>
    <div class="actions">
      <div class="segmented" role="group" aria-label="Ticket filter">
        <?php foreach (['all' => 'All recent', 'solved' => 'Solved', 'open' => 'Open', 'overdue' => 'Overdue'] as $tk => $tl): ?>
          <a class="<?= $ticketTab === $tk ? 'active' : '' ?>" href="<?= e(url('/executive', ['period' => $period, 'tview' => $tk])) ?>#rg-tickets"><?= e($tl) ?></a>
        <?php endforeach; ?>
      </div>
      <a class="btn small" href="<?= e(url('/tickets')) ?>">All tickets</a>
    </div>
  </div>
  <?php if (!$recentTickets): ?>
    <p class="empty">No tickets in this view.</p>
  <?php else: ?>
  <div class="table-wrap">
    <table class="data">
      <thead><tr>
        <th>Ref</th><th>Ticket &amp; district</th><th>Status</th><th>Assigned / Solved by</th><th>Time taken</th><th>Comments</th>
      </tr></thead>
      <tbody>
      <?php foreach ($recentTickets as $t): $over = Tickets::isOverdue($t); $isOpen = in_array($t['status'], Tickets::OPEN, true); ?>
        <tr>
          <td class="nowrap"><a class="mono" href="<?= e(url('/tickets/' . $t['id'])) ?>"><?= e($t['ref']) ?></a><div class="sub"><?= badge('priority', $t['priority']) ?></div></td>
          <td><a href="<?= e(url('/tickets/' . $t['id'])) ?>"><?= e(str_limit($t['title'], 75)) ?></a><div class="sub"><?= e($t['district'] ?: 'HQ / General') ?> · Logged <?= e(fmt_dt($t['created_at'])) ?></div></td>
          <td><?= badge('ticket_status', $t['status']) ?></td>
          <td><?= e($t['resolver'] ?: ($t['assignee'] ?: 'Unassigned')) ?><div class="sub"><?= e($t['unit_name'] ?: '—') ?></div></td>
          <td class="nowrap<?= $over ? ' overdue' : '' ?>">
            <?php if ($t['resolved_at']): ?>
              <strong><?= e(fmt_duration($t['created_at'], $t['resolved_at'])) ?></strong>
              <div class="sub">Solved <?= e(fmt_dt($t['resolved_at'])) ?></div>
            <?php elseif ($isOpen): ?>
              <?= e(fmt_duration($t['created_at'], now())) ?> open
              <div class="sub<?= $over ? ' overdue' : '' ?>"><?= $over ? 'Past SLA target' : 'Due ' . e(fmt_dt($t['resolve_due_at'])) ?></div>
            <?php else: ?>
              —
            <?php endif; ?>
          </td>
          <td>
            <?php if ((int) $t['comment_count'] > 0): ?>
              <a class="comment-pill" href="<?= e(url('/tickets/' . $t['id'])) ?>#comments"><?= (int) $t['comment_count'] ?> comment<?= (int) $t['comment_count'] === 1 ? '' : 's' ?></a>
              <?php if ($t['latest_comment']): ?>
                <div class="sub"><strong><?= e($t['latest_comment_by']) ?>:</strong> <?= e(str_limit($t['latest_comment'], 65)) ?></div>
              <?php endif; ?>
            <?php else: ?>
              <span class="muted small">No comments</span>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</section>

<section class="card flush">
  <div class="card-head">
    <div>
      <h2><?= $activeSprint ? 'Active sprint: ' . e($activeSprint['name']) : 'ICT task blocks' ?></h2>
      <?php if ($activeSprint): ?>
        <p class="muted small">
          <?= e(fmt_date($activeSprint['start_date'])) ?> – <?= e(fmt_date($activeSprint['end_date'])) ?>
          <?php if ($sprintDaysLeft !== null): ?> · <?= $sprintDaysLeft >= 0 ? $sprintDaysLeft . ' day(s) remaining' : abs($sprintDaysLeft) . ' day(s) past end' ?><?php endif; ?>
          <?php if (!empty($activeSprint['goal'])): ?> · <?= e($activeSprint['goal']) ?><?php endif; ?>
        </p>
      <?php endif; ?>
    </div>
    <div class="actions">
      <?php if ($activeSprint): ?>
        <span class="badge tone-good"><?= $sprintDone ?>/<?= $sprintTotal ?> done (<?= $sprintPct ?>%)</span>
        <?php if ($sprintBlocked): ?><span class="badge tone-bad"><?= $sprintBlocked ?> blocked</span><?php endif; ?>
      <?php endif; ?>
      <a class="btn small primary" href="<?= e(url('/board')) ?>">Sprint board</a>
      <a class="btn small" href="<?= e(url('/sprints')) ?>">Sprints &amp; backlog</a>
    </div>
  </div>
  <?php if ($activeSprint): ?>
    <div class="sprint-bar-wrap"><?= svg_meter($sprintPct, $sprintPct >= 80 ? 'good' : ($sprintBlocked > 0 ? 'warn' : 'accent')) ?></div>
  <?php endif; ?>
  <?php if (!$sprintTasks): ?>
    <p class="empty">No tasks in the current sprint yet.</p>
  <?php else: ?>
  <div class="table-wrap">
    <table class="data">
      <thead><tr>
        <th>Ref</th><th>Task</th><th>Assigned to</th><th>Status</th><th>Time / Due</th><th>Comments &amp; blockers</th>
      </tr></thead>
      <tbody>
      <?php foreach ($sprintTasks as $tk): $late = $tk['due_date'] && $tk['due_date'] < today() && in_array($tk['status'], ['todo', 'in_progress', 'blocked'], true); ?>
        <tr>
          <td class="nowrap"><a class="mono" href="<?= e(url('/tasks/' . $tk['id'])) ?>"><?= e($tk['ref']) ?></a><div class="sub"><?= badge('priority', $tk['priority']) ?></div></td>
          <td>
            <a href="<?= e(url('/tasks/' . $tk['id'])) ?>"><?= e(str_limit($tk['title'], 70)) ?></a>
            <?php if (!empty($tk['ticket_ref'])): ?><div class="sub">Linked ticket: <a class="mono" href="<?= e(url('/tickets/' . $tk['ticket_id'])) ?>"><?= e($tk['ticket_ref']) ?></a></div><?php endif; ?>
          </td>
          <td><?= e($tk['assignee_name'] ?: 'Unassigned') ?><div class="sub"><?= e($tk['unit_name'] ?: '—') ?></div></td>
          <td><?= badge('task_status', $tk['status']) ?></td>
          <td class="nowrap<?= $late ? ' overdue' : '' ?>">
            <?php if ($tk['completed_at']): ?>
              <strong><?= e(fmt_duration($tk['started_at'] ?: $tk['created_at'], $tk['completed_at'])) ?></strong>
              <div class="sub">Done <?= e(fmt_date($tk['completed_at'])) ?></div>
            <?php else: ?>
              <?= e(fmt_date($tk['due_date'])) ?><?= $late ? ' · overdue' : '' ?>
              <?php if (!empty($tk['started_at'])): ?><div class="sub">Started <?= e(fmt_duration($tk['started_at'], now())) ?> ago</div><?php endif; ?>
            <?php endif; ?>
          </td>
          <td>
            <?php if ($tk['status'] === 'blocked' && !empty($tk['blocked_reason'])): ?>
              <div class="blocker-inline">Blocked: <?= e($tk['blocked_reason']) ?></div>
            <?php endif; ?>
            <?php if ((int) ($tk['comment_count'] ?? 0) > 0): ?>
              <a class="comment-pill" href="<?= e(url('/tasks/' . $tk['id'])) ?>"><?= (int) $tk['comment_count'] ?> comment<?= (int) $tk['comment_count'] === 1 ? '' : 's' ?></a>
              <?php if (!empty($tk['latest_comment'])): ?><div class="sub"><strong><?= e($tk['latest_comment_by']) ?>:</strong> <?= e(str_limit($tk['latest_comment'], 60)) ?></div><?php endif; ?>
            <?php elseif ($tk['status'] !== 'blocked'): ?>
              <span class="muted small">—</span>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</section>

<section class="card flush">
  <div class="card-head">
    <h2>ICT staff workload &amp; support performance</h2>
    <span class="muted small">Sprint tasks + tickets solved in period</span>
  </div>
  <div class="table-wrap">
    <table class="data">
      <thead><tr>
        <th>ICT officer</th><th>Unit</th><th class="num">Active tasks</th><th class="num">Blocked</th><th class="num">Tasks done</th><th class="num">Open tickets</th><th class="num">Tickets solved</th><th class="num">Avg solve time</th>
      </tr></thead>
      <tbody>
      <?php foreach ($teamPerf as $p): ?>
        <tr>
          <td><strong><?= e($p['full_name']) ?></strong></td>
          <td><?= e($p['unit_name'] ?: '—') ?></td>
          <td class="num"><?= (int) $p['active_tasks'] ?></td>
          <td class="num<?= (int) $p['blocked_tasks'] > 0 ? ' overdue' : '' ?>"><?= (int) $p['blocked_tasks'] ?></td>
          <td class="num"><?= (int) $p['done_tasks'] ?></td>
          <td class="num"><?= (int) $p['open_tickets'] ?></td>
          <td class="num"><strong><?= (int) $p['solved_tickets'] ?></strong></td>
          <td class="num nowrap"><?= $p['avg_solve_hours'] !== null ? e(fmt_hours($p['avg_solve_hours'])) : '—' ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<div class="grid cols-2">
  <section class="card"><h2>Tickets logged and resolved, last 30 days</h2><?= svg_trend($trend, ['Logged', 'Resolved']) ?></section>
  <section class="card"><h2>Tickets by district</h2><?= svg_bars($pairs($byDistrict)) ?></section>
  <section class="card"><h2>What the problems were</h2><?= svg_bars($pairs($byCategory), 'accent') ?></section>
  <section class="card"><h2>Tickets resolved by technician</h2><?= svg_bars($pairs($topSolvers), 'good') ?></section>
</div>

<details class="card">
  <summary class="details-summary"><strong>Changes, daily reports &amp; additional breakdowns</strong> <span class="muted small">(<?= (int) $k['changes_n'] ?> changes · <?= (int) $k['pending_approval'] ?> awaiting approval)</span></summary>
  <div class="stack details-body">
    <div class="kpis">
      <a class="kpi" href="<?= e(url('/changes')) ?>"><span class="n"><?= (int) $k['changes_n'] ?></span><span class="l">changes in period</span></a>
      <div class="kpi tone-<?= $tone((int) $k['emergency'], false) ?>"><span class="n"><?= (int) $k['emergency'] ?></span><span class="l">emergency changes</span></div>
      <div class="kpi tone-<?= $tone((int) $k['failed']) ?>"><span class="n"><?= (int) $k['failed'] ?></span><span class="l">failed or rolled back</span></div>
      <a class="kpi tone-<?= $tone((int) $k['pending_approval'], false) ?>" href="<?= e(url('/changes', ['status' => 'submitted'])) ?>"><span class="n"><?= (int) $k['pending_approval'] ?></span><span class="l">awaiting approval</span></a>
      <a class="kpi tone-<?= $tone((int) $k['pending_verify'], false) ?>" href="<?= e(url('/changes', ['status' => 'completed'])) ?>"><span class="n"><?= (int) $k['pending_verify'] ?></span><span class="l">awaiting verification</span></a>
      <div class="kpi"><span class="n"><?= $k['rating'] !== null ? number_format((float) $k['rating'], 1) . ' / 5' : '—' ?></span><span class="l">requester satisfaction</span></div>
    </div>
    <div class="grid cols-2">
      <section class="card"><h2>Open tickets by ICT unit</h2><?= svg_bars($pairs($openByUnit), 'warn') ?></section>
      <section class="card"><h2>Service requests by department</h2><?= svg_bars($pairs($byDepartment), 'accent') ?></section>
      <section class="card"><h2>Changes by area</h2><?= svg_bars(array_map(static fn($r) => [label('area', $r['area']), (int) $r['n']], $changesByArea), 'accent') ?></section>
      <section class="card flush">
        <div class="card-head"><h2>Daily report submission</h2><span class="muted small"><?= $staff ?> staff expected</span></div>
        <table class="data">
          <thead><tr><th>Working day</th><th class="num">Plans</th><th class="num">Reports</th><th>Report rate</th></tr></thead>
          <tbody>
          <?php foreach (array_reverse($compliance, true) as $d => $c): $rate = $staff ? round($c['reports'] * 100 / $staff) : 0; ?>
            <tr><td><?= e(date('D j M', strtotime($d))) ?></td><td class="num"><?= $c['plans'] ?></td><td class="num"><?= $c['reports'] ?></td>
              <td><?= svg_meter($rate, $rate >= 90 ? 'good' : ($rate >= 70 ? 'warn' : 'bad')) ?></td></tr>
          <?php endforeach; ?>
          <?php if (!$compliance): ?><tr><td colspan="4" class="empty">No working days in range.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </section>
    </div>
  </div>
</details>
