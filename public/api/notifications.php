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
use App\Services\ProblemReportService;

// What a User's bell shows besides alerts (api/alerts.php). Users only.
// GET: {reports: the User's own reports answered since they last looked, announcements: [{id, message, created_at, unread}]}
// PATCH {announcements_up_to: id}: the User has seen the announcements up to this one.
require __DIR__ . '/../../src/bootstrap.php';

Guard::method('GET', 'PATCH');
$user = Guard::requireLogin();
$pdo = Database::connection();
$announcements = new AnnouncementService(new AnnouncementRepository($pdo));

if (Request::method() === 'PATCH') {
    Guard::requireCsrf();
    $announcements->markSeen($user, Request::json()['announcements_up_to'] ?? null);
}
$reports = $user->isAccountManager() ? [] : (new ProblemReportService(new ProblemReportRepository($pdo), new AccountEventRepository($pdo)))->mine($user);
Response::ok([
    'reports' => array_values(array_filter($reports, static fn (array $r): bool => (bool) $r['unread'])),
    'announcements' => $announcements->forUser($user),
]);
