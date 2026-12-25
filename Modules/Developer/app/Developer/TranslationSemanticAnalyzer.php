<?php

declare(strict_types=1);

namespace Modules\Developer\Developer;

use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Field;
use Filament\Infolists\Components\Entry;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Tables\Columns\Column;
use Filament\Tables\Filters\BaseFilter;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Filament\Widgets\Widget;
use PhpParser\Node;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\NodeFinder;

/** Checks the owning component, never a descendant form field, when interpreting a label. */
final class TranslationSemanticAnalyzer
{
    public function __construct(private readonly Closure $value) {}

    /** @return list<array<string, mixed>> */
    public function analyze(string $source, string $path): array
    {
        if (str_ends_with($path, '.blade.php')) {
            return $this->analyzeBlade($source, $path);
        }
        $context = new TranslationSourceContext($source);
        $findings = [];

        foreach ((new NodeFinder)->findInstanceOf($context->nodes, MethodCall::class) as $node) {
            if (! $node->name instanceof Identifier || ! in_array($node->name->toString(), ['label', 'modalHeading', 'modalDescription', 'modalSubmitActionLabel', 'modalCancelActionLabel'], true) || ! isset($node->args[0])) {
                continue;
            }
            $method = $node->name->toString();
            $owner = $context->owner($node);
            $identifier = $context->identifier($node);

            if ($owner === null || ($method !== 'label' && ! is_a($owner, Action::class, true))) {
                continue;
            }

            foreach ($this->boundTranslations($node) as $call) {
                $literal = $call->args[0]->value ?? null;

                if (! $literal instanceof String_) {
                    if ($literal instanceof Node\Expr && ! $this->isMatchingDynamicField($context, $node, $literal)) {
                        $expression = substr($source, $literal->getStartFilePos(), $literal->getEndFilePos() - $literal->getStartFilePos() + 1);
                        $findings[] = [
                            'path' => $path,
                            'line' => $literal->getStartLine(),
                            'component' => $owner,
                            'identifier' => $identifier,
                            'method' => $method,
                            'key' => '@dynamic:' . $expression,
                            'value' => null,
                            'suggested' => null,
                            'reason' => 'Label meaning depends on a runtime expression; finite key existence is checked separately. Review with representative data.',
                            'automatic' => false,
                            'start' => $literal->getStartFilePos(),
                            'length' => $literal->getEndFilePos() - $literal->getStartFilePos() + 1,
                        ];
                    }

                    continue;
                }

                if (! preg_match('/^(?<namespace>[a-z-]+::)?(?<category>[a-z_]+)\.(?<inner>.+)$/', $literal->value, $parts)) {
                    continue;
                }
                $key = $literal->value;
                $namespace = $parts['namespace'] ?? '';
                $expected = match (true) {
                    is_a($owner, Action::class, true) => 'actions',
                    is_a($owner, Field::class, true), is_a($owner, Column::class, true), is_a($owner, Entry::class, true), is_a($owner, BaseFilter::class, true) => 'labels',
                    is_a($owner, Tab::class, true) => 'tabs',
                    default => null,
                };

                if ($expected === null) {
                    continue;
                }
                $suggested = $namespace . $expected . '.' . $parts['inner'];
                $reason = null;
                $automatic = false;
                $value = ($this->value)($key);

                if (! is_string($value)) {
                    continue;
                }
                $reviewed = ReviewedTranslations::usageCorrection($path, $owner, $identifier, $method, $key);

                if ($reviewed !== null) {
                    $suggested = $reviewed['to'];
                    $reason = $reviewed['reason'];
                    $automatic = is_string(($this->value)($suggested));
                } elseif (ReviewedTranslations::isUsageException($path, $owner, $identifier, $method, $key, $value)) {
                    continue;
                } elseif (is_a($owner, Action::class, true)) {
                    $operation = $method !== 'label' || $this->isDestinationAction($node) ? null : $this->operation($owner, $identifier);
                    $verbs = $this->operationWords($operation);

                    if ($operation !== null && is_string($value) && ! preg_match('/\b(' . implode('|', $verbs) . ')\b/i', $value)) {
                        $reason = ucfirst($operation) . ' Action displays a field or unrelated noun instead of its operation; inspect its relationship and callback.';
                        $candidate = $namespace . 'actions.' . $operation;
                        $suggested = is_string(($this->value)($candidate)) ? $candidate : null;
                    } elseif ($parts['category'] !== 'actions' && ! isset(ReviewedTranslations::sharedLabels()[$key])) {
                        $reason = 'Action labels belong to the operation, not to a form field or another UI category.';
                    }
                } else {
                    $attribute = $identifier === null ? null : basename(str_replace('.', '/', $identifier));

                    if ($parts['category'] !== $expected && $attribute !== null) {
                        $candidates = [$namespace . $expected . '.' . $attribute];

                        if (str_starts_with($attribute, 'is_')) {
                            $candidates[] = $namespace . $expected . '.' . substr($attribute, 3);
                        }

                        foreach ($candidates as $candidate) {
                            if (is_string($value) && ($this->value)($candidate) === $value) {
                                $suggested = $candidate;

                                break;
                            }
                        }
                    }

                    if ($parts['category'] !== $expected) {
                        $reason = 'The label describes a ' . (is_a($owner, Tab::class, true) ? 'tab' : 'field/column/entry/filter') . ', not an operation.';
                        $candidate = ($this->value)($suggested);
                        $automatic = is_string($value) && is_string($candidate) && $candidate === $value;
                    }
                    $leaf = $identifier === null ? null : basename(str_replace('.', '/', $identifier));

                    if ($leaf !== null && ! str_starts_with($leaf, '$')) {
                        $candidate = $namespace . $expected . '.' . $leaf;
                        $candidateValue = ($this->value)($candidate);
                        $currentLeaf = basename(str_replace('.', '/', $parts['inner']));

                        if ($reason === null && $currentLeaf !== $leaf && is_string($value) && is_string($candidateValue)
                            && $value !== $candidateValue && preg_match('/(?:_at|_date)$/', $leaf) && preg_match('/(?:_at|_date)$/', $currentLeaf)) {
                            $reason = 'Date attribute [' . $identifier . '] uses another date attribute label [' . $currentLeaf . '].';
                            $suggested = $candidate;
                        }
                        $fieldWords = $this->words($identifier);
                        $labelWords = $this->words($currentLeaf . ' ' . (is_string($value) ? $value : ''));

                        if ($reason === null && is_string($candidateValue) && is_string($value) && $candidateValue !== $value
                            && $fieldWords !== [] && ! in_array($leaf, ['name', 'title', 'description', 'value', 'id'], true) && array_intersect($fieldWords, $labelWords) === []) {
                            $reason = 'Field [' . $identifier . '] and its label have unrelated subjects; inspect computed state and relationship aliases.';
                            $suggested = $candidate;
                        }
                    }
                }

                if ($reason !== null) {
                    $findings[] = [
                        'path' => $path,
                        'line' => $literal->getStartLine(),
                        'component' => $owner,
                        'identifier' => $identifier,
                        'method' => $method,
                        'key' => $key,
                        'value' => $value,
                        'suggested' => $suggested,
                        'reason' => $reason,
                        'automatic' => $automatic,
                        'start' => $literal->getStartFilePos(),
                        'length' => $literal->getEndFilePos() - $literal->getStartFilePos() + 1,
                    ];
                }
            }
        }

        return array_merge($findings, $this->headingFindings($context, $path));
    }

