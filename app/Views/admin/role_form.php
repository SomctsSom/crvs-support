<?php
$scopes = ['own' => 'Own', 'unit' => 'Own unit', 'district' => 'Own district', 'all' => 'All', 'granted' => 'Granted only'];
$modules = ['dashboard' => 'Dashboards', 'tickets' => 'Tickets', 'changes' => 'Change logsheet', 'daily' => 'Daily reports', 'tasks' => 'Tasks', 'reports' => 'Reports', 'admin' => 'Administration'];
$byModule = [];
foreach ($perms as $p) {
    $byModule[$p['module']][] = $p;
}
?>
<div class="page-head">
  <div><p class="eyebrow">Role · <?= e($role['code']) ?></p><h1><?= e($role['name']) ?></h1>
    <p class="lead">Tick the scopes this role grants. "Own" covers records the user created, requested, is assigned or implements. "Own unit" and "Own district" also include their own records.</p></div>
  <div class="page-actions"><a class="btn" href="<?= e(url('/admin/roles')) ?>">All roles</a></div>
</div>
<?php if ($locked): ?><div class="notice">The System Administrator role always has every permission at "All" and cannot be changed.</div><?php endif; ?>
<form method="post" action="<?= e(url('/admin/roles/' . $role['id'])) ?>" class="stack">
  <?= csrf_field() ?>
  <fieldset>
    <legend>Role</legend>
    <div class="form-grid">
      <label class="field"><span>Name</span><input type="text" name="name" maxlength="100" required value="<?= e($role['name']) ?>"<?= $locked ? ' disabled' : '' ?>></label>
      <label class="field"><span>Description</span><input type="text" name="description" maxlength="255" value="<?= e($role['description']) ?>"<?= $locked ? ' disabled' : '' ?>></label>
    </div>
  </fieldset>
  <div class="card flush">
    <div class="table-wrap">
    <table class="data matrix">
      <thead><tr><th>Permission</th><?php foreach ($scopes as $s => $l): ?><th><?= e($l) ?></th><?php endforeach; ?></tr></thead>
      <tbody>
      <?php foreach ($modules as $m => $mName): if (empty($byModule[$m])) continue; ?>
        <tr><th colspan="<?= count($scopes) + 1 ?>"><?= e($mName) ?></th></tr>
        <?php foreach ($byModule[$m] as $p): $allowed = explode(',', $p['allowed_scopes']); ?>
          <tr>
            <td><?= e($p['description']) ?><div class="sub mono"><?= e($p['code']) ?></div></td>
            <?php foreach ($scopes as $s => $l): ?>
              <td><?php if (in_array($s, $allowed, true)): ?><input type="checkbox" name="grant[<?= (int) $p['id'] ?>][]" value="<?= e($s) ?>" aria-label="<?= e($p['code'] . ' ' . $l) ?>"<?= checked(!empty($granted[(int) $p['id']][$s])) ?><?= $locked ? ' disabled' : '' ?>><?php endif; ?></td>
            <?php endforeach; ?>
          </tr>
        <?php endforeach; ?>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
  </div>
  <?php if (!$locked): ?><div class="actions"><button class="btn primary" type="submit">Save permissions</button></div><?php endif; ?>
</form>
