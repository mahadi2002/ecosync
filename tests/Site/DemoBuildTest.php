<?php

declare(strict_types=1);

namespace Tests\Site;

use PHPUnit\Framework\TestCase;
use SiteBuilder;

require_once __DIR__ . '/../../site/SiteBuilder.php';

/** The demo part of the build (SCRUM-68): the app's own pages and JS copied into dist/demo/ and wired to demo-api.js. */
final class DemoBuildTest extends TestCase
{
    private const REPO = __DIR__ . '/../..';
    private string $tmp;
    private string $root;
    private string $out;

    protected function setUp(): void
    {
        $this->tmp = sys_get_temp_dir() . '/demobuild_' . bin2hex(random_bytes(6));
        $this->root = $this->tmp . '/root';
        $this->out = $this->tmp . '/out';
        foreach (['site/src', 'site/demo-data', 'public', 'docs/demo-script.md'] as $path) {
            $this->copy(self::REPO . '/' . $path, $this->root . '/' . $path);
        }
        $this->put('docs/diagrams/use-case.png', 'png1');
        $this->put('docs/diagrams/class-diagram.png', 'png2');
        $this->put('docs/diagrams/er-diagram.png', 'png3');
        $this->put('docs/diagrams/device-state.png', 'png4');
    }

    protected function tearDown(): void
    {
        $this->rmrf($this->tmp);
    }

    /** @return list<string> */
    private function build(): array
    {
        return (new SiteBuilder($this->root, $this->out))->build();
    }

    private function out(string $rel): string
    {
        return (string) file_get_contents($this->out . '/' . $rel);
    }

    public function testRealPagesBuildWithoutErrors(): void
    {
        $this->assertSame([], $this->build());
    }

    public function testEveryPageHasOneDescriptionIconsAndASocialPreview(): void
    {
        $this->assertSame([], $this->build());
        $pages = ['index.html', 'how-it-works.html', 'faq.html', 'docs.html', 'progress.html', '404.html', 'demo/index.html'];
        foreach (['dashboard', 'zones', 'checkin', 'reports', 'alerts', 'rules'] as $page) {
            $pages[] = "demo/$page.html";
        }
        foreach ($pages as $page) {
            $html = $this->out($page);
            $this->assertSame(1, preg_match_all('~<meta\s+name="description"~', $html), "$page: one description");
            $this->assertSame(1, substr_count($html, 'rel="icon" href="') - substr_count($html, 'favicon-32.png'), "$page: one SVG icon");
            $this->assertSame(1, substr_count($html, 'property="og:title"'), "$page: social preview");
            $this->assertStringContainsString('og-image.png', $html, $page);
        }
        foreach (['favicon.svg', 'favicon-32.png', 'apple-touch-icon.png', 'icon-192.png', 'icon-512.png', 'og-image.png', 'site.webmanifest', 'sitemap.xml', 'robots.txt'] as $file) {
            $this->assertFileExists($this->out . '/' . $file);
        }
        [$w, $h] = (array) getimagesize($this->out . '/og-image.png');
        $this->assertSame([1200, 630], [$w, $h]);
        $manifest = json_decode($this->out('site.webmanifest'), true, 512, JSON_THROW_ON_ERROR);
        foreach ($manifest['icons'] as $icon) {
            $this->assertFileExists($this->out . $icon['src']);
        }
    }

    public function testDocsAreTheUserGuideNotTheRehearsalScript(): void
    {
        $this->assertSame([], $this->build());
        $docs = $this->out('docs.html');
        $this->assertStringContainsString('id="api"', $docs);
        $this->assertStringContainsString('api/readings.php', $docs);
        foreach (['phpMyAdmin', 'login_attempts', 'XAMPP Control', 'Swap names'] as $internal) {
            $this->assertStringNotContainsString($internal, $docs);
        }
    }

    public function testDemoPagesUseDemoApiNotApi(): void
    {
        $this->build();
        foreach (['dashboard', 'zones', 'checkin', 'reports', 'alerts', 'rules'] as $page) {
            $html = $this->out("demo/$page.html");
            $this->assertStringContainsString('<script src="assets/demo-api.js" defer></script>', $html, $page);
            $this->assertStringNotContainsString('api.js"', str_replace('demo-api.js"', '', $html), $page);
            $this->assertStringNotContainsString('assets/js/api.js', $html, $page);
        }
        $this->assertFileExists($this->out . '/demo/assets/demo-api.js');
        $this->assertFileDoesNotExist($this->out . '/demo/assets/js/api.js');
    }

