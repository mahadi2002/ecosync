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
$scope = SpaceScope::of($user, $pdo);
$service = new AlertService(new AlertRepository($pdo, $scope)); // CR-002: the user's own Spaces

// GET                 the alerts, newest first: ?limit=50, ?unread=1
// GET ?view=groups    grouped by kind and room: ?unread=1, ?type=, ?limit=20, ?offset=0
// GET ?view=group     the alerts of one group: ?type=, ?zone_id= (left out: no room), ?before= an alert id
// POST                marks read: {"ids": [1, 2]}, {"group": {"type", "zone_id", "latest_id"}} or {"all": true}
if (Request::method() === 'GET') {
    $number = static function (string $key, ?int $default): ?int {
        if (!isset($_GET[$key])) {
            return $default;
        }
        $value = filter_var($_GET[$key], FILTER_VALIDATE_INT);
        return $value !== false ? $value : throw new ValidationException("$key must be a whole number");
    };
    $unreadOnly = ($_GET['unread'] ?? '') === '1';
    $view = $_GET['view'] ?? '';
    if ($view === 'groups') {
        Response::ok($service->groups($unreadOnly, $_GET['type'] ?? null, $number('limit', 20) ?? 20, $number('offset', 0) ?? 0));
    }
    $group = $view === 'group'
        ? ['type' => $_GET['type'] ?? null, 'zone_id' => $number('zone_id', null), 'before' => $number('before', null)]
        : null;
    Response::ok($service->list($number('limit', 50) ?? 50, $unreadOnly, $user, $group));
}

// The demo account watches the building; it must not hide alerts from its owner (P50).
if (DemoAccountService::isDemo($user)) {
    throw new ForbiddenException('The demo account cannot mark alerts as read');
}

if ($scope->shared() !== null) {
    throw new ForbiddenException('Only the owner of this place marks its alerts as read');
}
Guard::requireCsrf();
$input = Request::json();
if (is_array($input['group'] ?? null)) {
    $group = $input['group'];
    Response::ok(['marked' => $service->markGroupRead($group['type'] ?? null, $group['zone_id'] ?? null, $group['latest_id'] ?? null, $user)]);
}
if (($input['all'] ?? false) === true) {
    $ids = null;
} elseif (isset($input['ids']) && is_array($input['ids']) && array_is_list($input['ids'])) {
    $ids = $input['ids'];
} else {
    throw new ValidationException('Send {"ids": [1, 2]}, {"group": {...}} or {"all": true}');
}
Response::ok(['marked' => $service->markRead($ids, $user)]);
