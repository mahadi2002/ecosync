<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** The user manual is on the website, and every page that offers it links the same version of the file. */
final class UserManualLinkTest extends TestCase
{
    private const PAGES = ['home.html', 'login.html', 'signup.html', 'account.html', 'problems.html'];

    public function testTheManualIsThere(): void
    {
        self::assertStringStartsWith('%PDF-', (string) file_get_contents(dirname(__DIR__, 2) . '/public/user-manual.pdf', length: 8));
    }

    public function testEveryHelpPageLinksTheSameVersion(): void
    {
        $links = [];
        foreach (self::PAGES as $page) {
            $html = (string) file_get_contents(dirname(__DIR__, 2) . '/public/' . $page);
            self::assertSame(1, preg_match_all('~href="/?(user-manual\.pdf\?v=\d{8})"~', $html, $m), $page);
            $links[] = $m[1][0];
        }
        self::assertCount(1, array_unique($links));
    }
}
