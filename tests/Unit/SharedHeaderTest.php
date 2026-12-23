<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * SCRUM-105: every signed-in page has the same header (nav with the Alerts badge, the name and role,
 * Refresh, Sign out, the theme button and the phone menu button). Only the current page's link differs.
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

    /** CR-002: the Users page is the account managers' only page, so its nav holds the Users link alone and it polls no alerts. */
    public function testTheUsersPageHeaderHasOnlyTheUsersLink(): void
    {
        $header = self::header('users');
        self::assertSame(1, preg_match_all('~<a href="[^"]+\.html"~', $header), 'one page link');
        self::assertStringContainsString('<a href="users.html" id="users-link" aria-current="page">Users <span class="badge count" id="users-count" hidden></span></a>', $header);
        foreach (['who', 'role', 'refresh', 'logout', 'menu-toggle', 'topbar-menu'] as $id) {
            self::assertStringContainsString('id="' . $id . '"', $header, $id);
        }
        $plain = static fn (string $h): string => (string) preg_replace('~<nav class="nav".*?</nav>~s', '', $h);
        $noBell = (string) preg_replace('~\s*<button type="button" class="icon-btn bell".*?</button>\s*<div class="bell-list"[^>]*></div>~s', '', $plain(self::header('dashboard')));
        self::assertStringNotContainsString('bell', $noBell, 'managers have no alerts, so no bell');
        self::assertSame($noBell, (string) preg_replace('~\s*<!--.*?-->~s', '', $plain($header)), 'the rest of the header is the shared one');
        self::assertStringNotContainsString('nav-alerts.js', (string) file_get_contents(__DIR__ . '/../../public/users.html'));
    }

    public function testTheHeaderHoldsWhatEveryPageScriptExpects(): void
    {
        $header = self::header('dashboard');
        foreach (['alerts-count', 'users-link', 'who', 'role', 'refresh', 'logout', 'menu-toggle', 'topbar-menu', 'bell', 'bell-count', 'bell-list'] as $id) {
            $this->assertStringContainsString('id="' . $id . '"', $header, $id);
        }
        $this->assertStringContainsString('aria-controls="topbar-menu"', $header);
        $this->assertStringContainsString('class="icon-btn theme-toggle"', $header);
    }

    public function testEveryPageLoadsTheMenuScriptAndBindsRefresh(): void
    {
        $scripts = [
            'dashboard' => 'dashboard', 'zones' => 'zones', 'reports' => 'reports', 'alerts' => 'alerts',
            'rules' => 'rules', 'users' => 'users', 'weekly' => 'weekly', 'yearly' => 'yearly',
        ];
        foreach ($scripts as $page => $js) {
            $html = (string) file_get_contents(__DIR__ . "/../../public/$page.html");
            $this->assertStringContainsString('<script src="assets/js/menu.js" defer></script>', $html, $page);
            $code = (string) file_get_contents(__DIR__ . "/../../public/assets/js/$js.js");
            $this->assertStringContainsString("\$('refresh').addEventListener('click'", $code, "$js.js handles Refresh");
        }
    }
}
