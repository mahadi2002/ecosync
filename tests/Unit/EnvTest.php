<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Env;
use PHPUnit\Framework\TestCase;

/** The first value loaded for a key wins, so a test's env file is not overridden by the developer's .env. */
final class EnvTest extends TestCase
{
    public function testFirstLoadedValueWinsAndNewKeysAreAdded(): void
    {
        $first = (string) tempnam(sys_get_temp_dir(), 'env');
        $second = (string) tempnam(sys_get_temp_dir(), 'env');
        file_put_contents($first, "# comment\nENVTEST_DB=\"ecosync_test\"\n");
        file_put_contents($second, "ENVTEST_DB=ecosync\nENVTEST_ONLY_SECOND = 'yes'\nnot a pair\n");
        try {
            Env::load($first);
            Env::load($second);
            Env::load($first . '.missing');

            self::assertSame('ecosync_test', Env::get('ENVTEST_DB'));
            self::assertSame('yes', Env::get('ENVTEST_ONLY_SECOND'));
            self::assertSame('fallback', Env::get('ENVTEST_NOT_SET', 'fallback'));
        } finally {
            unlink($first);
            unlink($second);
        }
    }
}
