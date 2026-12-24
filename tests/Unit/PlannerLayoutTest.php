<?php

declare(strict_types=1);

namespace Tests\Unit;

use DOMDocument;
use DOMXPath;
use PHPUnit\Framework\TestCase;

/** J4-5: the planner's result stands in the column of its button, not below the whole rule list. */
final class PlannerLayoutTest extends TestCase
{
    public function testTheResultFollowsTheCompareButton(): void
    {
        $dom = new DOMDocument();
        @$dom->loadHTML((string) file_get_contents(__DIR__ . '/../../public/planner.html'));
        $page = new DOMXPath($dom);
        $column = '//div[@class="planner-run"]';

        self::assertSame(1, $page->query("$column//button[@id='compare']")->length);
        foreach (['kpi-kwh', 'kpi-co2', 'kpi-bdt', 'vs', 'apply'] as $id) {
            self::assertSame(1, $page->query("$column//*[@id='$id']")->length, $id);
        }
    }
}
