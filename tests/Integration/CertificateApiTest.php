<?php
declare(strict_types=1);

namespace Tests\Integration;

/** The signed certificate of a savings run, and the stricter comparison in it. */
final class CertificateApiTest extends HttpApiTestCase
{
    private const UIU = ['uiu@ecosync.local', 'EcoSync@2026'];

    protected function setUp(): void
    {
        $this->pdo()->exec('DELETE FROM login_attempts');
        $this->startServer();
    }

    public function testIssueCheckAndCatchAChange(): void
    {
        self::assertSame(401, $this->call('POST', 'api/savings/certificate.php')[0]);
        $csrf = $this->logIn(...self::UIU);
        self::assertSame(403, $this->call('POST', 'api/savings/certificate.php')[0], 'CSRF');
        self::assertSame(409, $this->call('POST', 'api/savings/certificate.php', [], $csrf)[0], 'no run yet');

        $run = $this->call('POST', 'api/savings/run.php', [], $csrf)[2]['data'];
        // The figures of the final report, section 6: 150.70 kWh without rules, 7.73 kWh still saved
        self::assertEqualsWithDelta(150.703, $run['careful']['without_rules_kwh'], 0.001);
        self::assertEqualsWithDelta(7.728, $run['careful']['saved_kwh'], 0.001);
        self::assertEqualsWithDelta(43.208, $run['saved_kwh'], 0.001, 'the published saving did not move');

        $code = $this->call('POST', 'api/savings/certificate.php', [], $csrf)[2]['data']['code'];
        self::assertSame($code, $this->call('POST', 'api/savings/certificate.php', [], $csrf)[2]['data']['code'], 'one per run');

        $this->cookie = '';
        [$status, $headers, $body] = $this->call('GET', "api/public/certificate.php?code=$code");
        self::assertSame([200, true], [$status, $body['data']['genuine']]);
        self::assertStringNotContainsStringIgnoringCase('Set-Cookie', $headers);
        foreach (['uiu@ecosync.local', 'UIU Building', 'user'] as $private) {
            self::assertStringNotContainsString($private, $body['data']['payload']);
        }
        ['payload' => $payload, 'signature' => $signature] = $body['data'];
        $passes = fn (string $text): bool => $this->call('POST', 'api/public/certificate.php', ['payload' => $text, 'signature' => $signature])[2]['data']['genuine'];
        self::assertTrue($passes($payload));
        self::assertFalse($passes(str_replace('43.208', '43.209', $payload)), 'one digit');
        self::assertEqualsWithDelta(150.703, json_decode($payload, true)['careful_people_without_rules_kwh'], 0.001);

        $this->pdo()->exec("UPDATE savings_certificates SET payload = REPLACE(payload, '43.208', '63.208')");
        self::assertFalse($this->call('GET', "api/public/certificate.php?code=$code")[2]['data']['genuine'], 'changed in the database');
        self::assertSame(404, $this->call('GET', 'api/public/certificate.php?code=AAAAAAAAAAAA')[0]);
        self::assertSame(400, $this->call('POST', 'api/public/certificate.php', ['payload' => 1, 'signature' => 'x'])[0]);
    }

    public function testAnOrdinaryUserCannotIssue(): void
    {
        $this->addUser('other@cert.test', 'Cert@Other2026');
        $csrf = $this->logIn('other@cert.test', 'Cert@Other2026');
        self::assertSame(403, $this->call('POST', 'api/savings/certificate.php', [], $csrf)[0]);
    }
}
