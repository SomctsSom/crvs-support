<?php use App\Repositories\TicketRepository as Tickets; ?>
<div class="page-head">
  <div>
    <h1>Tickets</h1>
    <p class="lead">Issues reported by districts and HQ, and services requested by other departments.</p>
  </div>
  <?php if (can('tickets.create')): ?>
    <div class="page-actions">
      <a class="btn primary" href="<?= e(url('/tickets/new', ['kind' => 'incident'])) ?>">Report an issue</a>
      <a class="btn" href="<?= e(url('/tickets/new', ['kind' => 'service_request'])) ?>">Request a service</a>
    </div>
  <?php endif; ?>
</div>

<nav class="tabs" aria-label="Views">
  <?php foreach ($tabs as $key => $text): ?>
    <a class="<?= $tab === $key ? 'active' : '' ?>" href="<?= e(url('/tickets', ['tab' => $key])) ?>"><?= e($text) ?></a>
  <?php endforeach; ?>
</nav>

<form class="filters" method="get" action="<?= e(url('/tickets')) ?>">
  <input type="hidden" name="tab" value="<?= e($tab) ?>">
  <label class="field grow"><span>Search</span><input type="search" name="q" value="<?= e($filters['q']) ?>" placeholder="Ref, title, requester, office, asset"></label>
  <label class="field"><span>Type</span><select name="kind"><?= options(label_map('kind'), $filters['kind'], 'All types') ?></select></label>
  <label class="field"><span>Status</span><select name="status"><?= options(['overdue' => 'Overdue (past SLA)'] + label_map('ticket_status'), $filters['status'], 'Any status') ?></select></label>
  <label class="field"><span>Priority</span><select name="priority"><?= options(label_map('priority'), $filters['priority'], 'Any') ?></select></label>
  <label class="field"><span>District</span><select name="district_id"><?= options($districts, $filters['district_id'], 'All districts') ?></select></label>
  <label class="field"><span>Unit</span><select name="unit_id"><?= options($units, $filters['unit_id'], 'All units') ?></select></label>
  <label class="field"><span>From</span><input type="date" name="from" value="<?= e($filters['from']) ?>"></label>
  <label class="field"><span>To</span><input type="date" name="to" value="<?= e($filters['to']) ?>"></label>
  <button class="btn" type="submit">Filter</button>
  <a class="btn" href="<?= e(url('/tickets', ['tab' => $tab])) ?>">Clear</a>
</form>

<div class="card flush">
  <?php if (!$rows): ?>
    <p class="empty">No tickets match this view.</p>
  <?php else: ?>
  <div class="table-wrap">
    <table class="data">
      <thead><tr>
        <th>Ref</th><th>Title</th><th>Requester / district</th><th>Priority</th><th>Status</th><th>Assigned to</th><th>Time taken</th><th>Comments</th>
      </tr></thead>
      <tbody>
      <?php foreach ($rows as $t): $over = Tickets::isOverdue($t); $isOpen = in_array($t['status'], Tickets::OPEN, true); ?>
        <tr>
          <td class="nowrap"><a class="mono" href="<?= e(url('/tickets/' . $t['id'])) ?>"><?= e($t['ref']) ?></a><div class="sub"><?= e(label('kind', $t['kind'])) ?></div></td>
          <td><a href="<?= e(url('/tickets/' . $t['id'])) ?>"><?= e(str_limit($t['title'], 80)) ?></a>
            <div class="sub"><?= e($t['category_name']) ?> · <?= e(fmt_dt($t['created_at'])) ?>
              <?php if ((int) ($t['doc_count'] ?? 0) > 0): ?> · <span class="doc-chip">📎 <?= (int) $t['doc_count'] ?> doc<?= (int) $t['doc_count'] === 1 ? '' : 's' ?></span>
              <?php elseif (!empty($t['requires_document']) && $isOpen): ?> · <span class="badge tone-warn">Doc required</span><?php endif; ?>
            </div>
          </td>
          <td><?= e($t['requester_full_name'] ?: $t['requester_name'] ?: '—') ?><div class="sub"><?= e(trim(($t['district_name'] ?? '') . ($t['location'] ? ' · ' . $t['location'] : ''), ' ·')) ?></div></td>
          <td><?= badge('priority', $t['priority']) ?></td>
          <td><?= badge('ticket_status', $t['status']) ?></td>
          <td><?= e($t['assignee_name'] ?: ($t['resolver_name'] ?: '—')) ?><div class="sub"><?= e($t['unit_name']) ?></div></td>
          <td class="nowrap<?= $over ? ' overdue' : '' ?>">
            <?php if ($t['resolved_at']): ?>
              <strong><?= e(fmt_duration($t['created_at'], $t['resolved_at'])) ?></strong>
              <div class="sub">Solved <?= e(fmt_dt($t['resolved_at'])) ?></div>
            <?php elseif ($isOpen): ?>
              <?= e(fmt_duration($t['created_at'], now())) ?> open
              <div class="sub<?= $over ? ' overdue' : '' ?>">Due <?= e(fmt_dt($t['resolve_due_at'])) ?><?= $over ? ' · overdue' : '' ?></div>
            <?php else: ?>
              —
              <div class="sub"><?= e(fmt_dt($t['closed_at'] ?? $t['updated_at'])) ?></div>
            <?php endif; ?>
          </td>
          <td>
            <?php if ((int) ($t['comment_count'] ?? 0) > 0): ?>
              <a href="<?= e(url('/tickets/' . $t['id'])) ?>#comments" class="comment-pill"><?= (int) $t['comment_count'] ?> comment<?= (int) $t['comment_count'] === 1 ? '' : 's' ?></a>
              <?php if (!empty($t['latest_comment'])): ?>
                <div class="sub"><?= e($t['latest_comment_by']) ?>: <?= e(str_limit($t['latest_comment'], 55)) ?></div>
              <?php endif; ?>
            <?php else: ?>
              <span class="muted small">None</span>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
  <?= $pager->links() ?>
</div>
