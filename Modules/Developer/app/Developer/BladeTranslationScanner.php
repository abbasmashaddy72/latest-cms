<?php

declare(strict_types=1);

namespace Modules\Developer\Developer;

use Closure;
use PhpParser\Node;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Match_;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\InterpolatedString;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use Throwable;

/** Finds visible text, display attributes and rendered expression branches, preserving source offsets. */
final class BladeTranslationScanner
{
    private const DISPLAY_ATTRIBUTES = [
        'heading',
        'description',
        'label',
        'title',
        'placeholder',
        'alt',
        'aria-label',
        'tooltip',
        'helper-text',
        'empty-state-heading',
        'empty-state-description',
    ];

    public function __construct(private readonly Closure $expressions, private readonly Closure $isTranslatable) {}

    public function scan(string $content): array
    {
        $literalMask = $this->mask($content);
        $masked = preg_replace_callback('/\{\{.*?\}\}|\{!!.*?!!\}/s', fn (array $match): string => $this->blank($match[0]), $literalMask);
        preg_match_all('~</?[A-Za-z][A-Za-z0-9:_.-]*(?:[^<>"\']|"[^"]*"|\'[^\']*\')*>~s', $masked, $tags, PREG_OFFSET_CAPTURE);
        $calls = [];
        $stack = [];
        $previous = 0;

        foreach ([...$tags[0], ['', strlen($masked)]] as [$tag, $boundary]) {
            $parent = $stack === [] ? ['hidden' => false, 'subject' => null] : $stack[array_key_last($stack)];

            if (! $parent['hidden']) {
                preg_match_all('/[^\x00]+/s', substr($literalMask, $previous, $boundary - $previous), $segments, PREG_OFFSET_CAPTURE);

                foreach ($segments[0] as [$segment, $relative]) {
                    $offset = $previous + $relative + strlen($segment) - strlen(ltrim($segment));
                    $text = trim($segment);

                    if ($text !== '' && substr($content, $offset, strlen($text)) === $text) {
                        $visibleCalls = $this->text($text, $offset, $content, $parent['subject']);

                        foreach ($visibleCalls as &$visibleCall) {
                            $visibleCall['context']['control_tag'] = $parent['control_tag'] ?? null;
                            $visibleCall['context']['control'] = $parent['control'] ?? null;
                            $visibleCall['context']['control_subject'] = $parent['control_subject'] ?? null;
                        }
                        unset($visibleCall);
                        $calls = [...$calls, ...$visibleCalls];
                    }
                }
            }
            $previous = $boundary + strlen($tag);

            if ($tag === '' || ! preg_match('~^<(?<closing>/)?(?<name>[A-Za-z][A-Za-z0-9:_.-]*)~', $tag, $name)) {
                continue;
            }

            if (($name['closing'] ?? '') === '/') {
                for ($index = count($stack) - 1; $index >= 0; $index--) {
                    if ($stack[$index]['tag'] === strtolower($name['name'])) {
                        $stack = array_slice($stack, 0, $index);

                        break;
                    }
                }

                continue;
            }
            preg_match_all('~(?<name>:?[A-Za-z_][A-Za-z0-9_:.-]*)(?:\s*=\s*(?:"(?<double>[^"]*)"|\'(?<single>[^\']*)\'|(?<bare>[^\s>]+)))?~s', substr($tag, strlen($name[0])), $attributes, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL);
            $data = [];

            foreach ($attributes as $attribute) {
                $value = $attribute['double'][0] ?? $attribute['single'][0] ?? $attribute['bare'][0] ?? null;
                $data[$attribute['name'][0]] = $value;
            }
            $hidden = $parent['hidden'] || array_key_exists('hidden', $data) || ($data['aria-hidden'] ?? null) === 'true' || ($data['type'] ?? null) === 'hidden';
            $subject = $data['id'] ?? $parent['subject'];

            if ($subject !== null && str_contains($subject, "\0")) {
                $subject = $parent['subject'];
            }

            if (! $hidden) {
                foreach ($attributes as $attribute) {
                    $attributeName = $attribute['name'][0];
                    $role = ltrim($attributeName, ':');

                    if (! in_array($role, self::DISPLAY_ATTRIBUTES, true)) {
                        continue;
                    }
                    $value = $attribute['double'][0] !== null ? $attribute['double'] : $attribute['single'];

                    if ($value[0] === null || str_contains($value[0], "\0")) {
                        continue;
                    }
                    $offset = $boundary + strlen($name[0]) + $value[1];
                    $raw = substr($content, $offset, strlen($value[0]));

                    if (str_starts_with($attributeName, ':')) {
                        $calls = [...$calls, ...$this->expression($raw, $offset, $content, $subject, $role)];
                    } else {
                        $calls[] = $this->literal($raw, $offset, $content, $subject, $role);
                    }
                }
            }

            if (! str_ends_with($tag, '/>') && ! in_array(strtolower($name['name']), [
                'area',
                'base',
                'br',
                'col',
                'embed',
                'hr',
                'img',
                'input',
                'link',
                'meta',
                'param',
                'source',
                'track',
                'wbr',
            ], true)) {
                $tagName = strtolower($name['name']);
                $isControl = in_array($tagName, ['button', 'x-filament::button', 'label', 'x-filament::input.label'], true);
                $stack[] = [
                    'tag' => $tagName,
                    'hidden' => $hidden,
                    'subject' => $subject,
                    'control_tag' => $isControl ? $tagName : ($parent['control_tag'] ?? null),
                    'control' => $isControl ? ($data['wire:click'] ?? $data['wire:submit'] ?? null) : ($parent['control'] ?? null),
                    'control_subject' => $isControl ? ($data['for'] ?? $data['name'] ?? null) : ($parent['control_subject'] ?? null),
                ];
            }
        }

        return $calls;
    }

