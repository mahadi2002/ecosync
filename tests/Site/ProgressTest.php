<?php

declare(strict_types=1);

namespace Tests\Site;

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../site/SiteBuilder.php';
require_once __DIR__ . '/../../site/recorder/ProgressRecorder.php';

final class ProgressTest extends TestCase
{
    private const REPO = __DIR__ . '/../..';
    private const FIXTURE = __DIR__ . '/fixtures/pulls.json';
    private const TOKEN = 'ghp_abcdefghijklmnopqrstuvwxyz0123456789';
    private const BUILT_AT = '2026-12-17T00:00:00Z';

    private string $tmp;
    private string $root;
    private string $out;

    protected function setUp(): void
    {
        $this->tmp = sys_get_temp_dir() . '/progress_' . bin2hex(random_bytes(6));
        $this->root = $this->tmp . '/root';
        $this->out = $this->tmp . '/out';
        $this->put('site/src/index.html', '<!doctype html><a href="progress.html">progress</a>');
        $this->put('site/src/docs.html', '<!doctype html><main><!-- DOCS:demo-script --></main>');
        $this->put('site/src/progress.html', (string) file_get_contents(self::REPO . '/site/src/progress.html'));
        // Targets of the real progress.html links, so the link check passes.
        $this->put('site/src/site.css', 'body{}');
        $this->put('site/src/site.js', '');
        $this->put('site/src/fonts/OFL-inter.txt', 'licence');
        $this->put('site/src/how-it-works.html', '<!doctype html>');
        $this->put('site/src/faq.html', '<!doctype html>');
        $this->put('site/src/demo/index.html', '<!doctype html>');
        $this->put('docs/diagrams/use-case.png', 'png1');
        $this->put('docs/diagrams/class-diagram.png', 'png2');
        $this->put('docs/demo-script.md', "# Demo\n");
        // The demo build (SCRUM-68) needs its recording.
        $this->put('site/demo-data/timeline.json', '[]');
        $this->put('site/demo-data/refusals.json', '{}');
        $this->put('site/demo-data/checkin.json', '{}');
        $this->put('site/demo-data/extras.json', '{}');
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

    /** @return list<array<string, mixed>> */
    private function fixturePulls(): array
    {
        return json_decode((string) file_get_contents(self::FIXTURE), true, 512, JSON_THROW_ON_ERROR);
    }

    /** @return array{built_at: string, tickets: list<array{key: string, last_merged: string, titles: list<string>}>, other_count: int} */
    private function summary(): array
    {
        return \ProgressRecorder::summarize($this->fixturePulls(), self::BUILT_AT);
    }

    /** @return list<string> */
    private function build(): array
    {
        return (new \SiteBuilder($this->root, $this->out))->build();
    }

    private function writeProgressJson(array $data): void
    {
        $this->put('progress.json', json_encode($data, JSON_THROW_ON_ERROR));
    }

    private function progressHtml(): string
    {
        return (string) file_get_contents($this->out . '/progress.html');
    }

    /** @param array{tickets: list<array<string, mixed>>} $data */
    private function ticket(array $data, string $key): array
    {
        foreach ($data['tickets'] as $t) {
            if ($t['key'] === $key) {
                return $t;
            }
        }
        $this->fail("no ticket $key");
    }

    public function testGroupsMergedPullsByScrumKeyNewestFirst(): void
    {
        $data = $this->summary();
        $this->assertSame(['SCRUM-69', 'SCRUM-68', 'SCRUM-67'], array_column($data['tickets'], 'key'));
        $this->assertSame('2026-12-12T09:00:00Z', $this->ticket($data, 'SCRUM-67')['last_merged']);
        $this->assertSame(
            ['SCRUM-67 follow-up: mail before', 'SCRUM-67 one exit blanks the deploy token'],
            $this->ticket($data, 'SCRUM-67')['titles']
        );
        // A PR naming two keys is listed under both.
        $this->assertSame(['SCRUM-68 and SCRUM-69 shared work'], $this->ticket($data, 'SCRUM-68')['titles']);
        $this->assertSame(
            ['<script>alert(1)</script> SCRUM-69 progress page', 'SCRUM-68 and SCRUM-69 shared work'],
            $this->ticket($data, 'SCRUM-69')['titles']
        );
    }

    public function testUnmergedPullsAreSkipped(): void
    {
        $data = $this->summary();
        $this->assertNotContains('SCRUM-70', array_column($data['tickets'], 'key'));
        $this->assertStringNotContainsString('abandoned', (string) json_encode($data));
    }

    public function testKeylessMergesAreCountedNotListed(): void
    {
        $data = $this->summary();
        $this->assertSame(2, $data['other_count']);
        $this->assertStringNotContainsString('Fix typo', (string) json_encode($data));
        $this->assertStringNotContainsString('Body line', (string) json_encode($data));
    }

    public function testTitlesKeepOnlyFirstLineWithoutEmailsOrUrls(): void
    {
        $this->assertSame('SCRUM-1 first', \ProgressRecorder::sanitizeTitle("SCRUM-1 first\nsecond line"));
        $this->assertSame('mail before', \ProgressRecorder::sanitizeTitle('mail dev@example.com before'));
        $this->assertSame('see ok', \ProgressRecorder::sanitizeTitle('see https://x.example/a?b=1 ok'));
        $this->assertSame('spaced out', \ProgressRecorder::sanitizeTitle("  spaced \t  out  "));
        $this->assertSame('(no title)', \ProgressRecorder::sanitizeTitle('   '));
    }

    public function testPageEscapesTitles(): void
    {
        $this->writeProgressJson($this->summary());
        $this->assertSame([], $this->build());
        $html = $this->progressHtml();
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt; SCRUM-69 progress page', $html);
        $this->assertStringNotContainsString('<script>alert', $html, 'a title cannot inject a script');
        $this->assertSame(1, substr_count($html, '<script'), 'only the page\'s own site.js');
        $this->assertStringContainsString('Work merged so far', $html);
        $this->assertStringContainsString('SCRUM-67', $html);
        $this->assertStringContainsString('+2 other merges', $html);
        $this->assertStringContainsString('<ol class="changes">', $html);
    }

    public function testSummaryListsEachMergedPrOnceNewestFirstWithItsOwnKeys(): void
    {
        $merges = $this->summary()['merges'];
        $this->assertSame([103, 107, 102, 101], array_column($merges, 'number'));
        $this->assertSame(['SCRUM-68', 'SCRUM-69'], $merges[1]['keys']);
        $this->assertSame('2026-12-13T12:00:00Z', $merges[1]['merged_at']);
        $this->assertSame('SCRUM-67 follow-up: mail before', $merges[2]['title']);
        $this->assertSame(['SCRUM-67'], $merges[3]['keys']);
    }

    public function testSameTitleUnderDifferentTicketsGivesTwoMergesWithOwnDatesAndKeys(): void
    {
        $data = \ProgressRecorder::summarize([
            ['number' => 5, 'title' => 'SCRUM-5 Fix tests', 'merged_at' => '2026-12-01T09:00:00Z'],
            ['number' => 6, 'title' => 'SCRUM-5 Fix tests', 'merged_at' => '2026-12-09T09:00:00Z'],
            ['number' => 7, 'title' => 'SCRUM-30 Fix tests', 'merged_at' => '2026-12-09T09:00:00Z'],
            ['number' => 8, 'title' => 'SCRUM-30 SCRUM-5 SCRUM-12 combined', 'merged_at' => '2026-11-01T09:00:00Z'],
        ], self::BUILT_AT);
        $this->assertSame([7, 6, 5, 8], array_column($data['merges'], 'number'), 'ties: higher number first');
        $this->assertSame(['SCRUM-5', 'SCRUM-12', 'SCRUM-30'], $data['merges'][3]['keys'], 'natural key order');
        $this->assertSame('2026-12-01T09:00:00Z', $data['merges'][2]['merged_at']);
    }

    public function testTimelineShowsEachMergeOnceWithItsOwnDate(): void
    {
        $this->writeProgressJson($this->summary());
        $this->assertSame([], $this->build());
        $html = $this->progressHtml();
        $this->assertSame(1, substr_count($html, 'SCRUM-68 and SCRUM-69 shared work'));
        $this->assertStringContainsString(
            '<li><time datetime="2026-12-13">13 Dec</time><span class="what">SCRUM-68 and SCRUM-69 shared work</span><span class="keys">'
            . '<a class="chip" href="https://ecosync-se262.atlassian.net/browse/SCRUM-68">SCRUM-68</a>'
            . '<a class="chip" href="https://ecosync-se262.atlassian.net/browse/SCRUM-69">SCRUM-69</a></span></li>',
            $html
        );
        $this->assertStringContainsString('<time datetime="2026-12-10">10 Dec</time><span class="what">SCRUM-67 one exit', $html, 'older PR keeps its own date');
        $this->assertSame(4, substr_count($html, '<li><time'));
        $this->assertLessThan(strpos($html, 'shared work'), strpos($html, 'progress page'));
        $this->assertLessThan(strpos($html, 'follow-up'), strpos($html, 'shared work'));
    }

    /** @return array<string, array{string, string}> */
    public static function titles(): array
    {
        return [
            'conventional prefix and keys' => ['feat(site): showcase pages, build and checks (SCRUM-67)', 'Showcase pages, build and checks'],
            'two types' => ['docs+fix: Sprint 5 presentation (SCRUM-87, SCRUM-88)', 'Sprint 5 presentation'],
            'scope with a comma' => ['fix(site,app): second site review, 17 fixes (SCRUM-74, SCRUM-101)', 'Second site review, 17 fixes'],
            'key as the scope' => ['feat(SCRUM-76): enable EV charger seed', 'Enable EV charger seed'],
            'key as a prefix' => ['SCRUM-68: demo adds Reports, Alerts and Rules pages', 'Demo adds Reports, Alerts and Rules pages'],
            'key list with numbers' => ['P4: live weather and carbon data (SCRUM-19, 21, 22)', 'Live weather and carbon data'],
            'note with a key' => ['feat(site): add a 404 page (SCRUM-74 follow-up)', 'Add a 404 page'],
            'plain title kept' => ['Database: schema.sql and seed.sql', 'Database: schema.sql and seed.sql'],
            'other brackets kept' => ['ci: PHPStan level 6 (strict) (SCRUM-80)', 'PHPStan level 6 (strict)'],
            'nothing left' => ['fix: (SCRUM-9)', 'fix: (SCRUM-9)'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('titles')]
    public function testEachChangeReadsAsOnePlainLine(string $title, string $plain): void
    {
        $this->assertSame($plain, \SiteBuilder::plainTitle($title));
    }

    private function schedule(): void
    {
        $this->put('site/src/schedule.json', json_encode([
            'sprints' => [
                ['name' => 'Sprint B', 'start' => '2026-12-12T00:00:00Z', 'end' => '2026-12-31T00:00:00Z', 'goal' => 'Second goal'],
                ['name' => 'Sprint A', 'start' => '2026-12-01T00:00:00Z', 'end' => '2026-12-11T23:00:00Z', 'goal' => 'First goal'],
            ],
            'key_dates' => [['date' => '2027-01-05', 'label' => 'User trial']],
        ], JSON_THROW_ON_ERROR));
    }

    public function testMergesAreGroupedBySprintNewestFirst(): void
    {
        $this->schedule();
        $this->writeProgressJson($this->summary());
        $this->assertSame([], $this->build());
        $html = $this->progressHtml();
        $b = strpos($html, '<h3>Sprint B</h3>');
        $a = strpos($html, '<h3>Sprint A</h3>');
        $this->assertNotFalse($b);
        $this->assertNotFalse($a);
        $this->assertLessThan($a, $b, 'the newer sprint comes first');
        $this->assertGreaterThan($b, strpos($html, 'shared work'), 'merged on 13 Dec: Sprint B');
        $this->assertLessThan($a, strpos($html, 'shared work'));
        $this->assertGreaterThan($a, strpos($html, 'one exit'), 'merged on 10 Dec: Sprint A');
        $this->assertStringContainsString('Second goal', $html);
        $this->assertSame(2, substr_count($html, '<section class="card sprint">'));
    }

    public function testSummaryShowsDoneInProgressNextAndKeyDates(): void
    {
        $this->schedule();
        $this->put('site/src/features.json', json_encode([
            ['id' => 'a', 'name' => 'Dashboard', 'status' => 'live', 'text' => 't'],
            ['id' => 'b', 'name' => 'Live app', 'status' => 'local', 'text' => 't'],
            ['id' => 'c', 'name' => 'EV <charger>', 'status' => 'in_progress', 'text' => 't'],
            ['id' => 'd', 'name' => 'Planner', 'status' => 'soon', 'text' => 't'],
        ], JSON_THROW_ON_ERROR));
        $this->put('site/src/index.html', '<!doctype html><!-- FEATURES:list --><a href="progress.html">p</a>');
        $this->writeProgressJson($this->summary());
        $this->assertSame([], $this->build());
        $html = $this->progressHtml();
        $this->assertStringContainsString('<span class="num">6</span>pull requests merged', $html);
        $this->assertStringContainsString('2 features work in the app today.', $html);
        $this->assertStringContainsString('<li>EV &lt;charger&gt;</li>', $html);
        $this->assertStringContainsString('<li>Planner</li>', $html);
        $this->assertStringContainsString('<time datetime="2027-01-05">5 Jan 2027</time> User trial', $html);
        $this->assertLessThan(strpos($html, 'Work merged so far'), strpos($html, 'Key dates'), 'the summary is on top');
    }

    public function testInvalidScheduleFailsTheBuild(): void
    {
        $this->put('site/src/schedule.json', json_encode(['sprints' => [['name' => 'X', 'start' => '2026-12-10', 'end' => '2026-12-01', 'goal' => '']], 'key_dates' => []], JSON_THROW_ON_ERROR));
        $this->writeProgressJson($this->summary());
        $errors = $this->build();
        $this->assertContains('schedule.json is not valid: sprint 1 ends before it starts', $errors);
    }

    public function testSameTitleMergesAreNotCombinedByTheBuilder(): void
    {
        $this->writeProgressJson(\ProgressRecorder::summarize([
            ['number' => 5, 'title' => 'SCRUM-5 Fix tests', 'merged_at' => '2026-12-01T09:00:00Z'],
            ['number' => 7, 'title' => 'SCRUM-5 Fix tests', 'merged_at' => '2026-12-09T09:00:00Z'],
        ], self::BUILT_AT));
        $this->assertSame([], $this->build());
        $this->assertSame(2, substr_count($this->progressHtml(), 'SCRUM-5 Fix tests'));
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function badMerges(): array
    {
        $ok = ['number' => 1, 'merged_at' => '2026-12-01T09:00:00Z', 'title' => 't', 'keys' => ['SCRUM-1']];
        return [
            'duplicate number' => [[$ok, $ok]],
            'zero number' => [[array_merge($ok, ['number' => 0])]],
            'string number' => [[array_merge($ok, ['number' => '1'])]],
            'bad key' => [[array_merge($ok, ['keys' => ['<img>']])]],
            'empty keys' => [[array_merge($ok, ['keys' => []])]],
            'bad date' => [[array_merge($ok, ['merged_at' => 'yesterday'])]],
            'title not string' => [[array_merge($ok, ['title' => 5])]],
            'not a list' => [['a' => $ok]],
        ];
    }

    /** @param array<string, mixed> $merges */
    #[\PHPUnit\Framework\Attributes\DataProvider('badMerges')]
    public function testInvalidMergesFailTheBuild(array $merges): void
    {
        $this->writeProgressJson(['built_at' => self::BUILT_AT, 'tickets' => [], 'other_count' => 0, 'merges' => $merges]);
        $errors = $this->build();
        $this->assertNotSame([], $errors);
        $this->assertStringContainsString('progress.json is not valid', $errors[0]);
    }

    public function testFileWithoutMergesRendersThePerTicketLayout(): void
    {
        $data = $this->summary();
        unset($data['merges']);
        $this->writeProgressJson($data);
        $this->assertSame([], $this->build());
        $html = $this->progressHtml();
        $this->assertStringContainsString('<h3>SCRUM-67</h3>', $html);
        $this->assertStringContainsString('Last merged <time datetime="2026-12-12">2026-12-12</time>', $html);
        $this->assertStringNotContainsString('<ol class="timeline">', $html);
    }

    public function testEmptyTicketsShowEmptyStateWithoutTimeline(): void
    {
        $this->writeProgressJson(['built_at' => self::BUILT_AT, 'tickets' => [], 'other_count' => 3]);
        $this->assertSame([], $this->build());
        $html = $this->progressHtml();
        $this->assertStringContainsString('No SCRUM ticket is named in a merged pull request yet.', $html);
        $this->assertStringNotContainsString('<ol', $html);
        $this->assertStringContainsString('+3 other merges', $html);
    }

    public function testMissingProgressJsonShowsNoteAndBuildPasses(): void
    {
        $this->assertSame([], $this->build());
        $this->assertStringContainsString('Progress is not available yet.', $this->progressHtml());
    }

    public function testInvalidProgressJsonFailsBuild(): void
    {
        $this->put('progress.json', '{not json');
        $this->assertNotSame([], $this->build());
    }

    public function testProgressJsonWithBadKeyFailsBuild(): void
    {
        $this->writeProgressJson(['built_at' => self::BUILT_AT, 'tickets' => [
            ['key' => '<img src=x>', 'last_merged' => '2026-12-12T09:00:00Z', 'titles' => ['x']],
        ], 'other_count' => 0]);
        $this->assertNotSame([], $this->build());
    }

    public function testFetchSendsTokenAsBearerOnly(): void
    {
        $seen = [];
        \ProgressRecorder::fetchClosedPulls('mahadi2002/ecosync', self::TOKEN, function (string $url, array $headers) use (&$seen): array {
            $seen[] = [$url, $headers];
            return [];
        });
        $this->assertContains('Authorization: Bearer ' . self::TOKEN, $seen[0][1]);

        $seen = [];
        \ProgressRecorder::fetchClosedPulls('mahadi2002/ecosync', null, function (string $url, array $headers) use (&$seen): array {
            $seen[] = [$url, $headers];
            return [];
        });
        foreach ($seen[0][1] as $h) {
            $this->assertStringNotContainsString('Authorization', $h);
        }
    }

    public function testFetchAsksForClosedMainPullsAndStopsAtFivePages(): void
    {
        $urls = [];
        $pulls = \ProgressRecorder::fetchClosedPulls('mahadi2002/ecosync', null, function (string $url) use (&$urls): array {
            $urls[] = $url;
            return array_fill(0, 100, ['number' => 1, 'title' => 'x', 'merged_at' => null]);
        });
        $this->assertCount(5, $urls);
        $this->assertCount(500, $pulls);
        $this->assertSame(
            'https://api.github.com/repos/mahadi2002/ecosync/pulls?state=closed&base=main&per_page=100&page=1',
            $urls[0]
        );
    }

    public function testFetchStopsOnShortPage(): void
    {
        $calls = 0;
        $pulls = \ProgressRecorder::fetchClosedPulls('mahadi2002/ecosync', null, function () use (&$calls): array {
            $calls++;
            return array_fill(0, 3, ['number' => 1]);
        });
        $this->assertSame(1, $calls);
        $this->assertCount(3, $pulls);
    }

    public function testFetchRejectsBadRepoName(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        \ProgressRecorder::fetchClosedPulls('mahadi2002/ecosync/../x', null, fn (): array => []);
    }

    public function testTokenNeverAppearsInJsonOrPage(): void
    {
        $data = \ProgressRecorder::summarize(
            \ProgressRecorder::fetchClosedPulls('mahadi2002/ecosync', self::TOKEN, fn (): array => $this->fixturePulls()),
            self::BUILT_AT
        );
        $this->assertStringNotContainsString(self::TOKEN, (string) json_encode($data));
        $this->writeProgressJson($data);
        $this->assertSame([], $this->build());
        $this->assertStringNotContainsString(self::TOKEN, $this->progressHtml());
    }

    public function testCliWritesProgressJsonFromSavedResponseWithoutToken(): void
    {
        $out = $this->tmp . '/progress.json';
        $cmd = escapeshellarg(PHP_BINARY) . ' '
            . escapeshellarg(self::REPO . '/site/recorder/progress.php')
            . ' --input=' . escapeshellarg(self::FIXTURE) . ' --out=' . escapeshellarg($out) . ' 2>&1';
        putenv('GITHUB_TOKEN=' . self::TOKEN); // the child inherits it, on Windows too
        exec($cmd, $lines, $status);
        putenv('GITHUB_TOKEN');
        $this->assertSame(0, $status, implode("\n", $lines));
        $this->assertStringNotContainsString(self::TOKEN, implode("\n", $lines));
        $data = json_decode((string) file_get_contents($out), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(['SCRUM-69', 'SCRUM-68', 'SCRUM-67'], array_column($data['tickets'], 'key'));
        $this->assertSame(2, $data['other_count']);
        $this->assertArrayHasKey('built_at', $data);
        $this->assertStringNotContainsString(self::TOKEN, (string) file_get_contents($out));
    }
}
