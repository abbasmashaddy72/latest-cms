<?php

declare(strict_types=1);

namespace Modules\Security\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Flysystem\FileAttributes;
use Modules\Base\Contracts\AuditEmitter;
use Modules\Base\Contracts\ContextProvider;
use Modules\Base\DTOs\AuditRecord;
use Modules\Base\Settings\SettingsContextResolver;
use Modules\Base\Settings\SettingsScope;
use Modules\Base\Support\PrivateStorage;
use Throwable;

class QuarantineRetention
{
    public function preview(): array
    {
        $this->authorize();
        $selection = $this->selection();

        return [
            'eligible_in_scan' => count($selection['files']),
            'inspected' => $selection['inspected'],
            'scan_limit' => 10000,
            'scan_capped' => $selection['capped'],
            'retention_days' => config('security.quarantine_retention_days'),
        ];
    }

    public function execute(string $reason, int $limit): array
    {
        validator(compact('reason', 'limit'), ['reason' => 'required|string|min:15|max:1000', 'limit' => 'required|integer|min:1|max:2000'])->validate();
        $this->authorize();
        $context = app(ContextProvider::class)->current();
        $auditContext = app(SettingsContextResolver::class)->resolve(SettingsScope::Both);
        abort_if(app('db')->connection($auditContext->connection)->transactionLevel() > 0, 409, 'A durable audit intent is required before object deletion.');
        $operation = (string) Str::uuid();
        $audit = app(AuditEmitter::class);
        $audit->emit(new AuditRecord('security', 'quarantine_prune_requested', $context, $operation . ':requested', [
            'reason' => $reason,
            'limit' => $limit,
            'retention_days' => config('security.quarantine_retention_days'),
        ]));
        $result = Cache::lock('security:quarantine-retention:' . hash('sha256', ($context->tenantId ?? 'central') . ':' . config('filesystems.default')), 60)->block(
            3,
            function () use ($limit): array {
                $this->authorize();
                $disk = Storage::disk();
                $selection = $this->selection();
                $deleted = 0;
                $failed = 0;

                foreach (array_slice($selection['files'], 0, $limit) as $path) {
                    try {
                        if ($disk->exists($path) && $disk->lastModified($path) < now()->subDays(config('security.quarantine_retention_days'))->getTimestamp()) {
                            if ($disk->delete($path)) {
                                $deleted++;
                            } else {
                                $failed++;
                            }
                        }
                    } catch (Throwable) {
                        $failed++;
                    }
                }

                return [
                    'deleted' => $deleted,
                    'failed' => $failed,
                    'scan_capped' => $selection['capped'],
                ];
            }
        );
        $audit->emit(new AuditRecord('security', 'quarantine_prune_completed', $context, $operation . ':completed', $result));

        return [...$result, 'operation' => $operation];
    }

    private function authorize(): void
    {
        abort_unless(app(SecurityAccess::class)->allows('manage_security_retention'), 403);
        $days = config('security.quarantine_retention_days');
        abort_unless(is_int($days) && $days >= 1 && $days <= 3650 && PrivateStorage::allows(config('filesystems.default')), 409, 'Private quarantine storage and bounded retention are required.');
    }

    private function selection(): array
    {
        $scope = app(ContextProvider::class)->current()->tenantId ?? 'central';
        $scope = preg_match('/^[a-zA-Z0-9_-]{1,191}$/D', $scope) ? $scope : hash('sha256', $scope);
        $prefix = 'security/quarantine/' . $scope . '/';
        $cutoff = now()->subDays(config('security.quarantine_retention_days'))->getTimestamp();
        $files = [];
        $inspected = 0;
        $capped = false;

        foreach (Storage::disk()->getDriver()->listContents(rtrim($prefix, '/'), false) as $entry) {
            $inspected++;

            if ($inspected > 10000) {
                $inspected = 10000;
                $capped = true;

                break;
            }

            if ($entry instanceof FileAttributes && str_starts_with($entry->path(), $prefix) && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\.quarantine$/D', substr($entry->path(), strlen($prefix))) && $entry->lastModified() !== null && $entry->lastModified() < $cutoff) {
                $files[] = $entry->path();
            }
        }

        return compact('files', 'inspected', 'capped');
    }
}
