<?php

declare(strict_types=1);

namespace Modules\Developer\Developer;

use Filament\Actions\Action;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Hidden;
use Filament\Infolists\Components\Entry;
use Filament\Pages\Page;
use Filament\Resources\Resource;
use Filament\Support\Components\Component;
use Filament\Tables\Columns\Column;
use Filament\Widgets\Widget;
use PhpParser\Node;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\NullableType;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\NodeVisitor\ParentConnectingVisitor;
use PhpParser\ParserFactory;

/** Resolves UI receivers and lexical variable types without calling application methods. */
final class TranslationSourceContext
{
    public readonly array $nodes;

    public function __construct(string $source)
    {
        $traverser = new NodeTraverser;
        $traverser->addVisitor(new NameResolver(null, ['replaceNodes' => false]));
        $traverser->addVisitor(new ParentConnectingVisitor);
        $this->nodes = $traverser->traverse((new ParserFactory)->createForNewestSupportedVersion()->parse($source) ?? []);
    }

    public function name(Name $name, Node $at): ?string
    {
        if ($name->isSpecialClassName()) {
            $class = $this->enclosingClass($at);

            if ($name->toLowerString() === 'parent') {
                return $class instanceof Class_ && $class->extends !== null ? $this->name($class->extends, $class) : null;
            }

            return isset($class->namespacedName) ? $class->namespacedName->toString() : null;
        }
        $resolved = $name->getAttribute('resolvedName');

        return $resolved instanceof Name ? $resolved->toString() : $name->toString();
    }

    public function owner(Node $node, int $depth = 0): ?string
    {
        if ($depth > 8) {
            return null;
        }

        while ($node instanceof MethodCall || $node instanceof NullsafeMethodCall) {
            $node = $node->var;
        }

        if (($node instanceof StaticCall || $node instanceof New_) && $node->class instanceof Name) {
            return $this->name($node->class, $node);
        }

        if ($node instanceof FuncCall && $node->name instanceof Name
            && in_array($node->name->toString(), ['app', 'resolve'], true)
            && ($node->args[0]->value ?? null) instanceof ClassConstFetch
            && $node->args[0]->value->class instanceof Name) {
            return $this->name($node->args[0]->value->class, $node);
        }

        if ($node instanceof Variable && is_string($node->name)) {
            if ($node->name === 'this') {
                $class = $this->enclosingClass($node);

                return isset($class->namespacedName) ? $class->namespacedName->toString() : null;
            }
            $scope = $this->scope($node);

            if ($scope instanceof FunctionLike) {
                foreach ($scope->getParams() as $parameter) {
                    if ($parameter->var instanceof Variable && $parameter->var->name === $node->name) {
                        $type = $parameter->type instanceof NullableType ? $parameter->type->type : $parameter->type;

                        if ($type instanceof Name) {
                            return $this->name($type, $parameter);
                        }
                    }
                }
            }
            $assignment = $this->assignment($node);

            return $assignment === null ? null : $this->owner($assignment->expr, $depth + 1);
        }

        return null;
    }

    public function make(Node $node, int $depth = 0): ?StaticCall
    {
        if ($depth > 8) {
            return null;
        }

        while ($node instanceof MethodCall || $node instanceof NullsafeMethodCall) {
            $node = $node->var;
        }

        if ($node instanceof StaticCall && $node->name instanceof Identifier && $node->name->toString() === 'make') {
            return $node;
        }

        if ($node instanceof Variable) {
            $assignment = $this->assignment($node);

            return $assignment === null ? null : $this->make($assignment->expr, $depth + 1);
        }

        return null;
    }

    public function identifier(Node $node): ?string
    {
        $value = $this->make($node)?->args[0]->value ?? null;

        return $value instanceof String_ ? $value->value : null;
    }

    public function isDisplayClass(?string $class): bool
    {
        if ($class === null) {
            return false;
        }

        foreach ([
            'Filament\\Forms\\',
            'Filament\\Tables\\',
            'Filament\\Infolists\\',
            'Filament\\Actions\\',
            'Filament\\Notifications\\',
            'Filament\\Navigation\\',
        ] as $prefix) {
            if (str_starts_with($class, $prefix)) {
                return true;
            }
        }

        if ($class === 'Modules\\Base\\Settings\\SettingDefinition') {
            return true;
        }

        foreach ([
            Field::class,
            Entry::class,
            Column::class,
            Action::class,
            Page::class,
            Resource::class,
            Widget::class,
            Component::class,
        ] as $base) {
            if (is_a($class, $base, true)) {
                return true;
            }
        }

        return false;
    }

    public function isHidden(Node $node): bool
    {
        $owner = $this->owner($node);

        if ($owner === Hidden::class || ($owner !== null && is_a($owner, Hidden::class, true))) {
            return true;
        }
        $make = $this->make($node);

        if ($make === null) {
            return false;
        }
        $chain = $make;

        while (($parent = $chain->getAttribute('parent')) instanceof MethodCall && $parent->var === $chain) {
            $chain = $parent;
            $method = $chain->name instanceof Identifier ? $chain->name->toString() : '';
            $argument = $chain->args[0]->value ?? null;
            $constant = $argument instanceof ConstFetch ? $argument->name->toLowerString() : null;

            if (($method === 'hidden' && ($argument === null || $constant === 'true')) || ($method === 'visible' && $constant === 'false')) {
                return true;
            }
        }

        return false;
    }

    public function isTechnicalOptions(MethodCall $node): bool
    {
        return $node->name instanceof Identifier && $node->name->toString() === 'options'
            && in_array($this->identifier($node), ['date_format', 'time_format', 'datetime_format', 'timezone', 'locale', 'locales'], true);
    }

    public function isLabelHidden(Node $node): bool
    {
        $chain = $this->make($node);

        while ($chain !== null && ($parent = $chain->getAttribute('parent')) instanceof MethodCall && $parent->var === $chain) {
            $chain = $parent;

            if ($chain->name instanceof Identifier && $chain->name->toString() === 'hiddenLabel') {
                $argument = $chain->args[0]->value ?? null;

                return $argument === null || ($argument instanceof ConstFetch && $argument->name->toLowerString() === 'true');
            }
        }

        return false;
    }

    public function hints(Node $node, string $method): array
    {
        return [
            'subject' => $this->identifier($node),
            'owner' => $this->owner($node),
            'method' => $method,
        ];
    }

    private function enclosingClass(Node $node): ?ClassLike
    {
        do {
            if ($node instanceof ClassLike) {
                return $node;
            }
            $node = $node->getAttribute('parent');
        } while ($node instanceof Node);

        return null;
    }

    private function scope(Node $node): ?Node
    {
        while (($parent = $node->getAttribute('parent')) instanceof Node) {
            if ($parent instanceof FunctionLike || $parent instanceof ClassLike) {
                return $parent;
            }
            $node = $parent;
        }

        return null;
    }

    private function assignment(Variable $variable): ?Assign
    {
        $scope = $this->scope($variable);

        if ($scope === null || ! is_string($variable->name)) {
            return null;
        }
        $match = null;

        foreach ((new NodeFinder)->findInstanceOf($scope, Assign::class) as $assignment) {
            if ($assignment->var instanceof Variable && $assignment->var->name === $variable->name
                && $assignment->getEndFilePos() < $variable->getStartFilePos() && $this->scope($assignment) === $scope) {
                if ($match === null || $assignment->getStartFilePos() > $match->getStartFilePos()) {
                    $match = $assignment;
                }
            }
        }

        return $match;
    }
}
