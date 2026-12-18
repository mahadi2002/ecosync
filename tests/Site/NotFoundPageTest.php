<?php

declare(strict_types=1);

namespace Tests\Site;

use DOMDocument;
use DOMElement;
use DOMXPath;
use PHPUnit\Framework\TestCase;

/**
 * Cloudflare Pages serves site/src/404.html for any missing path, at any depth (for example /demo/a/b),
 * so a relative link in it would point at the wrong place. Every URL in it must start at the site root.
 */
final class NotFoundPageTest extends TestCase
{
    private const PAGE = __DIR__ . '/../../site/src/404.html';
    private const SRC = __DIR__ . '/../../site/src';

    private function xpath(): DOMXPath
    {
        $this->assertFileExists(self::PAGE);
        $doc = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML((string) file_get_contents(self::PAGE), LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return new DOMXPath($doc);
    }

    public function testEveryUrlStartsAtTheSiteRootAndExists(): void
    {
        $urls = 0;
        foreach ($this->xpath()->query('//*[@href or @src]') ?: [] as $el) {
            $this->assertInstanceOf(DOMElement::class, $el);
            foreach (['href', 'src'] as $attr) {
                if (!$el->hasAttribute($attr)) {
                    continue;
                }
                $url = $el->getAttribute($attr);
                if (str_starts_with($url, '#')) {
                    continue;
                }
                $urls++;
                $this->assertMatchesRegularExpression('~^/[^/]~', $url, "$attr=\"$url\" must start at the site root");
                $this->assertFileExists(self::SRC . $url, "$attr=\"$url\" points at a file that site/src does not have");
            }
        }
        $this->assertGreaterThan(0, $urls);
    }

    public function testIsNotIndexedBySearchEngines(): void
    {
        $robots = $this->xpath()->query('//meta[@name="robots"]/@content');
        $this->assertNotFalse($robots);
        $this->assertSame('noindex', $robots->item(0)?->nodeValue);
    }
}
