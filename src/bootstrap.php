<?php
declare(strict_types=1);

// First line of every API file: autoload, .env, error handler, session.

use App\Env;
use App\Exceptions\HttpException;
use App\Exceptions\TooManyRequestsException;
use App\Http\Response;
use App\Http\Session;

// Own PSR-4 autoloader, so the app runs without "composer install".
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, 4)) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

Env::load(dirname(__DIR__) . '/.env');
date_default_timezone_set('Asia/Dhaka');

error_reporting(E_ALL);
ini_set('display_errors', PHP_SAPI === 'cli' ? '1' : '0');
ini_set('log_errors', '1');

if (PHP_SAPI !== 'cli') {
    // A warning becomes an exception, so it cannot print HTML into a JSON answer.
    set_error_handler(static function (int $level, string $message, string $file, int $line): bool {
        if (!(error_reporting() & $level)) {
            return false;
        }
        throw new ErrorException($message, 0, $level, $file, $line);
    });

    set_exception_handler(static function (Throwable $e): void {
        if ($e instanceof TooManyRequestsException) {
            header('Retry-After: ' . $e->retryAfter);
        }
        if ($e instanceof HttpException) {
            Response::error($e->status, $e->getMessage());
        }
        // Details go to the PHP error log. The client sees them only with APP_DEBUG=1.
        error_log((string) $e);
        Response::error(500, Env::get('APP_DEBUG') === '1' ? $e->getMessage() : 'Something went wrong on the server');
    });

    // Public endpoints (ECOSYNC_NO_SESSION, set before this file is required) never start a session: no cookie, and the
    // answer can be cached. A visitor without our cookie gets none either until something needs one (the form token or
    // a sign-in, see Session): each would be a file kept for a week.
    if (!defined('ECOSYNC_NO_SESSION') && isset($_COOKIE[Session::NAME])) {
        Session::start();
    }
}
