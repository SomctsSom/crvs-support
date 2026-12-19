<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Database;

final class AuthController extends Controller
{
    public function loginForm(): void
    {
        if (Auth::check()) {
            redirect('/');
        }
        $this->view('auth/login', ['title' => 'Sign in'], 'layout_plain');
    }

    public function login(): void
    {
        $username = input('username');
        $password = (string) ($_POST['password'] ?? '');
        if ($username === '' || $password === '') {
            flash('error', 'Enter your username and password.');
            remember_input(['username' => $username]);
            redirect('/login');
        }
        $error = Auth::attempt($username, $password);
        if ($error !== null) {
            flash('error', $error);
            remember_input(['username' => $username]);
            redirect('/login');
        }
        $to = $_SESSION['_intended'] ?? null;
        unset($_SESSION['_intended']);
        $base = rtrim((string) config('app.base_path', ''), '/');
        if (is_string($to) && str_starts_with($to, $base . '/') && !str_starts_with($to, '//')) {
            header('Location: ' . $to, true, 303);
            exit;
        }
        redirect('/');
    }

    public function logout(): void
    {
        Auth::logout();
        session_start();
        session_regenerate_id(true);
        flash('info', 'You have signed out.');
        redirect('/login');
    }

    public function passwordForm(): void
    {
        $this->view('auth/password', ['title' => 'Change password', 'forced' => (int) auth_user()['must_change_password'] === 1]);
    }

    public function changePassword(): void
    {
        $u = auth_user();
        $current = (string) ($_POST['current_password'] ?? '');
        $new = (string) ($_POST['password'] ?? '');
        $confirm = (string) ($_POST['password_confirm'] ?? '');
        $hash = (string) Database::value('SELECT password_hash FROM users WHERE id = ?', [$u['id']]);
        $error = null;
        if (!password_verify($current, $hash)) {
            $error = 'Your current password is incorrect.';
        } elseif ($new !== $confirm) {
            $error = 'The new passwords do not match.';
        } elseif (password_verify($new, $hash)) {
            $error = 'Choose a password different from your current one.';
        } else {
            $error = Auth::validatePassword($new, $u);
        }
        if ($error) {
            flash('error', $error);
            redirect('/password');
        }
        Database::run('UPDATE users SET password_hash = ?, must_change_password = 0, password_changed_at = NOW() WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $u['id']]);
        Audit::log('password.changed', 'user', (int) $u['id']);
        flash('success', 'Your password has been changed.');
        redirect('/');
    }
}
