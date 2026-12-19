<?php
use App\Core\Csrf;

$colMeta = [
    'todo'        => ['title' => 'To do',       'tone' => 'info'],
    'in_progress' => ['title' => 'In progress', 'tone' => 'accent'],
    'blocked'     => ['title' => 'Blocked',     'tone' => 'bad'],
    'done'        => ['title' => 'Done',        'tone' => 'good'],
];

$initials = static function (?string $name): string {
    if (!$name) {
        return '—';
    }
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $out = '';
    foreach (array_slice($parts, 0, 2) as $p) {
        $out .= mb_strtoupper(mb_substr($p, 0, 1));
    }
    return $out ?: '?';
};

$currentSprintVal = $sprintMode === 'sprint' && $selectedSprintId ? (string) $selectedSprintId : $sprintMode;
$baseQuery = array_filter([
    'sprint'      => $currentSprintVal,
    'unit_id'     => query('unit_id'),
    'assigned_to' => query('assigned_to'),
    'priority'    => query('priority'),
    'q'           => query('q'),
], static fn($v) => $v !== '');
?>
<div class="page-head">
  <div>
    <p class="eyebrow">
      <?php if ($selectedSprint): ?>
        <?= e(label('sprint_status', $selectedSprint['status'])) ?> sprint
        · <?= e(fmt_date($selectedSprint['start_date'])) ?> – <?= e(fmt_date($selectedSprint['end_date'])) ?>
        <?php if ($daysLeft !== null && $selectedSprint['status'] === 'active'): ?>
          · <?= $daysLeft >= 0 ? $daysLeft . ' day(s) left' : abs($daysLeft) . ' day(s) past end' ?>
        <?php endif; ?>
      <?php elseif ($sprintMode === 'backlog'): ?>
        Unscheduled work
      <?php else: ?>
        ICT Task Board
      <?php endif; ?>
    </p>
    <h1><?= $selectedSprint ? e($selectedSprint['name']) : ($sprintMode === 'backlog' ? 'Backlog' : 'All ICT tasks') ?></h1>
    <?php if ($selectedSprint && !empty($selectedSprint['goal'])): ?>
      <p class="lead"><?= e($selectedSprint['goal']) ?></p>
    <?php else: ?>
      <p class="lead">Drag any of your task blocks across columns or use the quick move buttons to update progress.</p>
    <?php endif; ?>
  </div>
  <div class="page-actions">
    <a class="btn" href="<?= e(url('/sprints')) ?>">Sprints &amp; backlog</a>
    <a class="btn" href="<?= e(url('/tasks')) ?>">Table view</a>
    <?php if ($canCreate): ?><a class="btn primary" href="<?= e(url('/tasks/new', $selectedSprintId ? ['sprint_id' => $selectedSprintId] : [])) ?>">New task</a><?php endif; ?>
  </div>
</div>

