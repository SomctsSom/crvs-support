<?php
declare(strict_types=1);

namespace App\Core;

final class ErrorHandler
{
    public static function handle(\Throwable $e): void
    {
        $status = $e instanceof HttpException ? $e->status : 500;
        if ($status >= 500) {
            $id = bin2hex(random_bytes(4));
            error_log(sprintf("[%s] [%s] %s: %s in %s:%d\n%s\n", date('c'), $id, get_class($e), $e->getMessage(), $e->getFile(), $e->getLine(), $e->getTraceAsString()), 3, STORAGE_DIR . '/logs/app.log');
        }
        if (!headers_sent()) {
            http_response_code($status);
        }
        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, $e->getMessage() . PHP_EOL);
            return;
        }
        $titles = [
            400 => 'The request could not be processed',
            403 => 'You do not have access to this page',
            404 => 'Page not found',
            405 => 'Method not allowed',
            419 => 'Your session expired',
            500 => 'Something went wrong',
        ];
        $title = $titles[$status] ?? 'Error';
        $message = $e instanceof HttpException && $e->getMessage() !== '' ? $e->getMessage() : match ($status) {
            403 => 'Your role does not include this action. Ask the System Administrator if you need it.',
            404 => 'The page or record does not exist, or you do not have access to it.',
            419 => 'The form was open too long. Go back, reload the page and try again.',
            500 => 'The error has been logged' . (isset($id) ? ' with reference ' . $id : '') . '. Try again, or report it to the System Administrator.',
            default => '',
        };
        $debug = config('app.debug') && $status >= 500 ? $e->getMessage() . ' (' . $e->getFile() . ':' . $e->getLine() . ')' : null;
        try {
            echo View::render('errors/error', compact('status', 'title', 'message', 'debug'), Auth::check() ? 'layout' : 'layout_plain');
        } catch (\Throwable) {
            echo '<h1>' . htmlspecialchars($title) . '</h1><p>' . htmlspecialchars($message) . '</p>';
        }
    }
}
