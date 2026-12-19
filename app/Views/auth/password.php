<div class="page-head">
  <h1>Change password</h1>
  <?php if ($forced): ?><p class="lead">Set your own password before you start. You will use it every time you sign in.</p><?php endif; ?>
</div>
<form method="post" action="<?= e(url('/password')) ?>" class="card narrow stack">
  <?= csrf_field() ?>
  <label class="field">
    <span>Current password</span>
    <input type="password" name="current_password" required autocomplete="current-password">
  </label>
  <label class="field">
    <span>New password</span>
    <input type="password" name="password" required autocomplete="new-password" minlength="<?= (int) config('app.password_min_length', 10) ?>">
    <small class="hint">At least <?= (int) config('app.password_min_length', 10) ?> characters, with letters and numbers.</small>
  </label>
  <label class="field">
    <span>Repeat new password</span>
    <input type="password" name="password_confirm" required autocomplete="new-password">
  </label>
  <div class="actions"><button class="btn primary" type="submit">Save password</button></div>
</form>
