<?php

declare(strict_types=1);

namespace Modules\Base\Diagnostics;

class Redactor
{
    private const SENSITIVE = '/password|secret|token|credential|authorization|cookie|api.?key|email|phone|mobile|address|(?:^|_)name$|birth|aadhaar|pan_number|account_number|prompt|response.?body|raw.?body|payload|content|salary|balance|amount|card|cvv|bindings|private.?key|smtp|(?:^|_)ip$|user.?agent|latitude|longitude|location|(?:^|_)reason$|reason_text|vehicle.?number|policy.?number|remark|description|message|body|notes|comment|attachment|filename|file.?name|document|(?:^|_)credit$|(?:^|_)debit$|premium|commission|gst|medical|diagnosis|disease|nominee|insured|bank|photo/i';

    /**
     * Logs accept technical metadata only. Unlike audit change records, diagnostic
     * values may never contain arbitrary form state, text or business documents.
     */
    public function diagnostic(array $data, int $depth = 0): array
    {
        if ($depth > 4) {
            return ['truncated' => true];
        }
        $containers = [
            'details',
            'context',
            'environment',
            'exception',
            'previous_exception',
            'slowest_query',
            'trace',
            'nested',
        ];

        $numeric = [
            'duration_ms',
            'latency_ms',
            'query_count',
            'queries',
            'query_ms',
            'group_query_ms',
            'distinct_parameter_sets',
            'slowest_query_ms',
            'peak_memory_bytes',
            'request_bytes',
            'status_code',
            'source_line',
            'caller_line',
            'line',
            'attempts',
            'rows',
            'count',
            'files_count',
            'wait_seconds',
            'exit_code',
            'redacted_fields',
        ];

        $flags = [
            'optional',
            'livewire',
            'allowed',
            'duplicate',
            'queued',
            'truncated',
            'has_location',
        ];

        $identifiers = [
            'tenant_id',
            'actor_id',
            'request_id',
            'job_id',
            'correlation_id',
            'batch_id',
            'lead_id',
            'vehicle_id',
            'event_id',
            'delivery_log_id',
            'attempt_id',
        ];

        $tags = [
            'event',
            'module',
            'feature',
            'category',
            'operation',
            'result',
            'outcome',
            'failure_code',
            'code',
            'actor_guard',
            'guard',
            'release',
            'panel',
            'route',
            'route_template',
            'method',
            'connection',
            'message_hash',
            'query_hash',
            'query_operation',
            'caller_file',
            'slowest_query_hash',
            'component',
            'action',
            'ability',
            'provider',
            'queue',
            'scope',
            'reason_code',
            'exception_class',
            'error_category',
            'sqlstate',
            'technical_symbol',
            'class',
            'function',
            'source_file',
            'file',
            'php',
            'laravel',
            'filament',
            'livewire_version',
            'module_version',
        ];

        $safe = [];

        foreach (array_slice($data, 0, 60, true) as $key => $value) {
            if ($value === null && (in_array($key, $numeric, true) || in_array($key, $tags, true))) {
                $safe[$key] = null;
            } elseif ($key === 'trace' && is_array($value)) {
                $safe[$key] = array_map(fn (mixed $frame): array => is_array($frame) ? $this->diagnostic($frame, $depth + 1) : ['truncated' => true], array_slice($value, 0, 15));
            } elseif (in_array($key, $containers, true) && is_array($value)) {
                $safe[$key] = $this->diagnostic($value, $depth + 1);
            } elseif (in_array($key, $numeric, true) && (is_int($value) || is_float($value))) {
                $safe[$key] = $value;
            } elseif (in_array($key, $flags, true) && is_bool($value)) {
                $safe[$key] = $value;
            } elseif (in_array($key, $identifiers, true) && ($value === null || is_int($value)
                || is_string($value) && preg_match('/^[a-zA-Z0-9_.:-]{1,191}$/D', $value))) {
                $safe[$key] = $value;
            } elseif ($key === 'sqlstate' && is_string($value)
                && preg_match('/^[A-Z0-9]{5}$/D', $value)) {
                $safe[$key] = $value;
            } elseif ($key === 'error_category' && is_string($value)
                && preg_match('/^[a-z][a-z0-9_]*(?:\.[a-z][a-z0-9_]*){1,5}$/D', $value)) {
                $safe[$key] = $value;
            } elseif ($key === 'technical_symbol' && is_string($value)
                && preg_match('/^[A-Za-z_\\\\][A-Za-z0-9_\\\\.:-]{0,180}$/D', $value)) {
                $safe[$key] = $value;
            } elseif (! in_array($key, ['sqlstate', 'error_category', 'technical_symbol'], true)
                && in_array($key, $tags, true) && is_string($value)
                && preg_match('/^[a-zA-Z0-9_{}\\\\.\/: -]{1,191}$/D', $value)) {
                $safe[$key] = $value;
            } else {
                $safe['redacted_fields'] = ($safe['redacted_fields'] ?? 0) + 1;
            }
        }

        return $safe;
    }

    public function redact(array $data, int $depth = 0): array
    {
        if ($depth > 6) {
            return ['truncated' => true];
        }
        $safe = [];

        foreach (array_slice($data, 0, 100, true) as $key => $value) {
            $decodedKey = rawurldecode(html_entity_decode((string) $key));

            $decodedBase64Key = base64_decode($decodedKey, true);
            $decodedBase64Key = $decodedBase64Key ? $decodedBase64Key : '';

            if (preg_match(self::SENSITIVE, $decodedKey) || preg_match(self::SENSITIVE, $decodedBase64Key)) {
                $safe[$key] = '[redacted]';
            } elseif (is_array($value)) {
                $safe[$key] = $this->redact($value, $depth + 1);
            } elseif (is_string($value)) {
                $decoded = rawurldecode(html_entity_decode($value));
                $json = json_decode($decoded, true);
                $encoded = base64_decode($value, true);
                $encodedJson = $encoded === false ? null : json_decode($encoded, true);

                if (is_array($json)) {
                    $safe[$key] = $this->redact($json, $depth + 1);
                } elseif (is_array($encodedJson)) {
                    $safe[$key] = $this->redact($encodedJson, $depth + 1);
                } elseif (preg_match('/(?:Bearer\s+|(?:password|secret|token|api.?key|smtp|cookie|authorization)\s*[=:])|[a-z0-9._%+-]+@[a-z0-9.-]+\.[a-z]{2,}/i', $decoded . ' ' . ($encoded ? $encoded : ''))) {
                    $safe[$key] = '[redacted]';
                } else {
                    $safe[$key] = mb_substr($value, 0, 512);
                }
            } elseif (is_scalar($value) || $value === null) {
                $safe[$key] = $value;
            } else {
                $safe[$key] = '[unsupported]';
            }
        }

        return $safe;
    }
}
