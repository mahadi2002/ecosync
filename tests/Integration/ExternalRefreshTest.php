<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Repositories\ExternalCacheRepository;
use App\Services\ExternalDataService;
use App\Services\ExternalDataServiceFactory;
use DateTimeImmutable;
use PDO;

/** The refresh of weather, carbon and air that runs after a page has its answer (FR-09, NFR-05). Nothing is due here, so no test calls an API. */
final class ExternalRefreshTest extends DatabaseTestCase
{
    private const NOTHING_DUE = ['WEATHER' => 'SKIPPED', 'CARBON' => 'SKIPPED', 'AIR' => 'SKIPPED'];

    private DateTimeImmutable $now;
    private string $log;
    private string $logBefore;

    protected function setUp(): void
    {
        $this->now = new DateTimeImmutable('2026-12-28 13:00:00');
        $this->pdo()->exec('DELETE FROM external_cache');
        $cache = new ExternalCacheRepository($this->pdo());
        foreach (ExternalDataService::SOURCES as $source) {
            $cache->saveGood($source, [], $this->now);
        }
        $this->log = (string) tempnam(sys_get_temp_dir(), 'eco');
        $this->logBefore = (string) ini_set('error_log', $this->log);
    }

    protected function tearDown(): void
    {
        ini_set('error_log', $this->logBefore);
        unlink($this->log);
        $this->pdo()->exec('DELETE FROM external_cache');
    }

    /** @param array<int, mixed> $options */
    private function connect(array $options = [], ?string $database = null): PDO
    {
        return new PDO(
            sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', getenv('TEST_DB_HOST'), getenv('TEST_DB_PORT'), $database ?? getenv('TEST_DB_NAME')),
            (string) getenv('TEST_DB_USER'),
            (string) getenv('TEST_DB_PASS'),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false] + $options
        );
    }

    public function testAPageStoppedInTheMiddleOfAQueryDoesNotStopTheRefresh(): void
    {
        $buffered = defined('Pdo\Mysql::ATTR_USE_BUFFERED_QUERY') ? constant('Pdo\Mysql::ATTR_USE_BUFFERED_QUERY') : PDO::MYSQL_ATTR_USE_BUFFERED_QUERY;
        $stopped = $this->connect([$buffered => false]);
        $open = $stopped->query('SELECT 1 UNION ALL SELECT 2'); // its rows were never read
        self::assertNotFalse($open);
        $opened = 0;

        $result = ExternalDataServiceFactory::refresh($stopped, $this->now, 3, function () use (&$opened): PDO {
            $opened++;
            return $this->connect();
        });

        self::assertSame(self::NOTHING_DUE, $result);
        self::assertSame(1, $opened);
        self::assertSame('', file_get_contents($this->log), 'nothing to report');
    }

    public function testAWorkingConnectionIsUsedAsItIs(): void
    {
        $result = ExternalDataServiceFactory::refresh($this->pdo(), $this->now, 3, static fn (): PDO => self::fail('no new connection needed'));

        self::assertSame(self::NOTHING_DUE, $result);
    }

    public function testAnyOtherProblemIsLoggedAndNeverThrown(): void
    {
        $noTable = $this->connect([], 'information_schema'); // has no external_cache

        $result = ExternalDataServiceFactory::refresh($noTable, $this->now, 3, static fn (): PDO => self::fail('a new connection would not help'));

        self::assertNull($result);
        self::assertStringContainsString('EcoSync: external refresh error: ', (string) file_get_contents($this->log));
    }
}
