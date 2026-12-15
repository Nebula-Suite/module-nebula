<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit;

use PHPUnit\Framework\TestCase;

/**
 * A PHP tag inside a heredoc or nowdoc reaches the browser verbatim, and takes the script with it.
 *
 * PHP never processes a tag inside a string, whichever quoting the string uses. A template that
 * builds its `<script>` body in a nowdoc and writes `<?= $escaper->escapeJs(__('…')) ?>` inside it
 * therefore emits those seven characters into the page. The browser stops parsing at the `<`, and
 * **everything else in that script block never runs** — including whatever registered the Alpine
 * component the markup around it is bound to.
 *
 * Nothing reports it. The page is 200, the markup is all there, the server logs are clean, and a
 * grep for `escapeJs` finds a call that looks correct. The only witness is a browser with an error
 * listener on that page, which is how #305 was found: the admin route sweep reached
 * `catalog/product/new` for the first time and reported
 * `SyntaxError: missing ) after argument list`.
 *
 * Two templates carried the shape when this was written, and **both were broken**:
 * `NebulaTheme .../eav/snippet/media_gallery.phtml` and
 * `NebulaUser .../snippet/role_users_grid.phtml`. That is the whole argument for a test rather
 * than a fix: one occurrence is a mistake, two out of two is a pattern, and the pattern is
 * invisible until somebody opens the page.
 *
 * **The remedy is not to escape differently.** Translated strings belong in the component's
 * config, which is already JSON and already escaped for the attribute it rides in. Both fixed
 * templates do exactly that, and `role_users_grid.phtml` had been doing it for its longest string
 * all along.
 *
 * Only `.phtml` is scanned. PHP source inside a nowdoc is ordinary and correct in a test fixture
 * (`NebulaComponent`'s doctor-command tests feed exactly that to a scanner), and a template is
 * where the string becomes a page.
 */
class NoPhpTagsInsideHeredocTemplatesTest extends TestCase
{
    /** `<<<LABEL` or `<<<'LABEL'` or `<<<"LABEL"`, through to the line that closes it. */
    private const OPENER = '/<<<\s*(?:\'([A-Za-z_][A-Za-z0-9_]*)\'|"?([A-Za-z_][A-Za-z0-9_]*)"?)\s*\R/';

    private const PHP_TAG = '/<\?(?:=|php\b|\s)/';

    public function testNoShippedTemplateWritesAPhpTagInsideAHeredoc(): void
    {
        $offenders = [];
        $scanned = 0;

        foreach ($this->templates() as $path) {
            $source = (string) file_get_contents($path);

            if (!str_contains($source, '<<<')) {
                continue;
            }

            $scanned++;

            foreach ($this->heredocBodies($source) as [$label, $offset, $body]) {
                if (preg_match(self::PHP_TAG, $body, $match, PREG_OFFSET_CAPTURE) !== 1) {
                    continue;
                }

                $line = substr_count(substr($source, 0, $offset + $match[0][1]), "\n") + 1;
                $offenders[] = sprintf(
                    '%s:%d writes a PHP tag inside <<<%s, so it is emitted as text and the script '
                    . 'stops parsing there',
                    $this->relative($path),
                    $line,
                    $label
                );
            }
        }

        self::assertGreaterThan(
            0,
            $scanned,
            'No template with a heredoc was found at all, so this test proved nothing. The scan '
            . 'roots are wrong, not the templates.'
        );

        self::assertSame(
            [],
            $offenders,
            "A PHP tag inside a heredoc is emitted verbatim and kills the rest of the script:\n"
            . implode("\n", $offenders)
            . "\n\nPass the value through the component's config instead."
        );
    }

    /**
     * @return array<int, array{0: string, 1: int, 2: string}> label, byte offset of the body, body
     */
    private function heredocBodies(string $source): array
    {
        if (preg_match_all(self::OPENER, $source, $matches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER) === false) {
            return [];
        }

        $bodies = [];

        foreach ($matches as $match) {
            $label = $match[1][0] !== '' ? $match[1][0] : ($match[2][0] ?? '');

            if ($label === '') {
                continue;
            }

            $bodyStart = $match[0][1] + strlen($match[0][0]);

            // The closing label sits on its own line, optionally indented since PHP 7.3, and is
            // followed by the punctuation that ends the expression.
            if (preg_match('/^\s*' . preg_quote($label, '/') . '\s*[;,)]/m', $source, $close, PREG_OFFSET_CAPTURE, $bodyStart) !== 1) {
                continue;
            }

            $bodies[] = [$label, $bodyStart, substr($source, $bodyStart, $close[0][1] - $bodyStart)];
        }

        return $bodies;
    }

    /**
     * @return array<int, string>
     */
    private function templates(): array
    {
        $found = [];

        // The monorepo's src/: every module package and the theme (which was design/).
        foreach ([__DIR__ . '/../../..'] as $root) {
            $real = realpath($root);

            if ($real === false) {
                continue;
            }

            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($real, \FilesystemIterator::SKIP_DOTS)
            );

            foreach ($iterator as $file) {
                if ($file->isFile() && $file->getExtension() === 'phtml') {
                    $found[$file->getPathname()] = $file->getPathname();
                }
            }
        }

        return array_values($found);
    }

    private function relative(string $path): string
    {
        $root = realpath(__DIR__ . '/../../../../..');

        return $root !== false && str_starts_with($path, $root) ? substr($path, strlen($root) + 1) : $path;
    }
}
