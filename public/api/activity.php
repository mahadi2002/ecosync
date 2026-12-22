<?php
declare(strict_types=1);

// GET ?since=<next_since>&limit=<1..200>: live activity feed, newest first (FR-15). Users: their own Spaces' devices (CR-002).
require __DIR__ . '/../../src/bootstrap.php';

use App\Http\Guard;
use App\Http\Response;
use App\Database;
use App\Repositories\ActivityRepository;
use App\Services\ActivityService;
use App\Services\SpaceScope;

Guard::method('GET');
$user = Guard::requireLogin();
Guard::requireUserAccount($user);
$pdo = Database::connection();

Response::ok((new ActivityService(new ActivityRepository($pdo, SpaceScope::of($user, $pdo))))->feed($_GET['since'] ?? null, $_GET['limit'] ?? null));
