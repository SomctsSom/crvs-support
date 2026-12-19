<?php $isNew = $k === null; $pre = $prefill ?? []; ?>
<div class="page-head">
  <div>
    <p class="eyebrow"><?= $isNew ? 'New task' : e($k['ref']) ?></p>
    <h1><?= $isNew ? 'Create a task' : 'Edit task' ?></h1>
  </div>
  <div class="page-actions"><a class="btn" href="<?= e(url('/board')) ?>">Sprint board</a></div>
</div>
<form method="post" action="<?= e(url($isNew ? '/tasks' : '/tasks/' . $k['id'])) ?>" class="stack">
  <?= csrf_field() ?>
  <fieldset>
    <legend>Task</legend>
    <div class="form-grid three">
      <label class="field full<?= err_class('title') ?>"><span>Title <span class="req">*</span></span>
        <input type="text" name="title" maxlength="200" required value="<?= e(val('title', $k, $pre['title'] ?? '')) ?>"><?= field_error('title') ?></label>
      <label class="field full"><span>Description</span><textarea name="description" rows="4" maxlength="5000"><?= e(val('description', $k)) ?></textarea></label>
      <label class="field<?= err_class('assigned_to') ?>"><span>Assigned to</span>
        <select name="assigned_to"><?= options($people, val('assigned_to', $k, $pre['assigned_to'] ?? uid())) ?></select><?= field_error('assigned_to') ?></label>
      <label class="field"><span>Unit</span><select name="unit_id"><?= options($units, val('unit_id', $k, $pre['unit_id'] ?? (auth_user()['unit_id'] ?? '')), 'Assignee\'s unit') ?></select></label>
      <label class="field<?= err_class('sprint_id') ?>"><span>Sprint</span>
        <select name="sprint_id"><?= options($sprints ?? [], val('sprint_id', $k, $pre['sprint_id'] ?? ''), 'Backlog (no sprint)') ?></select><?= field_error('sprint_id') ?></label>
      <label class="field<?= err_class('due_date') ?>"><span>Due date</span><input type="date" name="due_date" value="<?= e(val('due_date', $k)) ?>"><?= field_error('due_date') ?></label>
      <label class="field"><span>Priority</span><select name="priority"><?= options(label_map('priority'), val('priority', $k, $pre['priority'] ?? 'P3')) ?></select></label>
      <label class="field<?= err_class('estimate_hours') ?>"><span>Estimated hours</span><input type="number" step="0.5" min="0" max="999" name="estimate_hours" value="<?= e(val('estimate_hours', $k)) ?>" placeholder="e.g. 2"><?= field_error('estimate_hours') ?></label>
      <label class="field"><span>Source</span><select name="source"><?= options(label_map('task_source'), val('source', $k, $pre['source'] ?? 'internal')) ?></select></label>
      <label class="field<?= err_class('ticket_ref') ?>"><span>Related ticket</span><input type="text" name="ticket_ref" maxlength="20" value="<?= e(val('ticket_ref', $k, $pre['ticket_ref'] ?? '')) ?>" placeholder="INC-2026-00012"><?= field_error('ticket_ref') ?></label>
    </div>
  </fieldset>
  <div class="actions"><button class="btn primary" type="submit"><?= $isNew ? 'Create task' : 'Save changes' ?></button>
    <a class="btn" href="<?= e(url($isNew ? '/board' : '/tasks/' . $k['id'])) ?>">Cancel</a></div>
</form>
