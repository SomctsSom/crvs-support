<section class="card narrow error-card">
  <p class="eyebrow">Error <?= (int) $status ?></p>
  <h1><?= e($title) ?></h1>
  <p><?= e($message) ?></p>
  <?php if (!empty($debug)): ?><pre class="debug"><?= e($debug) ?></pre><?php endif; ?>
  <p><a class="btn" href="<?= e(url('/')) ?>">Go to the dashboard</a></p>
</section>
