<?php
use App\Core\View;
use App\Repositories\TicketRepository as Tickets;

$open = in_array($t['status'], Tickets::OPEN, true);
$requesterName = $t['requester_full_name'] ?: $t['requester_name'] ?: '—';
$requesterPhone = $t['requester_phone'] ?: $t['requester_user_phone'] ?: '';
$requesterEmail = $t['requester_email'] ?: $t['requester_user_email'] ?: '';
$steps = [1 => 'Requested', 2 => 'Support docs', 3 => 'Triage call', 4 => 'ICT backlog', 5 => 'Officer assigned', 6 => 'Done'];
$curStage = (int) ($stage ?? 1);
?>
<div class="page-head">
  <div>
    <p class="eyebrow"><span class="mono"><?= e($t['ref']) ?></span> · <?= e(label('kind', $t['kind'])) ?> · <?= e($t['category_name']) ?></p>
    <h1><?= e($t['title']) ?></h1>
    <p class="actions"><?= badge('ticket_status', $t['status']) ?> <?= badge('priority', $t['priority']) ?>
      <?php if ($overdue): ?><span class="badge tone-bad">Past SLA target</span><?php endif; ?>
      <?php if (!empty($needsDoc) && (int) ($docCount ?? 0) === 0 && $open): ?><span class="badge tone-warn">Support document required</span><?php elseif ((int) ($docCount ?? 0) > 0): ?><span class="doc-chip">📎 <?= (int) $docCount ?> support doc<?= (int) $docCount === 1 ? '' : 's' ?></span><?php endif; ?>
    </p>
  </div>
  <div class="page-actions">
    <?php if (can('tasks.create')): ?>
      <a class="btn primary" href="<?= e(url('/tasks/new', [
          'ticket_ref'  => $t['ref'],
          'title'       => $t['title'],
          'priority'    => $t['priority'],
          'unit_id'     => $t['assigned_unit_id'] ?? '',
          'assigned_to' => $t['assigned_to'] ?? '',
      ])) ?>">Create sprint task</a>
    <?php endif; ?>
    <a class="btn" href="<?= e(url('/tickets')) ?>">All tickets</a>
  </div>
</div>

<?php if (!in_array($t['status'], ['cancelled', 'rejected'], true)): ?>
<ol class="stepper" aria-label="Ticket workflow progress">
  <?php foreach ($steps as $num => $lbl): $cls = $num < $curStage ? 'done' : ($num === $curStage ? 'current' : ''); ?>
    <li class="<?= $cls ?>"><span class="step-num"><?= $num < $curStage ? '✓' : $num ?></span><span><?= e($lbl) ?></span></li>
  <?php endforeach; ?>
</ol>
<?php endif; ?>

<?php if (!empty($needsDoc) && (int) ($docCount ?? 0) === 0 && $open): ?>
  <div class="notice warn"><strong>Support document required:</strong> This category requires an official support document before it can be sent to the ICT task backlog. Upload it under Attachments below or inside the Support Triage panel.</div>
<?php endif; ?>

