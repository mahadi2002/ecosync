<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * CR-004: signing in and creating an account share one card, served as login.html and signup.html so
 * existing links and QR codes keep working. The two copies may differ only in their head and the mode
 * they open in.
 */
final class AuthPagesTest extends TestCase
{
    private static function page(string $file): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/public/' . $file);
    }

    private static function card(string $html): string
    {
        self::assertSame(1, preg_match('~<main class="auth-card">.*</main>~s', $html, $m));
        return $m[0];
    }

    public function testBothPagesShowTheSameCard(): void
    {
        self::assertSame(self::card(self::page('login.html')), self::card(self::page('signup.html')));
    }

    public function testBothPagesShowTheSameSceneBehindTheCard(): void
    {
        $scene = static function (string $html): string {
            self::assertSame(1, preg_match('~<div class="auth-scene" aria-hidden="true"[^>]*>.*?</svg>\s*</div>~s', $html, $m));
            return $m[0];
        };
        self::assertSame($scene(self::page('login.html')), $scene(self::page('signup.html')));
    }

    public function testEachPageOpensInItsOwnMode(): void
    {
        self::assertStringContainsString('<body class="auth" data-mode="signin">', self::page('login.html'));
        self::assertStringContainsString('<body class="auth" data-mode="signup">', self::page('signup.html'));
        self::assertStringContainsString('<title>Sign in - EcoSync</title>', self::page('login.html'));
        self::assertStringContainsString('<title>Create account - EcoSync</title>', self::page('signup.html'));
    }

    public function testTheCardSaysSignInNotLogIn(): void
    {
        $card = self::card(self::page('login.html'));
        self::assertStringNotContainsStringIgnoringCase('log in', $card);
        self::assertStringNotContainsStringIgnoringCase('sign up', $card);
        self::assertStringContainsString('role="tablist"', $card);
        // Field ids are unique on the one page: the sign-up form has its own.
        self::assertSame(1, substr_count($card, 'id="email"'));
        self::assertSame(1, substr_count($card, 'id="signup-email"'));
    }
}