    public function repair(string $source, string $path, ?array $findings = null): string
    {
        $findings = array_filter($findings ?? $this->analyze($source, $path), static fn (array $finding): bool => $finding['automatic']);
        usort($findings, static fn (array $left, array $right): int => $right['start'] <=> $left['start']);

        foreach ($findings as $finding) {
            $source = substr_replace($source, var_export($finding['suggested'], true), $finding['start'], $finding['length']);
        }

        return $source;
    }

    private function isMatchingDynamicField(TranslationSourceContext $context, MethodCall $node, Node\Expr $expression): bool
    {
        $owner = $context->owner($node);
        $attribute = $context->make($node)?->args[0]->value ?? null;

        if ($owner === null || (! is_a($owner, Field::class, true) && ! is_a($owner, Column::class, true) && ! is_a($owner, Entry::class, true))) {
            return false;
        }

        return $attribute instanceof Node\Expr\Variable && is_string($attribute->name)
            && $expression instanceof Node\Expr\BinaryOp\Concat && $expression->left instanceof String_
            && str_contains($expression->left->value, '::labels.') && $expression->right instanceof Node\Expr\Variable
            && $attribute->name === $expression->right->name;
    }

    private function analyzeBlade(string $source, string $path): array
    {
        $scanner = new BladeTranslationScanner(function (Node $expression): array {
            $calls = [];

            foreach ((new NodeFinder)->findInstanceOf($expression, FuncCall::class) as $call) {
                $literal = $call->args[0]->value ?? null;

                if ($call->name instanceof Name && in_array($call->name->toString(), ['__', 'trans'], true) && $literal instanceof String_) {
                    $calls[] = [
                        'key' => $literal->value,
                        'offset' => $literal->getStartFilePos(),
                        'length' => $literal->getEndFilePos() - $literal->getStartFilePos() + 1,
                    ];
                }
            }

            return $calls;
        }, static fn (string $text): bool => false);
        $findings = [];

        foreach ($scanner->scan($source) as $call) {
            if (! isset($call['key']) || ! is_string($value = ($this->value)($call['key']))) {
                continue;
            }
            $context = $call['context'];
            $tag = $context['control_tag'] ?? null;
            $identifier = $context['control_subject'] ?? null;
            $reason = null;
            $suggested = null;

            if (in_array($tag, ['button', 'x-filament::button'], true) && is_string($control = $context['control'] ?? null)) {
                if (preg_match('/mountAction\([\'"]([^\'"]+)/', $control, $match) || preg_match('/^([a-zA-Z_][a-zA-Z0-9_]*)/', $control, $match)) {
                    $identifier = $match[1];
                    $operation = $this->operation(Action::class, $identifier);

                    if ($operation !== null && ! preg_match('/\b(' . implode('|', $this->operationWords($operation)) . ')\b/i', $value)) {
                        $reason = 'Blade button invokes [' . $identifier . '] but its caption does not describe that operation; inspect its handler before changing it.';
                    }
                }
            } elseif (in_array($tag, ['label', 'x-filament::input.label'], true) && is_string($identifier)) {
                if (preg_match('/^([a-z-]+::)?actions\.(.+)$/', $call['key'], $parts)) {
                    $suggested = ($parts[1] ?? '') . 'labels.' . $parts[2];
                    $reason = 'Blade form label uses an Action caption; verify the bound input.';
                }
            }

            if ($reason !== null && ! ReviewedTranslations::isUsageException($path, 'Blade<' . $tag . '>', $identifier, 'text', $call['key'], $value)) {
                $findings[] = [
                    'path' => $path,
                    'line' => $call['line'],
                    'component' => 'Blade<' . $tag . '>',
                    'identifier' => $identifier,
                    'method' => 'text',
                    'key' => $call['key'],
                    'value' => $value,
                    'suggested' => $suggested,
                    'reason' => $reason,
                    'automatic' => false,
                    'start' => $call['offset'],
                    'length' => $call['length'],
                ];
            }
        }

        return $findings;
    }

