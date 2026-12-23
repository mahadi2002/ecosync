<?php
declare(strict_types=1);

require __DIR__ . '/../../src/bootstrap.php';

use App\Database;
use App\Exceptions\ForbiddenException;
use App\Exceptions\ValidationException;
use App\Http\Guard;
use App\Http\Request;
use App\Http\Response;
use App\Repositories\AlertRepository;
use App\Services\AlertService;
use App\Services\DemoAccountService;
use App\Services\SpaceScope;

Guard::method('GET', 'POST');
$user = Guard::requireLogin();
AlertService::assertMayAccess($user);

$pdo = Database::connection();
$service = new AlertService(new AlertRepository($pdo, SpaceScope::of($user, $pdo))); // CR-002: the user's own Spaces

if (Request::method() === 'GET') {
    $limit = 50;
    if (isset($_GET['limit'])) {
        $limit = filter_var($_GET['limit'], FILTER_VALIDATE_INT);
        if ($limit === false) {
            throw new ValidationException('limit must be a whole number');
        }
    }
    $unreadOnly = ($_GET['unread'] ?? '') === '1';
    Response::ok($service->list($limit, $unreadOnly, $user));
}

// The demo account watches the building; it must not hide alerts from its owner (P50).
if (DemoAccountService::isDemo($user)) {
    throw new ForbiddenException('The demo account cannot mark alerts as read');
}

// POST marks alerts read: {"ids": [1, 2]} or {"all": true}.
Guard::requireCsrf();
$input = Request::json();
if (($input['all'] ?? false) === true) {
    $ids = null;
} elseif (isset($input['ids']) && is_array($input['ids']) && array_is_list($input['ids'])) {
    $ids = $input['ids'];
} else {
    throw new ValidationException('Send {"ids": [1, 2]} or {"all": true}');
}
Response::ok(['marked' => $service->markRead($ids, $user)]);