    public function testPageScriptsAndStyleAreCopiedButNotTheOthers(): void
    {
        $this->build();
        foreach (['dashboard.js', 'simulation.js', 'zones.js', 'checkin.js', 'reports.js', 'alerts.js', 'rules.js'] as $js) {
            $this->assertFileExists($this->out . "/demo/assets/js/$js");
        }
        // SCRUM-127: the visitor's own account and place; SCRUM-128: the summaries and the Eco Board.
        foreach (['login.js', 'signup.js', 'setup.js', 'monthly.js', 'yearly.js', 'ecoboard.js'] as $js) {
            $this->assertFileExists($this->out . "/demo/assets/js/$js");
        }
        $this->assertFileDoesNotExist($this->out . '/demo/assets/js/users.js');
        $this->assertFileExists($this->out . '/demo/assets/css/app.css');
        foreach (['login.html', 'signup.html', 'setup.html', 'monthly.html', 'yearly.html', 'ecoboard.html'] as $page) {
            $this->assertFileExists($this->out . "/demo/$page");
        }
        $this->assertFileDoesNotExist($this->out . '/demo/users.html');
        $this->assertFileDoesNotExist($this->out . '/demo/weekly.html');
    }

    public function testLoginLeadsToTheDemoDashboardNotTheAppStartPage(): void
    {
        $this->assertSame([], $this->build());
        $js = $this->out('demo/assets/js/login.js');
        $this->assertStringNotContainsString("'./'", $js);
        $this->assertSame(2, substr_count($js, "'dashboard.html'"));
        // The app's own script is unchanged.
        $this->assertStringContainsString("return './';", (string) file_get_contents($this->root . '/public/assets/js/login.js'));
    }

    public function testAChangedLoginScriptFailsTheBuild(): void
    {
        $this->put('public/assets/js/login.js', "'use strict';\nwindow.location.assign('elsewhere.html');\n");
        $errors = $this->build();
        $this->assertNotEmpty(array_filter($errors, static fn (string $e): bool => str_contains($e, 'login.js changed')));
    }

    public function testTheEcoBoardGetsDemoApiBeforeItsScript(): void
    {
        $this->assertSame([], $this->build());
        $html = $this->out('demo/ecoboard.html');
        $this->assertMatchesRegularExpression('~<script src="assets/demo-api\.js" defer></script>\s*(?:<script src="assets/js/format\.js(\?v=\w+)?" defer></script>\s*)?<script src="assets/js/ecoboard\.js(\?v=\w+)?" defer></script>~', $html);
    }

    public function testSetUpDataComesFromTheAppClasses(): void
    {
        $this->assertSame([], $this->build());
        $data = json_decode($this->out('demo/data/setup.json'), true);
        $this->assertSame(\App\Services\SetupService::PLACE_TYPES, $data['options']['place_types']);
        $this->assertSame(\App\Services\ZoneService::ALLOWED_TYPES, $data['options']['room_types']);
        $this->assertSame((new \App\Devices\ApplianceCatalogue())->toArray(), $data['catalogue']);
        $this->assertSame(\App\Services\SetupService::PLACE_TYPES, array_values(array_intersect(\App\Services\SetupService::PLACE_TYPES, array_keys($data['tariffs']))));
        $this->assertEquals(['code' => 'LT-A', 'flat' => 8, 'off_peak' => 8, 'peak' => 8], $data['tariffs']['HOME']);
        $this->assertSame(['start' => '17:00', 'end' => '23:00'], $data['peak']);
        $this->assertSame(0.55, (float) $data['carbon_factor_kg_per_kwh']);
    }

    public function testPagesBuiltFromTheRecordedDaySaySo(): void
    {
        $this->assertSame([], $this->build());
        foreach (['monthly', 'yearly'] as $page) {
            $this->assertStringContainsString('built from the recorded day', $this->out("demo/$page.html"), $page);
        }
        $this->assertStringContainsString('In the real app a link in your email opens the account', $this->out('demo/signup.html'));
        $this->assertStringContainsString('Do not use a real password', $this->out('demo/signup.html'));
    }

