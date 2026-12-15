<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Keeps colour decisions out of PHP, the way `presentation-drift.test.ts` keeps them out of
 * TypeScript.
 *
 * A hue pair returned from a block — `bg-green-100 text-green-800` — is invisible to every scan
 * that greps templates, so it is not merely undocumented but unfindable. #99 is what that costs:
 * `purple` sat unbridged in `OrderView` and rendered a near-white pill in dark mode, and nobody
 * could see it without opening the page. The estate has now collapsed this same shape four times
 * — the phase 3 badge trio, `ShopInfo`, and the three sales status maps in #108 — which is three
 * times more than "remember not to do it" has been worth.
 *
 * Only string literals are read. The comments on `BadgeRenderer` and `ShopInfo` quote the old
 * pairs verbatim to explain what they replaced, and a guard that punished them would be asking
 * the estate to forget why it changed.
 */
class ColourStaysOutOfPhpTest extends TestCase
{
    /**
     * Tailwind's palette. `nebula-*` is the bridge's own scale and is what a class string is
     * supposed to reach for when it needs a colour at all.
     */
    private const HUES = 'slate|gray|zinc|neutral|stone|red|orange|amber|yellow|lime|green|emerald'
        . '|teal|cyan|sky|blue|indigo|violet|purple|fuchsia|pink|rose';

    /**
     * Empty, and that is the state to keep it in. It held the four files this test found the
     * first time it ran, all cleared in #114: the Quill dialogs and the config colour field now
     * carry classes the stylesheet owns, the fieldset chevron's tint moved into
     * `config/fieldset.css`, and the notification action renderer was deleted along with its
     * preference — since #113 the legacy grid it styled renders on no route.
     *
     * An entry here is a to-do with a number on it, not a way to make the test quiet. Add one
     * only with an issue to point at, and delete it when its file is done, not before.
     *
     * @var array<int, string>
     */
    private const NOT_YET = [];

    public function testNoPhpStringCarriesARawTailwindHue(): void
    {
        $offenders = [];

        foreach ($this->phpFiles(dirname(__DIR__, 4)) as $file) {
            foreach ($this->stringLiterals($file) as $line => $literal) {
                if (preg_match($this->hueExpression(), $literal, $m)) {
                    $offenders[] = $this->relative($file) . ':' . $line . '  ' . $m[0];
                }
            }
        }

        $this->assertSame(
            [],
            $offenders,
            "A colour decision in PHP is invisible to every template scan. Return a "
            . "`nebula-chip--*` tone, or a class the stylesheet owns, rather than a hue pair:\n  "
            . implode("\n  ", $offenders)
        );
    }

    /**
     * The exclusion list is a to-do, so an entry that no longer applies has to go. Without this
     * a file could be cleaned and stay excluded, and the next hue added to it would be waved
     * through by an entry that describes work already done.
     */
    public function testNothingIsExcludedThatNoLongerNeedsToBe(): void
    {
        $src = dirname(__DIR__, 4) . '/src/';
        $stale = [];

        foreach (self::NOT_YET as $excluded) {
            // The list holds suffixes, the way the sweep matches them, relative to src/.
            $file = is_file($src . $excluded) ? $src . $excluded : null;

            if ($file === null) {
                $stale[] = $excluded . ' (no such file)';
                continue;
            }
            if ($this->hueIn($file) === null) {
                $stale[] = $excluded . ' (clean)';
            }
        }

        $this->assertSame([], $stale, "Delete these from NOT_YET:\n  " . implode("\n  ", $stale));
    }

    /**
     * @param string $file
     * @return string|null the first raw hue in a string literal, or null if there is none
     */
    private function hueIn(string $file): ?string
    {
        foreach ($this->stringLiterals($file) as $literal) {
            if (preg_match($this->hueExpression(), $literal, $m)) {
                return $m[0];
            }
        }

        return null;
    }

    /**
     * @return string
     */
    private function hueExpression(): string
    {
        return '/\b(?:bg|text|border|ring|from|via|to)-(?:' . self::HUES . ')-\d{2,3}\b/';
    }

    /**
     * @param string $file
     * @return array<int, string> literal text, keyed by the line it starts on
     */
    private function stringLiterals(string $file): array
    {
        $found = [];

        foreach (token_get_all((string) file_get_contents($file)) as $token) {
            if (!is_array($token)) {
                continue;
            }
            if (in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML], true)) {
                $found[$token[2]] = $token[1];
            }
        }

        return $found;
    }

    /**
     * @param string $root
     * @return array<int, string>
     */
    private function phpFiles(string $root): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root . '/src', \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $item) {
            /** @var \SplFileInfo $item */
            $path = $item->getPathname();

            if (!$item->isFile() || !str_ends_with($path, '.php') || str_contains($path, '/Test/')) {
                continue;
            }
            foreach (self::NOT_YET as $excluded) {
                if (str_ends_with($path, $excluded)) {
                    continue 2;
                }
            }
            $files[] = $path;
        }

        return $files;
    }

    /**
     * @param string $file
     * @return string
     */
    private function relative(string $file): string
    {
        $at = strpos($file, '/src/');

        return $at === false ? $file : substr($file, $at + 5);
    }
}
