<?php
declare(strict_types=1);

// GET: current simulation state, clock unchanged.
// POST {action}: play | pause | speed {speed: 1|10|60} | step {minutes: 1-240, default 15}
//                | reset {scenario_id?} (FR-12). GET: any User. POST: the building operator only, the owner of
//                the UIU Space (CR-002; the clock is shared, so nobody else stops or rewinds it). In live mode every POST is a 409.
require __DIR__ . '/../../../src/bootstrap.php';

use App\AppMode;
use App\Database;
use App\Exceptions\ValidationException;
use App\Http\Guard;
use App\Http\Request;
use App\Http\Response;
use App\Services\SpaceScope;
use App\Simulation\SimulationEngine;
use App\Simulation\SimulationEngineFactory;

Guard::method('GET', 'POST');
$user = Guard::requireUserAccount(Guard::requireLogin());

set_time_limit(120); // a step of 240 minutes runs the rules 16 times
$engine = SimulationEngineFactory::create(Database::connection());

if (Request::method() === 'GET') {
    // can_control: the page shows Play, speed, step and reset only to whom the POST below allows them.
    Response::ok($engine->state() + ['can_control' => SpaceScope::of($user, Database::connection())->isOperator() && !AppMode::isLive()]);
}

Guard::requireOperator($user);
Guard::requireCsrf();
$body = Request::json();
$scenarioId = $body['scenario_id'] ?? null;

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
