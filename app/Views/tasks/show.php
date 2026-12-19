<?php
use App\Core\View;

$late = $k['due_date'] && $k['due_date'] < today() && in_array($k['status'], ['todo', 'in_progress', 'blocked'], true);
$next = ['todo' => ['in_progress', 'blocked', 'done', 'cancelled'], 'in_progress' => ['blocked', 'done', 'cancelled'], 'blocked' => ['in_progress', 'cancelled'], 'done' => ['in_progress'], 'cancelled' => ['todo']][$k['status']] ?? [];
?>
<div class="page-head">
  <div>
    <p class="eyebrow"><span class="mono"><?= e($k['ref']) ?></span> · <?= e(label('task_source', $k['source'])) ?></p>
    <h1><?= e($k['title']) ?></h1>
    <p class="actions"><?= badge('task_status', $k['status']) ?> <?= badge('priority', $k['priority']) ?><?= $late ? ' <span class="badge tone-bad">Overdue</span>' : '' ?></p>
  </div>
  <div class="page-actions">
    <?php if ($canManage): ?><a class="btn" href="<?= e(url('/tasks/' . $k['id'] . '/edit')) ?>">Edit</a><?php endif; ?>
    <a class="btn primary" href="<?= e(url('/board', $k['sprint_id'] ? ['sprint' => $k['sprint_id']] : [])) ?>">Sprint board</a>
    <a class="btn" href="<?= e(url('/tasks')) ?>">All tasks</a>
  </div>
</div>
<div class="split">
  <div class="stack">
    <section class="card"><h2>Description</h2><p class="pre"><?= e($k['description'] ?: 'No description.') ?></p></section>
    <?php if (!empty($ticketFiles)): ?>
      <section class="card">
        <h2>Support documents (from <?= e($k['ticket_ref']) ?>)</h2>
        <ul class="files">
          <?php foreach ($ticketFiles as $f): ?>
            <li><a href="<?= e(url('/attachments/' . $f['id'])) ?>">📎 <?= e($f['original_name']) ?></a> <span class="muted small">· <?= e($f['uploader']) ?></span></li>
          <?php endforeach; ?>
        </ul>
      </section>
    <?php endif; ?>
    <?= View::partial('partials/comments', ['comments' => $comments, 'action' => '/tasks/' . $k['id'] . '/comment', 'canInternal' => false]) ?>
  </div>
  <div class="stack">
    <section class="card">
      <dl class="meta">
        <dt>Sprint</dt><dd><?= e($k['sprint_name'] ?? 'Backlog') ?></dd>
        <dt>Assigned to</dt><dd><?= e($k['assignee_name'] ?? 'Unassigned') ?></dd>
        <dt>Unit</dt><dd><?= e($k['unit_name'] ?? '—') ?></dd>
        <dt>Due</dt><dd class="<?= $late ? 'overdue' : '' ?>"><?= e(fmt_date($k['due_date'])) ?></dd>
        <?php if (!empty($k['estimate_hours'])): ?><dt>Estimate</dt><dd><?= e(fmt_hours($k['estimate_hours'])) ?></dd><?php endif; ?>
        <dt>Created by</dt><dd><?= e($k['creator_name']) ?>, <?= e(fmt_dt($k['created_at'])) ?></dd>
        <?php if ($k['ticket_ref']): ?><dt>Ticket</dt><dd><a class="mono" href="<?= e(url('/tickets/' . $k['ticket_id'])) ?>"><?= e($k['ticket_ref']) ?></a></dd><?php endif; ?>
        <?php if (!empty($k['started_at'])): ?><dt>Started</dt><dd><?= e(fmt_dt($k['started_at'])) ?></dd><?php endif; ?>
        <?php if ($k['completed_at']): ?><dt>Completed</dt><dd><?= e(fmt_dt($k['completed_at'])) ?> (<?= e(fmt_duration($k['started_at'] ?: $k['created_at'], $k['completed_at'])) ?>)</dd><?php endif; ?>
        <?php if ($k['status'] === 'blocked' && !empty($k['blocked_reason'])): ?><dt>Blocker</dt><dd class="overdue"><?= e($k['blocked_reason']) ?></dd><?php endif; ?>
      </dl>
    </section>
    <?php if ($canUpdate && $next): ?>
      <section class="card">
        <h2>Update status</h2>
        <form method="post" action="<?= e(url('/tasks/' . $k['id'] . '/status')) ?>" class="stack">
          <?= csrf_field() ?>
          <label class="field"><span>New status</span><select name="status"><?= options(array_intersect_key(label_map('task_status'), array_flip($next)), $next[0]) ?></select></label>
          <label class="field"><span>Note (required when blocked)</span><input type="text" name="note" maxlength="500"></label>
          <button class="btn primary" type="submit">Update</button>
        </form>
      </section>
    <?php endif; ?>
    <?= View::partial('partials/timeline', ['events' => $events, 'group' => 'task_status']) ?>
  </div>
</div>