<div class="board-toolbar card">
  <div class="board-toolbar-row">
    <div class="segmented" role="group" aria-label="Task ownership view">
      <a class="<?= $view === 'mine' ? 'active' : '' ?>" href="<?= e(url('/board', $baseQuery + ['view' => 'mine'])) ?>">My tasks</a>
      <?php if ($hasUnit): ?>
        <a class="<?= $view === 'unit' ? 'active' : '' ?>" href="<?= e(url('/board', $baseQuery + ['view' => 'unit'])) ?>">My unit</a>
      <?php endif; ?>
      <?php if ($hasAll): ?>
        <a class="<?= $view === 'all' ? 'active' : '' ?>" href="<?= e(url('/board', $baseQuery + ['view' => 'all'])) ?>">All ICT</a>
      <?php endif; ?>
    </div>

    <div class="board-progress" id="board-progress" data-total="<?= $total ?>" data-done="<?= $counts['done'] ?>">
      <div class="board-progress-meta">
        <span><strong id="bp-done"><?= $counts['done'] ?></strong> / <span id="bp-total"><?= $total ?></span> done (<span id="bp-pct"><?= $pct ?></span>%)</span>
        <?php if ($counts['blocked'] > 0): ?><span class="badge tone-bad" id="bp-blocked"><?= $counts['blocked'] ?> blocked</span><?php else: ?><span class="badge tone-bad" id="bp-blocked" hidden>0 blocked</span><?php endif; ?>
      </div>
      <progress class="sprint-progress" id="bp-progress" max="100" value="<?= $pct ?>"><?= $pct ?>%</progress>
    </div>
  </div>

  <form class="filters" method="get" action="<?= e(url('/board')) ?>">
    <input type="hidden" name="view" value="<?= e($view) ?>">
    <label class="field">
      <span>Sprint</span>
      <select name="sprint" data-autosubmit>
        <?= options($sprintOptions + ['backlog' => 'Backlog (no sprint)', 'all' => 'All sprints & backlog'], $currentSprintVal) ?>
      </select>
    </label>
    <?php if ($hasAll && $view === 'all'): ?>
      <label class="field"><span>Unit</span><select name="unit_id" data-autosubmit><?= options($units, query('unit_id'), 'All units') ?></select></label>
    <?php endif; ?>
    <?php if ($view !== 'mine' && count($people) > 1): ?>
      <label class="field"><span>Person</span><select name="assigned_to" data-autosubmit><?= options($people, query('assigned_to'), 'Anyone') ?></select></label>
    <?php endif; ?>
    <label class="field"><span>Priority</span><select name="priority" data-autosubmit><?= options(label_map('priority'), query('priority'), 'Any') ?></select></label>
    <label class="field grow"><span>Search</span><input type="search" name="q" value="<?= e(query('q')) ?>" placeholder="Ref, title, linked ticket"></label>
    <button class="btn" type="submit">Filter</button>
    <?php if (query('q') !== '' || query('priority') !== '' || query('unit_id') !== '' || query('assigned_to') !== ''): ?>
      <a class="btn" href="<?= e(url('/board', ['sprint' => $currentSprintVal, 'view' => $view])) ?>">Clear</a>
    <?php endif; ?>
  </form>

  <?php if ($canCreate): ?>
    <details class="quick-add">
      <summary class="quick-add-toggle">+ Quick add a task block to this board</summary>
      <form method="post" action="<?= e(url('/board/quick-task')) ?>" class="quick-add-form">
        <?= csrf_field() ?>
        <input type="hidden" name="_back" value="<?= e(current_url()) ?>">
        <input type="hidden" name="sprint_id" value="<?= e($selectedSprintId ?? ($activeSprint ? $activeSprint['id'] : '')) ?>">
        <label class="field grow"><span>Task title <span class="req">*</span></span><input type="text" name="title" maxlength="200" required placeholder="e.g. Replace district switch or configure VPN"></label>
        <label class="field"><span>Assign to</span><select name="assigned_to"><?= options($assignPeople, uid()) ?></select></label>
        <label class="field"><span>Priority</span><select name="priority"><?= options(label_map('priority'), 'P3') ?></select></label>
        <label class="field"><span>Due date</span><input type="date" name="due_date"></label>
        <label class="field"><span>Ticket ref (optional)</span><input type="text" name="ticket_ref" maxlength="20" placeholder="INC-2026-00012"></label>
        <button class="btn primary" type="submit">Add block</button>
      </form>
    </details>
  <?php endif; ?>
</div>

