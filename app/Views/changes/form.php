<?php
use App\Repositories\ChangeRepository as Changes;

$isNew = $c === null;
$status = $c['status'] ?? 'draft';
$area = (string) val('area', $c, '');
$hint = Changes::HINTS[$area ?: 'other'];
$allTypes = array_values(array_unique(array_merge(...array_values(Changes::TYPES))));
?>
<div class="page-head">
  <div>
    <p class="eyebrow"><?= $isNew ? 'New change record' : e($c['ref']) . ' · ' . e(label('change_status', $status)) ?></p>
    <h1><?= $isNew ? 'Log a change' : 'Edit change' ?></h1>
    <p class="lead">Normal and Major changes: save, then submit for approval at least 2 (Normal) or 5 (Major) working days before. Standard and Emergency changes: fill in the outcome and log as completed. Emergency changes must be logged within 24 hours.</p>
  </div>
</div>

<?php if (!$isNew && $c['status'] === 'returned' && $c['review_note']): ?>
  <div class="notice bad"><strong>Returned by <?= e($c['verifier_name']) ?>:</strong> <?= e($c['review_note']) ?></div>
<?php elseif (!$isNew && $c['status'] === 'rejected' && $c['approval_note']): ?>
  <div class="notice bad"><strong>Rejected by <?= e($c['approver_name']) ?>:</strong> <?= e($c['approval_note']) ?></div>
<?php endif; ?>

