<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Database;
use App\Core\Validator;

final class RoleController extends Controller
{
    public function index(): void
    {
        $this->authorize('admin.roles');
        $roles = Database::all(
            'SELECT r.*, (SELECT COUNT(*) FROM user_roles ur JOIN users u ON u.id = ur.user_id WHERE ur.role_id = r.id AND u.is_active = 1) AS users,
                    (SELECT COUNT(*) FROM role_permissions rp WHERE rp.role_id = r.id) AS grants
               FROM roles r ORDER BY r.id'
        );
        $this->view('admin/roles_index', ['title' => 'Roles and scopes', 'roles' => $roles]);
    }

    public function store(): void
    {
        $this->authorize('admin.roles');
        $v = new Validator($_POST);
        $v->required('name', 'Role name')->max('name', 100, 'Role name')->max('description', 255, 'Description');
        $code = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '_', input('name')), '_'));
        if ($code === '' || Database::value('SELECT id FROM roles WHERE code = ?', [$code])) {
            $v->add('name', 'A role with this name already exists.');
        }
        if ($v->fails()) {
            $v->failRedirect('/admin/roles');
        }
        $id = Database::insert('roles', ['code' => substr($code, 0, 40), 'name' => input('name'), 'description' => input('description') ?: null, 'is_system' => 0]);
        Audit::log('role.create', 'role', $id, ['code' => $code]);
        flash('success', 'Role created. Now choose its permissions and scopes.');
        redirect('/admin/roles/' . $id);
    }

    public function edit(int $id): void
    {
        $this->authorize('admin.roles');
        $role = Database::one('SELECT * FROM roles WHERE id = ?', [$id]) ?? $this->notFound();
        $perms = Database::all('SELECT * FROM permissions ORDER BY sort_order');
        $granted = [];
        foreach (Database::all('SELECT permission_id, scope FROM role_permissions WHERE role_id = ?', [$id]) as $g) {
            $granted[(int) $g['permission_id']][$g['scope']] = true;
        }
        $this->view('admin/role_form', ['title' => $role['name'], 'role' => $role, 'perms' => $perms, 'granted' => $granted, 'locked' => $role['code'] === 'super_admin']);
    }

    public function update(int $id): void
    {
        $this->authorize('admin.roles');
        $role = Database::one('SELECT * FROM roles WHERE id = ?', [$id]) ?? $this->notFound();
        if ($role['code'] === 'super_admin') {
            flash('error', 'The System Administrator role always has every permission.');
            redirect('/admin/roles/' . $id);
        }
        $name = input('name');
        if ($name === '' || mb_strlen($name) > 100) {
            flash('error', 'Give the role a name of up to 100 characters.');
            redirect('/admin/roles/' . $id);
        }
        $perms = Database::all('SELECT id, code, allowed_scopes FROM permissions');
        $sent = (array) ($_POST['grant'] ?? []);
        $rows = [];
        foreach ($perms as $p) {
            $allowed = explode(',', $p['allowed_scopes']);
            foreach ((array) ($sent[$p['id']] ?? []) as $scope) {
                if (in_array($scope, $allowed, true)) {
                    $rows[] = [(int) $p['id'], $scope, $p['code']];
                }
            }
        }
        $before = Database::all('SELECT p.code, rp.scope FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id WHERE rp.role_id = ?', [$id]);
        Database::transaction(function () use ($id, $rows, $name) {
            Database::update('roles', $id, ['name' => $name, 'description' => input('description') ?: null]);
            Database::run('DELETE FROM role_permissions WHERE role_id = ?', [$id]);
            foreach ($rows as [$pid, $scope]) {
                Database::insert('role_permissions', ['role_id' => $id, 'permission_id' => $pid, 'scope' => $scope]);
            }
        });
        Audit::log('role.update', 'role', $id, [
            'before' => array_map(static fn($r) => $r['code'] . ':' . $r['scope'], $before),
            'after'  => array_map(static fn($r) => $r[2] . ':' . $r[1], $rows),
        ]);
        flash('success', 'Permissions for ' . $name . ' saved. They apply at each user\'s next page load.');
        redirect('/admin/roles/' . $id);
    }
}