    private function text(string $text, int $offset, string $content, ?string $subject): array
    {
        preg_match_all('/\{\{(?<escaped>.*?)\}\}|\{!!(?<raw>.*?)!!\}/s', $text, $echoes, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL);

        if ($echoes === []) {
            return strpbrk($text, '<>{}') === false ? [$this->literal($text, $offset, $content, $subject, 'text')] : [];
        }

        $template = $this->template($text, $echoes, $offset, $content, $subject);

        if ($template !== null) {
            return $template;
        }
        $calls = [];
        $previous = 0;

        foreach ($echoes as $echo) {
            $plain = substr($text, $previous, $echo[0][1] - $previous);
            $trimmed = trim($plain);

            if ($trimmed !== '') {
                $calls[] = $this->literal($trimmed, $offset + $previous + strlen($plain) - strlen(ltrim($plain)), $content, $subject, 'text');
            }
            $value = $echo['escaped'][0] === null ? $echo['raw'] : $echo['escaped'];
            $calls = [...$calls, ...$this->expression($value[0], $offset + $value[1], $content, $subject, 'text')];
            $previous = $echo[0][1] + strlen($echo[0][0]);
        }
        $plain = substr($text, $previous);

        if (trim($plain) !== '') {
            $calls[] = $this->literal(trim($plain), $offset + $previous + strlen($plain) - strlen(ltrim($plain)), $content, $subject, 'text');
        }

        return $calls;
    }

    /** Keep a sentence and its scalar data in one translation, rather than translating isolated fragments. */
    private function template(string $text, array $echoes, int $offset, string $content, ?string $subject): ?array
    {
        $parts = [];
        $plainText = '';
        $previous = 0;

        foreach ($echoes as $echo) {
            if ($echo['escaped'][0] === null) {
                return null;
            }
            $plain = substr($text, $previous, $echo[0][1] - $previous);
            $plainText .= $plain;
            $parts[] = var_export(html_entity_decode($plain, ENT_QUOTES | ENT_HTML5, 'UTF-8'), true);
            $expression = trim($echo['escaped'][0]);

            try {
                $nodes = (new ParserFactory)->createForNewestSupportedVersion()->parse('<?php return ' . $expression . ';');
            } catch (Throwable) {
                return null;
            }
            $unsafe = (new NodeFinder)->findFirst($nodes, static fn (Node $node): bool => $node instanceof Ternary
                || $node instanceof Match_ || $node instanceof Coalesce
                || $node instanceof Concat || $node instanceof InterpolatedString
                || ($node instanceof FuncCall && $node->name instanceof Name && in_array($node->name->toString(), ['__', 'trans', 'trans_choice'], true)));

            if ($unsafe !== null) {
                return null;
            }
            $parts[] = '(' . $expression . ')';
            $previous = $echo[0][1] + strlen($echo[0][0]);
        }
        $plain = substr($text, $previous);
        $plainText .= $plain;

        if (! ($this->isTranslatable)(trim(html_entity_decode($plainText, ENT_QUOTES | ENT_HTML5, 'UTF-8')))) {
            return null;
        }
        $parts[] = var_export(html_entity_decode($plain, ENT_QUOTES | ENT_HTML5, 'UTF-8'), true);
        $calls = $this->expression(implode(' . ', $parts), 0, $content, $subject, 'text');

        foreach ($calls as &$call) {
            $call['offset'] = $offset;
            $call['length'] = strlen($text);
            $call['line'] = substr_count(substr($content, 0, $offset), "\n") + 1;
            $call['blade_expression'] = false;
        }

        return $calls;
    }

