<?php
declare(strict_types=1);

use App\Database;
use App\Http\Guard;
use App\Http\Request;
use App\Http\Response;
use App\Models\User;
use App\Repositories\AccountEventRepository;
use App\Repositories\AnnouncementRepository;
use App\Services\AnnouncementService;

// Announcements from the Super Admin and Admins. The people they are for read them in the bell (api/notifications.php).
// GET: the ones shown now. POST {message (1-300), days (1-30), audience: EVERYONE|USERS|ADMINS}: a new one. DELETE ?id=N: remove one.
require __DIR__ . '/../../src/bootstrap.php';

Guard::method('GET', 'POST', 'DELETE');
$manager = Guard::requireLogin();
Guard::requireRole($manager, User::SUPER_ADMIN, User::ADMIN);
$service = new AnnouncementService(new AnnouncementRepository(Database::connection()), new AccountEventRepository(Database::connection()));

if (Request::method() === 'GET') {
    Response::ok($service->list($manager));
}
Guard::requireCsrf();
if (Request::method() === 'POST') {
    Response::created(['id' => $service->create(Request::json(), $manager)]);
}
$service->delete(Request::queryId(), $manager);
Response::ok(['removed' => true]);
