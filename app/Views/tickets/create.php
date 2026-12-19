<?php
$isSr = $kind === 'service_request';
$u = auth_user();
?>
<div class="page-head">
  <div>
    <p class="eyebrow"><?= $isSr ? 'Service request' : 'Support ticket' ?></p>
    <h1><?= $isSr ? 'Request a service from ICT' : 'Report a technical issue' ?></h1>
    <p class="lead"><?= $isSr
      ? 'Ask ICT for a user account, password reset, access, presentation or event support, training, equipment or a data extract.'
      : 'Describe what is not working, where, and since when. Districts: include the office and the device or system affected.' ?></p>
  </div>
  <div class="page-actions">
    <a class="btn" href="<?= e(url('/tickets/new', ['kind' => $isSr ? 'incident' : 'service_request'])) ?>"><?= $isSr ? 'Report an issue instead' : 'Request a service instead' ?></a>
  </div>
</div>

<form method="post" action="<?= e(url('/tickets')) ?>" enctype="multipart/form-data" class="stack">
  <?= csrf_field() ?>
  <input type="hidden" name="kind" value="<?= e($kind) ?>">

  <fieldset>
    <legend><?= $isSr ? 'What do you need?' : 'What is the problem?' ?></legend>
    <div class="form-grid">
      <label class="field full<?= err_class('title') ?>"><span>Short title <span class="req">*</span></span>
        <input type="text" name="title" maxlength="200" required value="<?= e(old('title')) ?>" placeholder="<?= $isSr ? 'e.g. Create OpenCRVS accounts for 3 new registrars' : 'e.g. No internet at the district office since morning' ?>">
        <?= field_error('title') ?></label>
      <label class="field<?= err_class('category_id') ?>"><span>Category <span class="req">*</span></span>
        <select name="category_id" id="category_id" required>
          <option value="">Choose a category</option>
          <?php foreach ($categories as $c): ?>
            <option value="<?= (int) $c['id'] ?>" data-priority="<?= e($c['default_priority']) ?>" data-requires-doc="<?= (int) ($c['requires_document'] ?? 0) ?>"<?= (string) old('category_id') === (string) $c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option>
          <?php endforeach; ?>
        </select><?= field_error('category_id') ?></label>
      <label class="field<?= err_class('priority') ?>"><span>How urgent is it?</span>
        <select name="priority" id="priority"><?= options(label_map('priority'), old('priority', 'P3')) ?></select>
        <small class="hint">P1 Urgent: work has stopped for an office or many users. P2 High: serious impact. P3 Normal. P4 Low.</small></label>
      <label class="field full<?= err_class('description') ?>"><span>Details <span class="req">*</span></span>
        <textarea name="description" required rows="6" placeholder="<?= $isSr ? 'Who it is for, what exactly is needed, and any deadline.' : 'What happened, error messages, what you already tried, how many people are affected.' ?>"><?= e(old('description')) ?></textarea>
        <?= field_error('description') ?></label>
    </div>
  </fieldset>

  <fieldset>
    <legend>Where and who</legend>
    <div class="form-grid three">
      <label class="field<?= err_class('district_id') ?>"><span>District / office</span>
        <select name="district_id"><?= options($districts, old('district_id', $u['district_id'] ?? ''), 'Choose district') ?></select><?= field_error('district_id') ?></label>
      <label class="field"><span>Office, room or site</span>
        <input type="text" name="location" maxlength="150" value="<?= e(old('location')) ?>" placeholder="e.g. Registration hall, desk 3"></label>
      <label class="field<?= err_class('department_id') ?>"><span>Department</span>
        <select name="department_id"><?= options($departments, old('department_id', $u['department_id'] ?? ''), 'Choose department') ?></select></label>
      <?php if (!$isSr): ?>
        <label class="field"><span>Device or asset tag</span><input type="text" name="asset_tag" maxlength="60" value="<?= e(old('asset_tag')) ?>" placeholder="e.g. LT-0231"></label>
        <label class="field<?= err_class('affected_users') ?>"><span>People affected</span><input type="number" name="affected_users" min="0" max="10000" value="<?= e(old('affected_users')) ?>"><?= field_error('affected_users') ?></label>
      <?php else: ?>
        <label class="field<?= err_class('needed_by') ?>"><span>Date needed</span><input type="date" name="needed_by" value="<?= e(old('needed_by')) ?>" min="<?= e(today()) ?>"><?= field_error('needed_by') ?></label>
        <label class="field<?= err_class('participants') ?>"><span>Participants (training / events)</span><input type="number" name="participants" min="0" max="10000" value="<?= e(old('participants')) ?>"></label>
      <?php endif; ?>
      <?php if (!$onBehalf): ?>
        <label class="field<?= err_class('contact_phone') ?>"><span>Phone to reach you</span><input type="tel" name="contact_phone" maxlength="40" value="<?= e(old('contact_phone', $u['phone'] ?? '')) ?>" placeholder="e.g. +252 61 ..."><?= field_error('contact_phone') ?></label>
        <label class="field<?= err_class('contact_email') ?>"><span>Email to reach you</span><input type="email" name="contact_email" maxlength="150" value="<?= e(old('contact_email', $u['email'] ?? '')) ?>" placeholder="name@crvs.gov.so"><?= field_error('contact_email') ?></label>
      <?php endif; ?>
    </div>
  </fieldset>

  <?php if ($onBehalf): ?>
  <fieldset>
    <legend>Logged on behalf of a caller (Service Desk)</legend>
    <div class="form-grid three">
      <label class="field"><span>How it was reported</span><select name="channel"><?= options(label_map('channel'), old('channel', 'phone')) ?></select></label>
      <label class="field<?= err_class('requester_id') ?>"><span>Requester (system user)</span><select name="requester_id"><?= options($users, old('requester_id'), 'Not a system user / myself') ?></select></label>
      <label class="field"><span>Caller name</span><input type="text" name="requester_name" maxlength="150" value="<?= e(old('requester_name')) ?>" placeholder="If not a system user"></label>
      <label class="field"><span>Caller phone</span><input type="tel" name="requester_phone" maxlength="40" value="<?= e(old('requester_phone')) ?>"></label>
      <label class="field<?= err_class('requester_email') ?>"><span>Caller email</span><input type="email" name="requester_email" maxlength="150" value="<?= e(old('requester_email')) ?>"><?= field_error('requester_email') ?></label>
      <label class="field"><span>Assign now to</span><select name="assigned_to"><?= options($staff, old('assigned_to'), 'Leave in the triage queue') ?></select></label>
    </div>
  </fieldset>
  <?php endif; ?>

  <fieldset>
    <legend>Support document / Attachment</legend>
    <div class="notice warn" id="doc-required-notice" hidden>
      <strong>Support document required:</strong> User creation, deactivation, or access/profile changes require a signed request or approval document. Upload it below now, or Service Desk will upload it before generating the ICT task.
    </div>
    <label class="field"><span>Support document, screenshot or photo</span>
      <input type="file" name="attachment" accept=".pdf,.png,.jpg,.jpeg,.txt,.log,.csv,.docx,.xlsx,.pptx">
      <small class="hint">Up to <?= (int) round(config('uploads.max_bytes', 10485760) / 1048576) ?> MB. You can add more files after saving.</small></label>
  </fieldset>

  <div class="actions"><button class="btn primary" type="submit"><?= $isSr ? 'Send request' : 'Report issue' ?></button>
    <a class="btn" href="<?= e(url('/tickets')) ?>">Cancel</a></div>
</form>
