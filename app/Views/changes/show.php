<?php
use App\Core\View;
use App\Repositories\ChangeRepository as Changes;

$noticeH = Changes::noticeHours($c);
?>
<div class="page-head">
  <div>
    <p class="eyebrow"><span class="mono"><?= e($c['ref']) ?></span> · <?= e(label('area', $c['area'])) ?> · <?= e($c['change_type']) ?></p>
    <h1><?= e($c['title']) ?></h1>
    <p class="actions"><?= badge('change_status', $c['status']) ?> <?= badge('change_category', $c['category']) ?>
      <?= $c['result'] ? badge('result', $c['result']) : '' ?>
      <?php if (Changes::shortNotice($c)): ?><span class="badge tone-bad">Short notice</span><?php endif; ?></p>
  </div>
  <div class="page-actions">
    <?php if ($canEdit): ?><a class="btn" href="<?= e(url('/changes/' . $c['id'] . '/edit')) ?>">Edit</a><?php endif; ?>
    <?php if ($canEdit && in_array($c['status'], ['draft', 'rejected'], true) && $c['category'] !== 'emergency'): ?>
      <form method="post" action="<?= e(url('/changes/' . $c['id'] . '/submit')) ?>"><?= csrf_field() ?><button class="btn primary" type="submit">Submit for approval</button></form>
    <?php endif; ?>
    <a class="btn" href="<?= e(url('/changes')) ?>">Change logsheet</a>
  </div>
</div>

