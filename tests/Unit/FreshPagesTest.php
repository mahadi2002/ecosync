<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** After a release nobody may see an old page with a new script: the server asks browsers to check pages too. */
final class FreshPagesTest extends TestCase
{
    public function testBrowsersCheckPagesScriptsAndStylesOnEveryLoad(): void
    {
        $rules = (string) file_get_contents(dirname(__DIR__, 2) . '/deploy/cpanel/.htaccess');
        self::assertSame(1, preg_match('/<FilesMatch "([^"]+)">\s*Header set Cache-Control "no-cache"/', $rules, $match));
        foreach (['dashboard.html', 'app.css', 'api.js', 'whats-new.json'] as $file) {
            self::assertMatchesRegularExpression('/' . $match[1] . '/', $file);
        }
    }
}
