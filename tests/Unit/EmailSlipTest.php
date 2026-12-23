<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Exceptions\ValidationException;
use App\Services\AuthService;
use PHPUnit\Framework\TestCase;

/** r@gamil.com and r@gmail.com are two accounts: the slip is caught when the address is first typed. */
final class EmailSlipTest extends TestCase
{
    public function testAMistypedProviderIsRefusedWithTheLikelyAddress(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('did you mean r@gmail.com?');
        AuthService::refuseEmailSlip('r@Gamil.com');
    }

    public function testOtherAddressesPass(): void
    {
        foreach (['r@gmail.com', 'a@yahoo.com', 'x@uiu.ac.bd', 'uiu@ecosync.local', 'a@example.org'] as $email) {
            AuthService::refuseEmailSlip($email);
        }
        $this->addToAssertionCount(1);
    }
}
