<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Gate;
use App\Core\HttpException;
use App\Core\View;

abstract class Controller
{
    protected function view(string $template, array $data = [], string $layout = 'layout'): void
    {
        echo View::render($template, $data, $layout);
    }

    protected function authorize(string $permission): void
    {
        Gate::authorize($permission);
    }

    protected function deny(): never
    {
        throw new HttpException(403);
    }

    protected function notFound(): never
    {
        throw new HttpException(404);
    }
}
