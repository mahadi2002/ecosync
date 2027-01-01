<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * SCRUM-105: every signed-in page has the same header (nav with the Alerts badge, the name and role,
 * with Sign out in its card, the dock of Refresh, notifications and theme and the phone menu button). Only the current page's link differs.
 */
final class SharedHeaderTest extends TestCase
{
    private const PAGES = ['dashboard', 'zones', 'reports', 'planner', 'alerts', 'rules', 'weekly', 'monthly', 'yearly', 'problems', 'place'];

    private static function header(string $page): string
    {
        $html = (string) file_get_contents(__DIR__ . "/../../public/$page.html");
        self::assertSame(1, preg_match('~<header class="topbar">.*?</header>~s', $html, $m), "$page has a top bar");
        return $m[0];
    }

    public function testEveryPageHasTheSameHeaderApartFromTheCurrentLink(): void
    {
        $first = null;
        foreach (self::PAGES as $page) {
            $header = self::header($page);
            $this->assertSame(1, substr_count($header, 'aria-current="page"'), "$page marks one link as current");
            $plain = str_replace(' aria-current="page"', '', $header);
            $first ??= $plain;
            $this->assertSame($first, $plain, "$page header differs from dashboard's");
        }
    }

    /** CR-002: the Users page is the account managers' only page, so its nav holds Home, its tabs the rest, and its bell shows team news. */
    public function testTheUsersPageHeaderHasOnlyTheManagersLinks(): void
    {
        $header = self::header('users');
        self::assertSame(1, preg_match_all('~<nav class="nav".*?</nav>~s', $header, $nav));
        self::assertSame(1, substr_count($nav[0][0], '<a '), 'the tabs below lead to everything else, so nothing is listed twice');
        self::assertStringContainsString('<a href="users.html#overview" id="home-link" aria-current="page">Home</a>', $header);
        foreach (['who', 'role', 'profile', 'refresh', 'logout', 'menu-toggle', 'topbar-menu', 'bell', 'bell-count', 'bell-list'] as $id) {
            self::assertStringContainsString('id="' . $id . '"', $header, $id);
        }
        $plain = static fn (string $h): string => (string) preg_replace('~<nav class="nav".*?</nav>~s', '', $h);
        self::assertSame($plain(self::header('dashboard')), (string) preg_replace('~\s*<!--.*?-->~s', '', $plain($header)), 'the rest of the header is the shared one');
        self::assertStringContainsString('nav-alerts.js', (string) file_get_contents(__DIR__ . '/../../public/users.html'));
    }

    /** People asked which page they were on: under every header one highlighted name says it. */
    public function testEveryPageSaysWhereYouAre(): void
    {
        $names = [];
        foreach (glob(__DIR__ . '/../../public/*.html') ?: [] as $file) {
            $html = (string) file_get_contents($file);
            if (!str_contains($html, '<header class="topbar">')) {
                continue; // the sign-in, landing and public pages have one title and no menu
            }
            $page = basename($file, '.html');
            self::assertSame(1, preg_match('~</header>\s*<nav class="here-bar" aria-label="You are here">.*?<strong id="here" aria-current="location">([^<]+)</strong>~s', $html, $m), $page);
            $names[$page] = $m[1];
        }
        self::assertGreaterThanOrEqual(14, count($names));
        self::assertSame($names, array_unique($names), 'no two pages have the same name');
    }

    public function testTheHeaderHoldsWhatEveryPageScriptExpects(): void
    {
        $header = self::header('dashboard');
        foreach (['alerts-count', 'users-link', 'who', 'role', 'profile', 'profile-card', 'refresh', 'logout', 'menu-toggle', 'topbar-menu', 'bell', 'bell-count', 'bell-list'] as $id) {
            $this->assertStringContainsString('id="' . $id . '"', $header, $id);
        }
        $this->assertStringContainsString('aria-controls="topbar-menu"', $header);
        $this->assertStringContainsString('class="icon-btn theme-toggle"', $header);
        self::assertSame(1, preg_match('~<div class="dock">.*?</div>~s', str_replace('<div class="bell-list" id="bell-list" role="region" aria-label="Notifications" hidden></div>', '', $header), $dock));
        foreach (['id="refresh" aria-label="Refresh"', 'id="bell"', 'theme-toggle'] as $button) {
            self::assertStringContainsString($button, $dock[0], 'the dock holds the round buttons');
        }
        self::assertMatchesRegularExpression('~id="profile-card".*?href="account.html".*?id="logout".*?</div>~s', $header, 'Sign out is in the account card');
    }

    public function testEveryPageLoadsTheMenuScriptAndBindsRefresh(): void
    {
        $scripts = [
            'dashboard' => 'dashboard', 'zones' => 'zones', 'reports' => 'reports', 'alerts' => 'alerts',
            'rules' => 'rules', 'users' => 'users', 'weekly' => 'weekly', 'yearly' => 'yearly',
        ];
        foreach ($scripts as $page => $js) {
            $html = (string) file_get_contents(__DIR__ . "/../../public/$page.html");
            $this->assertMatchesRegularExpression('~<script src="assets/js/menu\.js(\?v=\d+)?" defer></script>~', $html, $page);
            $code = (string) file_get_contents(__DIR__ . "/../../public/assets/js/$js.js");
            $this->assertStringContainsString("\$('refresh').addEventListener('click'", $code, "$js.js handles Refresh");
        }
    }

    /** The picture in the empty sides belongs to every signed-in page, and to no other. */
    public function testEverySignedInPageHasTheSidePictures(): void
    {
        $pages = glob(dirname(__DIR__, 2) . '/public/*.html') ?: [];
        self::assertNotEmpty($pages);
        foreach ($pages as $file) {
            $html = (string) file_get_contents($file);
            self::assertSame(str_contains($html, 'class="here-bar"'), str_contains($html, 'assets/js/scenery.js'), basename($file));
        }
    }
}
