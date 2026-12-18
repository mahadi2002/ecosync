<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Repositories\ExternalCacheRepository;
use DateTimeImmutable;
use PDO;

/**
 * The external_cache table: last good answer, failed refreshes, the offline fallback
 * and the one-refresh-at-a-time lock (FR-09, NFR-05).
 */
final class ExternalCacheRepositoryTest extends DatabaseTestCase
{
    private ExternalCacheRepository $cache;

    protected function setUp(): void
    {
        $this->pdo()->exec('DELETE FROM external_cache');
        $this->cache = new ExternalCacheRepository($this->pdo());
    }

    private function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-12-18 09:00:00');
    }

    /** @return array<string, mixed>|false */
    private function row(string $source): array|false
    {
        $stmt = $this->pdo()->prepare('SELECT payload, fetched_at, ok, last_attempt_at FROM external_cache WHERE source = ?');
        $stmt->execute([$source]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /** A second connection, the way a second web request would have it. */
    private function otherRequest(): PDO
    {
        return new PDO(
            sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', getenv('TEST_DB_HOST'), getenv('TEST_DB_PORT'), getenv('TEST_DB_NAME')),
            (string) getenv('TEST_DB_USER'),
            (string) getenv('TEST_DB_PASS'),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );
    }

    public function testStatesIsEmptyBeforeAnythingIsSaved(): void
    {
        self::assertSame([], $this->cache->states());
    }

    public function testSaveGoodStoresThePayloadAndBothTimes(): void
    {
        $this->cache->saveGood('CARBON', ['carbonIntensity' => 550], $this->now());

        $row = $this->row('CARBON');
        self::assertSame(['carbonIntensity' => 550], json_decode((string) $row['payload'], true));
        self::assertSame('2026-12-18 09:00:00', $row['fetched_at']);
        self::assertSame('2026-12-18 09:00:00', $row['last_attempt_at']);
        self::assertSame(1, (int) $row['ok']);
    }

    public function testSaveGoodReplacesTheEarlierAnswerInsteadOfAddingARow(): void
    {
        $this->cache->saveGood('CARBON', ['carbonIntensity' => 550], $this->now());

        $this->cache->saveGood('CARBON', ['carbonIntensity' => 600], new DateTimeImmutable('2026-12-18 10:00:00'));

        self::assertSame(['carbonIntensity' => 600], json_decode((string) $this->row('CARBON')['payload'], true));
        self::assertSame('2026-12-18 10:00:00', $this->row('CARBON')['fetched_at']);
        self::assertCount(1, $this->cache->states());
    }

    public function testMarkFailedKeepsTheLastGoodAnswerAndItsTime(): void
    {
        $this->cache->saveGood('WEATHER', ['temperature' => 24], $this->now());

        $this->cache->markFailed('WEATHER', new DateTimeImmutable('2026-12-18 11:00:00'));

        $row = $this->row('WEATHER');
        self::assertSame(['temperature' => 24], json_decode((string) $row['payload'], true));
        self::assertSame('2026-12-18 09:00:00', $row['fetched_at']);
        self::assertSame('2026-12-18 11:00:00', $row['last_attempt_at']);
        self::assertSame(0, (int) $row['ok']);
    }

    public function testAGoodAnswerAfterAFailureMarksTheSourceOkAgain(): void
    {
        $this->cache->saveGood('WEATHER', ['temperature' => 24], $this->now());
        $this->cache->markFailed('WEATHER', new DateTimeImmutable('2026-12-18 11:00:00'));

        $this->cache->saveGood('WEATHER', ['temperature' => 26], new DateTimeImmutable('2026-12-18 12:00:00'));

        self::assertSame(1, (int) $this->row('WEATHER')['ok']);
        self::assertSame(['temperature' => 26], json_decode((string) $this->row('WEATHER')['payload'], true));
    }

    public function testStatesReportsEachSourceByName(): void
    {
        $this->cache->saveGood('CARBON', ['carbonIntensity' => 550], $this->now());
        $this->cache->markFailed('CARBON', new DateTimeImmutable('2026-12-18 11:00:00'));

        $states = $this->cache->states();

        self::assertSame(
            ['fetched_at' => '2026-12-18 09:00:00', 'ok' => 0, 'last_attempt_at' => '2026-12-18 11:00:00'],
            $states['CARBON']
        );
    }

    public function testSaveFallbackStoresTheRecordedTimeAsNotLive(): void
    {
        $this->cache->saveFallback('WEATHER', ['temperature' => 24], '2026-12-01 06:00:00', $this->now());

        $row = $this->row('WEATHER');
        self::assertSame('2026-12-01 06:00:00', $row['fetched_at'], 'the recorded time, not the time of the fallback');
        self::assertSame('2026-12-18 09:00:00', $row['last_attempt_at']);
        self::assertSame(0, (int) $row['ok']);
    }

    public function testSaveFallbackNeverOverwritesALiveAnswer(): void
    {
        $this->cache->saveGood('WEATHER', ['temperature' => 26], $this->now());

        $this->cache->saveFallback('WEATHER', ['temperature' => 24], '2026-12-01 06:00:00', $this->now());

        self::assertSame(['temperature' => 26], json_decode((string) $this->row('WEATHER')['payload'], true));
        self::assertSame(1, (int) $this->row('WEATHER')['ok']);
    }

    public function testTheLockIsRefusedWhileAnotherRequestHoldsIt(): void
    {
        $other = $this->otherRequest();
        $other->query("SELECT GET_LOCK('ecosync_external_refresh', 0)")->fetchColumn();

        self::assertFalse($this->cache->tryLock(), 'a second refresh must not start');

        $other->query("SELECT RELEASE_LOCK('ecosync_external_refresh')");
        self::assertTrue($this->cache->tryLock(), 'once the first request is done, the next one gets it');
        $this->cache->unlock();
    }

    public function testUnlockLetsAnotherRequestRefresh(): void
    {
        $other = $this->otherRequest();
        self::assertTrue($this->cache->tryLock());
        self::assertFalse((bool) $other->query("SELECT GET_LOCK('ecosync_external_refresh', 0)")->fetchColumn());

        $this->cache->unlock();

        self::assertTrue((bool) $other->query("SELECT GET_LOCK('ecosync_external_refresh', 0)")->fetchColumn());
    }
}