    private function boundTranslations(MethodCall|StaticCall $node): array
    {
        $calls = [];

        foreach ((new NodeFinder)->findInstanceOf($node->args[0]->value, FuncCall::class) as $call) {
            if (! $call->name instanceof Name || ! in_array($call->name->toString(), ['__', 'trans'], true)) {
                continue;
            }
            $parent = $call->getAttribute('parent');

            while ($parent instanceof Node && $parent !== $node) {
                if ($parent instanceof MethodCall || $parent instanceof FuncCall) {
                    continue 2;
                }
                $parent = $parent->getAttribute('parent');
            }
            $calls[] = $call;
        }

        return $calls;
    }

    private function headingFindings(TranslationSourceContext $context, string $path): array
    {
        $findings = [];

        foreach ((new NodeFinder)->findInstanceOf($context->nodes, StaticCall::class) as $node) {
            if (! $node->class instanceof Name || ! $node->name instanceof Identifier || $node->name->toString() !== 'make') {
                continue;
            }
            $owner = $context->name($node->class, $node);
            $expected = match (true) {
                $owner !== null && is_a($owner, Tab::class, true) => 'tabs',
                $owner !== null && is_a($owner, Stat::class, true) => 'dashboard',
                default => null,
            };

            if ($expected === null || ! isset($node->args[0])) {
                continue;
            }

            foreach ($this->boundTranslations($node) as $call) {
                $literal = $call->args[0]->value ?? null;

                if ($literal instanceof String_) {
                    $finding = $this->categoryFinding($literal, $path, $owner, null, 'make', $expected);

                    if ($finding !== null) {
                        $findings[] = $finding;
                    }
                }
            }
        }

        foreach ((new NodeFinder)->findInstanceOf($context->nodes, MethodCall::class) as $node) {
            if (! $node->name instanceof Identifier || $node->name->toString() !== 'heading' || ! isset($node->args[0])) {
                continue;
            }
            $parent = $node;

            while (($parent = $parent->getAttribute('parent')) instanceof Node && ! $parent instanceof Class_) {
            }
            $class = $parent instanceof Class_ && $parent->extends instanceof Name ? $context->name($parent->extends, $parent) : null;

            if ($class === null || ! is_a($class, Widget::class, true)) {
                continue;
            }

            foreach ($this->boundTranslations($node) as $call) {
                $literal = $call->args[0]->value ?? null;

                if ($literal instanceof String_) {
                    $finding = $this->categoryFinding($literal, $path, $class, null, 'heading', 'dashboard');

                    if ($finding !== null) {
                        $findings[] = $finding;
                    }
                }
            }
        }

        return $findings;
    }

