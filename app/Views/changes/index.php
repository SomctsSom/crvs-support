<?php use App\Repositories\ChangeRepository as Changes; ?>
<div class="page-head">
  <div>
    <h1>Change logsheet</h1>
    <p class="lead">Every change to firewalls, networks, databases, source code, security controls, servers and applications: what it changed from, what it changed to, why and when.</p>
  </div>
  <?php if (can('changes.create')): ?>
    <div class="page-actions"><a class="btn primary" href="<?= e(url('/changes/new')) ?>">Log a change</a></div>
  <?php endif; ?>
</div>

<nav class="tabs" aria-label="Views">
  <?php foreach ($tabs as $key => $text): ?>
    <a class="<?= $tab === $key ? 'active' : '' ?>" href="<?= e(url('/changes', ['tab' => $key])) ?>"><?= e($text) ?><?= !empty($counts[$key]) ? ' (' . (int) $counts[$key] . ')' : '' ?></a>
  <?php endforeach; ?>
</nav>

<form class="filters" method="get" action="<?= e(url('/changes')) ?>">
  <input type="hidden" name="tab" value="<?= e($tab) ?>">
  <label class="field grow"><span>Search</span><input type="search" name="q" value="<?= e($filters['q']) ?>" placeholder="Ref, title, system, from/to, reason"></label>
  <label class="field"><span>Area</span><select name="area"><?= options(label_map('area'), $filters['area'], 'All areas') ?></select></label>
  <label class="field"><span>Category</span><select name="category"><?= options(label_map('change_category'), $filters['category'], 'Any') ?></select></label>
  <label class="field"><span>Status</span><select name="status"><?= options(label_map('change_status'), $filters['status'], 'Any') ?></select></label>
  <label class="field"><span>Result</span><select name="result"><?= options(label_map('result'), $filters['result'], 'Any') ?></select></label>
  <label class="field"><span>Unit</span><select name="unit_id"><?= options($units, $filters['unit_id'], 'All units') ?></select></label>
  <label class="field"><span>From</span><input type="date" name="from" value="<?= e($filters['from']) ?>"></label>
  <label class="field"><span>To</span><input type="date" name="to" value="<?= e($filters['to']) ?>"></label>
  <button class="btn" type="submit">Filter</button>
  <a class="btn" href="<?= e(url('/changes', ['tab' => $tab])) ?>">Clear</a>
</form>

<div class="card flush">
  <?php if (!$rows): ?>
    <p class="empty">No changes match this view.</p>
  <?php else: ?>
  <div class="table-wrap">
    <table class="data">
      <thead><tr><th>Ref</th><th>When (EAT)</th><th>Area / system</th><th>Changed from → to</th><th>Category</th><th>Done by</th><th>Result</th><th>Status</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $c): $when = $c['actual_start'] ?: $c['planned_start']; ?>
        <tr>
          <td class="nowrap"><a class="mono" href="<?= e(url('/changes/' . $c['id'])) ?>"><?= e($c['ref']) ?></a></td>
          <td class="nowrap"><?= e(fmt_date($when ?: $c['created_at'])) ?>
            <div class="sub"><?= $c['actual_start'] ? e(fmt_time($c['actual_start']) . '–' . fmt_time($c['actual_end'])) : ($c['planned_start'] ? 'Planned ' . e(fmt_time($c['planned_start'])) : 'Not scheduled') ?></div></td>
          <td><strong><?= e(str_limit($c['title'], 70)) ?></strong><div class="sub"><?= e(label('area', $c['area'])) ?> · <?= e(str_limit($c['system_asset'], 60)) ?></div></td>
          <td class="small"><div><span class="muted">From:</span> <?= e(str_limit($c['changed_from'], 70)) ?></div><div><span class="muted">To:</span> <?= e(str_limit($c['changed_to'], 70)) ?></div></td>
          <td><?= badge('change_category', $c['category']) ?><?= Changes::shortNotice($c) ? '<div class="sub overdue">Short notice</div>' : '' ?></td>
          <td><?= e($c['implementer_name'] ?? $c['creator_name']) ?><div class="sub"><?= e($c['unit_name']) ?></div></td>
          <td><?= $c['result'] ? badge('result', $c['result']) : '<span class="muted">—</span>' ?></td>
          <td><?= badge('change_status', $c['status']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
  <?= $pager->links() ?>
</div>
