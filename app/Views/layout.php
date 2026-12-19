<?php
use App\Core\Notifier;

$u = auth_user();
$unread = $u ? Notifier::unreadCount((int) $u['id']) : 0;
$flashes = take_flashes();
$appName = (string) config('app.name');
$path = current_path();
$workActive = str_starts_with($path, '/daily') || str_starts_with($path, '/changes') || str_starts_with($path, '/tasks') || str_starts_with($path, '/sprints');
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e(($title ?? 'Dashboard') . ' · ' . config('app.short_name', 'CRVS Support')) ?></title>
<link rel="stylesheet" href="<?= e(url('/assets/app.css')) ?>?v=20261219">
<script src="<?= e(url('/assets/app.js')) ?>?v=20261219" defer></script>
</head>
<body>
<a class="skip" href="#main">Skip to content</a>
<div class="shell">
  <header class="site-header">
    <div class="topbar">
      <a class="brand" href="<?= e(url('/')) ?>">
        <span class="brand-mark" aria-hidden="true">CRVS</span>
        <span class="brand-text"><strong>Support &amp; ICT services</strong><small><?= e(setting('department_name', 'ICT Department')) ?></small></span>
      </a>
      <div class="topbar-user">
        <a class="notif<?= $unread ? ' has' : '' ?>" href="<?= e(url('/notifications')) ?>">Notifications<?php if ($unread): ?> <span class="count"><?= $unread ?></span><?php endif; ?></a>
        <details class="user-menu">
          <summary><?= e($u['full_name'] ?? '') ?></summary>
          <div class="user-menu-panel">
            <p><strong><?= e($u['full_name'] ?? '') ?></strong><br><span class="muted"><?= e(implode(', ', $u['roles'] ?? [])) ?></span>
              <?php if (!empty($u['unit_name'])): ?><br><span class="muted"><?= e($u['unit_name']) ?></span><?php endif; ?>
              <?php if (!empty($u['district_name'])): ?><br><span class="muted"><?= e($u['district_name']) ?></span><?php endif; ?></p>
            <a href="<?= e(url('/password')) ?>">Change password</a>
            <form method="post" action="<?= e(url('/logout')) ?>"><?= csrf_field() ?><button type="submit" class="link">Sign out</button></form>
          </div>
        </details>
      </div>
    </div>
    <nav class="primary-nav" aria-label="Main navigation">
      <?php if (can('dashboard.personal')): ?>
        <a class="nav-link<?= $path === '/' ? ' active' : '' ?>" href="<?= e(url('/')) ?>"<?= $path === '/' ? ' aria-current="page"' : '' ?>>My dashboard</a>
      <?php endif; ?>
      <?php if (can('dashboard.executive')): ?>
        <a class="nav-link<?= nav_active('/executive') ?>" href="<?= e(url('/executive')) ?>">Executive overview</a>
      <?php endif; ?>
      <?php if (can('tickets.create') || can('tickets.view')): ?>
        <details class="nav-menu">
          <summary class="nav-link<?= nav_active('/tickets') ?>">Support <span class="chevron" aria-hidden="true">⌄</span></summary>
          <div class="nav-panel">
            <?php if (can('tickets.view')): ?><a href="<?= e(url('/tickets')) ?>">All tickets</a><?php endif; ?>
            <?php if (can('tickets.create')): ?>
              <a href="<?= e(url('/tickets/new', ['kind' => 'incident'])) ?>">Report an issue</a>
              <a href="<?= e(url('/tickets/new', ['kind' => 'service_request'])) ?>">Request a service</a>
            <?php endif; ?>
          </div>
        </details>
      <?php endif; ?>
      <?php if (can('tasks.view')): ?>
        <a class="nav-link<?= nav_active('/board') ?>" href="<?= e(url('/board')) ?>">Sprint board</a>
      <?php endif; ?>
      <?php if (can('changes.view') || can('daily.submit') || can('daily.view') || can('tasks.view')): ?>
        <details class="nav-menu">
          <summary class="nav-link<?= $workActive ? ' active' : '' ?>">ICT work <span class="chevron" aria-hidden="true">⌄</span></summary>
          <div class="nav-panel">
            <?php if (can('tasks.view')): ?>
              <a href="<?= e(url('/board')) ?>">Sprint board</a>
              <a href="<?= e(url('/sprints')) ?>">Sprints &amp; backlog</a>
              <a href="<?= e(url('/tasks')) ?>">Task list</a>
            <?php endif; ?>
            <?php if (can('daily.submit')): ?><a href="<?= e(url('/daily')) ?>">My day</a><?php endif; ?>
            <?php if (can('daily.review') || (can('daily.view') && array_diff(\App\Core\Gate::scopes('daily.view'), ['own']))): ?><a href="<?= e(url('/daily/team')) ?>">Team daily reports</a><?php endif; ?>
            <?php if (can('changes.view')): ?><a href="<?= e(url('/changes')) ?>">Change logsheet</a><?php endif; ?>
          </div>
        </details>
      <?php endif; ?>
      <?php if (can('reports.view')): ?><a class="nav-link<?= nav_active('/reports') ?>" href="<?= e(url('/reports')) ?>">Reports</a><?php endif; ?>
      <?php if (can('admin.users') || can('admin.roles') || can('admin.reports') || can('admin.lookups') || can('audit.view')): ?>
        <details class="nav-menu nav-admin">
          <summary class="nav-link<?= nav_active('/admin') ?>">Administration <span class="chevron" aria-hidden="true">⌄</span></summary>
          <div class="nav-panel">
            <?php if (can('admin.users')): ?><a href="<?= e(url('/admin/users')) ?>">Users</a><?php endif; ?>
            <?php if (can('admin.roles')): ?><a href="<?= e(url('/admin/roles')) ?>">Roles and scopes</a><?php endif; ?>
            <?php if (can('admin.reports')): ?><a href="<?= e(url('/admin/report-access')) ?>">Report access</a><?php endif; ?>
            <?php if (can('admin.lookups')): ?><a href="<?= e(url('/admin/lookups')) ?>">Lists and settings</a><?php endif; ?>
            <?php if (can('audit.view')): ?><a href="<?= e(url('/admin/audit')) ?>">Audit trail</a><?php endif; ?>
          </div>
        </details>
      <?php endif; ?>
    </nav>
  </header>
  <div class="main-col">
    <main id="main" class="content">
      <?php foreach ($flashes as $f): ?><div class="flash flash-<?= e($f['type']) ?>" role="status"><?= e($f['message']) ?></div><?php endforeach; ?>
      <?= $content ?>
    </main>
    <footer class="footer"><?= e($appName) ?> · <?= e(setting('org_name', '')) ?> · Times in EAT (UTC+3)</footer>
  </div>
</div>
</body>
</html>
