<?php

declare(strict_types=1);

namespace Tests\Site;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../site/SiteBuilder.php';

final class SiteBuilderTest extends TestCase
{
    private string $tmp;
    private string $root;
    private string $out;

    protected function setUp(): void
    {
        $this->tmp = sys_get_temp_dir() . '/sitebuild_' . bin2hex(random_bytes(6));
        $this->root = $this->tmp . '/root';
        $this->out = $this->tmp . '/out';
        $this->put('site/src/index.html', '<!doctype html><a href="docs.html">docs</a><img src="img/use-case.png">');
        $this->put('site/src/docs.html', '<!doctype html><main><h1>Docs</h1></main>');
        $this->put('site/src/progress.html', '<!doctype html><main><!-- PROGRESS:body --></main>');
        $this->put('docs/diagrams/use-case.png', 'png1');
        $this->put('docs/diagrams/class-diagram.png', 'png2');
        $this->put('site/demo-data/timeline.json', '[]');
        $this->put('site/demo-data/refusals.json', '{}');
        $this->put('site/demo-data/checkin.json', '{}');
        $this->put('site/demo-data/extras.json', '{}');
        $this->put('docs/demo-script.md', "# Demo\n\n| a | b |\n|---|---|\n| 1 | 2 |\n");
    }

    protected function tearDown(): void
    {
        $this->rmrf($this->tmp);
    }

    private function put(string $rel, string $body): void
    {
        $p = $this->root . '/' . $rel;
        if (!is_dir(dirname($p))) {
            mkdir(dirname($p), 0777, true);
        }
        file_put_contents($p, $body);
    }

    /** Windows lets only administrators and developer mode make symlinks; CI on Linux always runs these tests. */
    private function link(string $target, string $link): void
    {
        if (!@symlink($target, $link)) {
            self::assertSame('Windows', PHP_OS_FAMILY, 'only Windows may refuse a symlink');
            self::markTestSkipped('this Windows account may not create symlinks');
        }
    }

    private function rmrf(string $p): void
    {
        if (is_link($p) || is_file($p)) {
            unlink($p);
            return;
        }
        if (!is_dir($p)) {
            return;
        }
        foreach (scandir($p) as $e) {
            if ($e !== '.' && $e !== '..') {
                $this->rmrf($p . '/' . $e);
            }
        }
        rmdir($p);
    }

    /** @return list<string> */
    private function build(): array
    {
        return (new \SiteBuilder($this->root, $this->out))->build();
    }

    public function testSuccessWritesFiles(): void
    {
        $this->assertSame([], $this->build());
        $this->assertFileExists($this->out . '/index.html');
        $this->assertFileExists($this->out . '/img/use-case.png');
        $this->assertFileExists($this->out . '/img/class-diagram.png');
        $headers = file_get_contents($this->out . '/_headers');
        $this->assertStringContainsString("/*\n  Content-Security-Policy: default-src 'self'; img-src 'self' data:; frame-ancestors 'none'; base-uri 'self'; form-action 'self'\n", $headers);
        $this->assertStringContainsString('  X-Content-Type-Options: nosniff', $headers);
        $this->assertStringContainsString('  Referrer-Policy: no-referrer', $headers);
        $this->assertStringContainsString('  Strict-Transport-Security: max-age=31536000', $headers, 'SCRUM-106: HSTS');
        $this->assertStringContainsString('  X-Frame-Options: DENY', $headers, 'SCRUM-103: older browsers that ignore frame-ancestors');
        $this->assertStringContainsString('  Permissions-Policy: accelerometer=(), camera=(), geolocation=()', $headers, 'SCRUM-103: no device features');
    }

    public function testOutIsEmptiedFirst(): void
    {
        mkdir($this->out, 0777, true);
        file_put_contents($this->out . '/stale.txt', 'x');
        $this->build();
        $this->assertFileDoesNotExist($this->out . '/stale.txt');
    }

