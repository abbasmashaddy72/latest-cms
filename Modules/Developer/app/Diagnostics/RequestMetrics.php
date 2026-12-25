<?php

declare(strict_types=1);

namespace Modules\Developer\Diagnostics;

use DateTimeInterface;
use Modules\Base\Diagnostics\SafeExceptionDetails;

class RequestMetrics
{
    public ?string $tenantId = null;

    public int $queries = 0;

    public float $queryMs = 0;

    public float $slowestMs = 0;

    public array $slowestQuery = [];

    public bool $truncated = false;

    private array $groups = [];

    private array $parameters = [];

    public function __construct(private readonly int $evidenceLimit) {}

    public function observe(string $sql, float $milliseconds, string $connection, array $bindings, ?string $tenantId = null): void
    {
        $this->tenantId = $tenantId ?? $this->tenantId;
        $this->queries++;
        $this->queryMs += $milliseconds;

        if ($this->queries > $this->evidenceLimit) {
            $this->truncated = true;

            if ($milliseconds > $this->slowestMs) {
                $this->slowestMs = $milliseconds;
                $this->slowestQuery = [];
            }

            return;
        }

        $frames = [];
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 48) as $frame) {
            $file = SafeExceptionDetails::safeFile($frame['file'] ?? '');
            if ($file === null || ! preg_match('~^(Modules/|app/|routes/|tests/)~', $file)
                || in_array($file, ['Modules/Developer/app/Diagnostics/RequestMetrics.php', 'Modules/Developer/app/Providers/DeveloperServiceProvider.php'], true)) {
                continue;
            }

            $frames[] = [
                'file' => $file,
                'line' => $frame['line'] ?? null,
                'class' => $frame['class'] ?? null,
                'function' => $frame['function'] ?? null,
            ];

            if (count($frames) === 8) {
                break;
            }
        }

        $normalizedSql = preg_replace('/\s+/', ' ', trim($sql));
        $queryHash = hash_hmac('sha256', $normalizedSql, (string) config('app.key'));
        preg_match('/^(select|insert|update|delete|with)\b/i', ltrim($sql), $statement);
        $file = $frames[0]['file'] ?? null;
        $line = $frames[0]['line'] ?? null;
        $key = hash('sha256', implode('|', [$tenantId, $connection, $file, $line, $queryHash]));

        if (! isset($this->groups[$key]) && count($this->groups) >= 96) {
            $this->truncated = true;
            if ($milliseconds <= $this->slowestMs) {
                return;
            }
        }

        $group = $this->groups[$key] ?? [
            'query_hash' => $queryHash,
            'query_operation' => strtolower($statement[1] ?? 'other'),
            'connection' => $connection,
            'source_file' => $file,
            'source_line' => $line,
            'trace' => $frames,
            'count' => 0,
            'query_ms' => 0.0,
            'reason_code' => $this->expectedQuery($file, $normalizedSql),
        ];
        $group['count']++;
        $group['query_ms'] += $milliseconds;

        if (isset($this->groups[$key]) || count($this->groups) < 96) {
            $parameters = $this->parameters[$key] ?? [];
            if (count($parameters) < 32) {
                $values = array_map(static fn (mixed $value): mixed => match (true) {
                    is_scalar($value), $value === null => $value,
                    $value instanceof DateTimeInterface => $value->format(DateTimeInterface::ATOM),
                    default => get_debug_type($value),
                }, $bindings);
                $parameters[hash_hmac('sha256', serialize($values), (string) config('app.key'))] = true;
                $this->parameters[$key] = $parameters;
            }
            $group['distinct_parameter_sets'] = count($parameters);
            $group['truncated'] = count($parameters) === 32;
            $this->groups[$key] = $group;
        }

        if ($milliseconds > $this->slowestMs || $this->slowestQuery === []) {
            $this->slowestMs = $milliseconds;
            $this->slowestQuery = $group;
        }
    }

    public function repeated(int $threshold): array
    {
        $groups = array_filter($this->groups, static fn (array $group): bool => $group['count'] >= $threshold);
        uasort($groups, static fn (array $a, array $b): int => $b['count'] <=> $a['count']);
        if (count($groups) > 5) {
            $this->truncated = true;
        }

        return array_slice($groups, 0, 5);
    }

    private function expectedQuery(?string $file, string $sql): ?string
    {
        $sql = str_replace(['"', chr(96)], '', $sql);

        return match (true) {
            $file === 'Modules/Base/app/Settings/SettingsRepository.php'
                && $sql === 'select key, value, type from settings where group = ?' => 'distinct_settings_groups',
            $file === 'Modules/IAM/app/Authorization/ActorBoundary.php'
                && $sql === 'select exists(select * from users where users.id = ? and is_active = ? and users.deleted_at is null) as exists' => 'account_liveness_checks',
            default => null,
        };
    }
}
