<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\User;
use App\Repositories\CertificateRepository;
use App\Repositories\SavingsRepository;
use App\Repositories\UserRepository;
use App\Services\AppKey;
use App\Services\CertificateService;
use App\Services\SavingsCalculatorFactory;

/** The signed certificate. In this process: the HTTP tests run in another one, which coverage does not see. */
final class CertificateServiceTest extends DatabaseTestCase
{
    private User $uiu;

    protected function setUp(): void
    {
        $this->uiu = (new UserRepository($this->pdo()))->findByEmail('uiu@ecosync.local') ?? self::fail('seed');
    }

    public function testTheCertificate(): void
    {
        $file = sys_get_temp_dir() . '/ecosync-test-' . bin2hex(random_bytes(4)) . '.key';
        $service = new CertificateService(new CertificateRepository($this->pdo()), new SavingsRepository($this->pdo()), new AppKey($file));
        try {
            $this->pdo()->exec('DELETE FROM savings_runs');
            $this->refused(ConflictException::class, fn () => $service->issueLatest($this->uiu->id));
            SavingsCalculatorFactory::create($this->pdo())->run();
            $code = $service->issueLatest($this->uiu->id)['code'];
            $found = $service->check($code);
            self::assertTrue($found['genuine']);
            self::assertSame(43.208, json_decode($found['payload'], true)['saved_kwh']);
            self::assertFalse($service->checkText(str_replace('43.208', '43.218', $found['payload']), $found['signature']));
            $this->refused(NotFoundException::class, fn () => $service->check('nope'));
            $this->refused(NotFoundException::class, fn () => $service->check(str_repeat('é', 6))); // 12 bytes, no code
            $this->refused(ValidationException::class, fn () => $service->checkText(null, 'x'));
        } finally {
            @unlink($file);
            @unlink("$file.lock");
        }
    }

    /** @param class-string<\Throwable> $with */
    private function refused(string $with, callable $do): void
    {
        try {
            $do();
        } catch (\Throwable $e) {
            self::assertInstanceOf($with, $e);
            return;
        }
        self::fail("$with expected");
    }
}
