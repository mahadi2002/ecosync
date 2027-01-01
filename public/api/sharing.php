<?php
declare(strict_types=1);

use App\Database;
use App\Exceptions\ForbiddenException;
use App\Exceptions\ValidationException;
use App\Http\Guard;
use App\Http\Request;
use App\Http\Response;
use App\Http\Session;
use App\Repositories\LoginAttemptRepository;
use App\Repositories\PlaceShareRepository;
use App\Services\DemoAccountService;
use App\Services\LoginThrottle;
use App\Services\PlaceShareService;

// Sharing a place (CR-002, share.html). Users only; the demo account shares and joins nothing.
//   GET                                                       {places: own places with members and open invitations, shared: places of others}
//   POST   {action: "invite", site_id, can_switch, uses}      a new code, shown once: {code, days}. uses: 1, 5 or 50 people
//   POST   {action: "look" | "join", code}                    what an invitation is for; accept it (the pages then show that place)
//   POST   {action: "view", site_id | null}                   show a shared place on every page, or null: one's own places again
//   PUT    ?site_id=N&user_id=N {can_switch}                  the owner changes what a member may do
//   DELETE ?site_id=N&user_id=N | ?site_id=N&invite_id=N      the owner removes a member or an invitation; a member leaves
require __DIR__ . '/../../src/bootstrap.php';

Guard::method('GET', 'POST', 'PUT', 'DELETE');
$user = Guard::requireUserAccount(Guard::requireLogin());
$pdo = Database::connection();
$service = new PlaceShareService(new PlaceShareRepository($pdo), new LoginThrottle(new LoginAttemptRepository($pdo)));
$method = Request::method();
if ($method === 'GET') {
    Response::ok($service->overview($user));
}
Guard::requireCsrf();
if (DemoAccountService::isDemo($user)) {
    throw new ForbiddenException('The demo account cannot share or join a place. Sign up to have your own.');
}
if ($method === 'POST') {
    $input = Request::json();
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    switch ($input['action'] ?? null) {
        case 'invite':
            Response::created($service->invite($user, $input));
        case 'look':
            Response::ok($service->look($user, $input['code'] ?? null, $ip));
        case 'join':
            $joined = $service->join($user, $input['code'] ?? null, $ip);
            Session::view($joined['site_id']);
            Response::ok($joined);
        case 'view':
            $site = $input['site_id'] ?? null;
            if ($site !== null) {
                $service->assertShared($user, is_int($site) ? $site : throw new ValidationException('site_id must be a number or null'));
            }
            Session::view($site);
            Response::ok(['site_id' => $site]);
        default:
            throw new ValidationException('Unknown action');
    }
}
$siteId = Request::queryId('site_id');
if ($method === 'DELETE' && isset($_GET['invite_id'])) {
    $service->withdraw($user, $siteId, Request::queryId('invite_id'));
    Response::ok(['deleted' => true]);
}
$memberId = Request::queryId('user_id');
if ($method === 'PUT') {
    $service->setCanSwitch($user, $siteId, $memberId, Request::json()['can_switch'] ?? null);
    Response::ok(['saved' => true]);
}
$service->remove($user, $siteId, $memberId);
Response::ok(['deleted' => true]);
