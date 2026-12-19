<?php
$rows = $result['rows'];
$shown = array_slice($rows, 0, $limit);
$long = array_flip($result['long'] ?? []);
$csvQuery = array_merge(array_filter($f), ['export' => 'csv']);
?>
<div class="page-head">
  <div>
    <p class="eyebrow"><?= e($report['code']) ?> · <?= e($access) ?></p>
    <h1><?= e($report['name']) ?></h1>
    <p class="lead"><?= e($report['description']) ?>. Period: <?= e(fmt_date($f['from'])) ?> to <?= e(fmt_date($f['to'])) ?>.</p>
  </div>
  <div class="page-actions">
    <a class="btn primary" href="<?= e(url('/reports/' . $report['code'], $csvQuery)) ?>">Export CSV</a>
    <a class="btn" href="<?= e(url('/reports')) ?>">All reports</a>
  </div>
</div>

<form class="filters" method="get" action="<?= e(url('/reports/' . $report['code'])) ?>">
  <label class="field"><span>From</span><input type="date" name="from" value="<?= e($f['from']) ?>"></label>
  <label class="field"><span>To</span><input type="date" name="to" value="<?= e($f['to']) ?>"></label>
  <?php if (in_array('kind', $filters, true)): ?><label class="field"><span>Type</span><select name="kind"><?= options(label_map('kind'), $f['kind'], 'All') ?></select></label><?php endif; ?>
  <?php if (in_array('ticket_status', $filters, true)): ?><label class="field"><span>Status</span><select name="ticket_status"><?= options(label_map('ticket_status'), $f['ticket_status'], 'Any') ?></select></label><?php endif; ?>
  <?php if (in_array('priority', $filters, true)): ?><label class="field"><span>Priority</span><select name="priority"><?= options(label_map('priority'), $f['priority'], 'Any') ?></select></label><?php endif; ?>
  <?php if (in_array('district', $filters, true)): ?><label class="field"><span>District</span><select name="district_id"><?= options($districts, $f['district_id'], 'All') ?></select></label><?php endif; ?>
  <?php if (in_array('unit', $filters, true) && $units): ?><label class="field"><span>Unit</span><select name="unit_id"><?= options($units, $f['unit_id'], 'All') ?></select></label><?php endif; ?>
  <?php if (in_array('department', $filters, true)): ?><label class="field"><span>Department</span><select name="department_id"><?= options($departments, $f['department_id'], 'All') ?></select></label><?php endif; ?>
  <?php if (in_array('area', $filters, true)): ?><label class="field"><span>Area</span><select name="area"><?= options(label_map('area'), $f['area'], 'All') ?></select></label><?php endif; ?>
  <?php if (in_array('change_status', $filters, true)): ?><label class="field"><span>Status</span><select name="change_status"><?= options(label_map('change_status'), $f['change_status'], 'Any') ?></select></label><?php endif; ?>
  <button class="btn" type="submit">Run report</button>
</form>

<?php if (!empty($result['chart'])): ?>
  <section class="card">
    <h2><?= e($result['chartTitle'] ?? 'Summary') ?></h2>
    <?= svg_bars($result['chart'], $result['chartTone'] ?? 'accent', 720) ?>
  </section>
<?php endif; ?>

<div class="card flush">
  <?php if (!$rows): ?><p class="empty">No records for this period and these filters.</p><?php else: ?>
  <div class="table-wrap">
    <table class="data">
      <thead><tr><?php foreach ($result['columns'] as $c): ?><th><?= e($c) ?></th><?php endforeach; ?></tr></thead>
      <tbody>
      <?php foreach ($shown as $row): ?>
        <tr><?php foreach (array_values($row) as $i => $cell): ?>
          <td class="<?= is_int($cell) || is_float($cell) ? 'num' : '' ?><?= isset($long[$i]) ? ' small' : '' ?>"><?= e(isset($long[$i]) ? str_limit((string) $cell, 160) : $cell) ?></td>
        <?php endforeach; ?></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <p class="pager-info"><?= count($rows) ?> rows<?= count($rows) > $limit ? ' · showing the first ' . $limit . '; export CSV for all rows and full text' : '' ?></p>
  <?php endif; ?>
</div>