<div class="split">
  <div class="stack">
    <?php if (!empty($canTriage)): ?>
      <section class="card triage-card">
        <div class="card-head">
          <h2>Support triage &amp; handoff</h2>
          <span class="badge tone-info">Service Desk</span>
        </div>
        <p class="muted small">Check the request, call the requester to confirm what is needed, attach any missing support document, then either mark it fixed on the spot or send it to the ICT backlog.</p>
        <form method="post" action="<?= e(url('/tickets/' . $t['id'] . '/triage')) ?>" enctype="multipart/form-data" class="stack" id="triage-form">
          <?= csrf_field() ?>
          <label class="field">
            <span>Call &amp; verification summary <span class="req">*</span></span>
            <textarea name="call_summary" rows="2" required maxlength="3000" placeholder="Who you called, what was confirmed, and what action is agreed"></textarea>
          </label>
          <label class="field">
            <span>Attach support document <?= (!empty($needsDoc) && (int) ($docCount ?? 0) === 0) ? '(required before sending to ICT)' : '(optional)' ?></span>
            <input type="file" name="attachment" accept=".pdf,.png,.jpg,.jpeg,.txt,.log,.csv,.docx,.xlsx,.pptx">
          </label>

          <div class="triage-choice" role="radiogroup" aria-label="Triage outcome">
            <label class="triage-opt">
              <input type="radio" name="outcome" value="escalate" checked>
              <span><strong>Ready → Generate ICT task</strong><small>Cannot fix on the spot or needs ICT specialist. Creates a task in the Backlog/Sprint for the ICT Director to assign.</small></span>
            </label>
            <label class="triage-opt">
              <input type="radio" name="outcome" value="fixed">
              <span><strong>Fixed on the spot (Solved now)</strong><small>Resolves this ticket immediately and logs a completed task directly in the Done column for metrics.</small></span>
            </label>
          </div>

          <div class="stack" id="triage-escalate-fields">
            <label class="field"><span>Issue / work for ICT <span class="req">*</span></span>
              <textarea name="issue_summary" rows="2" maxlength="3000" placeholder="What the assigned ICT officer needs to do"></textarea></label>
            <div class="form-grid">
              <label class="field"><span>Task title (optional)</span><input type="text" name="task_title" maxlength="200" value="<?= e($t['title']) ?>"></label>
              <label class="field"><span>Place task in</span>
                <select name="target">
                  <option value="backlog">ICT Backlog (for Director planning)</option>
                  <?php if (!empty($hasSprint)): ?><option value="sprint">Active Sprint (urgent)</option><?php endif; ?>
                </select></label>
            </div>
            <div class="actions"><button class="btn primary" type="submit">Ready → Generate ICT task</button></div>
          </div>

          <div class="stack" id="triage-fixed-fields" hidden>
            <label class="field"><span>What you did to fix it <span class="req">*</span></span>
              <textarea name="resolution" rows="2" maxlength="5000" placeholder="Steps taken during the call to solve the issue"></textarea></label>
            <label class="field"><span>Root cause (optional)</span>
              <input type="text" name="root_cause" maxlength="2000" placeholder="e.g. Expired password / printer offline"></label>
            <div class="actions"><button class="btn good" type="submit">Mark fixed on the spot &amp; log Done task</button></div>
          </div>
        </form>
      </section>
    <?php endif; ?>

    <section class="card">
      <h2>Details</h2>
      <div class="pre"><?= e($t['description']) ?></div>
    </section>

    <?php if ($t['resolution']): ?>
      <section class="card">
        <div class="card-head"><h2><?= $t['resolved_at'] ? 'Resolution' : 'Previous resolution (reopened)' ?></h2><?= badge('ticket_status', $t['status']) ?></div>
        <dl class="meta">
          <dt><?= $t['resolved_at'] ? 'Solved by' : 'Previously solved by' ?></dt><dd><?= e($t['resolver_name'] ?? '—') ?></dd>
          <?php if ($t['resolved_at']): ?><dt>Resolved</dt><dd><?= e(fmt_dt($t['resolved_at'])) ?> (<?= e(fmt_duration($t['created_at'], $t['resolved_at'])) ?> after logging)</dd><?php endif; ?>
          <dt>Type</dt><dd><?= e(label('resolution_code', $t['resolution_code'])) ?></dd>
          <dt>What was done</dt><dd class="pre"><?= e($t['resolution']) ?></dd>
          <?php if ($t['root_cause']): ?><dt>Root cause</dt><dd class="pre"><?= e($t['root_cause']) ?></dd><?php endif; ?>
          <?php if ($t['satisfaction']): ?><dt>Requester rating</dt><dd><?= (int) $t['satisfaction'] ?> / 5<?= $t['feedback'] ? ' · ' . e($t['feedback']) : '' ?></dd><?php endif; ?>
        </dl>
      </section>
    <?php endif; ?>

    <?php if ($isRequester && $t['status'] === 'resolved'): ?>
      <section class="card notice good">
        <h2>Is the problem solved?</h2>
        <form method="post" action="<?= e(url('/tickets/' . $t['id'] . '/close')) ?>" class="stack">
          <?= csrf_field() ?>
          <div class="form-grid">
            <label class="field"><span>How satisfied are you with the support?</span>
              <select name="satisfaction"><?= options([5 => '5 · Very satisfied', 4 => '4 · Satisfied', 3 => '3 · Neutral', 2 => '2 · Unsatisfied', 1 => '1 · Very unsatisfied'], 5) ?></select></label>
            <label class="field"><span>Comment (optional)</span><input type="text" name="feedback" maxlength="500"></label>
          </div>
          <div class="actions"><button class="btn good" type="submit">Yes, close the ticket</button></div>
        </form>
        <form method="post" action="<?= e(url('/tickets/' . $t['id'] . '/reopen')) ?>" class="stack">
          <?= csrf_field() ?>
          <label class="field"><span>Not solved? Tell us what is still wrong</span><input type="text" name="reason" maxlength="1000" required></label>
          <div class="actions"><button class="btn danger" type="submit">Reopen</button></div>
        </form>
      </section>
    <?php endif; ?>

    <?php if (!empty($linkedTasks)): ?>
      <section class="card flush">
        <div class="card-head"><h2>Linked ICT sprint tasks</h2><a href="<?= e(url('/board')) ?>">Open board</a></div>
        <table class="data"><tbody>
          <?php foreach ($linkedTasks as $lt): ?>
            <tr>
              <td class="nowrap"><a class="mono" href="<?= e(url('/tasks/' . $lt['id'])) ?>"><?= e($lt['ref']) ?></a></td>
              <td><a href="<?= e(url('/tasks/' . $lt['id'])) ?>"><?= e(str_limit($lt['title'], 65)) ?></a><div class="sub"><?= e($lt['assignee_name'] ?: 'Unassigned') ?> · <?= e($lt['sprint_name'] ?: 'Backlog') ?></div></td>
              <td><?= badge('task_status', $lt['status']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody></table>
      </section>
    <?php endif; ?>

    <div id="comments"><?= View::partial('partials/comments', ['comments' => $comments, 'action' => '/tickets/' . $t['id'] . '/comment', 'canInternal' => $canInternal, 'canComment' => !in_array($t['status'], ['cancelled', 'rejected'], true)]) ?></div>
    <?= View::partial('partials/files', ['files' => $files, 'attachAction' => in_array($t['status'], ['closed', 'cancelled', 'rejected'], true) ? null : '/tickets/' . $t['id'] . '/attach']) ?>
  </div>

  <div class="stack">
    <section class="card">
      <h2>Summary</h2>
      <dl class="meta">
        <dt>Requester</dt><dd><?= e($requesterName) ?>
          <?php if ($requesterPhone): ?><br><span class="muted">📞 <?= e($requesterPhone) ?></span><?php endif; ?>
          <?php if ($requesterEmail): ?><br><span class="muted">✉ <?= e($requesterEmail) ?></span><?php endif; ?>
        </dd>
        <dt>District</dt><dd><?= e($t['district_name'] ? $t['district_name'] . ' (' . $t['district_state'] . ')' : '—') ?></dd>
        <?php if ($t['location']): ?><dt>Office / site</dt><dd><?= e($t['location']) ?></dd><?php endif; ?>
        <dt>Department</dt><dd><?= e($t['department_name'] ?? '—') ?></dd>
        <?php if ($t['asset_tag']): ?><dt>Asset</dt><dd class="mono"><?= e($t['asset_tag']) ?></dd><?php endif; ?>
        <?php if ($t['affected_users']): ?><dt>People affected</dt><dd><?= (int) $t['affected_users'] ?></dd><?php endif; ?>
        <?php if ($t['needed_by']): ?><dt>Needed by</dt><dd><?= e(fmt_date($t['needed_by'])) ?></dd><?php endif; ?>
        <?php if ($t['participants']): ?><dt>Participants</dt><dd><?= (int) $t['participants'] ?></dd><?php endif; ?>
        <dt>Reported via</dt><dd><?= e(label('channel', $t['channel'])) ?><?= (int) $t['created_by'] !== (int) $t['requester_id'] ? ' · logged by ' . e($t['creator_name']) : '' ?></dd>
        <dt>Logged</dt><dd><?= e(fmt_dt($t['created_at'])) ?></dd>
        <dt>ICT unit</dt><dd><?= e($t['unit_name'] ?? '—') ?></dd>
        <dt>Assigned to</dt><dd><?= e($t['assignee_name'] ?? 'Not yet assigned') ?></dd>
        <dt>First response</dt><dd><?= e(fmt_dt($t['first_response_at'])) ?><?= $t['first_response_at'] ? ' (' . e(fmt_duration($t['created_at'], $t['first_response_at'])) . ')' : '' ?></dd>
        <dt>Resolve by</dt><dd class="<?= $overdue ? 'overdue' : '' ?>"><?= e(fmt_dt($t['resolve_due_at'])) ?></dd>
        <?php if ($t['reopen_count']): ?><dt>Reopened</dt><dd><?= (int) $t['reopen_count'] ?> time(s)</dd><?php endif; ?>
      </dl>
    </section>

    <?php if ($open && ($canTake || $canWork)): ?>
      <section class="card stack">
        <h2>Work on it</h2>
        <?php if ($canTake): ?>
          <form method="post" action="<?= e(url('/tickets/' . $t['id'] . '/take')) ?>"><?= csrf_field() ?><button class="btn primary block" type="submit">Assign to me</button></form>
        <?php endif; ?>
        <?php if ($canWork): ?>
          <div class="actions">
            <?php if (in_array($t['status'], ['new', 'assigned', 'pending_user'], true)): ?>
              <form method="post" action="<?= e(url('/tickets/' . $t['id'] . '/status')) ?>"><?= csrf_field() ?><input type="hidden" name="to" value="in_progress"><button class="btn" type="submit">Start work</button></form>
            <?php endif; ?>
          </div>
          <?php if (in_array($t['status'], ['assigned', 'in_progress'], true)): ?>
            <form method="post" action="<?= e(url('/tickets/' . $t['id'] . '/status')) ?>" class="stack">
              <?= csrf_field() ?><input type="hidden" name="to" value="pending_user">
              <label class="field"><span>Ask the requester for information</span><input type="text" name="note" maxlength="500" required placeholder="What do you need from them?"></label>
              <button class="btn small" type="submit">Wait for requester</button>
            </form>
          <?php endif; ?>
          <form method="post" action="<?= e(url('/tickets/' . $t['id'] . '/resolve')) ?>" class="stack">
            <?= csrf_field() ?>
            <label class="field"><span>What was done <span class="req">*</span></span><textarea name="resolution" rows="3" required maxlength="5000"></textarea></label>
            <label class="field"><span>Root cause</span><textarea name="root_cause" rows="2" maxlength="2000"></textarea></label>
            <label class="field"><span>Resolution type</span><select name="resolution_code" required><?= options(label_map('resolution_code'), $t['kind'] === 'service_request' ? 'delivered' : 'fixed') ?></select></label>
            <button class="btn good" type="submit">Mark resolved</button>
          </form>
        <?php endif; ?>
      </section>
    <?php endif; ?>

    <?php if ($open && $canAssign): ?>
      <section class="card">
        <h2>Assign and prioritise</h2>
        <form method="post" action="<?= e(url('/tickets/' . $t['id'] . '/assign')) ?>" class="stack">
          <?= csrf_field() ?>
          <label class="field"><span>ICT unit</span><select name="assigned_unit_id"><?= options($units, $t['assigned_unit_id'], 'No unit') ?></select></label>
          <label class="field"><span>Technician</span><select name="assigned_to"><?= options($staff, $t['assigned_to'], 'Unassigned') ?></select></label>
          <label class="field"><span>Priority</span><select name="priority"><?= options(label_map('priority'), $t['priority']) ?></select></label>
          <label class="field"><span>Note (optional)</span><input type="text" name="note" maxlength="500"></label>
          <button class="btn primary" type="submit">Save assignment</button>
        </form>
      </section>
    <?php endif; ?>

    <?php if (!$isRequester && $canWork && in_array($t['status'], ['resolved', 'closed'], true)): ?>
      <section class="card stack">
        <?php if ($t['status'] === 'resolved'): ?>
          <form method="post" action="<?= e(url('/tickets/' . $t['id'] . '/close')) ?>"><?= csrf_field() ?><button class="btn block" type="submit">Close without requester confirmation</button></form>
        <?php endif; ?>
        <form method="post" action="<?= e(url('/tickets/' . $t['id'] . '/reopen')) ?>" class="stack"><?= csrf_field() ?>
          <label class="field"><span>Reopen because</span><input type="text" name="reason" required maxlength="1000"></label>
          <button class="btn small" type="submit">Reopen</button></form>
      </section>
    <?php endif; ?>

    <?php if ($open && ($canAssign || ($isRequester && in_array($t['status'], ['new', 'assigned'], true)))): ?>
      <section class="card">
        <h2><?= $canAssign ? 'Reject or cancel' : 'Cancel this ticket' ?></h2>
        <form method="post" action="<?= e(url('/tickets/' . $t['id'] . '/cancel')) ?>" class="stack" data-confirm="Stop work on this ticket?">
          <?= csrf_field() ?>
          <?php if ($canAssign): ?><label class="field"><span>Action</span><select name="mode"><option value="reject">Reject (not an ICT matter / not approved)</option><option value="cancel">Cancel (no longer needed)</option></select></label><?php endif; ?>
          <label class="field"><span>Reason</span><input type="text" name="reason" required maxlength="1000"></label>
          <button class="btn danger small" type="submit"><?= $canAssign ? 'Confirm' : 'Cancel ticket' ?></button>
        </form>
      </section>
    <?php endif; ?>

    <?= View::partial('partials/timeline', ['events' => $events, 'group' => 'ticket_status']) ?>
  </div>
</div>
