<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionType;

/**
 * Guards the single most expensive failure mode in this estate: a subclass whose parent gained a
 * constructor argument.
 *
 * Magento's own ConstructorIntegrity validator runs during `setup:di:compile`, and when a forwarded
 * argument list is short or mistyped it fails compilation for the WHOLE INSTALL, naming only the
 * subclass. Every page in the admin and the storefront is down, in a repository that may not even
 * be the one that changed, because the parent that moved lives in Magento or in the free Nebula
 * package and the child that broke lives in a Pro one. That cost two separate fixes in one session.
 *
 * This test asks the same question in half a second, over every package on disk, with no Magento
 * boot and no compilation. It is deliberately in the free package rather than in any Pro one: the
 * parents that move are here and in Magento, so this is where the check belongs, and every Pro
 * package beside it is checked for free.
 *
 * Two rules, matching the two halves of the failure:
 *
 *   short    a forwarded list shorter than the parent's required parameter count
 *   mistyped a forwarded argument whose declared type is not the parent's, or a subtype of it
 *
 * Sibling discovery mirrors the `pro` phpunit suite, so a checkout with no Pro packages beside it
 * simply checks this package and still means something.
 */
final class ConstructorIntegrityTest extends TestCase
{
    /**
     * Directory names under the package parent that are not Nebula packages. Kept explicit so a new
     * sibling is included by default: the failure this test exists for is a package nobody
     * remembered to add.
     */
    private const NOT_A_PACKAGE = ['.git', 'node_modules', 'vendor'];

    /** Path fragments whose classes are not shipped code. */
    private const NOT_SHIPPED = ['/.git/', '/node_modules/', '/vendor/', '/Test/', '/dev/'];

    public function testEverySubclassForwardsEnoughArgumentsToItsParentConstructor(): void
    {
        $short = [];

        foreach ($this->subclassesThatCallParentConstructor() as $case) {
            [$class, $parent, $forwarded, $parentCtor] = $case;

            $required = $parentCtor->getNumberOfRequiredParameters();
            if (count($forwarded) < $required) {
                $short[] = sprintf(
                    '%s extends %s and forwards %d argument(s), but the parent requires %d (%s).',
                    $class->getName(),
                    $parent->getName(),
                    count($forwarded),
                    $required,
                    $this->describe($parentCtor)
                );
            }
        }

        $this->assertSame(
            [],
            $short,
            "setup:di:compile would fail for the entire install on this, naming only the subclass:\n"
            . implode("\n", $short)
        );
    }

    public function testEveryForwardedArgumentHasATypeTheParentAccepts(): void
    {
        $mistyped = [];

        foreach ($this->subclassesThatCallParentConstructor() as $case) {
            [$class, $parent, $forwarded, $parentCtor] = $case;

            $childTypes = [];
            foreach ($class->getConstructor()->getParameters() as $parameter) {
                $childTypes[$parameter->getName()] = $this->typeName($parameter->getType());
            }
            $parentParams = $parentCtor->getParameters();

            foreach ($forwarded as $position => $argument) {
                // Only plain `$name` forwards are statically resolvable. A literal, a call or a
                // property read is skipped rather than guessed at.
                if (preg_match('/^\$(\w+)$/', $argument, $matches) !== 1) {
                    continue;
                }
                $childType = $childTypes[$matches[1]] ?? null;
                if ($childType === null || !isset($parentParams[$position])) {
                    continue;
                }
                $parentType = $this->typeName($parentParams[$position]->getType());
                if ($parentType === null || $parentType === 'mixed' || $childType === $parentType) {
                    continue;
                }
                if (!$this->isSubtype($childType, $parentType)) {
                    $mistyped[] = sprintf(
                        '%s extends %s: argument %d ($%s) is declared %s, parent expects %s.',
                        $class->getName(),
                        $parent->getName(),
                        $position,
                        $matches[1],
                        $childType,
                        $parentType
                    );
                }
            }
        }

        $this->assertSame([], $mistyped, implode("\n", $mistyped));
    }

