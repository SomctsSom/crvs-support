<?php
$opts = ['' => '—', 'none' => 'All data', 'own_unit' => 'Own unit', 'own_district' => 'Own district'];
?>
<div class="page-head">
  <div><h1>Report access</h1>
    <p class="lead">Decide which reports each role and each person can open. A user needs a role with "Open reports" (for example Report Viewer). Roles with "Open reports" at scope "All" see every report.</p></div>
</div>

<section class="card flush">
  <div class="card-head"><h2>By role</h2><span class="muted small">Own unit / Own district limit the data to the user's own unit or district.</span></div>
  <form method="post" action="<?= e(url('/admin/report-access/roles')) ?>">
    <?= csrf_field() ?>
    <div class="table-wrap">
      <table class="data matrix">
        <thead><tr><th>Report</th><?php foreach ($roles as $r): ?><th><?= e($r['name']) ?></th><?php endforeach; ?></tr></thead>
        <tbody>
          <tr><td class="muted small">"Open reports" scope</td><?php foreach ($roles as $r): ?><td class="small muted"><?= e($r['report_scope'] ? label('scope', $r['report_scope']) : 'None') ?></td><?php endforeach; ?></tr>
          <?php foreach ($reports as $rep): ?>
            <tr>
              <td><span class="mono"><?= e($rep['code']) ?></span> <?= e($rep['name']) ?></td>
              <?php foreach ($roles as $r): $all = str_contains((string) $r['report_scope'], 'all'); ?>
                <td><?php if ($all): ?><span class="badge tone-good">All</span><?php else: ?>
                  <select name="access[<?= (int) $r['id'] ?>][<?= (int) $rep['id'] ?>]" aria-label="<?= e($r['name'] . ' ' . $rep['code']) ?>"><?= options($opts, $matrix[(int) $r['id']][(int) $rep['id']] ?? '') ?></select>
                <?php endif; ?></td>
              <?php endforeach; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="actions pager"><button class="btn primary" type="submit">Save role access</button></div>
  </form>
</section>

<div class="grid cols-2">
  <section class="card">
    <h2>Grant reports to a person</h2>
    <form method="post" action="<?= e(url('/admin/report-access/users')) ?>" class="stack">
      <?= csrf_field() ?>
      <label class="field"><span>User</span><select name="user_id" required><?= options($users, null, 'Choose user') ?></select></label>
      <fieldset><legend>Reports</legend>
        <div class="stack">
          <?php foreach ($reports as $rep): ?>
            <label class="checkbox"><input type="checkbox" name="report_ids[]" value="<?= (int) $rep['id'] ?>"> <span class="mono"><?= e($rep['code']) ?></span> <?= e($rep['name']) ?></label>
          <?php endforeach; ?>
        </div>
      </fieldset>
      <div class="form-grid">
        <label class="field"><span>Limit to unit</span><select name="unit_id"><?= options($units, null, 'Any unit') ?></select></label>
        <label class="field"><span>Limit to district</span><select name="district_id"><?= options($districts, null, 'Any district') ?></select></label>
        <label class="field"><span>Expires on</span><input type="date" name="expires_on" min="<?= e(today()) ?>"><small class="hint">Leave empty for no expiry. Use for auditors and partners.</small></label>
      </div>
      <button class="btn primary" type="submit">Grant access</button>
    </form>
  </section>

  <section class="card flush">
    <div class="card-head"><h2>Personal grants</h2></div>
    <?php if (!$grants): ?><p class="empty">No personal grants.</p><?php else: ?>
    <div class="table-wrap">
    <table class="data">
      <thead><tr><th>User</th><th>Report</th><th>Limited to</th><th>Expires</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($grants as $g): $expired = $g['expires_on'] && $g['expires_on'] < today(); ?>
        <tr>
          <td><?= e($g['full_name']) ?><?= $g['can_open'] ? '' : '<div class="sub overdue">No "Open reports" role</div>' ?></td>
          <td><span class="mono"><?= e($g['code']) ?></span> <?= e($g['report_name']) ?></td>
          <td class="small"><?= e(implode(' · ', array_filter([$g['unit_name'], $g['district_name']])) ?: 'All data') ?></td>
          <td class="small<?= $expired ? ' overdue' : '' ?>"><?= e($g['expires_on'] ? fmt_date($g['expires_on']) : 'Never') ?></td>
          <td><form method="post" action="<?= e(url('/admin/report-access/users/' . $g['id'] . '/revoke')) ?>" data-confirm="Remove this report access?"><?= csrf_field() ?><button class="btn small danger" type="submit">Remove</button></form></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
    <?php endif; ?>
  </section>
</div>
