<?php $flashes = take_flashes(); ?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e(($title ?? 'Sign in') . ' · ' . config('app.short_name', 'ICT DMS')) ?></title>
<link rel="stylesheet" href="<?= e(url('/assets/app.css')) ?>?v=20261014">
</head>
<body class="plain">
<main class="plain-wrap">
  <?php foreach ($flashes as $f): ?>
    <div class="flash flash-<?= e($f['type']) ?>" role="status"><?= e($f['message']) ?></div>
  <?php endforeach; ?>
  <?= $content ?>
</main>
</body>
</html>