<form method="post" action="<?= e(url($isNew ? '/changes' : '/changes/' . $c['id'])) ?>" class="stack" id="change-form">
  <?= csrf_field() ?>
  <fieldset>
    <legend>What and where</legend>
    <div class="form-grid three">
      <label class="field full<?= err_class('title') ?>"><span>Title <span class="req">*</span></span>
        <input type="text" name="title" maxlength="200" required value="<?= e(val('title', $c)) ?>" placeholder="e.g. Restrict payroll access to HTTPS only"><?= field_error('title') ?></label>
      <label class="field<?= err_class('area') ?>"><span>Area <span class="req">*</span></span>
        <select name="area" id="area" required><option value="">Choose area</option>
          <?php foreach (label_map('area') as $k => $l): $h = Changes::HINTS[$k]; ?>
            <option value="<?= e($k) ?>" data-system="e.g. <?= e($h[0]) ?>" data-from="e.g. <?= e($h[1]) ?>" data-to="e.g. <?= e($h[2]) ?>"<?= $area === $k ? ' selected' : '' ?>><?= e($l) ?></option>
          <?php endforeach; ?></select><?= field_error('area') ?></label>
      <label class="field<?= err_class('category') ?>"><span>Category <span class="req">*</span></span>
        <select name="category" required><?= options(label_map('change_category'), val('category', $c, 'normal')) ?></select><?= field_error('category') ?></label>
      <label class="field<?= err_class('change_type') ?>"><span>Change type <span class="req">*</span></span>
        <input type="text" name="change_type" list="change-types" maxlength="80" required value="<?= e(val('change_type', $c)) ?>">
        <datalist id="change-types"><?php foreach ($allTypes as $t): ?><option value="<?= e($t) ?>"><?php endforeach; ?></datalist><?= field_error('change_type') ?></label>
      <label class="field full<?= err_class('system_asset') ?>"><span>System / asset <span class="req">*</span></span>
        <input type="text" name="system_asset" maxlength="200" required value="<?= e(val('system_asset', $c)) ?>" placeholder="e.g. <?= e($hint[0]) ?>">
        <small class="hint">Firewall: hostname and VDOM. Database: database, engine, schema. GitHub: repository, branch, PR number.</small><?= field_error('system_asset') ?></label>
      <label class="field<?= err_class('unit_id') ?>"><span>Responsible unit <span class="req">*</span></span>
        <select name="unit_id" required><?= options($units, val('unit_id', $c, Changes::defaultUnit()), 'Choose unit') ?></select><?= field_error('unit_id') ?></label>
      <label class="field<?= err_class('implementer_id') ?>"><span>Implementer</span>
        <select name="implementer_id"><?= options($implementers, val('implementer_id', $c, uid())) ?></select></label>
      <label class="field"><span>Requested by</span><input type="text" name="requested_by" maxlength="150" value="<?= e(val('requested_by', $c)) ?>" placeholder="Name, department"></label>
    </div>
  </fieldset>

  <fieldset>
    <legend>The change</legend>
    <div class="form-grid">
      <label class="field<?= err_class('changed_from') ?>"><span>Changed from <span class="req">*</span></span>
        <textarea name="changed_from" class="code" rows="5" required placeholder="e.g. <?= e($hint[1]) ?>"><?= e(val('changed_from', $c)) ?></textarea><?= field_error('changed_from') ?></label>
      <label class="field<?= err_class('changed_to') ?>"><span>Changed to <span class="req">*</span></span>
        <textarea name="changed_to" class="code" rows="5" required placeholder="e.g. <?= e($hint[2]) ?>"><?= e(val('changed_to', $c)) ?></textarea><?= field_error('changed_to') ?></label>
      <label class="field<?= err_class('reason') ?>"><span>Reason <span class="req">*</span></span>
        <textarea name="reason" rows="3" required><?= e(val('reason', $c)) ?></textarea><?= field_error('reason') ?></label>
      <label class="field<?= err_class('impact') ?>"><span>Expected impact and affected users</span>
        <textarea name="impact" rows="3"><?= e(val('impact', $c)) ?></textarea><?= field_error('impact') ?></label>
    </div>
  </fieldset>

  <fieldset>
    <legend>Plan (required to submit for approval)</legend>
    <div class="form-grid">
      <label class="field<?= err_class('planned_start') ?>"><span>Planned start</span>
        <input type="datetime-local" name="planned_start" value="<?= e(has_old() ? val('planned_start') : dt_input($c['planned_start'] ?? null)) ?>"><?= field_error('planned_start') ?></label>
      <label class="field<?= err_class('planned_end') ?>"><span>Planned end</span>
        <input type="datetime-local" name="planned_end" value="<?= e(has_old() ? val('planned_end') : dt_input($c['planned_end'] ?? null)) ?>"><?= field_error('planned_end') ?></label>
      <label class="field<?= err_class('test_plan') ?>"><span>Test plan</span><textarea name="test_plan" rows="3"><?= e(val('test_plan', $c)) ?></textarea><?= field_error('test_plan') ?></label>
      <label class="field<?= err_class('rollback_plan') ?>"><span>Rollback plan</span><textarea name="rollback_plan" rows="3"><?= e(val('rollback_plan', $c)) ?></textarea><?= field_error('rollback_plan') ?></label>
    </div>
  </fieldset>

  <fieldset>
    <legend>Outcome (required to log as completed)</legend>
    <div class="form-grid three">
      <label class="field<?= err_class('actual_start') ?>"><span>Actual start (EAT)</span>
        <input type="datetime-local" name="actual_start" value="<?= e(has_old() ? val('actual_start') : dt_input($c['actual_start'] ?? null)) ?>"><?= field_error('actual_start') ?></label>
      <label class="field<?= err_class('actual_end') ?>"><span>Actual end (EAT)</span>
        <input type="datetime-local" name="actual_end" value="<?= e(has_old() ? val('actual_end') : dt_input($c['actual_end'] ?? null)) ?>"><?= field_error('actual_end') ?></label>
      <label class="field<?= err_class('result') ?>"><span>Result</span>
        <select name="result"><?= options(label_map('result'), val('result', $c), 'Choose result') ?></select><?= field_error('result') ?></label>
      <label class="field full<?= err_class('tests_evidence') ?>"><span>Tests and evidence</span>
        <textarea name="tests_evidence" rows="3" placeholder="What was tested, backup file names, log references"><?= e(val('tests_evidence', $c)) ?></textarea><?= field_error('tests_evidence') ?></label>
      <label class="field"><span>Incident / ticket reference</span><input type="text" name="incident_ref" maxlength="40" value="<?= e(val('incident_ref', $c)) ?>" placeholder="INC-2026-00012"></label>
      <label class="field full<?= err_class('verbal_approval') ?>" id="verbal-approval"><span>Emergency approval: who approved, and when</span>
        <input type="text" name="verbal_approval" maxlength="200" value="<?= e(val('verbal_approval', $c)) ?>" placeholder="e.g. Director of Technology Services, by phone, 15 Oct 2026 21:40"><?= field_error('verbal_approval') ?></label>
    </div>
  </fieldset>

  <div class="actions">
    <?php if ($status !== 'returned'): ?>
      <button class="btn" type="submit" name="action" value="draft">Save draft</button>
      <button class="btn primary" type="submit" name="action" value="submit">Submit for approval (send advance notice)</button>
    <?php endif; ?>
    <button class="btn good" type="submit" name="action" value="complete"><?= $status === 'returned' ? 'Resubmit outcome' : 'Log as completed (Standard / Emergency)' ?></button>
    <a class="btn" href="<?= e(url($isNew ? '/changes' : '/changes/' . $c['id'])) ?>">Cancel</a>
  </div>
</form>
