<?php
$hour = (int) date('G');
$greet = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
$first = explode(' ', trim($u['full_name']))[0];
?>
<div class="page-head">
  <div>
    <p class="eyebrow"><?= e(date('l j F Y')) ?></p>
    <h1><?= e($greet . ', ' . $first) ?></h1>
    <p class="lead"><?= e(implode(' · ', array_filter([implode(', ', $u['roles']), $u['unit_name'] ?? null, $u['district_name'] ?? null]))) ?></p>
  </div>
  <div class="page-actions">
    <?php if (can('tasks.view')): ?><a class="btn primary" href="<?= e(url('/board')) ?>">Sprint board</a><?php endif; ?>
    <?php if (can('daily.submit')): ?><a class="btn" href="<?= e(url('/daily')) ?>">My day</a><?php endif; ?>
    <?php if (can('tickets.create')): ?><a class="btn" href="<?= e(url('/tickets/new', ['kind' => 'incident'])) ?>">Report an issue</a><a class="btn" href="<?= e(url('/tickets/new', ['kind' => 'service_request'])) ?>">Request a service</a><?php endif; ?>
  </div>
</div>

<?php if (isset($today) && ($workingDay ?? true)): ?>
  <?php if (!$today || !$today['plan_submitted_at']): ?>
    <div class="notice warn">You have not sent today's plan. <a href="<?= e(url('/daily')) ?>">List what you are going to do today</a>.</div>
  <?php elseif (!$today['report_submitted_at'] && (int) date('G') >= 15): ?>
    <div class="notice">Remember to submit your end-of-day report before you leave. <a href="<?= e(url('/daily')) ?>">Open My day</a>.</div>
  <?php elseif ($today['status'] === 'returned'): ?>
    <div class="notice bad">Your daily report was returned: <?= e($today['review_note']) ?> <a href="<?= e(url('/daily')) ?>">Correct it</a>.</div>
  <?php endif; ?>
<?php endif; ?>

<div class="kpis">
  <?php if (isset($assigned)): ?><a class="kpi tone-info" href="<?= e(url('/tickets', ['tab' => 'assigned'])) ?>"><span class="n"><?= count($assigned) ?></span><span class="l">tickets assigned to me</span></a><?php endif; ?>
  <?php if (isset($queue)): ?><a class="kpi tone-<?= $queue ? 'warn' : 'good' ?>" href="<?= e(url('/tickets', ['tab' => 'queue'])) ?>"><span class="n"><?= $queue ?></span><span class="l">unassigned in my queue</span></a><?php endif; ?>
  <?php if (isset($urgentOpen)): ?><a class="kpi tone-<?= $urgentOpen ? 'bad' : 'good' ?>" href="<?= e(url('/tickets', ['tab' => 'open', 'priority' => 'P1'])) ?>"><span class="n"><?= $urgentOpen ?></span><span class="l">urgent (P1) open</span></a><?php endif; ?>
  <?php if (isset($overdueTickets)): ?><a class="kpi tone-<?= $overdueTickets ? 'bad' : 'good' ?>" href="<?= e(url('/tickets', ['tab' => 'open', 'status' => 'overdue'])) ?>"><span class="n"><?= $overdueTickets ?></span><span class="l">past SLA target</span></a><?php endif; ?>
  <?php if (isset($toApprove)): ?><a class="kpi tone-<?= $toApprove ? 'warn' : 'good' ?>" href="<?= e(url('/changes', ['tab' => 'approval'])) ?>"><span class="n"><?= $toApprove ?></span><span class="l">changes to approve</span></a><?php endif; ?>
  <?php if (isset($toVerify)): ?><a class="kpi tone-<?= $toVerify ? 'warn' : 'good' ?>" href="<?= e(url('/changes', ['tab' => 'verify'])) ?>"><span class="n"><?= $toVerify ?></span><span class="l">changes to verify</span></a><?php endif; ?>
  <?php if (isset($dailyToReview)): ?><a class="kpi tone-<?= $dailyToReview ? 'warn' : 'good' ?>" href="<?= e(url('/daily/team')) ?>"><span class="n"><?= $dailyToReview ?></span><span class="l">daily reports to review</span></a><?php endif; ?>
  <?php if (isset($tasks)): ?><a class="kpi tone-info" href="<?= e(url('/tasks')) ?>"><span class="n"><?= count($tasks) ?></span><span class="l">open tasks for me</span></a><?php endif; ?>
</div>

