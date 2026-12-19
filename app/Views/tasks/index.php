<div class="page-head">
  <div>
    <h1>Tasks</h1>
    <p class="lead">Directives, follow-ups and project work inside the ICT Department.</p>
  </div>
  <div class="page-actions">
    <a class="btn" href="<?= e(url('/board')) ?>">Sprint board</a>
    <a class="btn" href="<?= e(url('/sprints')) ?>">Sprints &amp; backlog</a>
    <?php if (can('tasks.create')): ?><a class="btn primary" href="<?= e(url('/tasks/new')) ?>">New task</a><?php endif; ?>
  </div>
</div>

<nav class="tabs" aria-label="Views">
  <?php foreach ($tabs as $key => $text): ?>
    <a class="<?= $tab === $key ? 'active' : '' ?>" href="<?= e(url('/tasks', ['tab' => $key])) ?>"><?= e($text) ?></a>
  <?php endforeach; ?>
</nav>

<form class="filters" method="get" action="<?= e(url('/tasks')) ?>">
  <input type="hidden" name="tab" value="<?= e($tab) ?>">
  <label class="field grow"><span>Search</span><input type="search" name="q" value="<?= e(query('q')) ?>" placeholder="Ref, title, description"></label>
  <label class="field"><span>Status</span><select name="status"><?= options(['overdue' => 'Overdue'] + label_map('task_status'), query('status'), 'Open') ?></select></label>
  <label class="field"><span>Priority</span><select name="priority"><?= options(label_map('priority'), query('priority'), 'Any') ?></select></label>
  <label class="field"><span>Sprint</span><select name="sprint_id"><?= options($sprints ?? [], query('sprint_id'), 'Any sprint') ?></select></label>
  <label class="field"><span>Unit</span><select name="unit_id"><?= options($units, query('unit_id'), 'All units') ?></select></label>
  <label class="field"><span>Assigned to</span><select name="assigned_to"><?= options($people, query('assigned_to'), 'Anyone') ?></select></label>
  <button class="btn" type="submit">Filter</button>
  <a class="btn" href="<?= e(url('/tasks', ['tab' => $tab])) ?>">Clear</a>
</form>

<div class="card flush">
  <?php if (!$rows): ?><p class="empty">No tasks in this view.</p><?php else: ?>
  <div class="table-wrap">
    <table class="data">
      <thead><tr><th>Ref</th><th>Task</th><th>Sprint</th><th>Assigned to</th><th>Priority</th><th>Due</th><th>Status</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $k): $late = $k['due_date'] && $k['due_date'] < today() && in_array($k['status'], ['todo', 'in_progress', 'blocked'], true); ?>
        <tr>
          <td class="nowrap"><a class="mono" href="<?= e(url('/tasks/' . $k['id'])) ?>"><?= e($k['ref']) ?></a></td>
          <td><a href="<?= e(url('/tasks/' . $k['id'])) ?>"><?= e(str_limit($k['title'], 85)) ?></a><div class="sub"><?= e(label('task_source', $k['source'])) ?><?= $k['ticket_ref'] ? ' · ' . e($k['ticket_ref']) : '' ?> · by <?= e($k['creator_name']) ?><?= (int) ($k['comment_count'] ?? 0) > 0 ? ' · 💬 ' . (int) $k['comment_count'] : '' ?></div></td>
          <td><?= e($k['sprint_name'] ?: 'Backlog') ?></td>
          <td><?= e($k['assignee_name'] ?? 'Unassigned') ?><div class="sub"><?= e($k['unit_name']) ?></div></td>
          <td><?= badge('priority', $k['priority']) ?></td>
          <td class="nowrap<?= $late ? ' overdue' : '' ?>"><?= e(fmt_date($k['due_date'])) ?><?= $late ? ' · overdue' : '' ?></td>
          <td><?= badge('task_status', $k['status']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
  <?= $pager->links() ?>
</div>
