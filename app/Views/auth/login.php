<section class="login-card">
  <div class="login-head">
    <span class="brand-mark" aria-hidden="true">ICT</span>
    <div>
      <h1><?= e(config('app.name')) ?></h1>
      <p class="muted"><?= e(setting('org_name', '')) ?> · <?= e(setting('department_name', '')) ?></p>
    </div>
  </div>
  <form method="post" action="<?= e(url('/login')) ?>" class="stack" autocomplete="on">
    <?= csrf_field() ?>
    <label class="field">
      <span>Username</span>
      <input type="text" name="username" value="<?= e(old('username')) ?>" required autofocus autocomplete="username" maxlength="60">
    </label>
    <label class="field">
      <span>Password</span>
      <input type="password" name="password" required autocomplete="current-password">
    </label>
    <button class="btn primary block" type="submit">Sign in</button>
  </form>
  <p class="muted small">Authorised CRVS staff only. Sign-ins are recorded. Forgot your password? Contact the Service Desk.</p>
</section>
