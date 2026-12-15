<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Every class that replaces a Magento admin class by DI preference must decide what it does under
 * a legacy admin theme, and say so in code.
 *
 * This is the gate the estate did not have when #32 and #33 were filed. Theme-awareness used to be
 * opt-in per interception point, six of them opted in, and the rest rendered Nebula markup on a
 * theme that loads none of Nebula's CSS or JS. Nobody could see the size of that gap without
 * reading thirty di.xml files, so nobody did.
 *
 * A replacement passes by consulting `AdminThemeStateInterface`, or by being named below with the
 * reason it does not have to. A new preference does neither, so adding one fails this test until
 * somebody decides which it is. The list shrinking is the work; the list being visible is the
 * point.
 */
final class StandDownCoverageTest extends TestCase
{
    /** src/module-nebula/Test/Unit is four levels below the package root. */
    private const PACKAGE_ROOT = __DIR__ . '/../../../..';

    /**
     * Replacements that do not consult the interface, and why.
     *
     * @var array<string, string>
     */
    private const EXEMPT = [
        'Nebula\Core\Block\Menu' =>
            'Already stands down by another route: _beforeToHtml() forces the stock '
            . 'Magento_Backend::menu.phtml, which resolves to the active theme\'s own template, so '
            . 'under a legacy theme this block renders Magento\'s menu markup. The theme switcher '
            . 'plugs it deliberately and needs it to keep doing so.',

        'Nebula\Theme\Block\Adminhtml\Product\Attribute' => 'Not migrated yet.',
        'Nebula\Theme\Block\Adminhtml\Checkout\Agreement\Manager' => 'Not migrated yet.',
        'Nebula\Theme\Block\Adminhtml\Review\Rating\Manager' => 'Not migrated yet.',
        'Nebula\Theme\Block\Adminhtml\Tax\Rate\Toolbar\Save' => 'Not migrated yet.',
        'Nebula\User\Block\RoleButtons' => 'Not migrated yet.',

        'Nebula\Theme\Controller\Adminhtml\Newsletter\Template\Index' =>
            'A controller, not a renderer. It forwards to a Nebula screen rather than emitting '
            . 'markup, so standing it down is a routing question and a separate decision.',
        'Nebula\Theme\Controller\Adminhtml\Product\Set\Add' =>
            'A controller, not a renderer. Same reasoning as the newsletter one above.',
    ];

    public function testEveryReplacementOfAMagentoClassDecidesWhatItDoesUnderALegacyTheme(): void
    {
        $undecided = [];

        foreach ($this->replacements() as $magentoClass => $nebulaClass) {
            if (isset(self::EXEMPT[$nebulaClass])) {
                continue;
            }

            $file = self::sourceFileOf($nebulaClass, self::PACKAGE_ROOT . '/src');
            if (!is_file($file)) {
                $undecided[] = sprintf('%s (replacing %s) has no source file.', $nebulaClass, $magentoClass);
                continue;
            }

            if (!str_contains((string) file_get_contents($file), 'isNebulaRendering')) {
                $undecided[] = sprintf(
                    '%s replaces %s and never asks isNebulaRendering(). Guard it and fall through '
                    . 'to the parent, or add it to EXEMPT with the reason it does not need to.',
                    $nebulaClass,
                    $magentoClass
                );
            }
        }

        $this->assertSame([], $undecided, implode("\n", $undecided));
    }

    /**
     * Keeps the exemption list honest: an entry for a replacement that no longer exists is a note
     * about code nobody can read any more, and it is exactly the kind of stale reassurance that
     * makes the next person trust the rest of the list less.
     */
    public function testNoExemptionOutlivesTheReplacementItExcuses(): void
    {
        $replaced = array_values($this->replacements());

        foreach (array_keys(self::EXEMPT) as $exempt) {
            $this->assertContains(
                $exempt,
                $replaced,
                $exempt . ' is exempted but no longer replaces anything. Remove the entry.'
            );
        }
    }

    /**
     * @return array<string, string> Magento class => the Nebula class that replaces it
     */
    private function replacements(): array
    {
        $found = [];

        foreach (glob(self::PACKAGE_ROOT . '/src/*/etc/{,adminhtml/}di.xml', GLOB_BRACE) ?: [] as $file) {
            $xml = simplexml_load_string((string) file_get_contents($file));
            if ($xml === false) {
                continue;
            }

            foreach ($xml->preference as $preference) {
                $for = (string) $preference['for'];
                $type = (string) $preference['type'];

                if (str_starts_with($for, 'Magento\\') && str_starts_with($type, 'Nebula\\')) {
                    $found[$for] = $type;
                }
            }
        }

        $this->assertNotEmpty($found, 'No preferences found — the glob is wrong, not the estate.');

        return $found;
    }

    /**
     * The source file of a Nebula class in this monorepo. src/<dir> is named after the package's
     * mirror, not its namespace, so the class is resolved through each package's PSR-4 entry.
     */
    private static function sourceFileOf(string $class, string $srcRoot): string
    {
        foreach (glob($srcRoot . '/*/composer.json') ?: [] as $manifest) {
            $config = json_decode((string) file_get_contents($manifest), true);
            foreach ((array) ($config['autoload']['psr-4'] ?? []) as $namespace => $path) {
                if (str_starts_with($class, $namespace)) {
                    return rtrim(dirname($manifest) . '/' . $path, '/') . '/'
                        . str_replace('\\', '/', substr($class, strlen($namespace))) . '.php';
                }
            }
        }

        return $srcRoot . '/' . str_replace('\\', '/', $class) . '.php';
    }
}
