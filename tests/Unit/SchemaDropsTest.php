<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** README: re-running schema.sql drops and recreates every table. A table missing from the drop list stops the import. */
final class SchemaDropsTest extends TestCase
{
    public function testEveryTableTheSchemaCreatesIsDroppedFirst(): void
    {
        $sql = (string) file_get_contents(dirname(__DIR__, 2) . '/database/schema.sql');
        preg_match_all('/^CREATE TABLE (\w+)/m', $sql, $created);
        preg_match_all('/^DROP TABLE IF EXISTS (\w+)/m', $sql, $dropped);
        self::assertNotEmpty($created[1]);
        self::assertSame([], array_values(array_diff($created[1], $dropped[1])));
    }
}
