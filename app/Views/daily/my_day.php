<?php
$rows = has_old() ? array_values(array_filter((array) old('items', []), 'is_array')) : $items;
if (!$rows) {
    $rows = [[]];
}
$prev = date('Y-m-d', strtotime($date . ' -1 day'));
$next = date('Y-m-d', strtotime($date . ' +1 day'));
$isToday = $date === today();
$status = $report['status'] ?? null;
$types = label_map('activity_type');
$statuses = label_map('item_status');

$row = static function (string $key, array $it) use ($types, $statuses, $editable): string {
    $n = 'items[' . $key . ']';
    $dis = $editable ? '' : ' disabled';
    ob_start(); ?>
    <div class="item-row">
      <?php if (!empty($it['id'])): ?><input type="hidden" name="<?= $n ?>[id]" value="<?= (int) $it['id'] ?>"><?php endif; ?>
      <input class="desc" type="text" name="<?= $n ?>[description]" maxlength="500" value="<?= e($it['description'] ?? '') ?>" placeholder="What you will do / did" aria-label="Description"<?= $dis ?>>
      <select name="<?= $n ?>[activity_type]" aria-label="Type"<?= $dis ?>><?= options($types, $it['activity_type'] ?? 'support') ?></select>
      <input type="text" name="<?= $n ?>[link_ref]" maxlength="20" value="<?= e($it['link_ref'] ?? '') ?>" placeholder="INC-/CR-/TSK-" list="open-work" aria-label="Linked reference"<?= $dis ?>>
      <label class="urgent-box" title="Urgent"><input type="checkbox" name="<?= $n ?>[is_urgent]" value="1"<?= checked(!empty($it['is_urgent'])) ?> aria-label="Urgent"<?= $dis ?>></label>
      <select class="report-col" name="<?= $n ?>[status]" aria-label="Status"<?= $dis ?>><?= options($statuses, $it['status'] ?? 'planned') ?></select>
      <input class="report-col" type="number" name="<?= $n ?>[hours]" min="0" max="24" step="0.25" value="<?= e($it['hours'] ?? '') ?>" placeholder="h" aria-label="Hours"<?= $dis ?>>
      <input class="report-col" type="text" name="<?= $n ?>[outcome]" maxlength="500" value="<?= e($it['outcome'] ?? '') ?>" placeholder="Outcome / notes" aria-label="Outcome"<?= $dis ?>>
      <?php if ($editable): ?><button type="button" class="remove" aria-label="Remove item">×</button><?php else: ?><span></span><?php endif; ?>
    </div>
    <?php return (string) ob_get_clean();
};
?>
<div class="page-head">
  <div>
    <p class="eyebrow">Daily plan and report</p>
    <h1><?= $isToday ? 'Today' : e(date('l', strtotime($date))) ?>, <?= e(fmt_date($date)) ?></h1>
    <p class="lead">In the morning, list what you are going to do. Add urgent and unplanned work as it comes. Before you leave, set each item's status and hours and submit your report.</p>
  </div>
  <div class="page-actions">
    <a class="btn" href="<?= e(url('/daily', ['date' => $prev])) ?>">← Previous day</a>
    <?php if (!$isToday): ?><a class="btn" href="<?= e(url('/daily')) ?>">Today</a><?php endif; ?>
    <?php if ($date < date('Y-m-d', strtotime('+1 day'))): ?><a class="btn" href="<?= e(url('/daily', ['date' => $next])) ?>">Next day →</a><?php endif; ?>
  </div>
</div>

<?php if (!$workingDay): ?><div class="notice">This is not a working day. You only need to report if you worked.</div><?php endif; ?>
<?php if ($status === 'returned'): ?><div class="notice bad"><strong>Returned by <?= e($report['reviewer_name']) ?>:</strong> <?= e(rtrim((string) $report['review_note'], '. ')) ?>. Correct the report and submit it again.</div><?php endif; ?>
<?php if ($status === 'reviewed'): ?><div class="notice good">Reviewed by <?= e($report['reviewer_name']) ?> on <?= e(fmt_dt($report['reviewed_at'])) ?><?= $report['review_note'] ? ': ' . e($report['review_note']) : '' ?></div><?php endif; ?>

