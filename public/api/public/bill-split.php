<?php
declare(strict_types=1);

// GET ?kwh=300,50,50&common=0&load_kw=2: one shared meter's bill, split between the rooms. Public, for bill-split.html: no
// login, no session, nothing is stored. Only numbers come here; the names people type stay in their browser.
define('ECOSYNC_NO_SESSION', true);
require __DIR__ . '/../../../src/bootstrap.php';

use App\Database;
use App\Exceptions\ValidationException;
use App\Http\Guard;
use App\Http\Response;
use App\Services\HomeBillService;

Guard::method('GET');
$text = static fn (string $key, string $default): string => is_string($_GET[$key] ?? $default) ? $_GET[$key] ?? $default : throw new ValidationException("$key must be text");
Response::ok(HomeBillService::create(Database::connection())->split($text('kwh', ''), $text('common', '0'), $text('load_kw', '0')));
