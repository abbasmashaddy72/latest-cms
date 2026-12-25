<?php

declare(strict_types=1);

namespace Modules\CMS\Services;

use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Flysystem\FileAttributes;
use Modules\Base\Contracts\AuditEmitter;
use Modules\Base\Contracts\ContextProvider;
use Modules\Base\DTOs\AuditRecord;
use Modules\Base\Support\PrivateStorage;
use Modules\IAM\Authorization\ActorBoundary;
use Modules\Tenant\Services\ModuleManager;

class MediaVariantRetention
{
    public function preview(): array
    {
        $this->authorize();
        $selection = $this->selection();

        return [
            'eligible' => count($selection['files']),
            'inspected' => $selection['inspected'],
            'capped' => $selection['capped'],
            'scan_limit' => 10000,
        ];
    }

    public function prune(string $reason, int $limit = 100): array
    {
        $this->authorize();
        validator(['reason' => $reason, 'limit' => $limit], ['reason' => 'required|string|min:10|max:500', 'limit' => 'integer|min:1|max:1000'])->validate();

        $audit = app(AuditEmitter::class);
        $context = app(ContextProvider::class)->current();
        $operation = 'cms-retention:' . Str::uuid();
        $audit->emit(new AuditRecord('cms', 'image_variants_prune_requested', $context, $operation . ':requested', ['reason' => $reason, 'limit' => $limit]));

        /** @var LockProvider $lockStore */
        $lockStore = Cache::store()->getStore();

        return $lockStore->lock('cms-retention:' . $this->prefix(), 60)->block(3, function () use ($limit, $audit, $context, $operation): array {
            $this->authorize();
            $selection = $this->selection();
            $disk = $this->disk();
            $removed = 0;

            foreach (array_slice($selection['files'], 0, $limit) as $file) {
                if ($disk->exists($file) && $disk->lastModified($file) < time() - $this->seconds() && $disk->delete($file)) {
                    $removed++;
                }
            }
            $audit->emit(new AuditRecord('cms', 'image_variants_pruned', $context, $operation . ':completed', ['removed' => $removed, 'eligible' => count($selection['files'])]));

            return [
                'removed' => $removed,
                'eligible' => count($selection['files']),
                'capped' => $selection['capped'],
            ];
        });
    }

    private function selection(): array
    {
        $files = [];
        $inspected = 0;
        $prefix = $this->prefix() . '/';

        foreach ($this->disk()->getDriver()->listContents(rtrim($prefix, '/'), true) as $entry) {
            $inspected++;

            if ($inspected > 10000) {
                break;
            }

            if ($entry instanceof FileAttributes && str_starts_with($entry->path(), $prefix)
                && preg_match('~^[a-f0-9]{64}/[a-f0-9]{64}\.(jpg|png|webp|avif)$~D', substr($entry->path(), strlen($prefix)))
                && $entry->lastModified() !== null && $entry->lastModified() < time() - $this->seconds()) {
                $files[] = $entry->path();
            }
        }
        sort($files);

        return [
            'files' => $files,
            'inspected' => min(10000, $inspected),
            'capped' => $inspected > 10000,
        ];
    }

    private function prefix(): string
    {
        return 'cms-variants/' . hash('sha256', tenancy()->initialized ? (string) tenant('id') : 'central');
    }

    private function seconds(): int
    {
        return max(86400, min(604800, (int) SmartImage::CACHE_SECONDS));
    }

    private function disk(): FilesystemAdapter
    {
        return Storage::disk(PrivateStorage::disk());
    }

    private function authorize(): void
    {
        $actor = auth(tenancy()->initialized ? 'tenant' : 'web')->user();
        abort_unless(config('cms.enabled') && app(ModuleManager::class)->isAvailable('cms') && app(ActorBoundary::class)->allows($actor) && $actor->can('update_page'), 403);
    }
}
