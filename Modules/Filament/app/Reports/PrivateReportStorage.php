<?php

declare(strict_types=1);

namespace Modules\Filament\Reports;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Base\Settings\SettingsContextResolver;
use Modules\Base\Settings\SettingsScope;
use Modules\Base\Support\PrivateStorage;
use Modules\Filament\Models\GeneratedReport;
use RuntimeException;
use Throwable;

class PrivateReportStorage
{
    public function store(Export $export, Model $user, string $permission, string $title): GeneratedReport
    {
        Gate::forUser($user)->authorize($permission);
        $context = app(SettingsContextResolver::class)->resolve(SettingsScope::Both);
        $id = (string) Str::uuid();
        $disk = PrivateStorage::disk();
        $slug = Str::slug($title);
        $filename = (($slug ? $slug : 'report')) . '.xlsx';
        $tenantId = $context->tenantId;
        $path = 'reports/' . $context->scope . '/' . (($tenantId ? $tenantId : 'platform')) . '/' . $id . '.xlsx';

        try {
            if (! Excel::store($export, $path, $disk, diskOptions: ['visibility' => 'private'])) {
                throw new RuntimeException('Report storage failed.');
            }

            return GeneratedReport::create([
                'id' => $id,
                'user_type' => $user::class,
                'user_id' => (string) $user->getKey(),
                'scope' => $context->scope,
                'scope_id' => $context->tenantId,
                'permission' => $permission,
                'title' => $title,
                'disk' => $disk,
                'path' => $path,
                'filename' => $filename,
                'expires_at' => now()->addDay(),
            ]);
        } catch (Throwable $exception) {
            Storage::disk($disk)->delete($path);

            throw $exception;
        }
    }

    public function url(GeneratedReport $report, string $origin): string
    {
        return rtrim($origin, '/') . route('filament.reports.download', ['report' => $report->id], false);
    }
}
