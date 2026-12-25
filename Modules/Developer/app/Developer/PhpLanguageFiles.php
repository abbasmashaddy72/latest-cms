<?php

declare(strict_types=1);

namespace Modules\Developer\Developer;

use Illuminate\Support\Facades\File;
use UnexpectedValueException;

/**
 * Static PHP-array translation reader and deterministic writer.
 *
 * Never include/require language files while scanning: a broken language file
 * containing __() would otherwise resolve Laravel's translator too early.
 */
class PhpLanguageFiles
{
    /** @return array<string|int,mixed> */
    public function load(string $path): array
    {
        if (! File::exists($path)) {
            return [];
        }

        try {
            return $this->parse(File::get($path));
        } catch (UnexpectedValueException $exception) {
            throw new UnexpectedValueException("Invalid static translation file [{$path}]: {$exception->getMessage()}", 0, $exception);
        }
    }

    /**
     * Parse `return [...]` or `return array(...)` without evaluating PHP.
     * Functions, variables, includes and arbitrary expressions are refused.
     *
     * @return array<string|int,mixed>
     */
    public function parse(string $php): array
    {
        $tokens = [];

        foreach (token_get_all($php, TOKEN_PARSE) as $token) {
            if (is_array($token) && in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT, T_OPEN_TAG, T_CLOSE_TAG], true)) {
                continue;
            }

            $tokens[] = is_array($token) ? [$token[0], $token[1]] : $token;
        }

        $return = null;

        foreach ($tokens as $index => $token) {
            if (is_array($token) && $token[0] === T_RETURN) {
                $return = $index + 1;

                break;
            }
        }

        if ($return === null) {
            throw new UnexpectedValueException('Expected a PHP return statement.');
        }

        $prefix = implode('', array_map(static fn (array|string $token): string => is_array($token) ? $token[1] : $token, array_slice($tokens, 0, $return - 1)));

        if ($prefix !== '' && ! preg_match('/^declare\s*\(\s*strict_types\s*=\s*[01]\s*\)\s*;$/', $prefix)) {
            throw new UnexpectedValueException('Only an optional strict_types declaration is allowed before return.');
        }

        $value = $this->parseValue($tokens, $return);

        if (! is_array($value)) {
            throw new UnexpectedValueException('Translation file must return an array.');
        }

        if (($tokens[$return] ?? null) !== ';') {
            throw new UnexpectedValueException('Expected semicolon after translation array.');
        }

        if (array_key_exists($return + 1, $tokens)) {
            throw new UnexpectedValueException('Unexpected PHP code after translation array.');
        }

        return $value;
    }

    /** @param array<string|int,mixed> $translations */
    public function render(array $translations): string
    {
        return "<?php\n\ndeclare(strict_types=1);\n\nreturn " . $this->export($translations) . ";\n";
    }

    /** @param array<string|int,mixed> $translations */
    public function write(string $path, array $translations): bool
    {
        $content = $this->render($translations);

        if (File::exists($path) && File::get($path) === $content) {
            return false;
        }

        File::ensureDirectoryExists(dirname($path));
        File::replace($path, $content, File::exists($path) ? (fileperms($path) & 0777) : 0644);

        return true;
    }

    /** @param array<int,array{int,string}|string> $tokens */
    private function parseValue(array $tokens, int &$index): mixed
    {
        $token = $tokens[$index] ?? null;

        if ($token === '[' || (is_array($token) && $token[0] === T_ARRAY)) {
            $close = $token === '[' ? ']' : ')';
            $index++;

            if ($close === ')') {
                $this->expect($tokens, $index, '(');
            }

            return $this->parseArray($tokens, $index, $close);
        }

        if ($token === '-') {
            $index++;
            $number = $this->parseValue($tokens, $index);

            if (! is_int($number) && ! is_float($number)) {
                throw new UnexpectedValueException('A minus sign may only precede a number.');
            }

            return -$number;
        }

        if (! is_array($token)) {
            throw new UnexpectedValueException('Unsupported executable expression in language file.');
        }

        [$type, $literal] = $token;
        $index++;

        return match ($type) {
            T_CONSTANT_ENCAPSED_STRING => $this->decodeString($literal),
            T_LNUMBER => intval($literal, 0),
            T_DNUMBER => (float) $literal,
            T_STRING => match (strtolower($literal)) {
                'true' => true,
                'false' => false,
                'null' => null,
                default => throw new UnexpectedValueException("Function/constant [{$literal}] is not allowed in static translations."),
            },
            default => throw new UnexpectedValueException("Unsupported PHP token [{$literal}] in static translations."),
        };
    }

    /** @param array<int,array{int,string}|string> $tokens */
    private function parseArray(array $tokens, int &$index, string $close): array
    {
        $result = [];

        while (($tokens[$index] ?? null) !== $close) {
            if (! array_key_exists($index, $tokens)) {
                throw new UnexpectedValueException('Unterminated translation array.');
            }

            $first = $this->parseValue($tokens, $index);

            if (is_array($tokens[$index] ?? null) && $tokens[$index][0] === T_DOUBLE_ARROW) {
                if (! is_string($first) && ! is_int($first)) {
                    throw new UnexpectedValueException('Translation keys must be strings or integers.');
                }

                $index++;
                $value = $this->parseValue($tokens, $index);

                if (array_key_exists($first, $result)) {
                    throw new UnexpectedValueException("Duplicate translation key [{$first}].");
                }

                $result[$first] = $value;
            } else {
                $result[] = $first;
            }

            if (($tokens[$index] ?? null) === $close) {
                break;
            }

            $this->expect($tokens, $index, ',');
        }

        $this->expect($tokens, $index, $close);

        return $result;
    }

    /** @param array<int,array{int,string}|string> $tokens */
    private function expect(array $tokens, int &$index, string $expected): void
    {
        if (($tokens[$index] ?? null) !== $expected) {
            throw new UnexpectedValueException("Expected [{$expected}] in language file.");
        }

        $index++;
    }

    private function decodeString(string $literal): string
    {
        $quote = $literal[0] ?? '';
        $value = substr($literal, 1, -1);

        if ($quote === "'") {
            return str_replace(['\\\\', "\\'"], ['\\', "'"], $value);
        }

        // PHP double-quoted escape sequences, without interpolation.
        return stripcslashes($value);
    }

    /** @param array<string|int,mixed> $values */
    private function export(array $values, int $depth = 0): string
    {
        if ($values === []) {
            return '[]';
        }

        $list = array_is_list($values);

        if (! $list) {
            ksort($values);
        }

        $items = [];

        foreach ($values as $key => $value) {
            if (! is_array($value) && ! is_scalar($value) && $value !== null) {
                throw new UnexpectedValueException('Translation values must be scalar, null or arrays.');
            }

            $items[] = ($list ? '' : var_export($key, true) . ' => ')
                . (is_array($value) ? $this->export($value, $depth + 1) : var_export($value, true));
        }

        $padding = str_repeat('    ', $depth + 1);

        return "[\n" . $padding . implode(",\n" . $padding, $items) . ",\n" . str_repeat('    ', $depth) . ']';
    }
}