<div class="split">
  <div class="stack">
    <section class="card stack">
      <div class="compare">
        <div class="from"><h3>Changed from</h3><pre><?= e($c['changed_from']) ?></pre></div>
        <div class="to"><h3>Changed to</h3><pre><?= e($c['changed_to']) ?></pre></div>
      </div>
      <div><div class="block-title">Reason</div><p class="pre"><?= e($c['reason']) ?></p></div>
      <?php if ($c['impact']): ?><div><div class="block-title">Expected impact</div><p class="pre"><?= e($c['impact']) ?></p></div><?php endif; ?>
    </section>

    <?php if ($c['planned_start'] || $c['test_plan'] || $c['rollback_plan'] || !in_array($c['category'], ['standard', 'emergency'], true)): ?>
    <section class="card">
      <h2>Plan</h2>
      <dl class="meta">
        <dt>Planned window</dt><dd><?= $c['planned_start'] ? e(fmt_dt($c['planned_start'])) . ' to ' . e(fmt_dt($c['planned_end'])) : '—' ?></dd>
        <dt>Advance notice sent</dt><dd><?= e(fmt_dt($c['notice_sent_at'])) ?><?= $noticeH !== null ? ' (' . e(round($noticeH)) . ' hours before start)' : '' ?></dd>
        <dt>Test plan</dt><dd class="pre"><?= e($c['test_plan'] ?: '—') ?></dd>
        <dt>Rollback plan</dt><dd class="pre"><?= e($c['rollback_plan'] ?: '—') ?></dd>
      </dl>
    </section>
    <?php endif; ?>

    <?php if ($c['actual_start'] || $c['result']): ?>
    <section class="card">
      <h2>Outcome</h2>
      <dl class="meta">
        <dt>Actual time</dt><dd><?= e(fmt_dt($c['actual_start'])) ?> to <?= e(fmt_time($c['actual_end'])) ?> (<?= e(fmt_duration($c['actual_start'], $c['actual_end'])) ?>)</dd>
        <dt>Result</dt><dd><?= badge('result', $c['result']) ?></dd>
        <dt>Tests and evidence</dt><dd class="pre"><?= e($c['tests_evidence'] ?: '—') ?></dd>
        <?php if ($c['incident_ref']): ?><dt>Incident / ticket</dt><dd class="mono"><?= e($c['incident_ref']) ?></dd><?php endif; ?>
        <?php if ($c['verbal_approval']): ?><dt>Emergency approval</dt><dd><?= e($c['verbal_approval']) ?></dd><?php endif; ?>
        <dt>Reported</dt><dd><?= e(fmt_dt($c['completed_at'])) ?></dd>
      </dl>
    </section>
    <?php endif; ?>

    <?php if ($c['status'] === 'approved' && ($isOwner || can('changes.approve'))): ?>
    <section class="card">
      <h2>Report the outcome</h2>
      <form method="post" action="<?= e(url('/changes/' . $c['id'] . '/complete')) ?>" class="stack">
        <?= csrf_field() ?>
        <div class="form-grid three">
          <label class="field"><span>Actual start <span class="req">*</span></span><input type="datetime-local" name="actual_start" required value="<?= e(dt_input($c['planned_start'])) ?>"></label>
          <label class="field"><span>Actual end <span class="req">*</span></span><input type="datetime-local" name="actual_end" required value="<?= e(dt_input($c['planned_end'])) ?>"></label>
          <label class="field"><span>Result <span class="req">*</span></span><select name="result" required><?= options(label_map('result'), null, 'Choose result') ?></select></label>
          <label class="field full"><span>Changed to (as actually applied)</span><textarea name="changed_to" class="code" rows="3"><?= e($c['changed_to']) ?></textarea></label>
          <label class="field full"><span>Tests and evidence <span class="req">*</span></span><textarea name="tests_evidence" rows="3" required placeholder="What was tested, backup file names, log references"></textarea></label>
          <label class="field"><span>Incident / ticket reference</span><input type="text" name="incident_ref" maxlength="40"></label>
        </div>
        <div class="actions"><button class="btn good" type="submit">Record outcome</button></div>
      </form>
    </section>
    <?php endif; ?>

    <?= View::partial('partials/comments', ['comments' => $comments, 'action' => '/changes/' . $c['id'] . '/comment', 'canInternal' => false]) ?>
    <?= View::partial('partials/files', ['files' => $files, 'attachAction' => in_array($c['status'], ['verified', 'cancelled'], true) ? null : '/changes/' . $c['id'] . '/attach']) ?>
  </div>

  <div class="stack">
    <section class="card">
      <h2>Record</h2>
      <dl class="meta">
        <dt>System / asset</dt><dd><?= e($c['system_asset']) ?></dd>
        <dt>Unit</dt><dd><?= e($c['unit_name'] ?? '—') ?></dd>
        <dt>Implementer</dt><dd><?= e($c['implementer_name'] ?? '—') ?></dd>
        <dt>Logged by</dt><dd><?= e($c['creator_name']) ?>, <?= e(fmt_dt($c['created_at'])) ?></dd>
        <?php if ($c['requested_by']): ?><dt>Requested by</dt><dd><?= e($c['requested_by']) ?></dd><?php endif; ?>
        <dt>Approval</dt><dd><?= $c['approver_name'] ? e($c['approver_name']) . ', ' . e(fmt_dt($c['approved_at'])) : ($c['verbal_approval'] ? 'Verbal (emergency)' : ($c['category'] === 'standard' ? 'Pre-approved standard change' : '—')) ?>
          <?php if ($c['approval_note']): ?><br><span class="muted"><?= e($c['approval_note']) ?></span><?php endif; ?></dd>
        <dt>Verification</dt><dd><?= $c['verifier_name'] ? e($c['verifier_name']) . ', ' . e(fmt_dt($c['verified_at'])) : '—' ?>
          <?php if ($c['review_note']): ?><br><span class="muted"><?= e($c['review_note']) ?></span><?php endif; ?></dd>
      </dl>
    </section>

    <?php if ($canApprove): ?>
      <section class="card">
        <h2>Approval decision</h2>
        <?php if ($selfReview): ?>
          <p class="notice warn">You requested or will implement this change, so another approver must decide.</p>
        <?php else: ?>
        <form method="post" action="<?= e(url('/changes/' . $c['id'] . '/decide')) ?>" class="stack">
          <?= csrf_field() ?>
          <label class="field"><span>Note (required when rejecting)</span><textarea name="note" rows="2" maxlength="500"></textarea></label>
          <div class="actions">
            <button class="btn good" type="submit" name="decision" value="approved">Approve</button>
            <button class="btn danger" type="submit" name="decision" value="rejected">Reject</button>
          </div>
        </form>
        <?php endif; ?>
      </section>
    <?php endif; ?>

    <?php if ($canVerify): ?>
      <section class="card">
        <h2>Director verification</h2>
        <?php if ($selfReview): ?>
          <p class="notice warn">You made this change, so another verifier must review it.</p>
        <?php else: ?>
        <form method="post" action="<?= e(url('/changes/' . $c['id'] . '/review')) ?>" class="stack">
          <?= csrf_field() ?>
          <label class="field"><span>Note to the unit (required when returning)</span><textarea name="note" rows="2" maxlength="500"></textarea></label>
          <div class="actions">
            <button class="btn good" type="submit" name="decision" value="verified">Verify</button>
            <button class="btn" type="submit" name="decision" value="returned">Return for correction</button>
          </div>
        </form>
        <?php endif; ?>
      </section>
    <?php endif; ?>

    <?php if (in_array($c['status'], ['draft', 'submitted', 'approved', 'rejected'], true) && ($isOwner || can('changes.approve'))): ?>
      <section class="card">
        <form method="post" action="<?= e(url('/changes/' . $c['id'] . '/cancel')) ?>" class="stack" data-confirm="Cancel this change?">
          <?= csrf_field() ?>
          <label class="field"><span>Cancel this change because</span><input type="text" name="reason" required maxlength="500"></label>
          <button class="btn danger small" type="submit">Cancel change</button>
        </form>
      </section>
    <?php endif; ?>

    <?= View::partial('partials/timeline', ['events' => $events, 'group' => 'change_status']) ?>
  </div>
</div>
