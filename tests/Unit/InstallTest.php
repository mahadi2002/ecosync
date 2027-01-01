<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** EcoSync can be installed like an app: the manifest, its icons and the page for no connection fit together. */
final class InstallTest extends TestCase
{
    private const PUBLIC = __DIR__ . '/../../public/';

    public function testTheManifestPointsAtRealPagesAndIcons(): void
    {
        $m = json_decode((string) file_get_contents(self::PUBLIC . 'manifest.json'), true, 16, JSON_THROW_ON_ERROR);
        self::assertSame('standalone', $m['display']);
        foreach ([$m['start_url'], ...array_column($m['shortcuts'], 'url')] as $url) {
            self::assertFileExists(self::PUBLIC . ltrim((string) $url, '/'));
        }
        foreach ($m['icons'] as $icon) {
            [$width, $height] = getimagesize(self::PUBLIC . ltrim((string) $icon['src'], '/')) ?: [0, 0];
            self::assertSame($icon['sizes'], "{$width}x{$height}", $icon['src']);
        }
        self::assertContains('maskable', array_column($m['icons'], 'purpose'));
    }

    public function testEverySignedInPageAndTheWaysInHaveIt(): void
    {
        foreach (glob(self::PUBLIC . '*.html') ?: [] as $file) {
            $html = (string) file_get_contents($file);
            if (str_contains($html, '<header class="topbar">') || in_array(basename($file), ['home.html', 'login.html', 'signup.html'], true)) {
                self::assertStringContainsString('<link rel="manifest" href="/manifest.json">', $html, basename($file));
                self::assertStringContainsString('assets/js/install.js', $html, basename($file));
            }
        }
    }

    /** What the offline page needs is what the service worker keeps, and nothing else: no page and no reading. */
    public function testOnlyTheOfflinePageIsKept(): void
    {
        self::assertSame(1, preg_match('~const FILES = \[(.*?)\];~', (string) file_get_contents(self::PUBLIC . 'sw.js'), $m));
        self::assertSame("'/offline.html', '/assets/css/offline.css'", $m[1]);
        $offline = (string) file_get_contents(self::PUBLIC . 'offline.html');
        self::assertStringNotContainsString('<script', $offline);
        self::assertSame(1, preg_match_all('~rel="stylesheet"~', $offline));
    }
}
