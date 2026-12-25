<?php

declare(strict_types=1);

namespace Modules\Developer\Services;

use Composer\InstalledVersions;
use Modules\Base\Contracts\AuditEmitter;
use Modules\Base\Contracts\ContextProvider;
use Modules\Base\DTOs\AuditRecord;
use Modules\Developer\Models\Deployment;
use Modules\Tenant\Services\ModuleManager;

class DeploymentHistory
{
    public function preview(string $release, string $commit, string $state, string $reason): array
    {
        abort_unless(! tenancy()->initialized && app(ModuleManager::class)->isAvailable('developer'), 403);
        $data = validator(compact('release', 'commit', 'state', 'reason'), [
            'release' => ['required', 'string', 'max:191', 'regex:/^[a-zA-Z0-9][a-zA-Z0-9._-]*$/D'],
            'commit' => ['required', 'string', 'regex:/^[a-f0-9]{40,64}$/D'],
            'state' => 'required|in:deployed,rolled_back',
            'reason' => 'required|string|min:15|max:1000',
        ])->validate();
        $hash = app(SourceIdentity::class)->hash();

        return [
            'identity' => hash('sha256', $release . ':' . $commit . ':' . $state . ':' . $hash),
            'release' => $data['release'],
            'commit_reference' => $data['commit'],
            'source_hash' => $hash,
            'state' => $data['state'],
            'reason' => $data['reason'],
            'environment' => [
                'application' => app()->environment(),
                'commit_basis' => 'operator supplied reference; source hash measured locally',
                'php' => PHP_VERSION,
                'laravel' => app()->version(),
                'filament' => InstalledVersions::getPrettyVersion('filament/filament'),
                'livewire' => InstalledVersions::getPrettyVersion('livewire/livewire'),
            ],
        ];
    }

    public function record(string $release, string $commit, string $state, string $reason): Deployment
    {
        abort_unless(app()->runningInConsole(), 403);
        $data = $this->preview($release, $commit, $state, $reason);
        app(AuditEmitter::class)->emit(new AuditRecord('developer', 'deployment_record_requested', app(ContextProvider::class)->current(), $data['identity'], [
            'release' => $release,
            'state' => $state,
            'source_hash' => $data['source_hash'],
            'reason' => $reason,
        ]));

        return Deployment::query()->firstOrCreate(['identity' => $data['identity']], [...$data, 'created_at' => now()]);
    }
}