    public function testLinksAreRewritten(): void
    {
        $this->build();
        foreach (['dashboard', 'zones'] as $page) {
            $html = $this->out("demo/$page.html");
            $this->assertStringContainsString('<a class="brand" href="../">', $html, $page);
            $this->assertStringNotContainsString('users.html', $html, $page);
            $this->assertStringNotContainsString('problems-link', $html, $page);
            $this->assertStringNotContainsString('share-link', $html, $page);
            $this->assertStringContainsString('id="users-link" hidden', $html, $page);
            $this->assertMatchesRegularExpression('~<a [^>]*id="logout"[^>]*href="\.\./"[^>]*>|<a [^>]*href="\.\./"[^>]*id="logout"[^>]*>~', $html, $page);
            $this->assertStringNotContainsString('<button class="profile-link" type="button" id="logout">', $html, $page);
        }
    }

    public function testBannerIsInsertedOnceAsANoteWithoutScript(): void
    {
        $this->build();
        foreach (['dashboard', 'zones', 'checkin', 'reports', 'alerts', 'rules', 'login', 'signup', 'setup', 'monthly', 'yearly', 'ecoboard'] as $page) {
            $html = $this->out("demo/$page.html");
            $this->assertSame(1, substr_count($html, 'class="demo-banner" role="region" aria-label="Demo notice"'), $page);
            $this->assertStringContainsString('your data stays in this browser only. Sensor data is recorded.', $html, $page);
            $this->assertStringContainsString('reset when you reload', $html, $page);
            $this->assertStringContainsString('<link rel="stylesheet" href="assets/demo.css">', $html, $page);
            $this->assertMatchesRegularExpression('~<body[^>]*>\s*<div class="demo-banner" role="region" aria-label="Demo notice">~', $html, $page);
        }
        // A demo copy cannot be installed like the app, so install.js and the manifest stay out.
        $this->assertStringNotContainsString('install.js', $this->out('demo/dashboard.html'));
        $this->assertStringNotContainsString('whats-new.js', $this->out('demo/dashboard.html'));
        $this->assertStringNotContainsString('rel="manifest" href="/manifest.json"', $this->out('demo/dashboard.html'));
        // api.js is swapped for demo-api.js: no other script is added or lost.
        $this->assertSame(
            substr_count((string) file_get_contents(self::REPO . '/public/dashboard.html'), '<script') - 2,
            substr_count($this->out('demo/dashboard.html'), '<script')
        );
    }

    public function testRecordingIsCopiedUnchanged(): void
    {
        $this->build();
        foreach (['timeline.json', 'refusals.json', 'checkin.json', 'extras.json'] as $file) {
            $this->assertFileEquals(self::REPO . "/site/demo-data/$file", $this->out . "/demo/data/$file");
        }
    }

    public function testChartJsIsCopiedWithItsLicence(): void
    {
        $this->build();
        $html = $this->out('demo/reports.html');
        $this->assertStringContainsString('src="assets/lib/chart.umd.js"', $html);
        $this->assertStringNotContainsString('assets/vendor/', $html);
        $this->assertFileEquals(self::REPO . '/public/assets/vendor/chartjs/chart.umd.js', $this->out . '/demo/assets/lib/chart.umd.js');
        $this->assertFileEquals(self::REPO . '/public/assets/vendor/chartjs/LICENSE.md', $this->out . '/demo/assets/lib/chart.LICENSE.md');
        $this->assertDirectoryDoesNotExist($this->out . '/demo/assets/vendor');
    }

    public function testUnknownVendoredScriptFailsClosed(): void
    {
        $page = (string) file_get_contents($this->root . '/public/reports.html');
        file_put_contents($this->root . '/public/reports.html', str_replace('assets/vendor/chartjs/chart.umd.js', 'assets/vendor/other/lib.js', $page));
        $errors = $this->build();
        $this->assertNotEmpty(array_filter($errors, static fn (string $e): bool => str_contains($e, 'assets/vendor/other/lib.js')));
    }

    public function testMissingRecordingFailsClosed(): void
    {
        unlink($this->root . '/site/demo-data/timeline.json');
        $errors = $this->build();
        $this->assertContains('site/demo-data/timeline.json is missing: run php site/recorder/record.php --out=site/demo-data', $errors);
    }

    public function testBrokenRecordingJsonFails(): void
    {
        file_put_contents($this->root . '/site/demo-data/refusals.json', '{nope');
        $this->assertContains('site/demo-data/refusals.json is not valid JSON', $this->build());
    }

    public function testEmailInTheRecordingFails(): void
    {
        file_put_contents($this->root . '/site/demo-data/checkin.json', '{"tokens":{},"who":"someone@example.org"}');
        $errors = $this->build();
        $this->assertNotEmpty(array_filter($errors, static fn (string $e): bool => str_contains($e, 'site/demo-data/checkin.json') && str_contains($e, '@')));
    }

