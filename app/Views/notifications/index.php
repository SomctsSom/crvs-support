<div class="page-head">
  <div><h1>Notifications</h1><p class="lead">Assignments, approvals, replies and returned items that need you.</p></div>
  <form method="post" action="<?= e(url('/notifications/read-all')) ?>"><?= csrf_field() ?><button class="btn" type="submit">Mark all as read</button></form>
</div>
<div class="card flush">
  <?php if (!$rows): ?><p class="empty">No notifications.</p><?php else: ?>
  <table class="data">
    <tbody>
    <?php foreach ($rows as $n): ?>
      <tr>
        <td><?= $n['is_read'] ? '' : '<span class="badge tone-info">New</span>' ?></td>
        <td><a href="<?= e(url('/notifications/' . $n['id'])) ?>"><?= $n['is_read'] ? e($n['title']) : '<strong>' . e($n['title']) . '</strong>' ?></a><?php if ($n['body']): ?><div class="sub"><?= e($n['body']) ?></div><?php endif; ?></td>
        <td class="nowrap small muted"><?= e(fmt_dt($n['created_at'])) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
  <?= $pager->links() ?>
</div>
