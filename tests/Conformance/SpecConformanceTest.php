<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Tests\Conformance;

use KaririCode\Exception\ConfigurationException;
use KaririCode\Exception\DeadlineExceededException;
use KaririCode\Exception\NotFoundException;
use KaririCode\Exception\PermissionDeniedException;
use KaririCode\Exception\ProtocolException;
use KaririCode\Exception\ResourceExhaustedException;
use KaririCode\Exception\RuntimeException;
use KaririCode\Exception\UnauthenticatedException;
use KaririCode\Exception\ValidationException;
use KaririCode\Webhook\Exception\WebhookException;
use PhpParser\Node;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionType;
use ReflectionUnionType;

/**
 * KaririCode Specification 4.6.0 conformance of src/ (§29.2): every rule
 * runs over every type. The accepted deviations are listed here, each with
 * its decision record, and the rules fail when the list and the code drift
 * apart.
 */
#[CoversNothing]
final class SpecConformanceTest extends TestCase
{
    private const string SOURCE = __DIR__ . '/../../src';

    private const string ROOT = __DIR__ . '/../..';

    /** The families of kariricode/exception the failures of this package belong to (ADR-007). */
    private const array FAMILIES = [
        ConfigurationException::class,
        DeadlineExceededException::class,
        NotFoundException::class,
        PermissionDeniedException::class,
        ProtocolException::class,
        ResourceExhaustedException::class,
        RuntimeException::class,
        UnauthenticatedException::class,
        ValidationException::class,
    ];

    #[Test]
    public function eachFileDeclaresStrictTypesItsNamespaceAndOneTypeNamedAfterIt(): void
    {
        $found = [];

        foreach (self::files() as $relative => $file) {
            $source = (string) file_get_contents($file);
            $namespace = 'KaririCode\Webhook' . (dirname($relative) === '.' ? '' : '\\' . str_replace('/', '\\', dirname($relative)));
            $declared = preg_match_all('/^(?:final |abstract |readonly )*(?:class|interface|trait|enum) (\w+)/m', $source, $names);

            if (!str_contains($source, "declare(strict_types=1);\n\nnamespace {$namespace};")) {
                $found[] = $relative . ': strict types and namespace ' . $namespace;
            }

            if ($declared !== 1 || $names[1][0] !== basename($file, '.php')) {
                $found[] = $relative . ': one type named after the file';
            }
        }

        self::assertSame([], $found);
        self::assertCount(34, self::types(), 'src/ holds the 34 types of SPEC-001 §2');
    }

    #[Test]
    public function everyTypeCarriesOneTierOfTheCompatibilityPromise(): void
    {
        $found = [];
        $internal = [];

        foreach (self::types() as $type) {
            $docblock = (string) $type->getDocComment();
            $tiers = preg_match_all('/^\s*\*\s*@(api|experimental|internal)\b/m', $docblock);

            if ($tiers !== 1) {
                $found[] = $type->getName() . ': ' . $tiers . ' tiers (§32.3)';
            }

            if (str_contains($docblock, '@internal')) {
                $internal[] = $type->getShortName();
            }
        }

        self::assertSame([], $found);
        self::assertSame(['Deadline', 'HttpStream', 'AddressRange', 'SystemClock'], $internal, 'SPEC-001 §2 lists the internal types');
    }

    #[Test]
    public function anApiSignatureExposesOnlyApiTypes(): void
    {
        $internal = [];
        $found = [];

        foreach (self::types() as $type) {
            if (str_contains((string) $type->getDocComment(), '@internal')) {
                $internal[] = $type->getName();
            }
        }

        foreach (self::types() as $type) {
            if (str_contains((string) $type->getDocComment(), '@internal')) {
                continue;
            }

            foreach (self::ownMethods($type) as $method) {
                if (!$method->isPublic()) {
                    continue;
                }

                $types = [$method->getReturnType(), ...array_map(static fn(\ReflectionParameter $parameter): ?ReflectionType => $parameter->getType(), $method->getParameters())];

                foreach (array_intersect(self::names($types), $internal) as $name) {
                    $found[] = $type->getShortName() . '::' . $method->getName() . ' exposes ' . $name;
                }
            }
        }

        self::assertSame([], $found, '§32.3: an @api signature exposes only @api types');
    }

    #[Test]
    public function everyClassIsFinal(): void
    {
        foreach (self::types() as $type) {
            if (!$type->isInterface() && !$type->isTrait() && !$type->isEnum()) {
                self::assertTrue($type->isFinal(), $type->getName() . ' is final');
            }
        }
    }