    /**
     * A redeclared constructor that never calls the parent's silently drops whatever wiring the
     * parent did. Magento's own base classes assign context, escaper and the object manager there,
     * so the object is constructed and then fails much later somewhere unrelated.
     */
    public function testEverySubclassWithItsOwnConstructorCallsTheParentOne(): void
    {
        $missing = [];

        foreach ($this->shippedClasses() as $class) {
            $parent = $class->getParentClass();
            $constructor = $class->getConstructor();

            if ($parent === false || $constructor === null || $parent->getConstructor() === null) {
                continue;
            }
            if ($constructor->getDeclaringClass()->getName() !== $class->getName()) {
                continue;
            }
            if ($this->forwardedArguments($constructor) === null) {
                $missing[] = sprintf(
                    '%s declares a constructor but never calls parent::__construct() (%s does).',
                    $class->getName(),
                    $parent->getName()
                );
            }
        }

        $this->assertSame([], $missing, implode("\n", $missing));
    }

    /**
     * The population is asserted so the test cannot quietly stop finding anything. A discovery bug
     * that returned nothing would otherwise read as a clean estate forever, which is the failure
     * mode of every check that walks a filesystem.
     */
    public function testThereIsAPopulationToCheck(): void
    {
        $subclasses = iterator_to_array($this->subclassesThatCallParentConstructor(), false);

        $this->assertGreaterThan(
            50,
            count($subclasses),
            'Fewer subclasses than expected. Either discovery broke or the packages moved.'
        );
    }

    /**
     * @return \Generator<int, array{0: ReflectionClass<object>, 1: ReflectionClass<object>, 2: list<string>, 3: ReflectionMethod}>
     */
    private function subclassesThatCallParentConstructor(): \Generator
    {
        foreach ($this->shippedClasses() as $class) {
            $parent = $class->getParentClass();
            $constructor = $class->getConstructor();

            if ($parent === false || $constructor === null) {
                continue;
            }
            if ($constructor->getDeclaringClass()->getName() !== $class->getName()) {
                continue;
            }
            $parentConstructor = $parent->getConstructor();
            if ($parentConstructor === null) {
                continue;
            }
            $forwarded = $this->forwardedArguments($constructor);
            if ($forwarded === null) {
                continue;
            }

            yield [$class, $parent, $forwarded, $parentConstructor];
        }
    }

    /**
     * The forwarded argument list, or null when the constructor does not call the parent's.
     *
     * @return list<string>|null
     */
    private function forwardedArguments(ReflectionMethod $constructor): ?array
    {
        $file = $constructor->getFileName();
        if ($file === false) {
            return null;
        }
        $lines = file($file);
        if ($lines === false) {
            return null;
        }
        $body = implode('', array_slice(
            $lines,
            $constructor->getStartLine() - 1,
            $constructor->getEndLine() - $constructor->getStartLine() + 1
        ));

        if (preg_match('/parent::__construct\s*\((.*?)\)\s*;/s', $body, $call) !== 1) {
            return null;
        }
        if (trim($call[1]) === '') {
            return [];
        }

        // Split on commas that are not inside a nested call or array literal.
        $arguments = preg_split('/,(?![^(\[]*[)\]])/', $call[1]) ?: [];

        return array_values(array_filter(
            array_map('trim', $arguments),
            static fn (string $argument): bool => $argument !== ''
        ));
    }

    /**
     * Every class shipped by this package and by every Nebula package beside it.
     *
     * @return \Generator<int, ReflectionClass<object>>
     */
    private function shippedClasses(): \Generator
    {
        foreach ($this->packageRoots() as $root) {
            foreach ($this->phpFilesUnder($root) as $file) {
                $fqcn = $this->classDeclaredIn($file);
                if ($fqcn === null || !$this->supertypesAutoload((string) file_get_contents($file))) {
                    continue;
                }
                if (!class_exists($fqcn)) {
                    continue;
                }
                yield new ReflectionClass($fqcn);
            }
        }
    }

    /**
     * @return list<string>
     */
    private function packageRoots(): array
    {
        $self = dirname(__DIR__, 4);
        $roots = [$self];

        foreach (glob(dirname($self) . '/*', GLOB_ONLYDIR) ?: [] as $sibling) {
            if ($sibling === $self || in_array(basename($sibling), self::NOT_A_PACKAGE, true)) {
                continue;
            }
            if (is_file($sibling . '/composer.json')) {
                $roots[] = $sibling;
            }
        }

        return $roots;
    }

