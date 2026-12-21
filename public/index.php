<?php
declare(strict_types=1);

// Start page: the dashboard when logged in; otherwise the landing page (home.html), served at / itself.
require __DIR__ . '/../src/bootstrap.php';

use App\Http\Guard;

if (Guard::currentUser() !== null) {
    header('Location: dashboard.html');
    exit;
}
header('Content-Type: text/html; charset=utf-8');
readfile(__DIR__ . '/home.html');
