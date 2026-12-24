<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** button:hover turns the text white, so a light button must set its own text colour on hover. */
final class HoverContrastTest extends TestCase
{
    public function testTheFloorCardsKeepReadableTextOnHover(): void
    {
        $css = (string) file_get_contents(__DIR__ . '/../../public/assets/css/app.css');

        self::assertSame(1, preg_match('/^\.floor:hover \{([^}]*)\}/m', $css, $rule));
        self::assertMatchesRegularExpression('/(?<![-\w])color: var\(--text\)/', $rule[1]);
    }
}
