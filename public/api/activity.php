<?php
declare(strict_types=1);

// GET ?since=<next_since>&limit=<1..200>: live activity feed, newest first (FR-15). SA, AO.
require __DIR__ . '/../../src/bootstrap.php';

use App\Http\Guard;
use App\Http\Response;
use App\Models\User;
use App\Services\ActivityService;

Guard::method('GET');
$user = Guard::requireLogin();
Guard::requireRole($user, User::SUPER_ADMIN, User::ADMIN);

Response::ok((new ActivityService())->feed($_GET['since'] ?? null, $_GET['limit'] ?? null));
