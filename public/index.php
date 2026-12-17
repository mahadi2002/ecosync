<?php
declare(strict_types=1);

// Start page: the dashboard when logged in, the login page otherwise.
require __DIR__ . '/../src/bootstrap.php';

use App\Http\Guard;

$user = Guard::currentUser();
$page = $user !== null ? 'dashboard.html' : 'login.html';
header('Location: ' . $page);
