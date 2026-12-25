<?php

namespace Modules\Developer\Tests\Unit;

use Composer\Autoload\ClassLoader;
use PhpParser\Node;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\GroupUse;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\Node\Stmt\Use_;
use PhpParser\Node\Stmt\UseUse;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class SourceClassResolutionTest extends TestCase
{
    public function test_used_classes_and_type_declarations_resolve_after_moves(): void
    {
        $root = dirname(__DIR__, 4);
        $loader = ClassLoader::getRegisteredLoaders()[$root . '/vendor'];
        $parser = (new ParserFactory)->createForNewestSupportedVersion();
        $declared = [];
        $references = [];

        foreach ([
            'app',
            'Modules',
            'database',
            'routes',
            'config',
            'bootstrap',
            'tests',
            'scripts',
        ] as $directory) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $directory)) as $file) {
                if (! $file->isFile() || $file->getExtension() !== 'php' || str_ends_with($file->getFilename(), '.blade.php') || str_contains($file->getPathname(), '/cache/')) {
                    continue;
                }
                $nodes = $parser->parse(file_get_contents($file->getPathname())) ?? [];
                $traverser = new NodeTraverser;
                $traverser->addVisitor(new NameResolver);
                $nodes = $traverser->traverse($nodes);

                foreach ($nodes as $node) {
                    $this->collectReferences($node, null, $declared, $references, $file->getPathname());
                }
            }
        }
        $missing = [];

        foreach ($references as $name => $files) {
            if (isset($declared[$name]) || $loader->findFile($name) || class_exists($name) || interface_exists($name) || trait_exists($name) || enum_exists($name)) {
                continue;
            }
            $missing[$name] = array_values(array_unique(array_map(fn (string $path): string => substr($path, strlen($root) + 1), $files)));
        }
        self::assertSame([], $missing, json_encode($missing, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    public function test_optional_availability_probes_do_not_hide_real_required_dependencies(): void
    {
        $nodes = (new ParserFactory)->createForNewestSupportedVersion()->parse('<?php class_exists(\\Optional\\Bridge::class); new \\Required\\Dependency();');
        $declared = [];
        $references = [];

        foreach ($nodes as $node) {
            $this->collectReferences($node, null, $declared, $references, 'fixture.php');
        }

        self::assertArrayNotHasKey('Optional\\Bridge', $references);
        self::assertArrayHasKey('Required\\Dependency', $references);
    }

    private function collectReferences(Node $node, ?Node $parent, array &$declared, array &$references, string $path): void
    {
        if ($node instanceof FuncCall && $node->name instanceof Name
            && in_array(strtolower($node->name->toString()), ['class_exists', 'interface_exists', 'trait_exists', 'enum_exists'], true)) {
            $probe = $node->args[0]->value ?? null;

            if ($probe instanceof ClassConstFetch && $probe->class instanceof Name
                && $probe->name instanceof Identifier && strtolower($probe->name->toString()) === 'class') {
                $probe->class->setAttribute('availabilityProbe', true);
            }
        }

        if ($node instanceof ClassLike && isset($node->namespacedName)) {
            $declared[$node->namespacedName->toString()] = true;
        }

        if ($node instanceof Name && ! $node->getAttribute('availabilityProbe', false) && ! ($parent instanceof Namespace_ || $parent instanceof UseUse || $parent instanceof Use_ || $parent instanceof GroupUse || $parent instanceof FuncCall || $parent instanceof ConstFetch)) {
            $name = $node->toString();

            if (! in_array(strtolower($name), ['self', 'static', 'parent'], true)) {
                $references[$name][] = $path;
            }
        }

        foreach ($node->getSubNodeNames() as $key) {
            $value = $node->{$key};

            if ($value instanceof Node) {
                $this->collectReferences($value, $node, $declared, $references, $path);
            } elseif (is_array($value)) {
                foreach ($value as $child) {
                    if ($child instanceof Node) {
                        $this->collectReferences($child, $node, $declared, $references, $path);
                    }
                }
            }
        }
    }
}