    #[Test]
    public function everyClassButTheExceptionsIsReadonly(): void
    {
        $mutable = [];

        foreach (self::types() as $type) {
            if ($type->isInterface() || $type->isEnum() || $type->isSubclassOf(\Throwable::class)) {
                continue;
            }

            if (!$type->isReadOnly()) {
                $mutable[] = $type->getName();
            }
        }

        self::assertSame([], $mutable, 'state lives in the application: the dispatcher, the sender and the verifier keep none (ADR-005)');
    }

    #[Test]
    public function namesFollowSection16AndAvoidVagueNouns(): void
    {
        $found = [];

        foreach (self::types() as $type) {
            if (preg_match('/Interface$|(?:Manager|Helper|Utils?)(?=[A-Z]|$)/', $type->getShortName()) === 1) {
                $found[] = $type->getShortName() . ': forbidden suffix (§16.3, §18)';
            }
        }

        self::assertSame([], $found);
    }

    #[Test]
    public function noZeroArgumentGettersSettersSerializersOrMagicMethods(): void
    {
        $found = [];

        foreach (self::types() as $type) {
            foreach (self::ownMethods($type) as $method) {
                $name = $type->getShortName() . '::' . $method->getName();
                $short = $method->getName();

                if (preg_match('/^get(?:[A-Z_]|$)/', $short) === 1 && $method->getNumberOfParameters() === 0) {
                    $found[] = $name . ': zero-argument getter (§18)';
                }

                if (preg_match('/^set[A-Z]/', $short) === 1) {
                    $found[] = $name . ': setter (§18)';
                }

                if (in_array(strtolower($short), ['toarray', 'fromarray', 'jsonserialize'], true)) {
                    $found[] = $name . ': serializes itself (§18)';
                }

                if (str_starts_with($short, '__') && $short !== '__construct') {
                    $found[] = $name . ': magic method (§29.2)';
                }
            }
        }

        self::assertSame([], $found);
    }

    #[Test]
    public function stateIsWriteProtectedAndNeverStatic(): void
    {
        $found = [];

        foreach (self::types() as $type) {
            // An interface declares what an implementation exposes for reading: WebhookException::$errorCode { get; }.
            $properties = $type->isInterface() ? [] : $type->getProperties();

            foreach ($properties as $property) {
                if ($property->getDeclaringClass()->getName() !== $type->getName()) {
                    continue;
                }

                if ($property->isStatic()) {
                    $found[] = $type->getName() . '::$' . $property->getName() . ': static state (§18, §29.2)';
                }

                if ($property->isPublic() && !$property->isReadOnly() && !$property->isPrivateSet() && !$property->isProtectedSet()) {
                    $found[] = $type->getName() . '::$' . $property->getName() . ': public and writable';
                }
            }
        }

        self::assertSame([], $found);
    }

    #[Test]
    public function constantsAreTyped(): void
    {
        $found = [];

        foreach (self::types() as $type) {
            foreach ($type->getReflectionConstants() as $constant) {
                if ($constant->getDeclaringClass()->getName() === $type->getName() && !$constant->isEnumCase() && !$constant->hasType()) {
                    $found[] = $type->getName() . '::' . $constant->getName();
                }
            }
        }

        self::assertSame([], $found);
    }

    #[Test]
    public function onlyTheExceptionsExtendAClassAndTheyExtendAFamilyBase(): void
    {
        $exceptions = [];

        foreach (self::types() as $type) {
            $parent = $type->getParentClass();

            if ($parent === false) {
                continue;
            }

            self::assertContains($parent->getName(), self::FAMILIES, $type->getName() . ': composition, not inheritance (§18); an exception extends its family base (ADR-007)');
            self::assertTrue($type->implementsInterface(WebhookException::class), $type->getName() . ' carries the marker');
            $exceptions[] = $type->getShortName();
        }

        self::assertSame([
            'AddressRejectedException',
            'ConnectionFailedException',
            'DeliveryFailedException',
            'DeliveryTimeoutException',
            'EndpointGoneException',
            'EndpointThrottledException',
            'HttpProtocolException',
            'InvalidMessageException',
            'VerificationFailedException',
            'WebhookConfigurationException',
        ], $exceptions);
    }

