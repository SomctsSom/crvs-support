<div class="page-head">
  <div>
    <p class="eyebrow">ICT Sprint Planning</p>
    <h1>Sprints &amp; backlog</h1>
    <p class="lead">Group ICT tasks into focused sprints, assign each block to an officer, and roll over unfinished work cleanly.</p>
  </div>
  <div class="page-actions">
    <a class="btn primary" href="<?= e(url('/board')) ?>">Open sprint board</a>
    <?php if ($canCreateTask): ?><a class="btn" href="<?= e(url('/tasks/new')) ?>">New task</a><?php endif; ?>
  </div>
</div>

<?php if ($canManage): ?>
  <details class="card"<?= !$active ? ' open' : '' ?>>
    <summary class="details-summary"><strong>+ Create a new sprint</strong></summary>
    <form method="post" action="<?= e(url('/sprints')) ?>" class="stack details-body">
      <?= csrf_field() ?>
      <div class="form-grid three">
        <label class="field<?= err_class('name') ?>"><span>Sprint name <span class="req">*</span></span>
          <input type="text" name="name" maxlength="120" required value="<?= e(old('name')) ?>" placeholder="e.g. Sprint 03 · District Support &amp; Network"><?= field_error('name') ?></label>
        <label class="field<?= err_class('start_date') ?>"><span>Start date <span class="req">*</span></span>
          <input type="date" name="start_date" required value="<?= e(old('start_date', today())) ?>"><?= field_error('start_date') ?></label>
        <label class="field<?= err_class('end_date') ?>"><span>End date <span class="req">*</span></span>
          <input type="date" name="end_date" required value="<?= e(old('end_date', date('Y-m-d', strtotime('+13 days')))) ?>"><?= field_error('end_date') ?></label>
        <label class="field full"><span>Sprint goal</span>
          <input type="text" name="goal" maxlength="500" value="<?= e(old('goal')) ?>" placeholder="What should ICT finish by the end of this sprint?"></label>
      </div>
      <?php if (!$active): ?>
        <label class="checkbox"><input type="checkbox" name="start_now" value="1" checked> Start this sprint immediately</label>
      <?php endif; ?>
      <div class="actions"><button class="btn primary" type="submit">Create sprint</button></div>
    </form>
  </details>
<?php endif; ?>

<?php if ($active):
  $tot = (int) $active['total_tasks'];
  $dn = (int) $active['done_tasks'];
  $pct = $tot > 0 ? (int) round($dn * 100 / $tot) : 0;
  $plannedMap = [];
  foreach ($planned as $pl) { $plannedMap[(int) $pl['id']] = $pl['name']; }
?>
<section class="card flush">
  <div class="card-head">
    <div>
      <p class="eyebrow">Active sprint · <?= e(fmt_date($active['start_date'])) ?> – <?= e(fmt_date($active['end_date'])) ?><?= $daysLeft !== null ? ' · ' . ($daysLeft >= 0 ? $daysLeft . ' day(s) left' : abs($daysLeft) . ' day(s) past end') : '' ?></p>
      <h2><?= e($active['name']) ?></h2>
      <?php if (!empty($active['goal'])): ?><p class="muted small"><?= e($active['goal']) ?></p><?php endif; ?>
    </div>
    <div class="actions">
      <span class="badge tone-good"><?= $dn ?> / <?= $tot ?> done (<?= $pct ?>%)</span>
      <?php if ((int) $active['blocked_tasks'] > 0): ?><span class="badge tone-bad"><?= (int) $active['blocked_tasks'] ?> blocked</span><?php endif; ?>
      <a class="btn small primary" href="<?= e(url('/board', ['sprint' => $active['id']])) ?>">Open board</a>
    </div>
  </div>
  <div class="sprint-bar-wrap"><?= svg_meter($pct, $pct >= 80 ? 'good' : ((int) $active['blocked_tasks'] > 0 ? 'warn' : 'accent')) ?></div>

  <?php if (!$activeTasks): ?>
    <p class="empty">No tasks assigned to this sprint yet. Move tasks from the Backlog below.</p>
  <?php else: ?>
  <div class="table-wrap">
    <table class="data">
      <thead><tr><th>Ref</th><th>Task</th><th>Priority</th><th>Status</th><th>Assigned to</th><?php if ($canManage): ?><th>Move / Assign</th><?php endif; ?></tr></thead>
      <tbody>
      <?php foreach ($activeTasks as $k): ?>
        <tr>
          <td class="nowrap"><a class="mono" href="<?= e(url('/tasks/' . $k['id'])) ?>"><?= e($k['ref']) ?></a></td>
          <td>
            <a href="<?= e(url('/tasks/' . $k['id'])) ?>"><?= e(str_limit($k['title'], 75)) ?></a>
            <?php if (!empty($k['ticket_ref'])): ?><div class="sub">Ticket: <a class="mono" href="<?= e(url('/tickets/' . $k['ticket_id'])) ?>"><?= e($k['ticket_ref']) ?></a></div><?php endif; ?>
            <?php if ($k['status'] === 'blocked' && !empty($k['blocked_reason'])): ?><div class="blocker-inline">Blocked: <?= e($k['blocked_reason']) ?></div><?php endif; ?>
          </td>
          <td><?= badge('priority', $k['priority']) ?></td>
          <td><?= badge('task_status', $k['status']) ?></td>
          <td><?= e($k['assignee_name'] ?: 'Unassigned') ?><div class="sub"><?= e($k['unit_name'] ?: '—') ?></div></td>
          <?php if ($canManage): ?>
            <td class="nowrap">
              <form method="post" action="<?= e(url('/sprints/assign-task/' . $k['id'])) ?>" class="inline-assign">
                <?= csrf_field() ?><input type="hidden" name="_back" value="<?= e(url('/sprints')) ?>">
                <select name="sprint_id" aria-label="Sprint"><?= options($sprintOptions, $k['sprint_id'], 'Backlog') ?></select>
                <select name="assigned_to" aria-label="Assignee"><?= options($people, $k['assigned_to'], 'Keep') ?></select>
                <button class="btn small" type="submit">Save</button>
              </form>
            </td>
          <?php endif; ?>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>

  <?php if ($canManage): ?>
    <div class="card-foot">
      <form method="post" action="<?= e(url('/sprints/' . $active['id'] . '/complete')) ?>" class="actions" data-confirm="Complete this sprint? Unfinished tasks will be rolled over to the chosen destination.">
        <?= csrf_field() ?>
        <label class="field"><span>Move unfinished tasks to</span>
          <select name="rollover_to"><?= options($plannedMap, '', 'Backlog') ?></select></label>
        <button class="btn good" type="submit">Complete sprint</button>
      </form>
    </div>
  <?php endif; ?>
