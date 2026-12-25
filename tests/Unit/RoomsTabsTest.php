<?php

declare(strict_types=1);

namespace Tests\Unit;

use DOMDocument;
use DOMElement;
use DOMXPath;
use PHPUnit\Framework\TestCase;

/** J4-4: the Rooms page is four tabs; every link into it opens a tab, and a closed tab reads nothing. */
final class RoomsTabsTest extends TestCase
{
    private const PUBLIC = __DIR__ . '/../../public/';

    private function page(): DOMXPath
    {
        $dom = new DOMDocument();
        @$dom->loadHTML((string) file_get_contents(self::PUBLIC . 'zones.html'));
        return new DOMXPath($dom);
    }

    public function testEachSectionIsInItsTab(): void
    {
        $page = $this->page();
        $found = [];
        foreach ($page->query('//*[@role="tab"]') as $tab) {
            self::assertInstanceOf(DOMElement::class, $tab);
            $panel = $page->query('//*[@role="tabpanel" and @id="' . $tab->getAttribute('aria-controls') . '"]')->item(0);
            self::assertInstanceOf(DOMElement::class, $panel);
            self::assertSame($tab->getAttribute('id'), $panel->getAttribute('aria-labelledby'));
            self::assertSame($tab->getAttribute('aria-selected') !== 'true', $panel->hasAttribute('hidden'));
            foreach ($page->query('.//section', $panel) as $section) {
                self::assertInstanceOf(DOMElement::class, $section);
                $found[trim($tab->textContent)][] = $section->getAttribute('aria-labelledby');
            }
        }

        self::assertSame([
            'Rooms and devices' => ['zones-title', 'devices-title'],
            'Schedules and after hours' => ['after-hours-title', 'schedules-title'],
            'Comfort' => ['comfort-title'],
            'Sensors and solar' => ['keys-title', 'solar-settings-title'],
        ], $found);
    }

    public function testLinksIntoThePageNameATabOrASectionOfOne(): void
    {
        $js = (string) file_get_contents(self::PUBLIC . 'assets/js/room-tabs.js');
        preg_match('/const TABS = \[([^\]]+)\]/', $js, $tabs);
        preg_match('/const SECTIONS = \{([^}]+)\}/', $js, $sections);
        preg_match_all("/'?([\\w-]+)'?:/", $sections[1], $keys);
        $known = array_merge(array_map(static fn (string $t): string => trim($t, " '"), explode(',', $tabs[1])), $keys[1]);

        foreach ($keys[1] as $id) {
            self::assertSame(1, $this->page()->query("//section[@id='$id']")->length, $id);
        }
        $links = 0;
        foreach (array_merge(glob(self::PUBLIC . '*.html') ?: [], glob(self::PUBLIC . 'assets/js/*.js') ?: []) as $file) {
            preg_match_all('/zones\.html#([\w-]+)/', (string) file_get_contents($file), $hashes);
            foreach ($hashes[1] as $hash) {
                self::assertContains($hash, $known, basename($file));
                $links++;
            }
        }
        self::assertGreaterThan(0, $links);
    }

    public function testAClosedTabReadsNothing(): void
    {
        foreach (['schedule-list' => 'times', 'after-hours-settings' => 'times', 'comfort-settings' => 'comfort',
            'sensor-keys' => 'sensors', 'solar-settings' => 'sensors'] as $script => $tab) {
            self::assertStringContainsString("RoomTabs.whenOpen('$tab'", (string) file_get_contents(self::PUBLIC . "assets/js/$script.js"), $script);
        }
    }
}
