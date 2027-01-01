<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Every `<style>` element the admin ships goes through `SecureHtmlRenderer::renderTag()`.
 *
 * The admin CSP is nonce based. A raw `<style>` written as template markup or a PHP string gets no
 * nonce, so an enforcing policy drops its rules silently. CSS belongs in the theme stylesheet; when
 * it cannot (the theme switcher on a legacy admin theme), hold it in a nowdoc and pass it to
 * `renderTag('style', ...)`, which adds the nonce.
 *
 * Read from tokens, so a `<style>` mentioned in a comment is not an offender.
 */
class StyleElementGoesThroughRenderTagTest extends TestCase
{
    /**
     * Files allowed a raw `<style>`, relative to the repository root, with the reason.
     *
     * @var array<string, string>
     */
    private const ALLOWED = [
        'src/module-nebula-email-template-editor/Model/Preview/PreviewStyles.php'
            => 'puts the email\'s own CSS back into the previewed email document, not the admin page',
    ];

    public function testNoRawStyleElement(): void
    {
        $root = dirname(__DIR__, 4);
        $offenders = [];

        foreach ($this->sources($root) as $file) {
            $relative = substr($file, strlen($root) + 1);
            if (isset(self::ALLOWED[$relative])) {
                continue;
            }
            foreach ($this->rawStyleLines($file) as $line) {
                $offenders[] = $relative . ':' . $line;
            }
        }

        $this->assertSame(
            [],
            $offenders,
            "A raw <style> gets no CSP nonce. Move the CSS to the theme stylesheet, or render it "
            . "with \$secureRenderer->renderTag('style', [], \$css, false):\n  "
            . implode("\n  ", $offenders)
        );
    }

    public function testAllowedFilesStillExist(): void
    {
        $root = dirname(__DIR__, 4);

        foreach (array_keys(self::ALLOWED) as $relative) {
            $this->assertFileExists($root . '/' . $relative, 'Drop the stale ALLOWED entry.');
        }
    }

    /**
     * Lines on which markup or a string literal opens a `<style` element.
     *
     * @param string $file
     * @return int[]
     */
    private function rawStyleLines(string $file): array
    {
        $lines = [];

        foreach (token_get_all((string) file_get_contents($file)) as $token) {
            if (!is_array($token)) {
                continue;
            }
            [$id, $text, $line] = $token;
            if (!in_array($id, [T_INLINE_HTML, T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true)) {
                continue;
            }
            if (preg_match_all('/<style\b/i', $text, $matches, PREG_OFFSET_CAPTURE)) {
                foreach ($matches[0] as [, $offset]) {
                    $lines[] = $line + substr_count(substr($text, 0, $offset), "\n");
                }
            }
        }

        return $lines;
    }

    /**
     * Every `.php` and `.phtml` file under code/ and design/, tests excluded.
     *
     * @param string $root
     * @return string[]
     */
    private function sources(string $root): array
    {
        $files = [];

        foreach (['src'] as $dir) {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($root . '/' . $dir, \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($iterator as $item) {
                /** @var \SplFileInfo $item */
                $path = $item->getPathname();
                if (!$item->isFile() || str_contains($path, '/Test/')) {
                    continue;
                }
                if (str_ends_with($path, '.php') || str_ends_with($path, '.phtml')) {
                    $files[] = $path;
                }
            }
        }

        sort($files);

        return $files;
    }
}