    private function categoryFinding(String_ $literal, string $path, string $component, ?string $identifier, string $method, string $expected): ?array
    {
        $key = $literal->value;

        if (! preg_match('/^([a-z-]+::)?([a-z_]+)\.(.+)$/', $key, $parts) || $parts[2] === $expected || ! is_string($value = ($this->value)($key))
            || ReviewedTranslations::isUsageException($path, $component, $identifier, $method, $key, $value)) {
            return null;
        }
        $reviewed = ReviewedTranslations::usageCorrection($path, $component, $identifier, $method, $key);
        $suggested = $reviewed['to'] ?? ($parts[1] ?? '') . $expected . '.' . $parts[3];

        return [
            'path' => $path,
            'line' => $literal->getStartLine(),
            'component' => $component,
            'identifier' => $identifier,
            'method' => $method,
            'key' => $key,
            'value' => $value,
            'suggested' => $suggested,
            'reason' => $reviewed['reason'] ?? 'This component names a ' . $expected . ' element; review its purpose-specific caption.',
            'automatic' => $reviewed !== null ? is_string(($this->value)($suggested)) : ($this->value)($suggested) === $value,
            'start' => $literal->getStartFilePos(),
            'length' => $literal->getEndFilePos() - $literal->getStartFilePos() + 1,
        ];
    }

    private function isDestinationAction(MethodCall $node): bool
    {
        $root = $node;

        while (($parent = $root->getAttribute('parent')) instanceof MethodCall && $parent->var === $root) {
            if ($parent->name instanceof Identifier && $parent->name->toString() === 'url') {
                return true;
            }
            $root = $parent;
        }
        $root = $node->var;

        while ($root instanceof MethodCall) {
            if ($root->name instanceof Identifier && $root->name->toString() === 'url') {
                return true;
            }
            $root = $root->var;
        }

        return false;
    }

