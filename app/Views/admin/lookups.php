<?php
$weekdays = [6 => 'Saturday', 7 => 'Sunday', 1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday'];
$activeSel = static fn($v) => '<select name="active" aria-label="Active">' . options(['1' => 'Active', '0' => 'Inactive'], (string) $v) . '</select>';
?>
<div class="page-head">
  <div><h1>Lists and settings</h1><p class="lead">Departments, ICT units, districts, ticket categories, SLA targets and general settings.</p></div>
</div>
<nav class="tabs" aria-label="Lists">
  <?php foreach ($tabs as $k => $l): ?><a class="<?= $tab === $k ? 'active' : '' ?>" href="<?= e(url('/admin/lookups', ['tab' => $k])) ?>"><?= e($l) ?></a><?php endforeach; ?>
</nav>

<?php if ($tab === 'settings'): $workDays = explode(',', (string) ($rows['working_days'] ?? '')); ?>
  <form method="post" action="<?= e(url('/admin/lookups')) ?>" class="card narrow stack">
    <?= csrf_field() ?><input type="hidden" name="type" value="settings">
    <label class="field"><span>Organisation name</span><input type="text" name="org_name" maxlength="200" value="<?= e($rows['org_name'] ?? '') ?>"></label>
    <label class="field"><span>Department name</span><input type="text" name="department_name" maxlength="200" value="<?= e($rows['department_name'] ?? '') ?>"></label>
    <label class="field"><span>Close resolved tickets automatically after (days)</span><input type="number" name="auto_close_days" min="1" max="30" value="<?= e($rows['auto_close_days'] ?? '3') ?>"></label>
    <label class="field"><span>Daily plan expected by (EAT)</span><input type="time" name="daily_plan_cutoff" value="<?= e($rows['daily_plan_cutoff'] ?? '10:00') ?>"></label>
    <fieldset><legend>Working days (used for daily report compliance)</legend>
      <div class="actions"><?php foreach ($weekdays as $n => $d): ?><label class="checkbox"><input type="checkbox" name="working_days[]" value="<?= $n ?>"<?= checked(in_array((string) $n, $workDays, true)) ?>> <?= e($d) ?></label><?php endforeach; ?></div>
    </fieldset>
    <div class="actions"><button class="btn primary" type="submit">Save settings</button></div>
  </form>

<?php elseif ($tab === 'sla'): ?>
  <div class="card flush"><div class="table-wrap"><table class="data">
    <thead><tr><th>Priority</th><th>Name</th><th>Respond within (hours)</th><th>Resolve within (hours)</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): $fid = 'sla-' . $r['priority']; ?>
      <tr>
        <td><?= badge('priority', $r['priority']) ?><form id="<?= e($fid) ?>" method="post" action="<?= e(url('/admin/lookups')) ?>"><?= csrf_field() ?><input type="hidden" name="type" value="sla"><input type="hidden" name="priority" value="<?= e($r['priority']) ?>"></form></td>
        <td><input form="<?= e($fid) ?>" type="text" name="name" maxlength="40" value="<?= e($r['name']) ?>"></td>
        <td><input form="<?= e($fid) ?>" type="number" name="response_hours" min="0.25" step="0.25" value="<?= e((float) $r['response_hours']) ?>"></td>
        <td><input form="<?= e($fid) ?>" type="number" name="resolve_hours" min="0.25" step="0.25" value="<?= e((float) $r['resolve_hours']) ?>"></td>
        <td><button form="<?= e($fid) ?>" class="btn small" type="submit">Save</button></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div></div>

<?php else:
  $cols = match ($tab) {
      'departments' => ['name' => 'Name', 'code' => 'Code', 'is_ict' => 'ICT?', 'active' => 'Status'],
      'units'       => ['department_id' => 'Department', 'name' => 'Name', 'code' => 'Code', 'head_user_id' => 'Unit head', 'active' => 'Status'],
      'districts'   => ['state' => 'State / region', 'name' => 'District / office', 'code' => 'Code', 'active' => 'Status'],
      'categories'  => ['kind' => 'Type', 'name' => 'Name', 'default_unit_id' => 'Default unit', 'default_priority' => 'Default priority', 'sort_order' => 'Order', 'active' => 'Status'],
  };
  $cell = static function (string $col, array $r, string $form) use ($departments, $unitList, $users, $activeSel): string {
      $v = $r[$col] ?? '';
      $a = ' form="' . e($form) . '"';
      return match ($col) {
          'active'           => str_replace('<select ', '<select' . $a . ' ', $activeSel($v === '' ? '1' : $v)),
          'is_ict'           => '<select' . $a . ' name="is_ict" aria-label="ICT">' . options(['0' => 'No', '1' => 'Yes'], (string) ($v === '' ? '0' : $v)) . '</select>',
          'department_id'    => '<select' . $a . ' name="department_id" aria-label="Department">' . options($departments, $v, 'Choose') . '</select>',
          'head_user_id'     => '<select' . $a . ' name="head_user_id" aria-label="Unit head">' . options($users, $v, 'None') . '</select>',
          'default_unit_id'  => '<select' . $a . ' name="default_unit_id" aria-label="Default unit">' . options($unitList, $v, 'None') . '</select>',
          'kind'             => '<select' . $a . ' name="kind" aria-label="Type">' . options(label_map('kind'), $v ?: 'incident') . '</select>',
          'default_priority' => '<select' . $a . ' name="default_priority" aria-label="Priority">' . options(label_map('priority'), $v ?: 'P3') . '</select>',
          'sort_order'       => '<input' . $a . ' type="number" name="sort_order" value="' . e($v === '' ? '0' : $v) . '" aria-label="Order">',
          default            => '<input' . $a . ' type="text" name="' . e($col) . '" value="' . e($v) . '" maxlength="120" aria-label="' . e($col) . '">',
      };
  };
?>
  <div class="card flush"><div class="table-wrap"><table class="data">
    <thead><tr><?php foreach ($cols as $l): ?><th><?= e($l) ?></th><?php endforeach; ?><th></th></tr></thead>
    <tbody>
    <?php foreach (array_merge($rows, [[]]) as $i => $r): $fid = $tab . '-' . ($r['id'] ?? 'new'); ?>
      <tr>
        <?php foreach (array_keys($cols) as $j => $col): ?>
          <td><?php if ($j === 0): ?><form id="<?= e($fid) ?>" method="post" action="<?= e(url('/admin/lookups')) ?>"><?= csrf_field() ?><input type="hidden" name="type" value="<?= e($tab) ?>"><?php if (!empty($r['id'])): ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><?php endif; ?></form><?php endif; ?><?= $cell($col, $r, $fid) ?></td>
        <?php endforeach; ?>
        <td><button form="<?= e($fid) ?>" class="btn small<?= empty($r['id']) ? ' primary' : '' ?>" type="submit"><?= empty($r['id']) ? 'Add' : 'Save' ?></button></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div></div>
  <p class="muted small">The last row adds a new entry. Records are made inactive rather than deleted so history stays complete.</p>
<?php endif; ?>