<div class="grid cols-2">
  <?php if (isset($assigned)): ?>
  <section class="card flush">
    <div class="card-head"><h2>My ticket work</h2><a href="<?= e(url('/tickets', ['tab' => 'assigned'])) ?>">All</a></div>
    <?php if (!$assigned): ?><p class="empty">Nothing assigned to you.</p><?php else: ?>
    <table class="data"><tbody>
      <?php foreach ($assigned as $t): $late = $t['resolve_due_at'] && strtotime($t['resolve_due_at']) < time(); ?>
        <tr><td class="nowrap"><a class="mono" href="<?= e(url('/tickets/' . $t['id'])) ?>"><?= e($t['ref']) ?></a></td>
          <td><?= e(str_limit($t['title'], 60)) ?><div class="sub"><?= e($t['district']) ?></div></td>
          <td><?= badge('priority', $t['priority']) ?></td>
          <td class="nowrap small<?= $late ? ' overdue' : '' ?>"><?= e(fmt_dt($t['resolve_due_at'])) ?></td></tr>
      <?php endforeach; ?>
    </tbody></table>
    <?php endif; ?>
  </section>
  <?php endif; ?>

  <?php if (isset($tasks)): ?>
  <section class="card flush">
    <div class="card-head"><h2>My tasks</h2><div class="actions"><a href="<?= e(url('/board', ['view' => 'mine'])) ?>">Sprint board</a> · <a href="<?= e(url('/tasks')) ?>">List</a></div></div>
    <?php if (!$tasks): ?><p class="empty">No open tasks.</p><?php else: ?>
    <table class="data"><tbody>
      <?php foreach ($tasks as $k): $late = $k['due_date'] && $k['due_date'] < today(); ?>
        <tr><td class="nowrap"><a class="mono" href="<?= e(url('/tasks/' . $k['id'])) ?>"><?= e($k['ref']) ?></a></td>
          <td><?= e(str_limit($k['title'], 60)) ?></td><td><?= badge('task_status', $k['status']) ?></td>
          <td class="nowrap small<?= $late ? ' overdue' : '' ?>"><?= e(fmt_date($k['due_date'])) ?></td></tr>
      <?php endforeach; ?>
    </tbody></table>
    <?php endif; ?>
  </section>
  <?php endif; ?>

  <?php if (!empty($myChanges)): ?>
  <section class="card flush">
    <div class="card-head"><h2>My open changes</h2><a href="<?= e(url('/changes', ['tab' => 'mine'])) ?>">All</a></div>
    <table class="data"><tbody>
      <?php foreach ($myChanges as $c): ?>
        <tr><td class="nowrap"><a class="mono" href="<?= e(url('/changes/' . $c['id'])) ?>"><?= e($c['ref']) ?></a></td>
          <td><?= e(str_limit($c['title'], 60)) ?><div class="sub"><?= $c['planned_start'] ? 'Planned ' . e(fmt_dt($c['planned_start'])) : '' ?></div></td>
          <td><?= badge('change_status', $c['status']) ?></td></tr>
      <?php endforeach; ?>
    </tbody></table>
  </section>
  <?php endif; ?>

  <?php if (isset($myRequests)): ?>
  <section class="card flush">
    <div class="card-head"><h2>Issues and requests I raised</h2><a href="<?= e(url('/tickets', ['tab' => 'mine'])) ?>">All</a></div>
    <?php if (!$myRequests): ?><p class="empty">Nothing open. Use "Report an issue" or "Request a service" when you need ICT.</p><?php else: ?>
    <table class="data"><tbody>
      <?php foreach ($myRequests as $t): ?>
        <tr><td class="nowrap"><a class="mono" href="<?= e(url('/tickets/' . $t['id'])) ?>"><?= e($t['ref']) ?></a></td>
          <td><?= e(str_limit($t['title'], 60)) ?><?= $t['status'] === 'resolved' ? '<div class="sub"><strong>Confirm it is fixed</strong></div>' : ($t['status'] === 'pending_user' ? '<div class="sub"><strong>Reply needed</strong></div>' : '') ?></td>
          <td><?= badge('ticket_status', $t['status']) ?></td></tr>
      <?php endforeach; ?>
    </tbody></table>
    <?php endif; ?>
  </section>
  <?php endif; ?>

  <section class="card">
    <div class="card-head"><h2>Notifications</h2><a href="<?= e(url('/notifications')) ?>">All</a></div>
    <?php if (!$notifications): ?><p class="muted">You are all caught up.</p><?php else: ?>
      <ul class="timeline">
        <?php foreach ($notifications as $n): ?>
          <li><a href="<?= e(url('/notifications/' . $n['id'])) ?>"><strong><?= e($n['title']) ?></strong></a><?php if ($n['body']): ?><div class="small"><?= e($n['body']) ?></div><?php endif; ?><div class="when"><?= e(fmt_dt($n['created_at'])) ?></div></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>
</div>
