<?php
$hours = array_sum(array_map(static fn($i) => (float) ($i['hours'] ?? 0), $items));
?>
<div class="page-head">
  <div>
    <p class="eyebrow">Daily report · <?= e($r['unit_name'] ?? '') ?></p>
    <h1><?= e($r['owner_name']) ?> · <?= e(date('l j F Y', strtotime($r['report_date']))) ?></h1>
    <p class="actions"><?= badge('daily_status', $r['status']) ?>
      <span class="muted">Plan sent <?= e($r['plan_submitted_at'] ? fmt_time($r['plan_submitted_at']) : '—') ?> · Report sent <?= e($r['report_submitted_at'] ? fmt_dt($r['report_submitted_at']) : '—') ?> · <?= e(fmt_hours($hours)) ?></span></p>
  </div>
  <div class="page-actions"><a class="btn" href="<?= e(url('/daily/team', ['date' => $r['report_date']])) ?>">Team view</a></div>
</div>

<div class="card flush">
  <div class="table-wrap">
    <table class="data">
      <thead><tr><th>Item</th><th>Type</th><th>Ref</th><th>Planned?</th><th>Status</th><th class="num">Hours</th><th>Outcome</th></tr></thead>
      <tbody>
      <?php foreach ($items as $i): ?>
        <tr>
          <td><?= $i['is_urgent'] ? '<span class="badge tone-bad">Urgent</span> ' : '' ?><?= e($i['description']) ?></td>
          <td><?= e(label('activity_type', $i['activity_type'])) ?></td>
          <td class="mono"><?= e($i['link_ref'] ?? '') ?></td>
          <td><?= $i['is_planned'] ? 'Planned' : '<span class="badge tone-warn">Unplanned</span>' ?></td>
          <td><?= badge('item_status', $i['status']) ?></td>
          <td class="num"><?= e(fmt_hours($i['hours'])) ?></td>
          <td class="small"><?= e($i['outcome'] ?? '') ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="grid cols-2">
  <section class="card"><div class="block-title">Summary</div><p class="pre"><?= e($r['summary'] ?: '—') ?></p></section>
  <section class="card"><div class="block-title">Blockers or support needed</div><p class="pre"><?= e($r['blockers'] ?: '—') ?></p></section>
</div>

<?php if ($r['reviewed_by']): ?>
  <div class="notice <?= $r['status'] === 'returned' ? 'bad' : 'good' ?>"><?= e(label('daily_status', $r['status'])) ?> by <?= e($r['reviewer_name']) ?>, <?= e(fmt_dt($r['reviewed_at'])) ?><?= $r['review_note'] ? ': ' . e($r['review_note']) : '' ?></div>
<?php endif; ?>

<?php if ($canReview): ?>
  <section class="card narrow">
    <h2>Review</h2>
    <form method="post" action="<?= e(url('/daily/' . $r['id'] . '/review')) ?>" class="stack">
      <?= csrf_field() ?>
      <label class="field"><span>Note to <?= e($r['owner_name']) ?> (required when returning)</span><textarea name="note" rows="2" maxlength="500"></textarea></label>
      <div class="actions">
        <button class="btn good" type="submit" name="decision" value="reviewed">Mark reviewed</button>
        <button class="btn" type="submit" name="decision" value="returned">Return for correction</button>
      </div>
    </form>
  </section>
<?php endif; ?>
