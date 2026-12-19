<div class="page-head">
  <div><h1>Audit trail</h1><p class="lead">Sign-ins, failed sign-ins, record changes, approvals, downloads and administration actions. Entries cannot be edited or deleted from the application.</p></div>
</div>
<form class="filters" method="get" action="<?= e(url('/admin/audit')) ?>">
  <label class="field"><span>User</span><select name="user_id"><?= options($users, query('user_id'), 'Anyone') ?></select></label>
  <label class="field"><span>Action starts with</span><input type="text" name="action" value="<?= e(query('action')) ?>" placeholder="e.g. login, change."></label>
  <label class="field"><span>Record type</span><select name="entity"><?= options(array_combine($entities, $entities) ?: [], query('entity'), 'Any') ?></select></label>
  <label class="field"><span>Record ID</span><input type="text" name="entity_id" value="<?= e(query('entity_id')) ?>" inputmode="numeric"></label>
  <label class="field"><span>From</span><input type="date" name="from" value="<?= e(query('from')) ?>"></label>
  <label class="field"><span>To</span><input type="date" name="to" value="<?= e(query('to')) ?>"></label>
  <button class="btn" type="submit">Filter</button>
</form>
<div class="card flush">
  <div class="table-wrap">
  <table class="data">
    <thead><tr><th>Time</th><th>User</th><th>Action</th><th>Record</th><th>Details</th><th>IP</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $a): ?>
      <tr>
        <td class="nowrap small"><?= e(fmt_dt($a['created_at'])) ?></td>
        <td><?= e($a['full_name'] ?? '—') ?></td>
        <td class="mono"><?= e($a['action']) ?></td>
        <td class="small"><?= e(trim(($a['entity_type'] ?? '') . ' ' . ($a['entity_id'] ?? ''))) ?></td>
        <td class="small mono"><?= e(str_limit($a['details'], 160)) ?></td>
        <td class="small mono"><?= e($a['ip_address']) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="6" class="empty">No entries match.</td></tr><?php endif; ?>
    </tbody>
  </table>
  </div>
  <?= $pager->links() ?>
</div>
