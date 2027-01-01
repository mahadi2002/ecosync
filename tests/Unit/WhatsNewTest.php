<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** The list of updates (public/whats-new.json) is complete, in order, and leads to real pages. */
final class WhatsNewTest extends TestCase
{
    private const PUBLIC = __DIR__ . '/../../public/';

    /** @return list<array{id: int, date: string, title: string, items: list<array<string, string>>}> */
    private static function updates(): array
    {
        return json_decode((string) file_get_contents(self::PUBLIC . 'whats-new.json'), true, 16, JSON_THROW_ON_ERROR);
    }

    public function testTheUpdatesAreCountedAndTheNewestIsFirst(): void
    {
        $updates = self::updates();
        self::assertSame(range(count($updates), 1), array_column($updates, 'id'), 'the register counts the updates');
        $dates = array_column($updates, 'date');
        $sorted = $dates;
        rsort($sorted);
        self::assertSame($sorted, $dates);
        foreach ($dates as $date) {
            self::assertMatchesRegularExpression('/^\d{4}-\d\d-\d\d$/', $date);
        }
    }

    public function testEveryUpdateTellsEverybodySomething(): void
    {
        foreach (self::updates() as $update) {
            self::assertNotSame('', trim($update['title']));
            self::assertLessThanOrEqual(60, mb_strlen($update['title']), 'one line on the dashboard: ' . $update['title']);
            self::assertNotEmpty(array_filter($update['items'], static fn (array $i): bool => !isset($i['for'])), $update['title']);
            foreach ($update['items'] as $item) {
                self::assertContains($item['kind'], ['new', 'improved', 'solved']);
                self::assertContains($item['for'] ?? 'admin', ['admin', 'uiu']);
                self::assertNotSame('', trim($item['text']));
                self::assertSame(isset($item['link']), isset($item['label']), $item['text']);
            }
        }
    }

    public function testEveryLinkLeadsSomewhere(): void
    {
        foreach (self::updates() as $update) {
            foreach (array_filter(array_column($update['items'], 'link')) as $link) {
                [$file, $part] = explode('#', $link . '#');
                self::assertFileExists(self::PUBLIC . $file);
                if ($part !== '') {
                    self::assertMatchesRegularExpression('/id="(tab-)?' . preg_quote($part, '/') . '"/', (string) file_get_contents(self::PUBLIC . $file), $link);
                }
            }
        }
    }

    public function testEverySignedInPageTellsAboutUpdates(): void
    {
        foreach (glob(self::PUBLIC . '*.html') ?: [] as $file) {
            $html = (string) file_get_contents($file);
            self::assertSame(str_contains($html, '<header class="topbar">'), str_contains($html, 'assets/js/whats-new.js'), basename($file));
        }
    }
}
