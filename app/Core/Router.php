<?php
declare(strict_types=1);

namespace App\Core;

final class Router
{
    /** @var array<int, array{method:string, regex:string, handler:array, public:bool, params:string[]}> */
    private array $routes = [];

    public function get(string $pattern, array $handler, bool $public = false): void
    {
        $this->add('GET', $pattern, $handler, $public);
    }

    public function post(string $pattern, array $handler, bool $public = false): void
    {
        $this->add('POST', $pattern, $handler, $public);
    }

    private function add(string $method, string $pattern, array $handler, bool $public): void
    {
        $params = [];
        $regex = preg_replace_callback('/\{(\w+)\}/', static function ($m) use (&$params) {
            $params[] = $m[1];
            return $m[1] === 'code' ? '([A-Za-z0-9]+)' : '(\d+)';
        }, $pattern);
        $this->routes[] = ['method' => $method, 'regex' => '#^' . $regex . '$#', 'handler' => $handler, 'public' => $public, 'params' => $params];
    }

    public function dispatch(string $method, string $path): void
    {
        $allowed = false;
        foreach ($this->routes as $r) {
            if (!preg_match($r['regex'], $path, $m)) {
                continue;
            }
            if ($r['method'] !== $method) {
                $allowed = true;
                continue;
            }
            if ($method === 'POST') {
                Csrf::verify();
            }
            if (!$r['public']) {
                if (!Auth::check()) {
                    if ($method === 'GET') {
                        $_SESSION['_intended'] = current_url();
                    }
                    redirect('/login');
                }
                $u = Auth::user();
                if ((int) $u['must_change_password'] === 1 && !in_array($path, ['/password', '/logout'], true)) {
                    flash('info', 'Set a new password before you continue.');
                    redirect('/password');
                }
            }
            array_shift($m);
            $args = [];
            foreach ($m as $i => $v) {
                $args[] = ($r['params'][$i] ?? '') === 'code' ? $v : (int) $v;
            }
            [$class, $action] = $r['handler'];
            (new $class())->$action(...$args);
            return;
        }
        throw new HttpException($allowed ? 405 : 404);
    }
}
