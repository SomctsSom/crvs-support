<?php
declare(strict_types=1);

/**
 * Create the first System Administrator account.
 *
 *   php bin/install.php --username=sysadmin --name="System Administrator" [--email=...]
 *
 * Prints a temporary password, which must be changed at first sign-in.
 * Run database/schema.sql and database/seed.sql first.
 */

if (PHP_SAPI !== 'cli') {
    exit("Run from the command line.\n");
}
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Controllers\UserController;
use App\Core\Audit;
use App\Core\Database;

$opts = getopt('', ['username:', 'name:', 'email::', 'password::', 'password-stdin']);
$username = strtolower(trim((string) ($opts['username'] ?? '')));
$name = trim((string) ($opts['name'] ?? 'System Administrator'));
if (!preg_match('/^[a-z0-9._-]{3,60}$/', $username)) {
    fwrite(STDERR, "Usage: php bin/install.php --username=sysadmin --name=\"Full Name\" [--email=you@example.org]\n");
    exit(1);
}
try {
    Database::value('SELECT COUNT(*) FROM roles');
} catch (Throwable $e) {
    fwrite(STDERR, "Cannot reach the database or the schema is missing: " . $e->getMessage() . "\n");
    exit(1);
}
if (Database::value('SELECT id FROM users WHERE username = ?', [$username])) {
    fwrite(STDERR, "User '{$username}' already exists.\n");
    exit(1);
}
$password = array_key_exists('password-stdin', $opts)
    ? rtrim((string) fgets(STDIN), "\r\n")
    : ((string) ($opts['password'] ?? '') ?: UserController::tempPassword());
if (($error = \App\Core\Auth::validatePassword($password, ['username' => $username])) !== null) {
    fwrite(STDERR, $error . PHP_EOL);
    exit(1);
}
$ict = Database::value("SELECT id FROM departments WHERE code = 'ICT'");
$id = Database::insert('users', [
    'full_name'            => $name,
    'username'             => $username,
    'email'                => !empty($opts['email']) ? strtolower((string) $opts['email']) : null,
    'job_title'            => 'System Administrator',
    'password_hash'        => password_hash($password, PASSWORD_DEFAULT),
    'department_id'        => $ict ?: null,
    'must_change_password' => 1,
]);
Database::run("INSERT INTO user_roles (user_id, role_id) SELECT ?, id FROM roles WHERE code = 'super_admin'", [$id]);
Audit::log('user.create', 'user', $id, ['username' => $username, 'via' => 'bin/install.php'], null);

echo "Created System Administrator '{$username}'.\n";
echo "Temporary password: {$password}\n";
echo "Sign in and change it immediately.\n";
