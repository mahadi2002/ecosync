<?php
declare(strict_types=1);

use App\Database;
use App\Http\Guard;
use App\Http\Request;
use App\Http\Response;
use App\Repositories\AccountEventRepository;
use App\Repositories\AnnouncementRepository;
use App\Repositories\ProblemReportRepository;
use App\Services\AnnouncementService;
use App\Services\BudgetService;
use App\Services\ProblemReportService;

// What a User's bell shows besides alerts (api/alerts.php). Users only.
// GET: {reports: the User's own reports answered since they last looked, announcements: [{id, message, created_at, unread}],
//   budget: {month, level: 80 or 100, budget_bdt, unread} while the running month has such a warning, else null}
// PATCH {announcements_up_to: id}: the User has seen the announcements up to this one. {budget_seen: 80 or 100}: and this warning.
require __DIR__ . '/../../src/bootstrap.php';

Guard::method('GET', 'PATCH');
$user = Guard::requireLogin();
$pdo = Database::connection();
$announcements = new AnnouncementService(new AnnouncementRepository($pdo));
$budgets = new BudgetService($pdo);

if (Request::method() === 'PATCH') {
    Guard::requireCsrf();
    $input = Request::json();
    if (array_key_exists('budget_seen', $input)) {
        $budgets->markSeen($user, $input['budget_seen']);
    }
    if (array_key_exists('announcements_up_to', $input) || !array_key_exists('budget_seen', $input)) {
        $announcements->markSeen($user, $input['announcements_up_to'] ?? null);
    }
}
$reports = $user->isAccountManager() ? [] : (new ProblemReportService(new ProblemReportRepository($pdo), new AccountEventRepository($pdo)))->mine($user);
Response::ok([
    'reports' => array_values(array_filter($reports, static fn (array $r): bool => (bool) $r['unread'])),
    'announcements' => $announcements->forUser($user),
    'budget' => $user->isAccountManager() ? null : $budgets->notice($user),
]);
