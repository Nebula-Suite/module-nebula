<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Guards the licence text that reaches a merchant.
 *
 * Every package under src/ is installable on its own, so each one needs its
 * own licence text and manifest. A LICENSE.md that lives only at the repository root reaches nobody
 * who installs a single package: they get a composer.json and no licence document.
 */
final class LicenceParityTest extends TestCase
{
    private function packageRoot(): string
    {
        return dirname(__DIR__, 4);
    }

    /**
     * src/ directories that are not part of the nebula/admin release set.
     *
     * - module-nebula-crud-fixture: generator output that is deliberately not a package and never
     *   ships.
     * - module-nebula-ui-bridge, nebula-admin-skins: separately installed packages that were
     *   standalone repositories until the consolidation and carry their own wording of the same
     *   OSL 3.0 / AFL 3.0 licence. Aligning their LICENSE.md with the root is an owner decision.
     */
    private const NOT_IN_RELEASE_SET = [
        'module-nebula-crud-fixture',
        'module-nebula-ui-bridge',
        'nebula-admin-skins',
    ];

    /**
     * The package directories, relative to the package root.
     *
     * Globbed, so a new package is covered the day it appears.
     *
     * @return list<string>
     */
    private function publishedPrefixes(): array
    {
        $paths = glob($this->packageRoot() . '/src/*', GLOB_ONLYDIR) ?: [];
        $prefixes = [];
        foreach ($paths as $path) {
            if (!in_array(basename($path), self::NOT_IN_RELEASE_SET, true)) {
                $prefixes[] = substr($path, strlen($this->packageRoot()) + 1);
            }
        }
        sort($prefixes);

        return $prefixes;
    }

    public function testEveryPublishedPackageCarriesTheLicence(): void
    {
        $missing = [];
        foreach ($this->publishedPrefixes() as $prefix) {
            if (!is_file($this->packageRoot() . '/' . $prefix . '/LICENSE.md')) {
                $missing[] = $prefix;
            }
        }

        $this->assertSame([], $missing, 'Published packages ship without licence text: ' . implode(', ', $missing));
    }

    public function testEveryCopyIsIdenticalToTheRoot(): void
    {
        $canonical = (string) file_get_contents($this->packageRoot() . '/LICENSE.md');

        foreach ($this->publishedPrefixes() as $prefix) {
            $copy = $this->packageRoot() . '/' . $prefix . '/LICENSE.md';
            if (!is_file($copy)) {
                continue;
            }

            $this->assertSame(
                $canonical,
                (string) file_get_contents($copy),
                $prefix . '/LICENSE.md has drifted from the root LICENSE.md'
            );
        }
    }

    public function testEveryPublishedPackageDeclaresTheDualLicence(): void
    {
        $wrong = [];
        foreach ($this->publishedPrefixes() as $prefix) {
            $manifest = json_decode(
                (string) file_get_contents($this->packageRoot() . '/' . $prefix . '/composer.json'),
                true,
                512,
                JSON_THROW_ON_ERROR
            );
            if (($manifest['license'] ?? null) !== ['OSL-3.0', 'AFL-3.0']) {
                $wrong[] = $prefix;
            }
        }

        $this->assertSame([], $wrong, 'Packages not declaring OSL-3.0 and AFL-3.0: ' . implode(', ', $wrong));
    }

    public function testTheLicenceTextNamesBothLicencesWithLinks(): void
    {
        $text = (string) file_get_contents($this->packageRoot() . '/LICENSE.md');

        $this->assertStringContainsString('https://opensource.org/license/osl-3-0', $text);
        $this->assertStringContainsString('https://opensource.org/license/afl-3-0', $text);
    }
}
