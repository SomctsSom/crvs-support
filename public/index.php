<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Router;
use App\Core\Session;

// Security headers
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self'; script-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'self'");
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
header('Cache-Control: no-store, private');
if (config('app.https')) {
    header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}

Session::start();

$router = new Router();
require APP_DIR . '/routes.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$router->dispatch($method === 'HEAD' ? 'GET' : $method, current_path());
