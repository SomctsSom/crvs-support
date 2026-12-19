<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Paginator;
use App\Core\Validator;
use App\Repositories\Lookups;

final class UserController extends Controller
{
    public function index(): void
    {
        $this->authorize('admin.users');
        $where = ['1 = 1'];
        $params = [];
        if (query('q') !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], query('q')) . '%';
            $where[] = '(u.full_name LIKE ? OR u.username LIKE ? OR u.email LIKE ?)';
            array_push($params, $like, $like, $like);
        }
        if (query('role_id') !== '') {
            $where[] = 'u.id IN (SELECT user_id FROM user_roles WHERE role_id = ?)';
            $params[] = (int) query('role_id');
        }
        if (query('unit_id') !== '') {
            $where[] = 'u.unit_id = ?';
            $params[] = (int) query('unit_id');
        }
        if (query('active') !== '') {
            $where[] = 'u.is_active = ?';
            $params[] = query('active') === '1' ? 1 : 0;
        }
        $w = ' WHERE ' . implode(' AND ', $where);
        $pager = new Paginator((int) Database::value('SELECT COUNT(*) FROM users u' . $w, $params), 30);
        $rows = Database::all(
            'SELECT u.*, un.name AS unit_name, d.name AS district_name, dep.name AS department_name,
                    (SELECT GROUP_CONCAT(r.name ORDER BY r.id SEPARATOR ", ") FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = u.id) AS role_names
               FROM users u LEFT JOIN units un ON un.id = u.unit_id LEFT JOIN districts d ON d.id = u.district_id LEFT JOIN departments dep ON dep.id = u.department_id'
            . $w . ' ORDER BY u.is_active DESC, u.full_name' . $pager->sql(),
            $params
        );
        $this->view('admin/users_index', ['title' => 'Users', 'rows' => $rows, 'pager' => $pager, 'roles' => Lookups::roles(), 'units' => Lookups::units()]);
    }

    public function create(): void
    {
        $this->authorize('admin.users');
        $this->form(null, []);
    }

    public function edit(int $id): void
    {
        $this->authorize('admin.users');
        $user = Database::one('SELECT * FROM users WHERE id = ?', [$id]) ?? $this->notFound();
        $this->form($user, array_map('intval', Database::column('SELECT role_id FROM user_roles WHERE user_id = ?', [$id])));
    }

    private function form(?array $user, array $userRoles): void
    {
        $this->view('admin/user_form', [
            'title'       => $user ? 'Edit ' . $user['full_name'] : 'New user',
            'user'        => $user,
            'userRoles'   => $userRoles,
            'roles'       => Database::all('SELECT * FROM roles ORDER BY id'),
            'departments' => Lookups::departments(false),
            'units'       => Lookups::units(false),
            'districts'   => Lookups::districts(false),
            'grantSuper'  => Auth::hasRole('super_admin'),
        ]);
    }

    public function store(): void
    {
        $this->authorize('admin.users');
        $data = $this->validated(null, '/admin/users/new');
        $roles = $this->rolesFromInput([]);
        $temp = self::tempPassword();
        $id = Database::transaction(function () use ($data, $roles, $temp) {
            $data['password_hash'] = password_hash($temp, PASSWORD_DEFAULT);
            $data['must_change_password'] = 1;
            $id = Database::insert('users', $data);
            foreach ($roles as $r) {
                Database::insert('user_roles', ['user_id' => $id, 'role_id' => $r]);
            }
            return $id;
        });
        Audit::log('user.create', 'user', $id, ['username' => $data['username'], 'roles' => $roles]);
        flash('success', 'User created. Temporary password for ' . $data['username'] . ': ' . $temp . ' — give it to them securely. They must change it at first sign-in.');
        redirect('/admin/users/' . $id);
    }

    public function update(int $id): void
    {
        $this->authorize('admin.users');
        $before = Database::one('SELECT * FROM users WHERE id = ?', [$id]) ?? $this->notFound();
        $data = $this->validated($id, '/admin/users/' . $id);
        if ($id === uid() && !$data['is_active']) {
            flash('error', 'You cannot deactivate your own account.');
            redirect('/admin/users/' . $id);
        }
        $oldRoles = array_map('intval', Database::column('SELECT role_id FROM user_roles WHERE user_id = ?', [$id]));
        $roles = $this->rolesFromInput($oldRoles);
        $superId = (int) Database::value("SELECT id FROM roles WHERE code = 'super_admin'");
        if ($id === uid() && in_array($superId, $oldRoles, true) && !in_array($superId, $roles, true)) {
            flash('error', 'You cannot remove the System Administrator role from yourself.');
            redirect('/admin/users/' . $id);
        }
        Database::transaction(function () use ($id, $data, $roles) {
            Database::update('users', $id, $data);
            Database::run('DELETE FROM user_roles WHERE user_id = ?', [$id]);
            foreach ($roles as $r) {
                Database::insert('user_roles', ['user_id' => $id, 'role_id' => $r]);
            }
        });
        Audit::log('user.update', 'user', $id, ['changed' => Audit::diff($before, $data), 'roles_before' => $oldRoles, 'roles_after' => $roles]);
        flash('success', 'User saved.');
        redirect('/admin/users/' . $id);
    }

    public function resetPassword(int $id): void
    {
        $this->authorize('admin.users');
        $u = Database::one('SELECT id, username FROM users WHERE id = ?', [$id]) ?? $this->notFound();
        $temp = self::tempPassword();
        Database::run('UPDATE users SET password_hash = ?, must_change_password = 1, failed_logins = 0, locked_until = NULL WHERE id = ?', [password_hash($temp, PASSWORD_DEFAULT), $id]);
        Audit::log('user.password_reset', 'user', $id);
        flash('success', 'New temporary password for ' . $u['username'] . ': ' . $temp . ' — they must change it at next sign-in.');
        redirect('/admin/users/' . $id);
    }

    public function unlock(int $id): void
    {
        $this->authorize('admin.users');
        Database::run('UPDATE users SET failed_logins = 0, locked_until = NULL WHERE id = ?', [$id]);
        Audit::log('user.unlock', 'user', $id);
        flash('success', 'Account unlocked.');
        redirect('/admin/users/' . $id);
    }

    private function validated(?int $id, string $back): array
    {
        $v = new Validator($_POST);
        $v->required('full_name', 'Full name')->max('full_name', 150, 'Full name')
          ->required('username', 'Username')->max('username', 60, 'Username')
          ->max('email', 150, 'Email')->max('phone', 40, 'Phone')->max('job_title', 120, 'Job title')
          ->exists('department_id', 'departments', 'department')
          ->exists('unit_id', 'units', 'unit')
          ->exists('district_id', 'districts', 'district');
        $username = strtolower(input('username'));
        if ($username !== '' && !preg_match('/^[a-z0-9._-]{3,60}$/', $username)) {
            $v->add('username', 'Use 3–60 lowercase letters, numbers, dots, dashes or underscores.');
        }
        if ($username !== '' && Database::value('SELECT id FROM users WHERE username = ? AND id <> ?', [$username, $id ?? 0])) {
            $v->add('username', 'This username is already taken.');
        }
        $email = strtolower(input('email'));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $v->add('email', 'Enter a valid email address.');
        } elseif ($email !== '' && Database::value('SELECT id FROM users WHERE email = ? AND id <> ?', [$email, $id ?? 0])) {
            $v->add('email', 'Another user already has this email.');
        }
        if (empty($_POST['roles']) || !is_array($_POST['roles'])) {
            $v->add('roles', 'Give the user at least one role.');
        }
        if ($v->fails()) {
            $v->failRedirect($back);
        }
        return [
            'full_name'     => input('full_name'),
            'username'      => $username,
            'email'         => $email ?: null,
            'phone'         => input('phone') ?: null,
            'job_title'     => input('job_title') ?: null,
            'department_id' => input_int('department_id'),
            'unit_id'       => input_int('unit_id'),
            'district_id'   => input_int('district_id'),
            'is_active'     => input('is_active') === '1' ? 1 : 0,
        ];
    }

    /** Selected role ids; only a System Administrator may grant or remove that role. */
    private function rolesFromInput(array $current): array
    {
        $valid = array_map('intval', Database::column('SELECT id FROM roles'));
        $superId = (int) Database::value("SELECT id FROM roles WHERE code = 'super_admin'");
        $roles = array_values(array_intersect($valid, array_map('intval', (array) ($_POST['roles'] ?? []))));
        if (!Auth::hasRole('super_admin')) {
            $roles = array_values(array_diff($roles, [$superId]));
            if (in_array($superId, $current, true)) {
                $roles[] = $superId;
            }
        }
        return array_values(array_unique($roles));
    }

    public static function tempPassword(): string
    {
        $alphabet = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ';
        $digits = '23456789';
        $p = '';
        for ($i = 0; $i < 9; $i++) {
            $p .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        for ($i = 0; $i < 3; $i++) {
            $p .= $digits[random_int(0, strlen($digits) - 1)];
        }
        return str_shuffle($p);
    }
}