<div class="kpis">
  <div class="kpi tone-<?= !empty($report['plan_submitted_at']) ? 'good' : 'warn' ?>"><span class="l">Plan</span><span class="n"><?= !empty($report['plan_submitted_at']) ? e(fmt_time($report['plan_submitted_at'])) : '—' ?></span><span class="l"><?= !empty($report['plan_submitted_at']) ? 'sent' : 'not sent yet' ?></span></div>
  <div class="kpi tone-<?= !empty($report['report_submitted_at']) ? 'good' : 'warn' ?>"><span class="l">End-of-day report</span><span class="n"><?= !empty($report['report_submitted_at']) ? e(fmt_time($report['report_submitted_at'])) : '—' ?></span><span class="l"><?= !empty($report['report_submitted_at']) ? 'submitted' : 'not submitted yet' ?></span></div>
  <div class="kpi"><span class="l">Items</span><span class="n"><?= count(array_filter($items)) ?></span><span class="l"><?= count(array_filter($items, static fn($i) => !empty($i['is_urgent']))) ?> urgent · <?= count(array_filter($items, static fn($i) => isset($i['is_planned']) && !$i['is_planned'])) ?> unplanned</span></div>
  <div class="kpi"><span class="l">Hours recorded</span><span class="n"><?= e(fmt_hours(array_sum(array_map(static fn($i) => (float) ($i['hours'] ?? 0), $items)))) ?></span><span class="l">&nbsp;</span></div>
</div>

<form method="post" action="<?= e(url('/daily')) ?>" class="stack">
  <?= csrf_field() ?>
  <input type="hidden" name="date" value="<?= e($date) ?>">
  <section class="card stack">
    <div class="card-head">
      <h2>Work items</h2>
      <?php if ($editable): ?>
        <div class="actions">
          <button class="btn small" type="button" data-add-item="normal">+ Add item</button>
          <button class="btn small danger" type="button" data-add-item="urgent">+ Urgent request</button>
        </div>
      <?php endif; ?>
    </div>
    <div class="items" id="items">
      <div class="item-row head" aria-hidden="true"><span>Description</span><span>Type</span><span>Linked ref</span><span>Urgent</span><span>Status</span><span>Hours</span><span>Outcome</span><span></span></div>
      <?php foreach ($rows as $i => $it): ?><?= $row((string) $i, (array) $it) ?><?php endforeach; ?>
    </div>
    <datalist id="open-work"><?php foreach ($openWork as $ref => $text): ?><option value="<?= e($ref) ?>"><?= e($text) ?></option><?php endforeach; ?></datalist>
    <?php if ($editable): ?><template id="item-template"><?= $row('__i__', []) ?></template><?php endif; ?>
    <div class="form-grid">
      <label class="field"><span>Summary of the day</span><textarea name="summary" rows="2" maxlength="2000"<?= $editable ? '' : ' disabled' ?>><?= e(has_old() ? old('summary') : ($report['summary'] ?? '')) ?></textarea></label>
      <label class="field"><span>Blockers or support needed</span><textarea name="blockers" rows="2" maxlength="2000"<?= $editable ? '' : ' disabled' ?>><?= e(has_old() ? old('blockers') : ($report['blockers'] ?? '')) ?></textarea></label>
    </div>
  </section>
  <?php if ($editable): ?>
    <div class="actions">
      <button class="btn" type="submit" name="action" value="plan"><?= !empty($report['plan_submitted_at']) ? 'Save changes' : 'Send my plan' ?></button>
      <?php if ($date <= today()): ?><button class="btn primary" type="submit" name="action" value="report"><?= $status === 'submitted' ? 'Update end-of-day report' : 'Submit end-of-day report' ?></button><?php endif; ?>
    </div>
  <?php endif; ?>
</form>

<section class="card flush">
  <div class="card-head"><h2>My recent days</h2></div>
  <div class="table-wrap">
    <table class="data">
      <thead><tr><th>Date</th><th>Status</th><th>Plan sent</th><th>Report sent</th><th class="num">Items</th><th class="num">Hours</th></tr></thead>
      <tbody>
      <?php foreach ($recent as $d): ?>
        <tr>
          <td><a href="<?= e(url('/daily', ['date' => $d['report_date']])) ?>"><?= e(date('D j M Y', strtotime($d['report_date']))) ?></a></td>
          <td><?= badge('daily_status', $d['status']) ?></td>
          <td><?= e($d['plan_submitted_at'] ? fmt_time($d['plan_submitted_at']) : '—') ?></td>
          <td><?= e($d['report_submitted_at'] ? fmt_dt($d['report_submitted_at']) : '—') ?></td>
          <td class="num"><?= (int) $d['item_count'] ?></td>
          <td class="num"><?= e(fmt_hours($d['hours'])) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$recent): ?><tr><td colspan="6" class="empty">No daily reports yet.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</section>