</section>
<?php endif; ?>

<div class="grid cols-2">
  <section class="card flush">
    <div class="card-head">
      <h2>Backlog <span class="muted small">(<?= count($backlogTasks) ?> unscheduled)</span></h2>
      <a class="btn small" href="<?= e(url('/board', ['sprint' => 'backlog'])) ?>">Board</a>
    </div>
    <?php if (!$backlogTasks): ?>
      <p class="empty">Backlog is clear — all open tasks are scheduled in sprints.</p>
    <?php else: ?>
    <div class="table-wrap">
      <table class="data">
        <thead><tr><th>Ref</th><th>Task</th><th>Assignee</th><?php if ($canManage): ?><th>Sprint &amp; officer</th><?php endif; ?></tr></thead>
        <tbody>
        <?php foreach ($backlogTasks as $k): ?>
          <tr>
            <td class="nowrap"><a class="mono" href="<?= e(url('/tasks/' . $k['id'])) ?>"><?= e($k['ref']) ?></a><div class="sub"><?= badge('priority', $k['priority']) ?></div></td>
            <td><a href="<?= e(url('/tasks/' . $k['id'])) ?>"><?= e(str_limit($k['title'], 60)) ?></a>
              <div class="sub"><?= badge('task_status', $k['status']) ?><?= !empty($k['ticket_ref']) ? ' · <a class="mono" href="' . e(url('/tickets/' . $k['ticket_id'])) . '">' . e($k['ticket_ref']) . '</a>' : '' ?></div>
            </td>
            <td><?= e($k['assignee_name'] ?: 'Unassigned') ?></td>
            <?php if ($canManage): ?>
              <td>
                <form method="post" action="<?= e(url('/sprints/assign-task/' . $k['id'])) ?>" class="inline-assign">
                  <?= csrf_field() ?><input type="hidden" name="_back" value="<?= e(url('/sprints')) ?>">
                  <select name="sprint_id" aria-label="Sprint"><?= options($sprintOptions, $active ? $active['id'] : '', 'Backlog') ?></select>
                  <select name="assigned_to" aria-label="Officer"><?= options($people, $k['assigned_to'], 'Assign officer') ?></select>
                  <button class="btn small primary" type="submit">Assign</button>
                </form>
              </td>
            <?php endif; ?>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </section>

  <section class="card flush">
    <div class="card-head"><h2>Planned sprints</h2></div>
    <?php if (!$planned): ?>
      <p class="empty">No planned sprints yet.</p>
    <?php else: ?>
      <div class="stack planned-list">
        <?php foreach ($planned as $p): $pTasks = $plannedTasks[(int) $p['id']] ?? []; ?>
          <div class="planned-item">
            <div class="card-head">
              <div>
                <strong><?= e($p['name']) ?></strong>
                <div class="muted small"><?= e(fmt_date($p['start_date'])) ?> – <?= e(fmt_date($p['end_date'])) ?> · <?= count($pTasks) ?> task(s)</div>
                <?php if (!empty($p['goal'])): ?><div class="small muted"><?= e($p['goal']) ?></div><?php endif; ?>
              </div>
              <div class="actions">
                <a class="btn small" href="<?= e(url('/board', ['sprint' => $p['id']])) ?>">View</a>
                <?php if ($canManage && !$active): ?>
                  <form method="post" action="<?= e(url('/sprints/' . $p['id'] . '/start')) ?>">
                    <?= csrf_field() ?><button class="btn small primary" type="submit">Start sprint</button>
                  </form>
                <?php endif; ?>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>
</div>

<?php if ($completed): ?>
<section class="card flush">
  <div class="card-head"><h2>Completed sprints</h2></div>
  <div class="table-wrap">
    <table class="data">
      <thead><tr><th>Sprint</th><th>Dates</th><th class="num">Completed tasks</th><th>Completed on</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($completed as $c): ?>
        <tr>
          <td><strong><?= e($c['name']) ?></strong><?php if (!empty($c['goal'])): ?><div class="sub"><?= e($c['goal']) ?></div><?php endif; ?></td>
          <td class="nowrap"><?= e(fmt_date($c['start_date'])) ?> – <?= e(fmt_date($c['end_date'])) ?></td>
          <td class="num"><?= (int) $c['done_tasks'] ?> / <?= (int) $c['total_tasks'] ?></td>
          <td class="nowrap"><?= e(fmt_dt($c['completed_at'])) ?></td>
          <td class="nowrap"><a class="btn small" href="<?= e(url('/board', ['sprint' => $c['id']])) ?>">View board</a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?php endif; ?>
