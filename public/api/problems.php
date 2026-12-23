<?php
declare(strict_types=1);

// "Report a problem" (CR-002). Writes need the CSRF token.
//   A User:      GET   their own reports, newest first, with any reply.
//                GET   ?view=news: {unread}, how many were answered since the User last looked.
//                PATCH {read: true}: the User has seen the answers.
//                POST  {subject (1-120), message (1-2000)}: a new report. At most 5 an hour; not the demo account.
//   A manager:   GET   ?status=OPEN|RESOLVED|ALL: the reports they handle (the Super Admin: all; an Admin: Users').
//                PATCH ?id=N {status?: OPEN|RESOLVED, reply?}: resolve, reopen or reply. Each is in the audit trail.
require __DIR__ . '/../../src/bootstrap.php';

use App\Database;
use App\Http\Guard;
use App\Http\Request;
use App\Http\Response;
use App\Repositories\AccountEventRepository;
use App\Repositories\ProblemReportRepository;
use App\Services\ProblemReportService;

Guard::method('GET', 'POST', 'PATCH');
$user = Guard::requireLogin();
$pdo = Database::connection();
$service = new ProblemReportService(new ProblemReportRepository($pdo), new AccountEventRepository($pdo));
$method = Request::method();

if ($method === 'GET' && ($_GET['view'] ?? '') === 'news') {
    Response::ok(['unread' => $service->countUnread($user)]);
}
if ($method === 'GET') {
    Response::ok($user->isAccountManager() ? $service->list($user, $_GET['status'] ?? null) : $service->mine($user));
}
Guard::requireCsrf();
if ($method === 'POST') {
    Response::created($service->create(Request::json(), $user));
}
if (!$user->isAccountManager() && !isset($_GET['id']) && (Request::json()['read'] ?? null) === true) {
    $service->markRead($user);
    Response::ok(['unread' => 0]);
}
Response::ok($service->update(Request::queryId(), Request::json(), $user));