    #[Test]
    public function exceptionsAreBuiltOnlyByTheirNamedConstructors(): void
    {
        $found = [];

        foreach (self::files() as $relative => $file) {
            preg_match_all('/\bnew\s+\\\\?(\w+(?:Exception|Error))\s*\(/', (string) file_get_contents($file), $creations);

            foreach ($creations[1] as $class) {
                $found[] = $relative . ': ' . $class;
            }
        }

        self::assertSame([], $found, 'a failure is thrown through the named constructors of its exception, whose constructors are private');
    }

    /**
     * §30: a method call, a static call or `new` with three or more
     * arguments names every one of them; a spread is left aside. The
     * parser is the one kcode installs with the toolchain.
     */
    #[Test]
    public function callsWithThreeOrMoreArgumentsNameThem(): void
    {
        $parser = (new ParserFactory())->createForNewestSupportedVersion();
        $kinds = [Node\Expr\MethodCall::class, Node\Expr\NullsafeMethodCall::class, Node\Expr\StaticCall::class, Node\Expr\New_::class];
        $positional = [];

        foreach (self::files() as $relative => $file) {
            $calls = (new NodeFinder())->findInstanceOf($parser->parse((string) file_get_contents($file)) ?? [], Node\Expr\CallLike::class);

            foreach ($calls as $call) {
                if (!in_array(needle: $call::class, haystack: $kinds, strict: true) || $call->isFirstClassCallable()) {
                    continue;
                }

                $arguments = array_filter($call->getArgs(), static fn(Node\Arg $argument): bool => !$argument->unpack);

                if (count($arguments) >= 3 && array_filter($arguments, static fn(Node\Arg $argument): bool => $argument->name === null) !== []) {
                    $positional[] = $relative . ':' . $call->getStartLine();
                }
            }
        }

        self::assertSame([], $positional, '§30: name the arguments of every call with three or more');
    }

    #[Test]
    public function sourceAvoidsSuppressionAndDebugConstructs(): void
    {
        $found = [];

        foreach (self::files() as $relative => $file) {
            foreach (\PhpToken::tokenize((string) file_get_contents($file)) as $token) {
                if ($token->text === '@' || $token->is([T_EVAL, T_PRINT, T_EXIT])) {
                    $found[] = $relative . ': ' . $token->text;
                }

                if ($token->is(T_STRING) && in_array(strtolower($token->text), ['var_dump', 'print_r', 'var_export', 'debug_zval_dump', 'error_log'], true)) {
                    $found[] = $relative . ': ' . $token->text;
                }
            }
        }

        self::assertSame([], $found);
    }

    #[Test]
    public function docblocksMeetTheFiveCriteria(): void
    {
        $markers = [
            'preconditions (C2)' => 'Preconditions',
            'thread-safety (C2)' => 'Thread-safety:',
            'side effects (C3)' => 'Side effects:',
            'example (C4)' => 'Example',
            'references (C5)' => 'References:',
            'link (C5)' => '@see https://',
        ];
        $missing = [];

        foreach (self::types() as $type) {
            $docblock = (string) $type->getDocComment();

            foreach ($markers as $criterion => $marker) {
                if (!str_contains($docblock, $marker)) {
                    $missing[] = $type->getShortName() . ': ' . $criterion;
                }
            }

            if (preg_match('/@(?:package|author|license|copyright|version)\b/', $docblock) === 1) {
                $missing[] = $type->getShortName() . ': authorship tag';
            }

            if (preg_match('/\A\/\*\*\s+\*\s+Represents\b/', $docblock) === 1) {
                $missing[] = $type->getShortName() . ': C1 states the domain role, not "Represents"';
            }
        }

        self::assertSame([], $missing);
    }

    #[Test]
    public function adrAndSpecReferencesResolve(): void
    {
        $missing = [];
        $adrs = array_map(static fn(string $file): string => substr(basename($file), 0, 7), glob(self::ROOT . '/docs/adr/ADR-*.md') ?: []);

        foreach (self::files() as $relative => $file) {
            $source = (string) file_get_contents($file);
            preg_match_all('/(?<!Specification )\b(ADR-\d{3})\b/', $source, $references);

            foreach (array_unique($references[1]) as $adr) {
                if (!in_array($adr, $adrs, true)) {
                    $missing[] = $relative . ': ' . $adr;
                }
            }

            if (str_contains($source, 'SPEC-001') && !is_file(self::ROOT . '/docs/spec/SPEC-001-webhook.md')) {
                $missing[] = $relative . ': SPEC-001';
            }
        }

        self::assertSame([], $missing, 'all ADR/SPEC references intact (§29.2)');
    }

