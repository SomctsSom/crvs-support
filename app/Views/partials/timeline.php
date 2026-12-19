<?php
/** @var array $events @var string $group label group for from/to values */
$verbs = [
    'created' => 'Logged', 'assigned' => 'Assigned', 'unit' => 'Moved to unit', 'priority' => 'Priority changed',
    'status' => 'Status', 'reopened' => 'Reopened', 'submitted' => 'Submitted for approval', 'approved' => 'Approved',
    'rejected' => 'Rejected', 'completed' => 'Outcome reported', 'verified' => 'Verified', 'returned' => 'Returned',
    'edited' => 'Edited', 'cancelled' => 'Cancelled', 'reviewed' => 'Reviewed',
    'sent_to_ict' => 'Sent to ICT', 'task_done' => 'ICT task completed', 'sprint' => 'Moved to sprint',
];
?>
<section class="card">
  <h2>History</h2>
  <ol class="timeline">
    <?php foreach ($events as $ev):
        $map = $ev['event'] === 'priority' ? label_map('priority') : label_map($group);
        $from = $ev['from_value']; $to = $ev['to_value'];
        $from = ($from !== null && isset($map[$from])) ? $map[$from] : $from;
        $to = ($to !== null && isset($map[$to])) ? $map[$to] : $to; ?>
      <li>
        <div><strong><?= e($verbs[$ev['event']] ?? ucfirst($ev['event'])) ?></strong>
          <?php if ($from || $to): ?><span class="muted"><?= $from ? e($from) . ' → ' : '' ?></span><?= e($to ?? '') ?><?php endif; ?></div>
        <?php if ($ev['note']): ?><div class="small pre"><?= e($ev['note']) ?></div><?php endif; ?>
        <div class="when"><?= e($ev['full_name'] ?? 'System') ?> · <?= e(fmt_dt($ev['created_at'])) ?></div>
      </li>
    <?php endforeach; ?>
  </ol>
</section>
