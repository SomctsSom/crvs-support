<div class="page-head">
  <div><h1>Roles and scopes</h1><p class="lead">A role is a set of permissions. Each permission is granted with a scope: own records, own unit, own district, or all records. A user's rights are the combination of all their roles.</p></div>
</div>
<div class="grid cols-2">
  <section class="card flush">
    <table class="data">
      <thead><tr><th>Role</th><th class="num">Active users</th><th class="num">Grants</th></tr></thead>
      <tbody>
      <?php foreach ($roles as $r): ?>
        <tr><td><a href="<?= e(url('/admin/roles/' . $r['id'])) ?>"><strong><?= e($r['name']) ?></strong></a><div class="sub"><?= e($r['description']) ?></div></td>
          <td class="num"><?= (int) $r['users'] ?></td><td class="num"><?= (int) $r['grants'] ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </section>
  <section class="card">
    <h2>New role</h2>
    <form method="post" action="<?= e(url('/admin/roles')) ?>" class="stack">
      <?= csrf_field() ?>
      <label class="field<?= err_class('name') ?>"><span>Role name</span><input type="text" name="name" maxlength="100" required value="<?= e(old('name')) ?>" placeholder="e.g. CAB Member"><?= field_error('name') ?></label>
      <label class="field"><span>Description</span><input type="text" name="description" maxlength="255" value="<?= e(old('description')) ?>"></label>
      <button class="btn primary" type="submit">Create role</button>
    </form>
  </section>
</div>
