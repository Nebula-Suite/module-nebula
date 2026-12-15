<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit\Setup;

use Nebula\Core\Setup\Recurring;
use PHPUnit\Framework\TestCase;

/**
 * The upgrade guard carries its own copy of the migration map's old table names, because the map lives in
 * dev-tools and is not shipped. A table added to the map and not here would upgrade into the silent loss the
 * guard exists to stop.
 */
final class RecurringTest extends TestCase
{
    public function testTheGuardWatchesExactlyTheTablesTheMigrationRenames(): void
    {
        $map = json_decode(
            (string) file_get_contents(dirname(__DIR__, 5) . '/dev-tools/namespace-migration.json'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $expected = array_keys($map['tables']);
        sort($expected);
        $actual = Recurring::OLD_TABLES;
        sort($actual);

        self::assertNotEmpty($expected);
        self::assertSame($expected, $actual);
    }
}