<div class="kanban-board" id="kanban-board" data-csrf="<?= e(Csrf::token()) ?>" data-base="<?= e(rtrim((string) config('app.base_path', ''), '/')) ?>" data-back="<?= e(current_url()) ?>">
  <?php foreach ($colMeta as $statusKey => $meta): $cards = $columns[$statusKey] ?? []; ?>
    <section class="kanban-col" data-status="<?= e($statusKey) ?>" aria-label="<?= e($meta['title']) ?>">
      <header class="kanban-col-head">
        <h2><span class="col-dot tone-<?= e($meta['tone']) ?>"></span><?= e($meta['title']) ?></h2>
        <span class="col-count" data-col-count="<?= e($statusKey) ?>"><?= count($cards) ?></span>
      </header>
      <div class="kanban-dropzone" data-dropzone="<?= e($statusKey) ?>">
        <?php if (!$cards): ?>
          <p class="kanban-empty">Drop a task here</p>
        <?php endif; ?>
        <?php foreach ($cards as $k):
          $id = (int) $k['id'];
          $canMove = !empty($canMoveMap[$id]);
          $late = $k['due_date'] && $k['due_date'] < today() && in_array($k['status'], ['todo', 'in_progress', 'blocked'], true);
          $doneDuration = $k['completed_at'] ? fmt_duration($k['started_at'] ?: $k['created_at'], $k['completed_at']) : null;
        ?>
          <article class="task-card prio-<?= e($k['priority']) ?><?= $canMove ? ' is-movable' : '' ?>"
                   data-task-id="<?= $id ?>"
                   data-task-ref="<?= e($k['ref']) ?>"
                   data-status="<?= e($k['status']) ?>"
                   data-can-move="<?= $canMove ? '1' : '0' ?>"
                   <?= $canMove ? 'draggable="true"' : '' ?>>
            <div class="task-card-top">
              <span class="mono task-ref"><?= e($k['ref']) ?></span>
              <div class="task-badges">
                <?= badge('priority', $k['priority']) ?>
                <?php if (!empty($k['ticket_ref'])): ?>
                  <a class="ticket-chip mono" href="<?= e(url('/tickets/' . $k['ticket_id'])) ?>" title="<?= e($k['ticket_title']) ?>"><?= e($k['ticket_ref']) ?></a>
                <?php endif; ?>
              </div>
            </div>

            <button type="button" class="task-card-title" data-open-drawer="<?= $id ?>"><?= e($k['title']) ?></button>

            <div class="task-blocker-box"<?= ($k['status'] === 'blocked' && !empty($k['blocked_reason'])) ? '' : ' hidden' ?>>
              <strong>Blocked:</strong> <span class="blocker-text"><?= e($k['blocked_reason']) ?></span>
            </div>

            <div class="task-card-meta">
              <span class="assignee-chip" title="<?= e(($k['assignee_name'] ?: 'Unassigned') . ($k['unit_name'] ? ' · ' . $k['unit_name'] : '')) ?>">
                <span class="avatar-dot"><?= e($initials($k['assignee_name'])) ?></span>
                <span><?= e($k['assignee_name'] ? explode(' ', trim($k['assignee_name']))[0] : 'Unassigned') ?></span>
              </span>
              <span class="task-meta-right">
                <?php if ($doneDuration): ?>
                  <span class="small muted task-duration" title="Time taken"><?= e($doneDuration) ?></span>
                <?php elseif ($k['due_date']): ?>
                  <span class="small<?= $late ? ' overdue' : ' muted' ?>"><?= e(date('j M', strtotime($k['due_date']))) ?></span>
                <?php endif; ?>
                <?php if ((int) $k['comment_count'] > 0): ?>
                  <button type="button" class="comment-count-btn" data-open-drawer="<?= $id ?>" title="View comments">💬 <?= (int) $k['comment_count'] ?></button>
                <?php endif; ?>
              </span>
            </div>

            <?php if ($canMove): ?>
              <div class="task-quick-actions" data-quick-actions>
                <?php if ($k['status'] === 'todo'): ?>
                  <form method="post" action="<?= e(url('/tasks/' . $id . '/move')) ?>" data-move-form>
                    <?= csrf_field() ?><input type="hidden" name="_back" value="<?= e(current_url()) ?>"><input type="hidden" name="status" value="in_progress">
                    <button type="submit" class="btn-chip primary">Start →</button>
                  </form>
                  <button type="button" class="btn-chip warn" data-move-to="blocked" data-task-id="<?= $id ?>">Block</button>
                  <form method="post" action="<?= e(url('/tasks/' . $id . '/move')) ?>" data-move-form>
                    <?= csrf_field() ?><input type="hidden" name="_back" value="<?= e(current_url()) ?>"><input type="hidden" name="status" value="done">
                    <button type="submit" class="btn-chip good">Done ✓</button>
                  </form>
                <?php elseif ($k['status'] === 'in_progress'): ?>
                  <form method="post" action="<?= e(url('/tasks/' . $id . '/move')) ?>" data-move-form>
                    <?= csrf_field() ?><input type="hidden" name="_back" value="<?= e(current_url()) ?>"><input type="hidden" name="status" value="todo">
                    <button type="submit" class="btn-chip">← To do</button>
                  </form>
                  <button type="button" class="btn-chip warn" data-move-to="blocked" data-task-id="<?= $id ?>">Block</button>
                  <form method="post" action="<?= e(url('/tasks/' . $id . '/move')) ?>" data-move-form>
                    <?= csrf_field() ?><input type="hidden" name="_back" value="<?= e(current_url()) ?>"><input type="hidden" name="status" value="done">
                    <button type="submit" class="btn-chip good">Done ✓</button>
                  </form>
                <?php elseif ($k['status'] === 'blocked'): ?>
                  <form method="post" action="<?= e(url('/tasks/' . $id . '/move')) ?>" data-move-form>
                    <?= csrf_field() ?><input type="hidden" name="_back" value="<?= e(current_url()) ?>"><input type="hidden" name="status" value="in_progress">
                    <button type="submit" class="btn-chip primary">Resume →</button>
                  </form>
                  <form method="post" action="<?= e(url('/tasks/' . $id . '/move')) ?>" data-move-form>
                    <?= csrf_field() ?><input type="hidden" name="_back" value="<?= e(current_url()) ?>"><input type="hidden" name="status" value="done">
                    <button type="submit" class="btn-chip good">Done ✓</button>
                  </form>
                <?php elseif ($k['status'] === 'done'): ?>
                  <form method="post" action="<?= e(url('/tasks/' . $id . '/move')) ?>" data-move-form>
                    <?= csrf_field() ?><input type="hidden" name="_back" value="<?= e(current_url()) ?>"><input type="hidden" name="status" value="in_progress">
                    <button type="submit" class="btn-chip">Reopen</button>
                  </form>
                <?php endif; ?>
              </div>
            <?php endif; ?>
          </article>
        <?php endforeach; ?>
      </div>
    </section>
  <?php endforeach; ?>
