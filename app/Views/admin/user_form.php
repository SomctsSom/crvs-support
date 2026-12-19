<?php
$isNew = $user === null;
$selected = has_old() ? array_map('intval', (array) old('roles', [])) : $userRoles;
$locked = !$isNew && $user['locked_until'] && strtotime($user['locked_until']) > time();
?>
<div class="page-head">
  <div>
    <p class="eyebrow"><?= $isNew ? 'New account' : 'Account' ?></p>
    <h1><?= $isNew ? 'Create a user' : e($user['full_name']) ?></h1>
    <?php if (!$isNew): ?><p class="lead">Last sign-in <?= e(fmt_dt($user['last_login_at'])) ?> · created <?= e(fmt_dt($user['created_at'])) ?><?= $locked ? ' · <strong class="overdue">locked until ' . e(fmt_time($user['locked_until'])) . '</strong>' : '' ?></p><?php endif; ?>
  </div>
  <div class="page-actions"><a class="btn" href="<?= e(url('/admin/users')) ?>">All users</a></div>
</div>

<form method="post" action="<?= e(url($isNew ? '/admin/users' : '/admin/users/' . $user['id'])) ?>" class="stack">
  <?= csrf_field() ?>
  <fieldset>
    <legend>Person</legend>
    <div class="form-grid three">
      <label class="field<?= err_class('full_name') ?>"><span>Full name <span class="req">*</span></span><input type="text" name="full_name" maxlength="150" required value="<?= e(val('full_name', $user)) ?>"><?= field_error('full_name') ?></label>
      <label class="field<?= err_class('username') ?>"><span>Username <span class="req">*</span></span><input type="text" name="username" maxlength="60" required value="<?= e(val('username', $user)) ?>" autocomplete="off"><?= field_error('username') ?></label>
      <label class="field"><span>Job title</span><input type="text" name="job_title" maxlength="120" value="<?= e(val('job_title', $user)) ?>"></label>
      <label class="field<?= err_class('email') ?>"><span>Email</span><input type="email" name="email" maxlength="150" value="<?= e(val('email', $user)) ?>"><?= field_error('email') ?></label>
      <label class="field"><span>Phone</span><input type="tel" name="phone" maxlength="40" value="<?= e(val('phone', $user)) ?>"></label>
      <label class="field"><span>Status</span><select name="is_active"><?= options(['1' => 'Active', '0' => 'Inactive (cannot sign in)'], (string) val('is_active', $user, '1')) ?></select></label>
    </div>
  </fieldset>
  <fieldset>
    <legend>Where they work (sets the reach of "own unit" and "own district" scopes)</legend>
    <div class="form-grid three">
      <label class="field"><span>Department</span><select name="department_id"><?= options($departments, val('department_id', $user), 'None') ?></select></label>
      <label class="field"><span>ICT unit</span><select name="unit_id"><?= options($units, val('unit_id', $user), 'None (not in ICT)') ?></select></label>
      <label class="field"><span>District / office</span><select name="district_id"><?= options($districts, val('district_id', $user), 'None') ?></select></label>
    </div>
  </fieldset>
  <fieldset class="<?= err_class('roles') ?>">
    <legend>Roles</legend>
    <?= field_error('roles') ?>
    <div class="form-grid">
      <?php foreach ($roles as $r): $disabled = $r['code'] === 'super_admin' && !$grantSuper; ?>
        <label class="checkbox"><input type="checkbox" name="roles[]" value="<?= (int) $r['id'] ?>"<?= checked(in_array((int) $r['id'], $selected, true)) ?><?= $disabled ? ' disabled' : '' ?>>
          <span><strong><?= e($r['name']) ?></strong><br><span class="muted small"><?= e($r['description']) ?></span></span></label>
      <?php endforeach; ?>
    </div>
  </fieldset>
  <div class="actions"><button class="btn primary" type="submit"><?= $isNew ? 'Create user' : 'Save changes' ?></button>
    <?php if ($isNew): ?><span class="muted small">A temporary password is generated and shown once after saving.</span><?php endif; ?></div>
</form>

<?php if (!$isNew): ?>
<div class="grid cols-2">
  <section class="card">
    <h2>Password</h2>
    <form method="post" action="<?= e(url('/admin/users/' . $user['id'] . '/reset-password')) ?>" class="stack" data-confirm="Generate a new temporary password for this user?">
      <?= csrf_field() ?>
      <p class="muted">Generates a temporary password that the user must change at next sign-in.</p>
      <button class="btn" type="submit">Reset password</button>
    </form>
  </section>
  <?php if ($locked || $user['failed_logins']): ?>
  <section class="card">
    <h2>Sign-in lock</h2>
    <form method="post" action="<?= e(url('/admin/users/' . $user['id'] . '/unlock')) ?>" class="stack"><?= csrf_field() ?>
      <p class="muted"><?= (int) $user['failed_logins'] ?> failed attempt(s)<?= $locked ? ', locked until ' . e(fmt_dt($user['locked_until'])) : '' ?>.</p>
      <button class="btn" type="submit">Unlock account</button></form>
  </section>
  <?php endif; ?>
</div>
<?php endif; ?>