    private function operation(string $owner, ?string $identifier): ?string
    {
        foreach ([
            'Create' => 'create',
            'Edit' => 'edit',
            'View' => 'view',
            'Delete' => 'delete',
            'DeleteBulk' => 'delete',
            'ForceDelete' => 'delete',
            'Restore' => 'restore',
            'Attach' => 'attach',
            'Associate' => 'attach',
            'Detach' => 'detach',
            'Dissociate' => 'detach',
            'Replicate' => 'clone',
            'Import' => 'import',
            'Export' => 'export',
            'ExportBulk' => 'export',
        ] as $class => $operation) {
            if (is_a($owner, 'Filament\\Actions\\' . $class . 'Action', true)) {
                return $operation;
            }
        }

        if ($identifier === null) {
            return null;
        }
        $words = preg_split('/[^a-z]+/', strtolower(preg_replace('/(?<=[a-z])(?=[A-Z])/', '_', $identifier)), flags: PREG_SPLIT_NO_EMPTY);
        $operation = $words[0] ?? '';

        return $this->operationWords($operation) !== [] ? $operation : null;
    }

    private function operationWords(?string $operation): array
    {
        return match ($operation) {
            'create' => ['create', 'add', 'assign', 'new', 'record', 'subscribe', 'import'],
            'edit', 'update', 'change', 'adjust', 'manage' => ['edit', 'update', 'change', 'adjust', 'manage', 'settings'],
            'view', 'show', 'preview', 'review' => ['view', 'show', 'details', 'history', 'preview', 'review', 'evidence'],
            'delete', 'remove', 'clear' => ['delete', 'remove', 'clear', 'archive'],
            'restore', 'retry' => ['restore', 'retry', 'recover', 'resume'],
            'attach', 'associate', 'assign', 'add' => ['attach', 'associate', 'assign', 'add', 'link'],
            'detach', 'dissociate', 'release' => ['detach', 'dissociate', 'release', 'remove', 'unlink'],
            'clone', 'replicate' => ['clone', 'replicate', 'copy', 'duplicate'],
            'import', 'upload' => ['import', 'upload'],
            'export', 'download' => ['export', 'download'],
            'send' => ['send', 'resend'],
            'approve' => ['approve', 'approval'],
            'reject' => ['reject', 'decline'],
            'cancel' => ['cancel'],
            'renew', 'renewal' => ['renew', 'renewal'],
            'refund' => ['refund'],
            'record' => ['record', 'add', 'create'],
            'confirm' => ['confirm', 'confirmation'],
            'process' => ['process', 'run'],
            'generate' => ['generate', 'create', 'produce'],
            'resign' => ['resign', 'resignation'],
            'terminate' => ['terminate', 'termination'],
            'move' => ['move', 'transfer'],
            'subscribe' => ['subscribe', 'subscription'],
            'toggle', 'enable', 'disable' => ['toggle', 'enable', 'disable', 'activate', 'deactivate', 'active'],
            'prune' => ['prune', 'clean', 'delete', 'remove'],
            'mark' => ['mark'],
            'backup' => ['backup', 'back', 'download'],
            'reset' => ['reset', 'clear'],
            'test' => ['test', 'try'],
            'save' => ['save', 'apply', 'update'],
            'apply' => ['apply', 'save'],
            'issue' => ['issue', 'send', 'create'],
            'close' => ['close', 'cancel'],
            'back' => ['back', 'previous'],
            'next' => ['next'],
            'read', 'open' => ['read', 'open', 'view'],
            'reconcile' => ['reconcile', 'reconciliation', 'match'],
            default => [],
        };
    }

    private function words(string $value): array
    {
        $value = preg_replace('/(?<=[a-z])(?=[A-Z])/', ' ', $value);
        $words = preg_split('/[^a-z0-9]+/', strtolower($value), flags: PREG_SPLIT_NO_EMPTY);

        $aliases = [
            'enabled' => 'active',
            'gallery' => 'images',
            'carousel' => 'slides',
            'seats' => 'seat',
            'ped' => 'diseases',
        ];
        $words = array_map(static fn (string $word): string => $aliases[$word] ?? $word, $words);

        return array_values(array_diff($words, ['is', 'id', 'at', 'has', 'the', 'of', 'to']));
    }
}
