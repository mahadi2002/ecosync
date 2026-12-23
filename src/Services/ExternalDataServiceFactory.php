<?php
declare(strict_types=1);

namespace App\Services;

use App\Env;
use App\External\CurlJsonClient;
use App\Repositories\ExternalCacheRepository;
use DateTimeImmutable;
use PDO;
use Throwable;

/** Builds ExternalDataService from .env, for the dashboard API and the CLI script. */
final class ExternalDataServiceFactory
{
    /**
     * For an API answer that shows the cached values: refreshes what is due without holding the page. Under PHP-FPM or
     * LiteSpeed the answer goes out first and the refresh runs after it (the next load shows it); elsewhere one page load
     * a minute waits at most QUICK_SECONDS. A refresh problem never fails the answer (NFR-05), so it is only logged.
     */
    public static function refreshForPage(PDO $pdo, DateTimeImmutable $now): void
    {
        $refresh = static function (int $budget) use ($pdo, $now): void {
            try {
                self::create($pdo)->refreshIfDue($now, $budget);
            } catch (Throwable $e) {
                error_log('EcoSync: external refresh error: ' . $e->getMessage());
            }
        };
        $finish = array_values(array_filter(['fastcgi_finish_request', 'litespeed_finish_request'], 'function_exists'))[0] ?? null;
        if ($finish === null) {
            $refresh(ExternalDataService::QUICK_SECONDS);
            return;
        }
        register_shutdown_function(static function () use ($refresh, $finish): void {
            session_write_close(); // the person's next request must not wait for this one
            $finish();
            $refresh(ExternalDataService::PATIENT_SECONDS);
        });
    }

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
