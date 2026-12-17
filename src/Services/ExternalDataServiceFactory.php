<?php
declare(strict_types=1);

namespace App\Services;

use App\Env;
use App\External\CurlJsonClient;
use App\Repositories\ExternalCacheRepository;
use PDO;

/** Builds ExternalDataService from .env, for the dashboard API and the CLI script. */
final class ExternalDataServiceFactory
{
    public static function create(PDO $pdo): ExternalDataService
    {
        return new ExternalDataService(
            new ExternalCacheRepository($pdo),
            new CurlJsonClient(),
            Env::get('LAT', '23.7978'),
            Env::get('LON', '90.4497'),
            Env::get('CARBON_API_KEY'),
            dirname(__DIR__, 2) . '/scenarios/fallback-external.json',
        );
    }
}