</div>

<div class="board-toast" id="board-toast" role="status" aria-live="polite" hidden></div>

<dialog class="modal-dialog" id="blocker-dialog">
  <form method="dialog" class="stack" id="blocker-form">
    <h2>What is blocking this task?</h2>
    <p class="muted small">This reason is shown on the task block and visible to Unit Heads, the Director, and the Registrar General.</p>
    <label class="field">
      <span>Blocker reason <span class="req">*</span></span>
      <input type="text" id="blocker-note" maxlength="500" required placeholder="e.g. Waiting for procurement approval or vendor spare part">
    </label>
    <div class="actions end">
      <button type="button" class="btn" id="blocker-cancel">Cancel</button>
      <button type="submit" class="btn danger">Mark as blocked</button>
    </div>
  </form>
</dialog>

<div class="drawer-backdrop" id="drawer-backdrop" hidden></div>
<aside class="task-drawer" id="task-drawer" aria-label="Task details" hidden>
  <div class="drawer-head">
    <div>
      <p class="eyebrow mono" id="dr-ref"></p>
      <h2 id="dr-title">Loading…</h2>
    </div>
    <button type="button" class="btn small" id="drawer-close" aria-label="Close">✕</button>
  </div>
  <div class="drawer-body stack" id="drawer-body"></div>
</aside>
