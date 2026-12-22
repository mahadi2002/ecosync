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
    private const PAGES = ['dashboard', 'zones', 'reports', 'planner', 'alerts', 'rules', 'users', 'weekly', 'monthly', 'yearly'];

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

    public function testTheHeaderHoldsWhatEveryPageScriptExpects(): void
    {
        $header = self::header('dashboard');
        foreach (['alerts-count', 'users-link', 'who', 'role', 'refresh', 'logout', 'menu-toggle', 'topbar-menu'] as $id) {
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
