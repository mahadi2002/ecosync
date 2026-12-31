<?php
declare(strict_types=1);

// GET: the state of the clock the viewer's places follow, unchanged: UIU's simulated day (mode simulation) or the
//      real time of every other place (mode real, CR-007). also_real: the viewer has places on both.
// POST {action}: play | pause | speed {speed: 1|10|60} | step {minutes: 1-240, default 15}
//                | reset {scenario_id?} (FR-12). GET: any User. POST: the building operator only, the owner of
//                the UIU Space (CR-002), and only UIU's clock: nobody plays or resets the real one. In live mode every POST is a 409.
require __DIR__ . '/../../../src/bootstrap.php';

use App\AppMode;
use App\Charging\ReadyByRunner;
use App\Database;
use App\Exceptions\ValidationException;
use App\Http\Guard;
use App\Http\Request;
use App\Http\Response;
use App\Repositories\ClockRepository;
use App\Services\PowerCutService;
use App\Services\SpaceScope;
use App\Simulation\SimulationEngine;
use App\Simulation\Clocks;
use App\Simulation\PlaceClock;
use App\Simulation\SimulationEngineFactory;

Guard::method('GET', 'POST');
$user = Guard::requireUserAccount(Guard::requireLogin());

set_time_limit(120); // a step of 240 minutes runs the rules 16 times
$pdo = Database::connection();

if (Request::method() === 'GET') {
    $scope = SpaceScope::of($user, $pdo);
    // can_control: the page shows Play, speed, step and reset only to whom the POST below allows them.
    Response::ok(Clocks::engineFor($pdo, $scope)->state() + [
        'can_control' => $scope->isOperator() && !AppMode::isLive(),
        'also_real' => (new ClockRepository($pdo))->hasBoth($scope),
    ]);
}

Guard::requireOperator($user);
Guard::requireCsrf();
$engine = SimulationEngineFactory::create($pdo);
$body = Request::json();
$scenarioId = $body['scenario_id'] ?? null;
if (($body['action'] ?? null) === 'reset') {
    PowerCutService::create($pdo, PlaceClock::uiu())->endForReset();
    ReadyByRunner::create($pdo, PlaceClock::uiu())->endForReset((new ClockRepository($pdo))->time(PlaceClock::uiu()) ?? date('Y-m-d H:i:s'));
}

Response::ok(match ($body['action'] ?? null) {
    'play' => $engine->play(),
    'pause' => $engine->pause(),
    'speed' => $engine->setSpeed($body['speed'] ?? null),
    'step' => $engine->step($body['minutes'] ?? SimulationEngine::DEFAULT_STEP_MINUTES),
    'reset' => $engine->reset(match (true) {
        $scenarioId === null => null,
        is_int($scenarioId) && $scenarioId > 0 => $scenarioId,
        default => throw new ValidationException('scenario_id must be a positive whole number'),
    }),
    default => throw new ValidationException('action must be play, pause, speed, step or reset'),
});
