<?php

declare(strict_types=1);

namespace Modules\Developer\Services;

use Illuminate\Support\Str;
use Modules\Base\Contracts\AuditEmitter;
use Modules\Base\Contracts\ContextProvider;
use Modules\Base\DTOs\AuditRecord;
use Modules\Tenant\Services\ModuleManager;
use RuntimeException;

class HorizonConfiguration
{
    public function preview(array $input): array
    {
        abort_unless(! tenancy()->initialized && app(ModuleManager::class)->isAvailable('developer'), 403);
        $data = validator($input, [
            'profile' => 'required|in:' . implode(',', [...array_keys(HorizonProfiles::PROFILES), 'custom']),
            'cpu' => 'nullable|integer|min:2|max:128',
            'ram' => 'nullable|integer|min:4096|max:1048576',
            'hosts' => 'required|integer|min:1|max:100',
            'cluster_workers' => 'required|integer|min:5|max:10000',
            'peak_memory' => 'required|integer|min:128|max:4096',
            'mode' => 'nullable|in:shared,dedicated',
            'reserve' => 'nullable|integer|min:768|max:1048576',
        ])->validate();

        $profile = HorizonProfiles::resolve(
            $data['profile'],
            isset($data['cpu']) ? (int) $data['cpu'] : null,
            isset($data['ram']) ? (int) $data['ram'] : null,
            (int) $data['hosts'],
            (int) $data['cluster_workers'],
            (int) $data['peak_memory'],
            hostMode: $data['mode'] ?? null,
            reserveMb: isset($data['reserve']) ? (int) $data['reserve'] : null
        );
        $profile['queue_validation'] = app(QueueSafety::class)->inspect($profile, (array) config('queue.connections'), (array) config('horizon.waits'));

        return $profile;
    }

    public function apply(array $input, string $reason): array
    {
        abort_unless(app()->runningInConsole(), 403);
        validator(compact('reason'), ['reason' => 'required|string|min:15|max:1000'])->validate();
        $profile = $this->preview($input);
        abort_unless($profile['queue_validation']['status'] === 'configuration_valid', 422, 'Actual queue connections, retry ordering or starvation thresholds are unsafe.');
        $directory = storage_path('app/developer');

        if (! is_dir($directory) && ! mkdir($directory, 0700, true) && ! is_dir($directory)) {
            throw new RuntimeException('Profile lock directory is unavailable.');
        }
        $lock = fopen($directory . '/horizon-profile.lock', 'c');

        if (! $lock) {
            throw new RuntimeException('Profile lock is unavailable.');
        }
        $temporary = null;

        try {
            if (! flock($lock, LOCK_EX | LOCK_NB)) {
                throw new RuntimeException('Another profile application is in progress.');
            }
            $operation = (string) Str::uuid();
            $path = config_path('horizon_profile_override.php');
            $before = is_file($path) ? hash_file('sha256', $path) : null;
            $audit = app(AuditEmitter::class);
            $context = app(ContextProvider::class)->current();
            $audit->emit(new AuditRecord('developer', 'horizon_profile_requested', $context, $operation . ':requested', [
                'reason' => $reason,
                'previous_hash' => $before,
                'profile' => $profile,
            ]));
            $temporary = $path . '.' . $operation . '.tmp';
            $output = '<?php return ' . var_export([
                'profile' => $profile,
                'reason' => $reason,
                'operation' => $operation,
                'applied_at' => now()->toIso8601String(),
            ], true) . ';' . PHP_EOL;

            if (file_put_contents($temporary, $output, LOCK_EX) === false || ! chmod($temporary, 0644) || ! rename($temporary, $path)) {
                throw new RuntimeException('Could not save the profile override.');
            }
            $audit->emit(new AuditRecord('developer', 'horizon_profile_saved', $context, $operation . ':completed', ['saved_hash' => hash_file('sha256', $path)]));

            return $profile;
        } finally {
            if ($temporary && is_file($temporary)) {
                unlink($temporary);
            }
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
