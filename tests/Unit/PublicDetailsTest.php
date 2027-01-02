<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** The website is for everyone: no course, section or team member on a page or in a file that it serves. */
final class PublicDetailsTest extends TestCase
{
    public function testNoCourseOrPersonIsNamed(): void
    {
        $files = glob(dirname(__DIR__, 2) . '/public/{*.html,*.json,*.js,*.webmanifest,assets/css/*.css,assets/js/*.js}', GLOB_BRACE) ?: [];
        self::assertGreaterThan(50, count($files));
        foreach ($files as $file) {
            self::assertDoesNotMatchRegularExpression(
                '/CSE ?\d{4}|Software Engineering (Lab|project)|student project|Section H\b|Mahadi Hasan|Rohana|Masud|Sarrowar|Nushrat|Shormi/i',
                (string) file_get_contents($file),
                basename($file),
            );
        }
    }
}
