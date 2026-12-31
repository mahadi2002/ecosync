<?php
declare(strict_types=1);

// POST: the signed certificate of the latest savings run (made once, then always the same). The building operator only.
require __DIR__ . '/../../../src/bootstrap.php';

use App\Database;
use App\Http\Guard;
use App\Http\Response;
use App\Services\CertificateService;

Guard::method('POST');
$user = Guard::requireLogin();
Guard::requireCsrf();
Guard::requireOperator($user);
Response::ok(CertificateService::create(Database::connection())->issueLatest($user->id));
