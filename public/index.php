<?php
declare(strict_types=1);

// Start page: the dashboard when logged in (the Users page for the Super Admin and Admins, CR-002); otherwise
// the landing page (home.html), served at / itself.
require __DIR__ . '/../src/bootstrap.php';

use App\Http\Guard;

$user = Guard::currentUser();
if ($user !== null) {
    header('Location: ' . ($user->isAccountManager() ? 'users.html' : 'dashboard.html'));
    exit;
}
header('Content-Type: text/html; charset=utf-8');
readfile(__DIR__ . '/home.html');
