<?php

declare(strict_types=1);

namespace Modules\Developer\Developer;

use Illuminate\Support\Str;

/** Names new entries from the field, screen and presentation role, rather than sentence prefixes. */
final class TranslationKeyNamer
{
    private const STOP_WORDS = [
        'a',
        'across',
        'after',
        'against',
        'also',
        'any',
        'been',
        'being',
        'both',
        'could',
        'do',
        'does',
        'either',
        'every',
        'more',
        'most',
        'must',
        'now',
        'other',
        'out',
        'over',
        'same',
        'should',
        'some',
        'than',
        'then',
        'there',
        'they',
        'until',
        'up',
        'was',
        'were',
        'what',
        'while',
        'would',
        'an',
        'and',
        'are',
        'as',
        'at',
        'be',
        'before',
        'below',
        'by',
        'can',
        'changes',
        'choose',
        'current',
        'each',
        'enter',
        'for',
        'from',
        'has',
        'have',
        'if',
        'in',
        'is',
        'it',
        'its',
        'not',
        'of',
        'on',
        'only',
        'or',
        'own',
        'please',
        'record',
        'records',
        'select',
        'selected',
        'separately',
        'the',
        'their',
        'these',
        'this',
        'through',
        'to',
        'use',
        'used',
        'using',
        'when',
        'where',
        'which',
        'will',
        'with',
        'without',
        'your',
    ];

    public function candidates(string $value, string $source, array $hints = []): array
    {
        $screen = preg_replace('/\.blade$/', '', pathinfo($source, PATHINFO_FILENAME));
        $screen = preg_replace('/^(?:Builds|Base)|(?:Resource|Page|Widget|Action|Settings|Form|Table)$/', '', $screen);
        $screenWords = $this->words($screen);
        $subject = array_values(array_filter($this->words((string) ($hints['subject'] ?? '')), static fn (string $word): bool => ! in_array($word, self::STOP_WORDS, true)));
        $method = (string) ($hints['method'] ?? 'text');
        $role = match ($method) {
            'helperText', 'hint', 'tooltip' => 'help',
            'text' => str_word_count($value) > 6 ? 'description' : 'label',
            'body', 'description', 'modalDescription', 'emptyStateDescription' => 'description',
            'title', 'successNotificationTitle', 'failureNotificationTitle' => 'title',
            'heading', 'modalHeading', 'emptyStateHeading' => 'heading',
            'placeholder' => 'placeholder',
            'options', 'getOptionLabelUsing', 'getOptionLabelsUsing' => 'option',
            default => 'label',
        };
        $valueWords = array_values(array_filter($this->words(preg_replace('/:[A-Za-z_][A-Za-z0-9_]*/', '', strip_tags($value))), static fn (string $word): bool => ! in_array($word, self::STOP_WORDS, true) && ! is_numeric($word)));
        $counts = array_count_values($valueWords);
        $topics = array_values(array_diff(array_keys($counts), $subject, $screenWords));
        usort($topics, static fn (string $left, string $right): int => [
            -(int) preg_match('/(?:tion|ment|ity|scope|access|dependency|prerequisite|entitlement|audit|status|payment|feature)$/', $left),
            -$counts[$left],
            $left,
        ] <=> [
            -(int) preg_match('/(?:tion|ment|ity|scope|access|dependency|prerequisite|entitlement|audit|status|payment|feature)$/', $right),
            -$counts[$right],
            $right,
        ]);
        $candidates = [];

        if ($subject !== []) {
            $candidates[] = [...(count($subject) === 1 ? array_slice($screenWords, 0, 1) : []), ...array_slice($subject, 0, 3), $role];
        }

        if (count($valueWords) <= 3 && count($this->words($value)) <= 4) {
            $candidates[] = [...array_slice($screenWords, 0, max(0, 2 - count($valueWords))), ...$valueWords, $role];
        }

        foreach ($topics as $topic) {
            $candidates[] = [...array_slice($subject !== [] ? $subject : $screenWords, 0, 2), $topic, $role];
        }
        $candidates[] = [...array_slice($screenWords, 0, 2), 'display', $role];

        return array_values(array_unique(array_map(static function (array $words) use ($screenWords, $role): string {
            $words = array_values(array_unique(array_filter($words)));

            foreach ([...$screenWords, 'display', $role, 'text'] as $word) {
                if (count($words) >= 3) {
                    break;
                }

                if (! in_array($word, $words, true)) {
                    $words[] = $word;
                }
            }

            return implode('_', array_slice($words, 0, 4));
        }, $candidates)));
    }

    /** @return list<string> */
    public function issues(string $key, array $enumValues = []): array
    {
        $segments = explode('.', $key);
        $issues = [];

        foreach ($segments as $index => $segment) {
            if ($index === array_key_last($segments) && in_array($segment, $enumValues, true)) {
                continue;
            }

            if (! preg_match('/^[a-z0-9]+(?:_[a-z0-9]+)*$/', $segment)) {
                $issues[] = "Use snake_case for segment [{$segment}]; preserve actual enum codes instead of renaming business values.";
            }
            $words = explode('_', str_replace('h_r_m', 'hrm', $segment));
            $meaningful = array_diff($words, ['enum', 'legacy', 'any']);

            if (count($meaningful) > 4) {
                $issues[] = "Long segment [{$segment}]; group its domain separately and use a short contextual leaf (1-4 meaningful words).";
            }

            if (preg_match('/^(?:text|value|message|label)_[a-z0-9]$/', $segment)) {
                $issues[] = "Ambiguous segment [{$segment}]; use its business subject and purpose.";
            }

            if ($index > 0 && str_starts_with($segment, $segments[$index - 1] . '_')) {
                $issues[] = "Repeated parent context in [{$segment}]; suggested leaf [" . substr($segment, strlen($segments[$index - 1]) + 1) . '].';
            }
        }

        return array_values(array_unique($issues));
    }

    private function words(string $text): array
    {
        $text = preg_replace('/([a-z0-9])([A-Z])/', '$1_$2', $text);
        $text = preg_replace('/([A-Z])([A-Z][a-z])/', '$1_$2', $text);

        return array_values(array_filter(explode('_', Str::slug(preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text), '_'))));
    }
}
