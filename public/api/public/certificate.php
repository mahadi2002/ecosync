<?php
declare(strict_types=1);

// Public, for certificate.html: no login, no session, nothing is stored.
//   GET ?code=...                  the certificate, and whether its signature still fits
//   POST {payload, signature}      whether a changed text would pass (it does not): the page's "try to cheat"
define('ECOSYNC_NO_SESSION', true);
require __DIR__ . '/../../../src/bootstrap.php';

use App\Database;
use App\Http\Guard;
use App\Http\Request;
use App\Http\Response;
use App\Services\CertificateService;

Guard::method('GET', 'POST');
$service = CertificateService::create(Database::connection());
if (Request::method() === 'GET') {
    Response::ok($service->check($_GET['code'] ?? null));
}
$body = Request::json();
Response::ok(['genuine' => $service->checkText($body['payload'] ?? null, $body['signature'] ?? null)]);
