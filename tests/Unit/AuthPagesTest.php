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
        self::assertSame(1, preg_match('~<main id="main" class="auth-card"[^>]*>.*</main>~s', $html, $m));
        return $m[0];
    }

    public function testBothPagesShowTheSameCard(): void
    {
        self::assertSame(self::card(self::page('login.html')), self::card(self::page('signup.html')));
    }

    public function testBothPagesShowTheSameSceneAndDescription(): void
    {
        // Everything inside <body> is shared: the scene, the description beside the card and the card itself.
        $body = static function (string $html): string {
            self::assertSame(1, preg_match('~<body[^>]*>(.*)</body>~s', $html, $m));
            return $m[1];
        };
        self::assertSame($body(self::page('login.html')), $body(self::page('signup.html')));
        self::assertStringContainsString('class="auth-intro"', self::page('login.html'));
        self::assertStringContainsString('class="as-strip"', self::page('login.html'));
    }

    /** The changing text may not start a second session beside the sign-in, and its first message needs no script. */
    public function testTheChangingTextStartsWithoutAScriptAndWithoutASession(): void
    {
        foreach (['login.html', 'signup.html'] as $file) {
            self::assertStringContainsString('assets/js/auth-story.js', self::page($file), $file);
            self::assertMatchesRegularExpression('~<div class="story is-on">\s*<p class="auth-eyebrow">~', self::page($file), $file);
        }
        $js = (string) file_get_contents(dirname(__DIR__, 2) . '/public/assets/js/auth-story.js');
        self::assertStringContainsString("fetch('api/public/ecoboard.php', { credentials: 'omit' })", $js);
        self::assertDoesNotMatchRegularExpression('~\bApi\.(get|post|session)\((?!:)~', (string) preg_replace('~//.*~', '', $js));
        self::assertStringContainsString('prefers-reduced-motion: reduce', $js);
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

    /** On a first visit, two calls at once start two sessions, and the first Sign in could be refused (403). */
    public function testTheSignInPageStartsOneSession(): void
    {
        $js = (string) file_get_contents(dirname(__DIR__, 2) . '/public/assets/js/login.js');
        self::assertStringContainsString("Api.session().then(() => Api.get('api/auth/demo.php'))", $js);
        self::assertSame(1, substr_count($js, "Api.get('api/auth/demo.php')"));
    }

    /** The card used to stay an empty bar until the script ran, and a form without a method puts the password in the address. */
    public function testTheFormsShowAndStaySafeBeforeTheScriptRuns(): void
    {
        foreach (['login.html', 'signup.html'] as $file) {
            $html = self::page($file);
            self::assertStringContainsString('<section id="login">', $html, $file);
            self::assertStringContainsString('<noscript>', $html, $file);
            self::assertStringContainsString('<form id="login-form" method="post">', $html, $file);
            self::assertStringContainsString('<form id="signup-form" method="post">', $html, $file);
        }
    }
}
