<?php
declare(strict_types=1);

namespace App\Services;

use App\Database;
use App\Env;
use App\External\CurlJsonClient;
use App\Repositories\ExternalCacheRepository;
use Closure;
use DateTimeImmutable;
use PDO;
use PDOException;
use Throwable;

/** Builds ExternalDataService from .env, for the dashboard API and the CLI script. */
final class ExternalDataServiceFactory
{
    /** MySQL client error 2014: the rows of the last query were not read. */
    private const CONNECTION_IN_USE = 2014;

    /**
     * For an API answer that shows the cached values: refreshes what is due without holding the page. Under PHP-FPM or
     * LiteSpeed the answer goes out first and the refresh runs after it (the next load shows it); elsewhere one page load
     * a minute waits at most QUICK_SECONDS. A refresh problem never fails the answer (NFR-05), so it is only logged.
     */
    public static function refreshForPage(PDO $pdo, DateTimeImmutable $now): void
    {
        $refresh = static fn (int $budget): ?array => self::refresh($pdo, $now, $budget);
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

    /**
     * A person who leaves before the answer is ready makes LiteSpeed stop the page in the middle of a query. The refresh
     * still runs then, but that connection waits for its rows and refuses every new query (2014), so it takes a new one.
     *
     * @param (Closure(): PDO)|null $connect opens the new connection
     * @return array<string, string>|null what refreshIfDue() answers, or null after a problem (logged)
     */
    public static function refresh(PDO $pdo, DateTimeImmutable $now, int $budget, ?Closure $connect = null): ?array
    {
        try {
            try {
                return self::create($pdo)->refreshIfDue($now, $budget);
            } catch (PDOException $e) {
                if ((int) ($e->errorInfo[1] ?? 0) !== self::CONNECTION_IN_USE) {
                    throw $e;
                }
                return self::create($connect === null ? Database::reconnect() : $connect())->refreshIfDue($now, $budget);
            }
        } catch (Throwable $e) {
            error_log('EcoSync: external refresh error: ' . $e->getMessage());
            return null;
        }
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