    #[Test]
    public function adrsFollowTheCanonicalSections(): void
    {
        $adrs = glob(self::ROOT . '/docs/adr/ADR-[0-9][0-9][0-9]-*.md') ?: [];
        self::assertCount(7, $adrs);

        foreach ($adrs as $adr) {
            preg_match_all('/^## (.+)$/m', (string) file_get_contents($adr), $sections);
            $order = array_values(array_intersect($sections[1], ['Context', 'Decision', 'Consequences', 'Alternatives Considered', 'References']));

            self::assertSame(['Context', 'Decision', 'Consequences', 'Alternatives Considered', 'References'], $order, basename($adr));
        }
    }

    #[Test]
    public function theRuntimeDependsOnPhpOpensslTheExceptionPackageAndPsrClock(): void
    {
        /** @var array{require: array<string, string>, extra: array{kariricode: array{arfa: array{version: string, level: int}, asvs: array{version: string, level: int}, spec: string}}} $composer */
        $composer = json_decode((string) file_get_contents(self::ROOT . '/composer.json'), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame(
            ['php' => '^8.4', 'ext-openssl' => '*', 'kariricode/exception' => '^2.1.3', 'psr/clock' => '^1.0'],
            $composer['require'],
            'Spec §31: TLS from ext-openssl (ADR-004), the families and the WH block of kariricode/exception 2.1.3 (ADR-007), the clock of PSR-20 (ADR-003, ADR-005)',
        );
        self::assertArrayNotHasKey('require-dev', $composer, 'the toolchain comes from devkit.php');
        self::assertSame(['version' => '1.3', 'level' => 1], $composer['extra']['kariricode']['arfa'], '§29.3 G4');
        self::assertSame(['version' => '5.0', 'level' => 1], $composer['extra']['kariricode']['asvs'], '§29.3 G4');
        self::assertSame('4.6.0', $composer['extra']['kariricode']['spec'], 'E-044');
    }

    #[Test]
    public function importsStayWithinThePackageTheExceptionPackageAndPsrClock(): void
    {
        $found = [];

        foreach (self::files() as $relative => $file) {
            preg_match_all('/^use ((?:KaririCode|Psr)\\\\[A-Za-z]+)\\\\/m', (string) file_get_contents($file), $imports);

            foreach ($imports[1] as $namespace) {
                if (!in_array($namespace, ['KaririCode\Webhook', 'KaririCode\Exception', 'Psr\Clock'], true)) {
                    $found[] = $relative . ': ' . $namespace;
                }
            }
        }

        self::assertSame([], $found, 'no other KaririCode package and no PSR but the clock (ADR-006)');
    }

    /**
     * @param list<ReflectionType|null> $types
     *
     * @return list<string> the class names the types name
     */
    private static function names(array $types): array
    {
        $names = [];

        foreach ($types as $type) {
            $members = $type instanceof ReflectionUnionType ? $type->getTypes() : [$type];

            foreach ($members as $member) {
                if ($member instanceof ReflectionNamedType && !$member->isBuiltin()) {
                    $names[] = $member->getName();
                }
            }
        }

        return $names;
    }

    /**
     * @return array<string, string> path relative to src/ => absolute path
     */
    private static function files(): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::SOURCE, \FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if ($file instanceof \SplFileInfo && $file->getExtension() === 'php') {
                $files[str_replace('\\', '/', substr($file->getPathname(), strlen(self::SOURCE) + 1))] = $file->getPathname();
            }
        }

        ksort($files);

        return $files;
    }

    /**
     * @return list<ReflectionClass<object>>
     */
    private static function types(): array
    {
        $types = [];

        foreach (array_keys(self::files()) as $relative) {
            $name = 'KaririCode\Webhook\\' . str_replace('/', '\\', substr($relative, 0, -4));

            if (class_exists($name) || interface_exists($name) || enum_exists($name)) {
                $types[] = new ReflectionClass($name);
            }
        }

        return $types;
    }

    /**
     * @param ReflectionClass<object> $type
     *
     * @return list<ReflectionMethod> the methods $type declares itself
     */
    private static function ownMethods(ReflectionClass $type): array
    {
        return array_values(array_filter(
            $type->getMethods(),
            static fn(ReflectionMethod $method): bool => $method->getDeclaringClass()->getName() === $type->getName(),
        ));
    }
}
