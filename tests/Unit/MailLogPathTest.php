<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Mail\PhpMailer;
use PHPUnit\Framework\TestCase;

/** The file that takes the emails of a local copy holds reset links, so it must never land in the web folder. */
final class MailLogPathTest extends TestCase
{
    public function testAPlainNameLandsInTheRepoFolder(): void
    {
        self::assertSame(dirname(__DIR__, 2) . '/mail.log', PhpMailer::logPath('mail.log'));
        self::assertSame('/tmp/mail.log', PhpMailer::logPath('/tmp/mail.log'));
        self::assertSame('C:\\mail.log', PhpMailer::logPath('C:\\mail.log'));
        self::assertSame('', PhpMailer::logPath(''));
    }
}
