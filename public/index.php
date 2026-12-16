<?php
declare(strict_types=1);

// Start page: the dashboard when logged in, the login page otherwise.
require __DIR__ . '/../src/bootstrap.php';

use App\Http\Guard;

$user = Guard::currentUser();
// dashboard.html comes with SCRUM-15. Until it is merged, login.html shows who is logged in.
$page = $user !== null && is_file(__DIR__ . '/dashboard.html') ? 'dashboard.html' : 'login.html';
header('Location: ' . $page);
