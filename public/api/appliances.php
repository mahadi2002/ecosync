<?php
declare(strict_types=1);

// GET: the appliance catalogue for the setup wizard (SCRUM-111): typical label watts, where to find
// the real number, and whether a rule may switch it off. Read-only; any logged-in user.
require __DIR__ . '/../../src/bootstrap.php';

use App\Devices\ApplianceCatalogue;
use App\Http\Guard;
use App\Http\Response;

Guard::method('GET');
Guard::requireLogin();

Response::ok((new ApplianceCatalogue())->toArray());