    public function testMissingDiagramFails(): void
    {
        unlink($this->root . '/docs/diagrams/class-diagram.png');
        $this->assertContains(
            'docs/diagrams/class-diagram.png is missing: merge PR #19 (SCRUM-14) first',
            $this->build()
        );
    }

    /** @return array<string, array{string, string}> */
    public static function leaks(): array
    {
        return [
            'php file' => ['site/src/x.php', '<?php'],
            'env file' => ['site/src/.env', 'A=1'],
            'env variant' => ['site/src/.env.local', 'A=1'],
            'sql file' => ['site/src/a.sql', 'select 1'],
            'vendor dir' => ['site/src/vendor/a.txt', 'x'],
            'config dir' => ['site/src/config/a.txt', 'x'],
            '.git dir' => ['site/src/.git/HEAD', 'x'],
            'superadmin' => ['site/src/a.txt', 'mail SuperAdmin@example.com'],
            'password' => ['site/src/a.js', 'ecosync@2026'],
            'github link' => ['site/src/a.txt', 'https://GitHub.com/mahadi2002/EcoSync/issues'],
            'ghp token' => ['site/src/a.json', '{"t":"ghp_' . str_repeat('a', 24) . '"}'],
            'ghs token' => ['site/src/a.txt', 'ghs_' . str_repeat('B', 22)],
            'pat token' => ['site/src/a.svg', 'github_pat_' . str_repeat('1', 25)],
            'no extension' => ['site/src/notes', 'EcoSync@2026'],
            'mjs file' => ['site/src/a.mjs', 'superadmin@x'],
            'webmanifest' => ['site/src/m.webmanifest', 'ghp_' . str_repeat('a', 24)],
            'operator password' => ['site/src/a.txt', 'Operator@2026'],
            'demo account email' => ['site/src/a.txt', 'operator@ecosync.local'],
            'srcset external' => ['site/src/index.html', '<img src="a.png" srcset="https://evil.example/x.png 1x">'],
            'css external url' => ['site/src/site.css', 'body { background: url(https://evil.example/t.png); }'],
            'data anchor' => ['site/src/index.html', '<a href="data:text/html,hi">x</a>'],
            'entity github link' => ['site/src/index.html', '<a href="https://github&#46;com/mahadi2002/ecosync">x</a>'],
            'entity password in text' => ['site/src/index.html', '<p>Operator&#64;2026</p>'],
            'style block url' => ['site/src/index.html', '<style>body{background:url(https://evil.example/a.png)}</style>'],
            'html5 entity url' => ['site/src/index.html', '<p style="background:url(https&colon;//evil.example/a.png)">x</p>'],
            'css escaped url' => ['site/src/site.css', 'a { background: url("\\/\\/evil.example/a.png"); }'],
            'css import' => ['site/src/site.css', '@import "https://evil.example/a.css";'],
            'gt inside attribute' => ['site/src/index.html', '<a title="a>b" href="missing.html">x</a>'],
        ];
    }

    #[DataProvider('leaks')]
    public function testLeakFails(string $path, string $body): void
    {
        $this->put($path, $body);
        $this->assertNotSame([], $this->build());
    }

    public function testBrokenRelativeLinkFails(): void
    {
        $this->put('site/src/index.html', '<a href="nope.html">x</a>');
        $errs = $this->build();
        $this->assertNotSame([], $errs);
        $this->assertStringContainsString('nope.html', implode("\n", $errs));
    }

    public function testDirectoryLinkResolvesToIndex(): void
    {
        $this->put('site/src/foo/index.html', '<p>foo</p>');
        $this->put('site/src/index.html', '<a href="foo/?a=1#b">x</a><a href="#top">t</a><a href="mailto:a@b.c">m</a><img src="data:image/png;base64,AA">');
        $this->assertSame([], $this->build());
    }

    public function testExternalAnchorPasses(): void
    {
        $this->put('site/src/index.html', '<a href="https://example.com/x">x</a>');
        $this->assertSame([], $this->build());
    }

    public function testExternalSrcFails(): void
    {
        $this->put('site/src/index.html', '<script src="https://cdn.example.com/a.js"></script>');
        $this->assertNotSame([], $this->build());
    }