    public function testPasswordLikeContentInTheRecordingFails(): void
    {
        file_put_contents($this->root . '/site/demo-data/checkin.json', '{"tokens":{},"x":"EcoSync@2026"}');
        $this->assertNotEmpty($this->build());
    }

    public function testBannerIsOneLineOnAPhone(): void
    {
        $this->build();
        $html = $this->out('demo/dashboard.html');
        $this->assertStringContainsString('<strong>Demo:</strong> your data stays in this browser only. Sensor data is recorded.', $html);
        $this->assertStringContainsString('<a href="../index.html">Back to site</a>', $html);
        $this->assertStringContainsString('class="demo-banner-note"', $html);
        $css = $this->out('demo/assets/demo.css');
        $this->assertMatchesRegularExpression('~@media \(max-width: 760px\)\s*\{[^}]*\}\s*\.demo-banner-note \{ display: none; \}~', $css);
    }

    public function testEmptyStatesAreWordedForTheReplayedDay(): void
    {
        $this->assertSame([], $this->build());
        $dash = $this->out('demo/dashboard.html');
        $this->assertStringContainsString('<p class="muted empty" id="feed-empty">Press Play to start the day. Rule decisions appear here.</p>', $dash);
        $this->assertStringContainsString('id="kpi-saved-sub" data-empty="Shown when the day has played to 23:59. Press Play to start it."', $dash);
        // The app's own page keeps its words.
        $this->assertStringContainsString('id="feed-empty">Loading the latest activity</p>', (string) file_get_contents($this->root . '/public/dashboard.html'));
    }

    /** The weekly report is not in the demo, but the monthly and yearly summaries are (SCRUM-128, SCRUM-129). */
    public function testTheDemoReportsLinkTheMonthlyAndYearlySummariesOnly(): void
    {
        $this->assertSame([], $this->build());
        $this->assertStringContainsString('id="weekly-link"', (string) file_get_contents($this->root . '/public/reports.html'));
        $html = $this->out('demo/reports.html');
        $this->assertStringNotContainsString('weekly-link', $html);
        $this->assertStringNotContainsString('Weekly summary', $html);
        // Each link is its title, then an optional short note about what the page shows.
        $this->assertMatchesRegularExpression('~href="monthly\.html">Monthly summary(?:<span class="tab-note">[^<]+</span>)?</a>~', $html);
        $this->assertMatchesRegularExpression('~href="yearly\.html">Yearly summary(?:<span class="tab-note">[^<]+</span>)?</a>~', $html);
        foreach (['monthly', 'yearly'] as $page) {
            $this->assertStringNotContainsString('Weekly summary', $this->out("demo/$page.html"), $page);
        }
    }

    /** The demo approves a sign-up at once, so the app's "a Super Admin approves" line is dropped. */
    public function testTheDemoSignUpDoesNotSayASuperAdminApproves(): void
    {
        $this->assertSame([], $this->build());
        $html = $this->out('demo/signup.html');
        $this->assertStringNotContainsString('A Super Admin approves new accounts before the first sign-in.', $html);
        $this->assertStringContainsString('In the real app a link in your email opens the account', $html);
    }

    public function testCheckinListsTheDemoRoomsAsLinks(): void
    {
        $this->assertSame([], $this->build());
        $html = $this->out('demo/checkin.html');
        $this->assertStringContainsString('<h1>Room check-in</h1>', $html);
        $tokens = json_decode((string) file_get_contents($this->root . '/site/demo-data/checkin.json'), true)['tokens'];
        $this->assertNotEmpty($tokens);
        foreach ($tokens as $token => $name) {
            $this->assertStringContainsString('<a href="checkin.html?token=' . $token . '">' . htmlspecialchars($name) . '</a>', $html);
        }
        $this->assertStringNotContainsString('demo-rooms', $this->out('demo/dashboard.html'));
    }

    public function testARoomTokenThatIsNotLettersAndDigitsFailsTheBuild(): void
    {
        file_put_contents($this->root . '/site/demo-data/checkin.json', '{"tokens":{"a\"><script>":"Room"},"bad_token":{"status":404,"message":"x"}}');
        $errors = $this->build();
        $this->assertContains('site/demo-data/checkin.json: a room token must be letters and digits with a name', $errors);
        $this->assertStringNotContainsString('<script>"', $this->out('demo/checkin.html'));
    }

