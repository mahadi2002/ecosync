<?php

declare(strict_types=1);

namespace Tests\Site;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../site/SiteBuilder.php';

final class FeaturesTest extends TestCase
{
    private const MARKER = '<!-- FEATURES:list -->';

    private string $tmp;
    private string $root;
    private string $out;

    protected function setUp(): void
    {
        $this->tmp = sys_get_temp_dir() . '/features_' . bin2hex(random_bytes(6));
        $this->root = $this->tmp . '/root';
        $this->out = $this->tmp . '/out';
        $this->put('site/src/index.html', '<!doctype html><main>' . self::MARKER . '</main>');
        $this->put('site/src/docs.html', '<!doctype html><main><!-- DOCS:demo-script --></main>');
        $this->put('site/src/progress.html', '<!doctype html><main><!-- PROGRESS:body --></main>');
        $this->put('site/src/demo/dashboard.html', '<!doctype html>');
        $this->put('docs/diagrams/use-case.png', 'png1');
        $this->put('docs/diagrams/class-diagram.png', 'png2');
        $this->put('docs/demo-script.md', "# Demo\n");
        foreach (['timeline' => '[]', 'refusals' => '{}', 'checkin' => '{}', 'extras' => '{}'] as $n => $b) {
            $this->put("site/demo-data/$n.json", $b);
        }
        $this->features([
            ['id' => 'dash', 'name' => 'Live <dash>', 'status' => 'live', 'text' => 'Text & more', 'wide' => true,
             'link' => 'demo/dashboard.html', 'link_text' => 'Open "it"'],
            ['id' => 'ev', 'name' => 'EV', 'status' => 'in_progress', 'text' => 'Being added.'],
            ['id' => 'plan', 'name' => 'Planner', 'status' => 'soon', 'text' => 'Later.'],
        ]);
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

    private function features(mixed $data): void
    {
        $this->put('site/src/features.json', json_encode($data, JSON_THROW_ON_ERROR));
    }

    /** @return list<string> */
    private function build(): array
    {
        return (new \SiteBuilder($this->root, $this->out))->build();
    }

    private function index(): string
    {
        return (string) file_get_contents($this->out . '/index.html');
    }

    public function testFeaturesAreRenderedWithBadgesAndClasses(): void
    {
        $this->assertSame([], $this->build());
        $html = $this->index();
        $this->assertStringNotContainsString(self::MARKER, $html);
        $this->assertStringContainsString('<div class="legend">', $html);
        $this->assertStringContainsString('<h3 class="subhead">On the way</h3>', $html);
        $this->assertSame(3, substr_count($html, '<div class="features">') + substr_count($html, '<div class="legend">') );
        $this->assertStringContainsString('<article class="card feature span-3">', $html);
        $this->assertStringContainsString('<span class="badge b-live"><i aria-hidden="true"></i>Live</span></div><p>Text &amp; more</p>', $html);
        $this->assertStringContainsString('<article class="card feature span-1 soon"><div class="feature-head"><h3>EV</h3><span class="badge b-prog"><i aria-hidden="true"></i>In progress</span>', $html);
        $this->assertStringContainsString('<article class="card feature span-2 soon"><div class="feature-head"><h3>Planner</h3><span class="badge b-soon"><i aria-hidden="true"></i>Coming soon</span>', $html);
    }

    public function testLiveCardsComeBeforeTheOnTheWayHeading(): void
    {
        $this->assertSame([], $this->build());
        $html = $this->index();
        $heading = strpos($html, 'On the way');
        $this->assertLessThan($heading, strpos($html, '<h3>Live &lt;dash&gt;</h3>'));
        $this->assertGreaterThan($heading, strpos($html, '<h3>EV</h3>'));
        $this->assertGreaterThan($heading, strpos($html, '<h3>Planner</h3>'));
    }

    public function testValuesAreEscapedAndLinkIsRendered(): void
    {
        $this->assertSame([], $this->build());
        $html = $this->index();
        $this->assertStringContainsString('<h3>Live &lt;dash&gt;</h3>', $html);
        $this->assertStringContainsString('<a href="demo/dashboard.html">Open &quot;it&quot;</a>', $html);
        $this->assertStringNotContainsString('<dash>', $html);
    }

    public function testLinkQueryIsEscaped(): void
    {
        $this->put('site/src/demo/checkin.html', '<!doctype html>');
        $this->features([['id' => 'c', 'name' => 'C', 'status' => 'live', 'text' => 't', 'link' => 'demo/checkin.html?a=1&b=2']]);
        $this->assertSame([], $this->build());
        $this->assertStringContainsString('href="demo/checkin.html?a=1&amp;b=2"', $this->index());
    }

    /** @return array<string, array{mixed}> */
    public static function invalid(): array
    {
        $ok = ['id' => 'a', 'name' => 'A', 'status' => 'live', 'text' => 't'];
        return [
            'not a list' => [['id' => 'a']],
            'a string' => ['hello'],
            'item not object' => [['x']],
            'bad status' => [[array_merge($ok, ['status' => 'done'])]],
            'bad id uppercase' => [[array_merge($ok, ['id' => 'Bad'])]],
            'bad id space' => [[array_merge($ok, ['id' => 'a b'])]],
            'missing name' => [[array_diff_key($ok, ['name' => 1])]],
            'empty text' => [[array_merge($ok, ['text' => ''])]],
            'text not string' => [[array_merge($ok, ['text' => 5])]],
            'javascript link' => [[array_merge($ok, ['link' => 'javascript:alert(1)'])]],
            'http link' => [[array_merge($ok, ['link' => 'http://evil.example/'])]],
            'https link' => [[array_merge($ok, ['link' => 'https://evil.example/'])]],
            'protocol-relative link' => [[array_merge($ok, ['link' => '//evil.example/x'])]],
            'link with inner double slash' => [[array_merge($ok, ['link' => 'demo//x.html'])]],
            'empty link' => [[array_merge($ok, ['link' => ''])]],
            'wide not bool' => [[array_merge($ok, ['wide' => 'yes'])]],
            'duplicate id' => [[$ok, $ok]],
        ];
    }

    #[DataProvider('invalid')]
    public function testInvalidFeaturesFailTheBuild(mixed $data): void
    {
        $this->features($data);
        $errors = $this->build();
        $this->assertNotSame([], $errors);
        $this->assertStringContainsString('features.json is not valid: ', $errors[0]);
    }

    public function testBrokenJsonFailsTheBuild(): void
    {
        $this->put('site/src/features.json', '{nope');
        $this->assertStringContainsString('features.json is not valid: ', $this->build()[0]);
    }

    public function testMissingMarkerFails(): void
    {
        $this->put('site/src/index.html', '<!doctype html>none');
        $errors = $this->build();
        $this->assertNotSame([], $errors);
        $this->assertStringContainsString(self::MARKER, $errors[0]);
    }

    public function testDuplicateMarkerFails(): void
    {
        $this->put('site/src/index.html', self::MARKER . self::MARKER);
        $this->assertNotSame([], $this->build());
    }

    public function testRunsLocallyIsWorkingTodayNotOnTheWay(): void
    {
        $this->features([
            ['id' => 'app', 'name' => 'Live app', 'status' => 'local', 'text' => 'On the team laptop.'],
            ['id' => 'ev', 'name' => 'EV', 'status' => 'in_progress', 'text' => 'Being added.'],
        ]);
        $this->assertSame([], $this->build());
        $html = $this->index();
        $this->assertStringContainsString('<span class="badge b-local"><i aria-hidden="true"></i>Runs locally</span>', $html);
        $this->assertLessThan(strpos($html, 'On the way'), strpos($html, '<h3>Live app</h3>'));
        $this->assertStringNotContainsString('b-soon', $html, 'the legend lists only the statuses in use');
    }

    public function testNoOnTheWayHeadingWithoutUpcomingFeatures(): void
    {
        $this->features([['id' => 'a', 'name' => 'A', 'status' => 'live', 'text' => 't']]);
        $this->assertSame([], $this->build());
        $this->assertStringNotContainsString('On the way', $this->index());
    }

    /** @return array<string, array{list<bool>, list<int>}> */
    public static function layouts(): array
    {
        return [
            'three small' => [[false, false, false], [1, 1, 1]],
            'one alone at the end fills the row' => [[false, false, false, false], [1, 1, 1, 3]],
            'two at the end' => [[false, false, false, false, false], [1, 1, 1, 1, 2]],
            'wide then small' => [[true, false], [2, 1]],
            'wide that does not fit pushes the row before to fill' => [[false, false, true, false], [1, 2, 2, 1]],
            'two wide in a row' => [[true, true], [3, 3]],
            'none' => [[], []],
        ];
    }

    /**
     * @param list<bool> $wide
     * @param list<int> $spans
     */
    #[DataProvider('layouts')]
    public function testEveryRowOfTheGridIsFull(array $wide, array $spans): void
    {
        $features = array_map(static fn (bool $w): array => ['wide' => $w], $wide);
        $this->assertSame($spans, \SiteBuilder::featureSpans($features));
        $this->assertSame(0, array_sum($spans) % 3);
    }

    public function testNoFeaturesFileLeavesIndexAlone(): void
    {
        unlink($this->root . '/site/src/features.json');
        $this->put('site/src/index.html', '<!doctype html><p>plain</p>');
        $this->assertSame([], $this->build());
        $this->assertStringContainsString('plain', $this->index());
    }
}