    private function expression(string $expression, int $offset, string $content, ?string $subject, string $method): array
    {
        $prefix = '<?php return ';
        $php = $prefix . $expression . ';';

        try {
            $nodes = (new ParserFactory)->createForNewestSupportedVersion()->parse($php);
        } catch (Throwable) {
            // Unsupported Blade directives or mixed attributes are preserved verbatim.
            return [];
        }
        $return = (new NodeFinder)->findFirstInstanceOf($nodes, Return_::class);
        $calls = [];

        if ($return?->expr !== null) {
            foreach (($this->expressions)($return->expr, $php) as $call) {
                $call['offset'] += $offset - strlen($prefix);
                $call['line'] = substr_count(substr($content, 0, $call['offset']), "\n") + 1;
                $call['blade_expression'] = true;
                $call['method'] = $method;
                $call['context'] = ['subject' => $subject, 'method' => $method];
                $calls[] = $call;
            }
        }

        return $calls;
    }

    private function literal(string $value, int $offset, string $content, ?string $subject, string $method): array
    {
        return [
            'method' => $method,
            'family' => 'blade',
            'value' => html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            'offset' => $offset,
            'length' => strlen($value),
            'line' => substr_count(substr($content, 0, $offset), "\n") + 1,
            'context' => ['subject' => $subject, 'method' => $method],
        ];
    }

    private function blank(string $text): string
    {
        return preg_replace('/[^\r\n]/', "\0", $text);
    }

    private function mask(string $content): string
    {
        $masked = preg_replace_callback('/<script\b[^>]*>.*?<\/script>|<style\b[^>]*>.*?<\/style>|<pre\b[^>]*>.*?<\/pre>|<code\b[^>]*>.*?<\/code>|<svg\b[^>]*>.*?<\/svg>|\{\{--.*?--\}\}|<!--.*?-->|@(?:php|verbatim|script|style)\b.*?@end(?:php|verbatim|script|style)\b|<\?php.*?\?>/si', fn (array $match): string => $this->blank($match[0]), $content);
        preg_match_all('/(?<![@\w])@[A-Za-z_][A-Za-z0-9_]*/', $masked, $directives, PREG_OFFSET_CAPTURE);

        foreach (array_reverse($directives[0]) as [$directive, $offset]) {
            $end = $offset + strlen($directive);
            $opening = $end;

            while (isset($masked[$opening]) && ctype_space($masked[$opening])) {
                $opening++;
            }

            if (! in_array(strtolower($directive), [
                '@else',
                '@endif',
                '@endforeach',
                '@endforelse',
                '@endunless',
                '@endisset',
                '@endauth',
                '@endguest',
                '@endcan',
                '@endcannot',
                '@endsection',
                '@endslot',
            ], true)
                && ($masked[$opening] ?? null) === '(') {
                $depth = 0;
                $position = $opening;
                $end = strlen($masked);

                foreach (token_get_all('<?php ' . substr($masked, $opening)) as $token) {
                    if (is_array($token) && $token[0] === T_OPEN_TAG) {
                        continue;
                    }
                    $position += strlen(is_array($token) ? $token[1] : $token);

                    if ($token === '(') {
                        $depth++;
                    } elseif ($token === ')' && --$depth === 0) {
                        $end = $position;

                        break;
                    }
                }
            }
            $masked = substr_replace($masked, $this->blank(substr($masked, $offset, $end - $offset)), $offset, $end - $offset);
        }

        return $masked;
    }
}
