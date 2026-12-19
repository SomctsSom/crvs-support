<?php
$total = count($rows);
$planned = count(array_filter($rows, static fn($r) => !empty($r['plan_submitted_at'])));
$reported = count(array_filter($rows, static fn($r) => !empty($r['report_submitted_at'])));
$toReview = count(array_filter($rows, static fn($r) => ($r['status'] ?? '') === 'submitted'));
$blocked = count(array_filter($rows, static fn($r) => !empty($r['blockers'])));
?>
<div class="page-head">
  <div>
    <h1>Team daily reports</h1>
    <p class="lead">Who planned and reported their work on <?= e(date('l j F Y', strtotime($date))) ?><?= $workingDay ? '' : ' (not a working day)' ?>.</p>
  </div>
  <form class="filters" method="get" action="<?= e(url('/daily/team')) ?>">
    <label class="field"><span>Date</span><input type="date" name="date" value="<?= e($date) ?>" max="<?= e(today()) ?>"></label>
    <?php if ($units): ?><label class="field"><span>Unit</span><select name="unit_id"><?= options($units, $unit, 'All units') ?></select></label><?php endif; ?>
    <button class="btn" type="submit">Show</button>
  </form>
</div>

<div class="kpis">
  <div class="kpi tone-info"><span class="n"><?= $planned ?> / <?= $total ?></span><span class="l">plans sent</span></div>
  <div class="kpi tone-<?= $reported < $total ? 'warn' : 'good' ?>"><span class="n"><?= $reported ?> / <?= $total ?></span><span class="l">end-of-day reports</span></div>
  <div class="kpi tone-warn"><span class="n"><?= $toReview ?></span><span class="l">awaiting review</span></div>
  <div class="kpi tone-<?= $blocked ? 'bad' : 'good' ?>"><span class="n"><?= $blocked ?></span><span class="l">reported blockers</span></div>
</div>

<div class="card flush">
  <div class="table-wrap">
    <table class="data">
      <thead><tr><th>Staff</th><th>Unit</th><th>Plan</th><th>Report</th><th class="num">Items</th><th class="num">Urgent</th><th class="num">Hours</th><th>Blockers</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><?= e($r['full_name']) ?><div class="sub"><?= e($r['job_title']) ?></div></td>
          <td><?= e($r['unit_name'] ?? '—') ?></td>
          <td><?= $r['plan_submitted_at'] ? e(fmt_time($r['plan_submitted_at'])) : '<span class="overdue">Missing</span>' ?></td>
          <td><?= $r['report_submitted_at'] ? e(fmt_time($r['report_submitted_at'])) : ($date < today() ? '<span class="overdue">Missing</span>' : '<span class="muted">Not yet</span>') ?></td>
          <td class="num"><?= (int) $r['item_count'] ?></td>
          <td class="num"><?= (int) $r['urgent_count'] ?></td>
          <td class="num"><?= e(fmt_hours($r['hours'])) ?></td>
          <td class="small"><?= e(str_limit($r['blockers'], 80)) ?></td>
          <td><?= $r['status'] ? badge('daily_status', $r['status']) : '<span class="muted">—</span>' ?></td>
          <td><?php if ($r['id']): ?><a class="btn small" href="<?= e(url('/daily/' . $r['id'])) ?>">Open</a><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="10" class="empty">No staff in your scope are set up to file daily reports.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