    public function testTheRehearsalScriptIsNeverPublished(): void
    {
        $this->put('docs/demo-script.md', "# Rehearsal\n\nDELETE FROM login_attempts; restart XAMPP. Swap names here.\n");
        $this->assertSame([], $this->build());
        $files = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->out, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            $body = (string) file_get_contents((string) $file);
            $this->assertStringNotContainsString('login_attempts', $body, (string) $file);
            $this->assertStringNotContainsString('Swap names', $body, (string) $file);
            $files[] = $file;
        }
        $this->assertNotSame([], $files);
        $this->assertStringContainsString('<h1>Docs</h1>', (string) file_get_contents($this->out . '/docs.html'), 'docs.html is published as written');
    }

    public function testPagesGetCanonicalAndSocialTagsAndIcons(): void
    {
        $this->put('site/src/index.html', '<!doctype html><html><head><title>EcoSync &amp; more</title><meta name="description" content="A &quot;short&quot; line."></head><body><a href="docs.html">d</a></body></html>');
        $this->put('site/src/faq.html', '<!doctype html><html><head><title>FAQ</title><meta name="description" content="Answers."></head><body></body></html>');
        $this->put('site/src/404.html', '<!doctype html><html><head><title>Not found</title><meta name="description" content="None."><meta name="robots" content="noindex"></head><body></body></html>');
        $this->put('site/src/demo/index.html', '<!doctype html><html><head><title>Demo</title><meta name="description" content="Demo."></head><body></body></html>');
        foreach (['favicon.svg', 'favicon-32.png', 'apple-touch-icon.png', 'site.webmanifest', 'og-image.png'] as $f) {
            $this->put("site/src/$f", 'x');
        }
        $this->assertSame([], $this->build());
        $index = (string) file_get_contents($this->out . '/index.html');
        $this->assertStringContainsString('<link rel="canonical" href="https://ecosync.mahadihasantanmay.com/">', $index);
        $this->assertStringContainsString('<meta property="og:title" content="EcoSync &amp; more">', $index);
        $this->assertStringContainsString('<meta property="og:description" content="A &quot;short&quot; line.">', $index);
        $this->assertStringContainsString('<meta property="og:image" content="https://ecosync.mahadihasantanmay.com/og-image.png">', $index);
        $this->assertStringContainsString('<meta name="twitter:card" content="summary_large_image">', $index);
        $this->assertStringContainsString('<link rel="icon" href="favicon.svg" type="image/svg+xml">', $index);
        $this->assertStringContainsString('<link rel="manifest" href="site.webmanifest">', $index);
        $this->assertStringContainsString('<link rel="canonical" href="https://ecosync.mahadihasantanmay.com/faq">', (string) file_get_contents($this->out . '/faq.html'));
        $demo = (string) file_get_contents($this->out . '/demo/index.html');
        $this->assertStringContainsString('<link rel="canonical" href="https://ecosync.mahadihasantanmay.com/demo/">', $demo);
        $this->assertStringContainsString('<link rel="icon" href="../favicon.svg"', $demo);
        $notFound = (string) file_get_contents($this->out . '/404.html');
        $this->assertStringNotContainsString('rel="canonical"', $notFound, 'a page that is not indexed has no canonical link');
        $this->assertStringNotContainsString('og:url', $notFound);
        $this->assertStringContainsString('<link rel="icon" href="/favicon.svg"', $notFound, 'the 404 page links from the site root');
        $this->build();
        $this->assertSame(1, substr_count((string) file_get_contents($this->out . '/index.html'), 'og:title'), 'tags are added once');
    }

    public function testSitemapListsTheSitePagesThatExist(): void
    {
        $this->put('site/src/faq.html', '<p>faq</p>');
        $this->assertSame([], $this->build());
        $map = (string) file_get_contents($this->out . '/sitemap.xml');
        $this->assertStringContainsString('<loc>https://ecosync.mahadihasantanmay.com/</loc>', $map);
        $this->assertStringContainsString('<loc>https://ecosync.mahadihasantanmay.com/faq</loc>', $map);
        $this->assertStringContainsString('<loc>https://ecosync.mahadihasantanmay.com/progress</loc>', $map);
        $this->assertStringNotContainsString('how-it-works', $map, 'a page that is not in the build is not listed');
        $this->assertNotFalse(simplexml_load_string($map));
    }

    /** @return array<string, array{string}> */
    public static function badCanonicals(): array
    {
        return [
            'other host' => ['https://evil.example/'],
            'look-alike host' => ['https://ecosync.mahadihasantanmay.com.evil.example/'],
            'missing page' => ['https://ecosync.mahadihasantanmay.com/nope'],
            'dot dot' => ['https://ecosync.mahadihasantanmay.com/../x'],
            'relative' => ['docs.html'],
        ];
    }

    #[DataProvider('badCanonicals')]
    public function testACanonicalLinkMustNameAPageOfThisSite(string $href): void
    {
        $this->put('site/src/index.html', '<!doctype html><html><head><link rel="canonical" href="' . $href . '"></head><body></body></html>');
        $this->assertNotSame([], $this->build());
    }

    public function testRefusesAnOutputFolderThatHoldsTheSource(): void
    {
        $errors = (new \SiteBuilder($this->root, $this->root))->build();
        $this->assertNotSame([], $errors);
        $this->assertFileExists($this->root . '/site/src/index.html');
        $errors = (new \SiteBuilder($this->root, $this->root . '/site'))->build();
        $this->assertNotSame([], $errors);
        $this->assertFileExists($this->root . '/site/src/index.html');
    }

    /** @return array<string, array{string}> */
    public static function unsafeOuts(): array
    {
        return [
            '.git' => ['.git'], 'docs' => ['docs'], 'inside src' => ['site/src/out'], 'repo root' => [''], 'site' => ['site'],
            'dotdot to .git' => ['site/dist/nope/../../../.git'], 'dotdot to docs' => ['site/dist/../../docs'],
        ];
    }

    #[DataProvider('unsafeOuts')]
    public function testRefusesAnOutputFolderInsideTheRepoOtherThanSiteDist(string $rel): void
    {
        $this->put('.git/HEAD', 'ref');
        mkdir($this->root . '/site/dist'); // an earlier build left it; the .. bypass needs it to exist
        $out = rtrim($this->root . '/' . $rel, '/');
        $errors = (new \SiteBuilder($this->root, $out))->build();
        $this->assertNotSame([], $errors);
        $this->assertFileExists($this->root . '/.git/HEAD');
        $this->assertFileExists($this->root . '/docs/demo-script.md');
        $this->assertFileExists($this->root . '/site/src/index.html');
        $this->assertDirectoryDoesNotExist($this->root . '/site/src/out');
        // Nothing may be written anywhere in the repo either.
        $this->assertFileDoesNotExist($this->root . '/.git/index.html');
        $this->assertFileDoesNotExist($this->root . '/docs/index.html');
        $this->assertFileDoesNotExist($this->root . '/index.html');
        $this->assertFileDoesNotExist($this->root . '/site/dist/index.html');
    }

    public function testSiteDistInsideTheRepoIsAllowed(): void
    {
        $this->assertSame([], (new \SiteBuilder($this->root, $this->root . '/site/dist'))->build());
        $this->assertFileExists($this->root . '/site/dist/index.html');
    }

    public function testSymlinkInSourceFails(): void
    {
        $this->put('secret.txt', 'DB_PASS=hunter2');
        $this->link('../../secret.txt', $this->root . '/site/src/s.txt');
        $this->assertNotSame([], $this->build());
    }

    public function testDeployTokenValueInOutputFails(): void
    {
        putenv('CLOUDFLARE_API_TOKEN=cf-test-token-value-1234567890');
        try {
            $this->put('site/src/a.txt', 'cf-test-token-value-1234567890');
            $errors = $this->build();
            $this->assertNotSame([], $errors);
            $this->assertStringNotContainsString('cf-test-token-value', implode("\n", $errors));
        } finally {
            putenv('CLOUDFLARE_API_TOKEN');
        }
    }

    public function testEveryDiagramIsCopied(): void
    {
        $this->put('docs/diagrams/device-state.png', 'png3');
        $this->assertSame([], $this->build());
        $this->assertFileExists($this->out . '/img/device-state.png');
    }

    public function testDeployTokenNeverAppearsInAnyError(): void
    {
        putenv('CLOUDFLARE_API_TOKEN=cfTOKENsecret123');
        try {
            $this->put('site/src/index.html', '<a href="https://x.example/?t=cfTOKENsecret123">a</a><img src="https://x.example/cfTOKENsecret123.png"><a href="cfTOKENsecret123.html">b</a>');
            $errors = $this->build();
            $this->assertNotSame([], $errors);
            $this->assertStringNotContainsString('cfTOKENsecret123', implode("\n", $errors));
        } finally {
            putenv('CLOUDFLARE_API_TOKEN');
        }
    }

    public function testSymlinkedSourceFolderFails(): void
    {
        $this->put('ext/src/index.html', '<p>x</p>');
        $this->rmrf($this->root . '/site/src');
        symlink($this->root . '/ext/src', $this->root . '/site/src');
        $errors = (new \SiteBuilder($this->root, $this->root . '/ext/src/out'))->build();
        $this->assertNotSame([], $errors);
        $this->assertDirectoryDoesNotExist($this->root . '/ext/src/out');
    }

    public function testOrdinaryAtSignsAreNotRedactedOrRefused(): void
    {
        $this->put('site/src/index.html', '<p>Join us at Summit@2026 or mail team@2026.events.org</p>');
        $this->assertSame([], $this->build());
        $this->assertStringContainsString('team@2026.events.org', (string) file_get_contents($this->out . '/index.html'));
    }

    public function testDataUrlInSrcsetFailsWithItsOwnMessage(): void
    {
        $this->put('site/src/index.html', '<img src="data:image/png;base64,AA" srcset="data:image/png;base64,AAAA 1x">');
        $this->assertContains('index.html: data: URL not allowed in srcset', $this->build());
    }

    public function testDeployTokenNeverAppearsInEarlyErrors(): void
    {
        putenv('CLOUDFLARE_API_TOKEN=cfTOKENsecret123');
        try {
            $this->put('elsewhere.txt', 'x');
            $this->link($this->root . '/elsewhere.txt', $this->root . '/site/src/cfTOKENsecret123.html');
            $errors = $this->build();
            $this->assertNotSame([], $errors);
            $this->assertStringNotContainsString('cfTOKENsecret123', implode("\n", $errors));
            $errors = (new \SiteBuilder($this->root, $this->tmp . '/cfTOKENsecret123/../o3'))->build();
            $this->assertNotSame([], $errors);
            $this->assertStringNotContainsString('cfTOKENsecret123', implode("\n", $errors));
        } finally {
            putenv('CLOUDFLARE_API_TOKEN');
        }
    }

    public function testPercentEncodedTokenInALinkFails(): void
    {
        putenv('CLOUDFLARE_API_TOKEN=cfTOKENsecret123');
        try {
            $this->put('site/src/index.html', '<a href="https://x.example/?t=%63fTOKENsecret123">a</a>');
            $this->assertNotSame([], $this->build());
        } finally {
            putenv('CLOUDFLARE_API_TOKEN');
        }
    }

    public function testDotRootAndDotOutStillWork(): void
    {
        $cwd = getcwd();
        chdir($this->root);
        try {
            $this->assertSame([], (new \SiteBuilder('.', './site/dist'))->build());
            $this->assertFileExists($this->root . '/site/dist/index.html');
            $this->assertNotSame([], (new \SiteBuilder('.', './docs'))->build());
            $this->assertFileExists($this->root . '/docs/demo-script.md');
        } finally {
            chdir((string) $cwd);
        }
    }
}
