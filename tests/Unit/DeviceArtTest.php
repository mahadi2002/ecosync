<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** The device pictures (public/assets/js/device-art.js) cover every category the database allows, on both pages. */
final class DeviceArtTest extends TestCase
{
    private static function file(string $path): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $path);
    }

    public function testEveryCategoryHasAPicture(): void
    {
        self::assertSame(1, preg_match('/CREATE TABLE devices \(.*?category\s+ENUM\((.*?)\)/s', self::file('database/schema.sql'), $m));
        preg_match_all("/'([A-Z_]+)'/", $m[1], $categories);
        self::assertGreaterThan(5, count($categories[1]));
        $js = self::file('public/assets/js/device-art.js');
        foreach ($categories[1] as $category) {
            self::assertStringContainsString("    $category: { move: '", $js, $category);
        }
    }

    public function testThePagesThatDrawSwitchesLoadThePicturesFirst(): void
    {
        foreach (['dashboard', 'rules'] as $page) {
            $html = self::file("public/$page.html");
            $art = strpos($html, 'assets/js/device-art.js');
            self::assertNotFalse($art, $page);
            self::assertLessThan(strpos($html, "assets/js/$page.js"), $art, $page);
        }
    }
}
