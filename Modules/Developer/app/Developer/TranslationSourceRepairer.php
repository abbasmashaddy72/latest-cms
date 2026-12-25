<?php

declare(strict_types=1);

namespace Modules\Developer\Developer;

use Closure;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\NodeFinder;

/** Reverses confirmed non-display translations without changing business identifiers. */
final class TranslationSourceRepairer
{
    public function __construct(private readonly Closure $englishValue) {}

    public function repair(string $content, bool $blade): string
    {
        if ($blade) {
            return preg_replace_callback('/\{\{\s*__\(\s*([\'"])([^\'"]+)\1\s*\)\s*\}\}/', function (array $match): string {
                $value = ($this->englishValue)($match[2]);

                if (! is_string($value)) {
                    return $match[0];
                }
                $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');

                if ($value === '' || preg_match('/[\p{L}\p{N}]/u', $value)) {
                    return $match[0];
                }

                return strtr(htmlentities($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'), ['&srarr;' => '&rarr;', '&centerdot;' => '&middot;']);
            }, $content);
        }

        if (! preg_match('/->\s*(?:label|options)\s*\(/', $content)) {
            return $content;
        }

        $context = new TranslationSourceContext($content);
        $edits = [];

        foreach ((new NodeFinder)->findInstanceOf($context->nodes, MethodCall::class) as $node) {
            if (! $node->name instanceof Identifier) {
                continue;
            }
            $method = $node->name->toString();

            if ($method === 'label' && $context->isHidden($node)) {
                $start = $node->var->getEndFilePos() + 1;
                $edits[$start] = [$node->getEndFilePos() - $start + 1, ''];

                continue;
            }
            $technicalArguments = [];

            if ($method === 'options' && $context->owner($node) === 'Modules\\Tenant\\Services\\FeatureAvailability') {
                $technicalArguments = array_slice($node->args, 0, 2);
            } elseif ($context->isTechnicalOptions($node)) {
                $technicalArguments = $node->args;
            }

            foreach ($technicalArguments as $argument) {
                foreach ((new NodeFinder)->findInstanceOf([$argument->value], FuncCall::class) as $translation) {
                    if (! $translation->name instanceof Name || ! in_array($translation->name->toString(), ['__', 'trans'], true)
                        || count($translation->args) !== 1 || ! $translation->args[0]->value instanceof String_) {
                        continue;
                    }
                    $value = ($this->englishValue)($translation->args[0]->value->value);

                    if (is_string($value)) {
                        $edits[$translation->getStartFilePos()] = [$translation->getEndFilePos() - $translation->getStartFilePos() + 1, var_export($value, true)];
                    }
                }
            }
        }
        krsort($edits, SORT_NUMERIC);

        foreach ($edits as $start => [$length, $replacement]) {
            $content = substr_replace($content, $replacement, $start, $length);
        }

        return $content;
    }
}
