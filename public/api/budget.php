<?php
declare(strict_types=1);

// GET ?month=YYYY-MM (optional): what the month costs so far against the User's own budget, and how it ends at this pace
// (BudgetService). Users only: managers never see a budget. The budget is set with api/account.php.
require __DIR__ . '/../../src/bootstrap.php';

use App\Database;
use App\Http\Guard;
use App\Http\Response;
use App\Services\BudgetService;
use App\Services\SpaceScope;

Guard::method('GET');
$user = Guard::requireLogin();
Guard::requireUserAccount($user);
$month = $_GET['month'] ?? null;
$pdo = Database::connection();
$scope = SpaceScope::of($user, $pdo); // the budget is the User's own, so a shared place is shown without it
Response::ok((new BudgetService($pdo))->month($scope, $scope->shared() === null ? $user->monthlyBudgetBdt : null, is_string($month) || $month === null ? $month : ''));
