<?php
declare(strict_types=1);

// "Report a problem" (CR-002). Writes need the CSRF token.
//   A User:      GET   their own reports, newest first, with any reply.
//                PATCH {read: true}: the User has seen the answers.
//                POST  {subject (1-120), message (1-2000)}: a new report. At most 5 an hour; not the demo account.
//   A manager:   GET   ?status=OPEN|RESOLVED|ALL: the reports they handle (the Super Admin: all; an Admin: Users').
//                PATCH ?id=N {status?: OPEN|RESOLVED, reply?, seen_reply?}: resolve, reopen or reply. Each is in the audit trail.
//                      409 when the reply is no longer seen_reply (what this manager had on the screen).
require __DIR__ . '/../../src/bootstrap.php';

use App\Database;
use App\Http\Guard;
use App\Http\Request;
use App\Http\Response;
use App\Mail\PhpMailer;
use App\Repositories\AccountEventRepository;
use App\Repositories\ProblemReportRepository;
use App\Services\ManagerMail;
use App\Services\ProblemReportService;

Guard::method('GET', 'POST', 'PATCH');
$user = Guard::requireLogin();
$pdo = Database::connection();
$service = new ProblemReportService(new ProblemReportRepository($pdo), new AccountEventRepository($pdo));
$method = Request::method();

if ($method === 'GET') {
    Response::ok($user->isAccountManager() ? $service->list($user, $_GET['status'] ?? null) : $service->mine($user));
}
Guard::requireCsrf();
if ($method === 'POST') {
    $report = $service->create(Request::json(), $user);
    (new ManagerMail($pdo, PhpMailer::fromEnv()))->newReport($user, (string) $report['subject']);
    Response::created($report);
}
if (!$user->isAccountManager() && !isset($_GET['id']) && (Request::json()['read'] ?? null) === true) {
    $service->markRead($user);
    Response::ok(['unread' => 0]);
}
Response::ok($service->update(Request::queryId(), Request::json(), $user));
