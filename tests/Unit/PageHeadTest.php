<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** CALC-14 and D-25: every page describes itself, signed-in pages stay out of search results, and each has a skip link. */
final class PageHeadTest extends TestCase
{
    private const PUBLIC_PAGES = ['bill-split.html', 'ecoboard.html', 'home.html', 'login.html', 'privacy.html', 'signup.html'];

    public function testThePagesAreInEnglish(): void
    {
        foreach ([...self::files('*.html'), ...self::files('assets/js/*.js')] as $file) {
            self::assertDoesNotMatchRegularExpression('/\p{Bengali}/u', (string) file_get_contents($file), basename($file));
        }
    }

    /** @return list<string> */
    private static function files(string $pattern): array
    {
        return glob(dirname(__DIR__, 2) . '/public/' . $pattern) ?: [];
    }

    /** @return array<string, string> page file => HTML */
    private static function pages(): array
    {
        $pages = [];
        foreach ((array) glob(__DIR__ . '/../../public/*.html') as $file) {
            $pages[basename((string) $file)] = (string) file_get_contents((string) $file);
        }
        return $pages;
    }

    public function testEachPageHasItsOwnDescription(): void
    {
        $seen = [];
        foreach (self::pages() as $page => $html) {
            self::assertSame(1, preg_match_all('~<meta name="description" content="([^"]{20,200})">~', $html, $m), $page);
            self::assertArrayNotHasKey($m[1][0], $seen, "$page repeats the description of " . ($seen[$m[1][0]] ?? ''));
            $seen[$m[1][0]] = $page;
        }
    }

    public function testOnlyThePublicPagesMayBeIndexed(): void
    {
        foreach (self::pages() as $page => $html) {
            self::assertSame(!in_array($page, self::PUBLIC_PAGES, true), str_contains($html, '<meta name="robots" content="noindex">'), $page);
        }
    }

    public function testTheFirstThingOnEachPageIsALinkToItsContent(): void
    {
        foreach (self::pages() as $page => $html) {
            self::assertMatchesRegularExpression('~<body[^>]*>\s*<a class="skip-link" href="#main">~', $html, $page);
            self::assertSame(1, preg_match_all('~<main[^>]*\bid="main"~', $html), $page);
        }
    }
}
