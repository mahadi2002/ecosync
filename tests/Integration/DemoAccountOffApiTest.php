<?php
declare(strict_types=1);

namespace Tests\Integration;

/** CR-001 (SCRUM-102): with no DEMO_EMAIL there is no demo account, and the button stays off. */
final class DemoAccountOffApiTest extends HttpApiTestCase
{
    protected function setUp(): void
    {
        $this->startServer();
    }

    public function testNoDemoAccountWithoutDemoEmail(): void
    {
        [, , $body] = $this->call('GET', 'api/auth/demo.php');
        self::assertFalse($body['data']['available']);
        self::assertSame(404, $this->call('POST', 'api/auth/demo.php', null, $this->csrf())[0]);
        [, , $me] = $this->call('GET', 'api/auth/me.php');
        self::assertFalse($me['data']['is_demo']);
    }
}