    public function testALinkToAnAppPageOutsideTheDemoLosesItsHref(): void
    {
        $dash = (string) file_get_contents($this->root . '/public/dashboard.html');
        file_put_contents(
            $this->root . '/public/dashboard.html',
            str_replace('<a href="zones.html">Rooms</a>', '<a href="zones.html">Rooms</a><a href="weekly.html">Weekly</a>', $dash)
        );
        $this->assertSame([], $this->build());
        $html = $this->out('demo/dashboard.html');
        $this->assertStringContainsString('<a>Weekly</a>', $html);
        $this->assertStringContainsString('<a href="zones.html">Rooms</a>', $html);
    }

    public function testTheAppFontsAreCopiedForTheDemoStylesheet(): void
    {
        $this->assertSame([], $this->build());
        foreach (['inter.woff2', 'plus-jakarta-sans.woff2', 'jetbrains-mono-500.woff2', 'OFL-inter.txt'] as $font) {
            $this->assertFileExists($this->out . "/demo/assets/fonts/$font");
        }
        $this->assertStringContainsString('url("../fonts/inter.woff2")', (string) file_get_contents($this->out . '/demo/assets/css/app.css'));
    }

    public function testAMissingAppPageIsSkipped(): void
    {
        unlink($this->root . '/public/zones.html');
        unlink($this->root . '/public/assets/js/zones.js');
        // Every demo page that links to the Zones page (SCRUM-127/128 added setup, monthly and yearly).
        foreach (['dashboard', 'reports', 'planner', 'alerts', 'rules', 'setup', 'monthly', 'yearly'] as $page) {
            $html = (string) file_get_contents($this->root . "/public/$page.html");
            file_put_contents($this->root . "/public/$page.html", preg_replace('~<a\b[^>]*href="zones\.html[^"]*"[^>]*>[^<]*</a>~', '', $html));
        }
        $index = (string) file_get_contents($this->root . '/site/src/demo/index.html');
        $index = (string) preg_replace('~<div class="card lift">\s*<h3><a href="zones\.html">Rooms and devices</a></h3>.*?</div>~s', '', $index, -1, $removed);
        $this->assertSame(1, $removed, 'the demo index lists the zones page as one card');
        file_put_contents($this->root . '/site/src/demo/index.html', $index);
        $this->assertSame([], $this->build());
        $this->assertFileDoesNotExist($this->out . '/demo/zones.html');
        $this->assertFileExists($this->out . '/demo/dashboard.html');
    }

    public function testAnAppPageThatCallsRealApiJsStillWorksButAnUnknownScriptIsMissingFails(): void
    {
        $page = (string) file_get_contents($this->root . '/public/checkin.html');
        file_put_contents($this->root . '/public/checkin.html', str_replace('assets/js/checkin.js', 'assets/js/gone.js', $page));
        $errors = $this->build();
        $this->assertContains('public/assets/js/gone.js is missing (needed by checkin.html)', $errors);
    }

    public function testAPageWithoutTheApiScriptFails(): void
    {
        $page = (string) file_get_contents($this->root . '/public/checkin.html');
        $page = (string) preg_replace('~<script src="assets/js/api\.js(?:\?[^"]*)?" defer></script>~', '', $page, -1, $removed);
        $this->assertSame(1, $removed, 'checkin.html loads api.js once');
        file_put_contents($this->root . '/public/checkin.html', $page);
        $this->assertContains('public/checkin.html has no assets/js/api.js script to swap for demo-api.js', $this->build());
    }

    public function testDemoDoesNotShipTheAppsPhpOrUsersPage(): void
    {
        $this->build();
        $this->assertDirectoryDoesNotExist($this->out . '/demo/api');
        $this->assertFileDoesNotExist($this->out . '/demo/index.php');
    }

    private function put(string $rel, string $body): void
    {
        $p = $this->root . '/' . $rel;
        if (!is_dir(dirname($p))) {
            mkdir(dirname($p), 0777, true);
        }
        file_put_contents($p, $body);
    }

    private function copy(string $from, string $to): void
    {
        if (is_dir($from)) {
            mkdir($to, 0777, true);
            foreach (scandir($from) ?: [] as $e) {
                if ($e !== '.' && $e !== '..') {
                    $this->copy("$from/$e", "$to/$e");
                }
            }
            return;
        }
        if (!is_dir(dirname($to))) {
            mkdir(dirname($to), 0777, true);
        }
        copy($from, $to);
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
        foreach (scandir($p) ?: [] as $e) {
            if ($e !== '.' && $e !== '..') {
                $this->rmrf($p . '/' . $e);
            }
        }
        rmdir($p);
    }
}
