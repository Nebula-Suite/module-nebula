<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit\Controller;

use Magento\Framework\App\Action\HttpPostActionInterface;
use PHPUnit\Framework\TestCase;

/**
 * Every admin controller in this repository whose name says it writes — Save, Delete, Remove,
 * Mass*, Rename, Move, Upload, Trash, Restore, … — must declare HttpPostActionInterface, directly
 * or through a parent. Magento then refuses any other method before the action runs.
 *
 * Why a repository-wide scan rather than six unit tests: the 2026-09-12 review found six write
 * controllers reachable by GET (one of them declared HttpGetActionInterface on a delete). The
 * admin URL's secret key still guards them, but a state change on GET is one prefetch, one
 * referer leak or one <img src> away from happening without a click. A new controller inherits
 * this test the day it is added, which six hand-written tests would not give.
 *
 * Runs against the class files on disk. Classes resolve through the install's autoloader, with a
 * PSR-4 fallback over code/<Vendor>/<Module> so a module the metapackage does not install (the
 * CRUD fixture module, for one) is still checked rather than reported as missing.
 */
class WriteActionsArePostOnlyTest extends TestCase
{
    private const WRITE_VERBS = '/^(Save|Delete|Remove|Mass[A-Z]\w*|Rename\w*|Move|Upload|Trash|Restore|Create\w*|Reset|Assign|Unassign|Reorder|Renumber|Switch\w*)$/';

    public function testEveryWriteNamedControllerRefusesAnythingButPost(): void
    {
        $root = dirname(__DIR__, 5); // …/src/module-nebula/Test/Unit/Controller → repo root
        // src/<dir> is named after the package's mirror, not its namespace, so map namespaces
        // to directories through each package's own PSR-4 autoload entry.
        $namespaces = [];
        foreach (glob($root . '/src/*/composer.json') ?: [] as $manifest) {
            $config = json_decode((string) file_get_contents($manifest), true);
            foreach ((array) ($config['autoload']['psr-4'] ?? []) as $namespace => $path) {
                $namespaces[$namespace] = rtrim(dirname($manifest) . '/' . $path, '/');
            }
        }
        spl_autoload_register(static function (string $class) use ($namespaces): void {
            foreach ($namespaces as $namespace => $dir) {
                if (str_starts_with($class, $namespace)) {
                    $file = $dir . '/' . str_replace('\\', '/', substr($class, strlen($namespace))) . '.php';
                    if (is_file($file)) {
                        require_once $file;
                    }
                    return;
                }
            }
        });
        $files = glob($root . '/src/*/Controller/Adminhtml/{*,*/*,*/*/*}.php', GLOB_BRACE) ?: [];
        self::assertNotEmpty($files, 'no admin controllers found — is the test running from the repository?');

        $offenders = [];
        $checked = 0;
        foreach ($files as $file) {
            $source = (string) file_get_contents($file);
            if (!preg_match('/^namespace\s+([^;]+);/m', $source, $ns) || !preg_match('/^(?:final\s+)?class\s+(\w+)/m', $source, $cls)) {
                continue;
            }
            if (!preg_match(self::WRITE_VERBS, $cls[1])) {
                continue;
            }
            $fqcn = $ns[1] . '\\' . $cls[1];
            if (!class_exists($fqcn)) {
                $offenders[] = $fqcn . ' (not autoloadable — check the install autoloader)';
                continue;
            }
            $ref = new \ReflectionClass($fqcn);
            if ($ref->isAbstract()) {
                continue;
            }
            $checked++;
            if (!$ref->implementsInterface(HttpPostActionInterface::class)) {
                $offenders[] = $fqcn;
            }
        }

        self::assertGreaterThan(20, $checked, 'the scan should see the repository\'s write controllers');
        self::assertSame(
            [],
            $offenders,
            'Write-named admin controllers must implement HttpPostActionInterface (directly or via a parent) '
            . 'so Magento rejects GET before the action runs.'
        );
    }
}
