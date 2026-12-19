<div class="page-head">
  <div><h1>Users</h1><p class="lead">Staff accounts, their roles, unit and district. Unit and district decide what "own unit" and "own district" scopes reach.</p></div>
  <div class="page-actions"><a class="btn primary" href="<?= e(url('/admin/users/new')) ?>">New user</a></div>
</div>
<form class="filters" method="get" action="<?= e(url('/admin/users')) ?>">
  <label class="field grow"><span>Search</span><input type="search" name="q" value="<?= e(query('q')) ?>" placeholder="Name, username, email"></label>
  <label class="field"><span>Role</span><select name="role_id"><?= options($roles, query('role_id'), 'Any role') ?></select></label>
  <label class="field"><span>Unit</span><select name="unit_id"><?= options($units, query('unit_id'), 'Any unit') ?></select></label>
  <label class="field"><span>Status</span><select name="active"><?= options(['1' => 'Active', '0' => 'Inactive'], query('active'), 'All') ?></select></label>
  <button class="btn" type="submit">Filter</button>
</form>
<div class="card flush">
  <div class="table-wrap">
  <table class="data">
    <thead><tr><th>Name</th><th>Username</th><th>Roles</th><th>Unit / department</th><th>District</th><th>Last sign-in</th><th>Status</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $u): $locked = $u['locked_until'] && strtotime($u['locked_until']) > time(); ?>
      <tr>
        <td><a href="<?= e(url('/admin/users/' . $u['id'])) ?>"><strong><?= e($u['full_name']) ?></strong></a><div class="sub"><?= e($u['job_title']) ?></div></td>
        <td class="mono"><?= e($u['username']) ?></td>
        <td class="small"><?= e($u['role_names']) ?></td>
        <td><?= e($u['unit_name'] ?? '—') ?><div class="sub"><?= e($u['department_name']) ?></div></td>
        <td><?= e($u['district_name'] ?? '—') ?></td>
        <td class="nowrap small"><?= e(fmt_dt($u['last_login_at'])) ?></td>
        <td><?= $u['is_active'] ? ($locked ? '<span class="badge tone-bad">Locked</span>' : '<span class="badge tone-good">Active</span>') : '<span class="badge tone-muted">Inactive</span>' ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?= $pager->links() ?>
</div>
