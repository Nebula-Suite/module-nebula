<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit;

use PHPUnit\Framework\TestCase;

/**
 * A template's heredoc carries no PHP tag, because PHP will not run it and the browser will.
 *
 * A nowdoc interpolates nothing at all, and a heredoc interpolates variables and nothing else, so a
 * short-echo tag written inside either is not code. It is text, copied into the response as typed.
 * The browser then meets it mid-argument and abandons the whole script with "missing ) after
 * argument list" — not the one line, the entire registration.
 *
 * Found 2026-09-16 on every product page. `media_gallery.phtml` builds its Alpine component in a
 * nowdoc and wrote two toast messages as short-echo tags, so `nebulaMediaGallery` never registered:
 * the upload zone, the reorder handles and the role radios were inert on every product form since
 * the file was written. `role_users_grid.phtml` had three more in its reassignment dialog. Both now
 * pass their translated text through the JSON config the component already receives, which is the
 * only mechanism that works inside a heredoc.
 *
 * Nothing else in the estate can see this class of bug. The PHP parses, phpcs is happy, the page
 * returns 200, the template renders, and the only evidence is a console error on a route no test
 * opens — which is why the admin route sweep had been red on the new-product page for weeks and was
 * read as somebody else's problem.
 *
 * Templates only. A heredoc holding PHP source is legitimate in a code generator; one in a `.phtml`
 * is markup or script on its way to a browser, so the rule here can be absolute and have no
 * exclusion list to argue with.
 */
class HeredocCarriesNoPhpTagTest extends TestCase
{
    public function testNoTemplateHeredocContainsAPhpTag(): void
    {
        $offenders = [];

        foreach ($this->templates(dirname(__DIR__, 4)) as $file) {
            foreach ($this->heredocBodies($file) as $openedOn => $body) {
                foreach ($this->phpTagsIn($body) as $offset => $tag) {
                    $line = $openedOn + substr_count(substr($body, 0, $offset), "\n");
                    $offenders[] = $this->relative($file) . ':' . $line . '  ' . $tag;
                }
            }
        }

        $this->assertSame(
            [],
            $offenders,
            "A PHP tag inside a heredoc is served to the browser as literal text, and a script "
            . "that meets one stops parsing there — taking the rest of the script with it. Pass "
            . "the value in through the config the component already receives:\n  "
            . implode("\n  ", $offenders)
        );
    }

    /**
     * Every heredoc and nowdoc body in the file, keyed by the line its opener sits on.
     *
     * Read from tokens rather than by matching text, so a `<<<` inside a comment or a string cannot
     * be mistaken for an opener and an opener cannot be missed for its indentation.
     *
     * @return array<int, string>
     */
    private function heredocBodies(string $file): array
    {
        $bodies = [];
        $tokens = token_get_all((string) file_get_contents($file));

        foreach ($tokens as $i => $token) {
            if (!is_array($token) || $token[0] !== T_START_HEREDOC) {
                continue;
            }
            $body = '';
            for ($j = $i + 1; isset($tokens[$j]); $j++) {
                $next = $tokens[$j];
                if (is_array($next) && $next[0] === T_END_HEREDOC) {
                    break;
                }
                $body .= is_array($next) ? $next[1] : $next;
            }
            $bodies[$token[2]] = $body;
        }

        return $bodies;
    }

    /**
     * Opening PHP tags in a body, keyed by their offset in it.
     *
     * `<?php` and `<?=` only. `<?xml` is not a PHP tag and an SVG or an XML document quoted in a
     * heredoc is doing nothing wrong.
     *
     * @return array<int, string>
     */
    private function phpTagsIn(string $body): array
    {
        if (!preg_match_all('/<\?(?:php\b|=)/', $body, $matches, PREG_OFFSET_CAPTURE)) {
            return [];
        }

        $found = [];
        foreach ($matches[0] as [$tag, $offset]) {
            $found[$offset] = $tag;
        }

        return $found;
    }

    /** @return array<int, string> */
    private function templates(string $root): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root . '/src', \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $item) {
            /** @var \SplFileInfo $item */
            $path = $item->getPathname();
            if ($item->isFile() && str_ends_with($path, '.phtml')) {
                $files[] = $path;
            }
        }

        return $files;
    }

    private function relative(string $file): string
    {
        $at = strpos($file, '/src/');

        return $at === false ? $file : substr($file, $at + 5);
    }
}
