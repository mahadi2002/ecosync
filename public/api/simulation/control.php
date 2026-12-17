<?php
declare(strict_types=1);

// GET: current simulation state, clock unchanged.
// POST {action}: play | pause | speed {speed: 1|10|60} | step {minutes: 1-240, default 15}
//                | reset {scenario_id?} (FR-12). SA, AO.
require __DIR__ . '/../../../src/bootstrap.php';

use App\Database;
use App\Exceptions\ValidationException;
use App\Http\Guard;
use App\Http\Request;
use App\Http\Response;
use App\Simulation\SimulationEngine;
use App\Simulation\SimulationEngineFactory;

Guard::method('GET', 'POST');
Guard::requireLogin();

$engine = SimulationEngineFactory::create(Database::connection());

if (Request::method() === 'GET') {
    Response::ok($engine->state());
}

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