    /**
     * @return \Generator<int, string>
     */
    private function phpFilesUnder(string $root): \Generator
    {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            $path = $file->getPathname();
            foreach (self::NOT_SHIPPED as $fragment) {
                if (str_contains($path, $fragment)) {
                    continue 2;
                }
            }
            yield $path;
        }
    }

    private function classDeclaredIn(string $path): ?string
    {
        $source = file_get_contents($path);
        if ($source === false) {
            return null;
        }
        if (preg_match('/^namespace\s+([^;]+);/m', $source, $namespace) !== 1) {
            return null;
        }
        if (preg_match('/^(?:final\s+|abstract\s+)*class\s+(\w+)/m', $source, $class) !== 1) {
            return null;
        }

        return trim($namespace[1]) . '\\' . $class[1];
    }

    /**
     * Whether every class and interface a source file extends or implements can be autoloaded.
     *
     * Loading a class whose interface is missing is a fatal, not an exception, so this has to be
     * answered from the source. A bridge to an optional package (an interface that lives in the
     * storefront theme, say) is legitimate and simply cannot be checked where that package is absent.
     *
     * @param string $source PHP source of one class file
     * @return bool
     */
    private function supertypesAutoload(string $source): bool
    {
        $pattern = '/^(?:final\s+|abstract\s+)*(?:class|interface)\s+\w+(?:\s+extends\s+([\w\\\\,\s]+?))?'
            . '(?:\s+implements\s+([\w\\\\,\s]+?))?\s*\{?\s*$/m';
        if (preg_match($pattern, $source, $declaration) !== 1) {
            return true;
        }
        preg_match('/^namespace\s+([^;]+);/m', $source, $namespace);
        preg_match_all('/^use\s+([\w\\\\]+)(?:\s+as\s+(\w+))?;/m', $source, $uses, PREG_SET_ORDER);

        $imports = [];
        foreach ($uses as $use) {
            $imports[$use[2] ?? substr(strrchr('\\' . $use[1], '\\'), 1)] = $use[1];
        }

        $names = preg_split('/\s*,\s*/', trim(($declaration[1] ?? '') . ',' . ($declaration[2] ?? '')), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach ($names as $name) {
            $name = trim($name);
            [$first] = explode('\\', $name, 2);
            if (str_starts_with($name, '\\')) {
                $resolved = ltrim($name, '\\');
            } elseif (isset($imports[$first])) {
                $resolved = $imports[$first] . substr($name, strlen($first));
            } else {
                $resolved = trim($namespace[1] ?? '') . '\\' . $name;
            }
            if (!class_exists($resolved) && !interface_exists($resolved)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function supertypeSources(): array
    {
        return [
            'interface from an absent package' => [
                "namespace Acme\\Bridge;\nuse Absent\\Package\\SomeInterface;\nclass Bridge implements SomeInterface\n{\n}\n",
                false,
            ],
            'parent from an absent package' => [
                "namespace Acme\\Bridge;\nclass Bridge extends \\Absent\\Package\\Base\n{\n}\n",
                false,
            ],
            'one of several interfaces absent' => [
                "namespace Acme;\nuse Absent\\Thing as Other;\nfinal class Bridge extends \\stdClass implements \\Countable, Other\n{\n}\n",
                false,
            ],
            'ordinary class with resolvable supertypes' => [
                "namespace Acme;\nuse Countable;\nclass Plain extends \\ArrayObject implements Countable\n{\n}\n",
                true,
            ],
            'class with no supertypes' => ["namespace Acme;\nclass Alone\n{\n}\n", true],
        ];
    }

    #[DataProvider('supertypeSources')]
    public function testAClassWhoseSupertypeIsAbsentIsSkippedAndAnOrdinaryOneIsNot(string $source, bool $expected): void
    {
        $this->assertSame($expected, $this->supertypesAutoload($source));
    }

    private function typeName(?ReflectionType $type): ?string
    {
        return $type instanceof ReflectionNamedType ? $type->getName() : null;
    }

    private function isSubtype(string $childType, string $parentType): bool
    {
        $known = static fn (string $type): bool => class_exists($type) || interface_exists($type);

        return $known($childType) && $known($parentType) && is_a($childType, $parentType, true);
    }

    private function describe(ReflectionMethod $constructor): string
    {
        return implode(', ', array_map(
            static fn (ReflectionParameter $p): string => '$' . $p->getName() . ($p->isOptional() ? '?' : ''),
            $constructor->getParameters()
        ));
    }
}
