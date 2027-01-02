<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** docs/code-map.md is how people find the code: it names every page and every API, and no link in it is dead. */
final class CodeMapTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';

    public function testEveryPageAndEveryApiIsInTheMap(): void
    {
        $map = (string) file_get_contents(self::ROOT . '/docs/code-map.md');
        foreach (glob(self::ROOT . '/public/*.html') ?: [] as $page) {
            self::assertStringContainsString('(../public/' . basename($page) . ')', $map, basename($page) . ' is missing in docs/code-map.md');
        }
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::ROOT . '/public/api', \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $api = str_replace('\\', '/', substr($file->getPathname(), strlen(self::ROOT . '/public/')));
            self::assertStringContainsString('(../public/' . $api . ')', $map, $api . ' is missing in docs/code-map.md');
        }
    }

    public function testNoLinkInTheIndexPagesIsDead(): void
    {
        foreach (['docs/code-map.md', 'docs/README.md'] as $page) {
            preg_match_all('/\]\(([^)#\s]+)/', (string) file_get_contents(self::ROOT . '/' . $page), $links);
            self::assertNotEmpty($links[1]);
            foreach (array_unique($links[1]) as $link) {
                self::assertFileExists(self::ROOT . '/docs/' . $link, $link . ' in ' . $page);
            }
        }
    }
}
