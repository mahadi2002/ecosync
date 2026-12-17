<?php
declare(strict_types=1);

// GET: the latest savings run and the last 10 runs, newest first (FR-16). SA, AO,
// because the dashboard's carbon-saved card shows the latest run to both.
require __DIR__ . '/../../src/bootstrap.php';

use App\Database;
use App\Http\Guard;
use App\Http\Response;
use App\Services\SavingsCalculatorFactory;

Guard::method('GET');
Guard::requireLogin();

Response::ok(SavingsCalculatorFactory::create(Database::connection())->history());
