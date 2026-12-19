<?php
$modules = ['tickets' => 'Support and service requests', 'changes' => 'Change management', 'daily' => 'Daily plans and reports', 'tasks' => 'Tasks', 'admin' => 'Administration'];
$grouped = [];
foreach ($reports as $r) {
    $grouped[$r['module']][] = $r;
}
?>
<div class="page-head">
  <div>
    <h1>Reports</h1>
    <p class="lead">Reports you have been given access to. Each one filters by date and exports to CSV for Excel.</p>
  </div>
</div>
<?php if (!$reports): ?>
  <div class="card"><p class="empty">No reports have been granted to you yet. Ask the Director of Technology Services for access.</p></div>
<?php endif; ?>
<?php foreach ($modules as $key => $name): if (empty($grouped[$key])) continue; ?>
  <section class="card flush">
    <div class="card-head"><h2><?= e($name) ?></h2></div>
    <table class="data">
      <tbody>
      <?php foreach ($grouped[$key] as $r): ?>
        <tr>
          <td class="nowrap mono"><?= e($r['code']) ?></td>
          <td><a href="<?= e(url('/reports/' . $r['code'])) ?>"><strong><?= e($r['name']) ?></strong></a><div class="sub"><?= e($r['description']) ?></div></td>
          <td class="small muted"><?= e($limits[$r['code']] ?? '') ?></td>
          <td class="nowrap"><a class="btn small" href="<?= e(url('/reports/' . $r['code'])) ?>">Open</a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </section>
<?php endforeach; ?>
