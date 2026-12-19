<?php
declare(strict_types=1);

define('BASE_DIR', dirname(__DIR__));
define('APP_DIR', __DIR__);
define('STORAGE_DIR', BASE_DIR . '/storage');

$configFile = BASE_DIR . '/config/config.php';
if (!is_file($configFile)) {
    http_response_code(500);
    exit('Configuration missing: copy config/config.example.php to config/config.php and edit it.');
}
$GLOBALS['__config'] = require $configFile;

// PSR-4 style autoloader for the App\ namespace
spl_autoload_register(static function (string $class): void {
    if (strncmp($class, 'App\\', 4) !== 0) {
        return;
    }
    $file = APP_DIR . '/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

require APP_DIR . '/helpers.php';

date_default_timezone_set((string) config('app.timezone', 'Africa/Mogadishu'));
mb_internal_encoding('UTF-8');

foreach (['logs', 'uploads'] as $dir) {
    if (!is_dir(STORAGE_DIR . '/' . $dir)) {
        @mkdir(STORAGE_DIR . '/' . $dir, 0750, true);
    }
}

error_reporting(E_ALL);
ini_set('display_errors', config('app.debug') ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', STORAGE_DIR . '/logs/php-error.log');

set_exception_handler(static function (Throwable $e): void {
    App\Core\ErrorHandler::handle($e);
});
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});
