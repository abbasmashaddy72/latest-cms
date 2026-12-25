<?php

declare(strict_types=1);

namespace Modules\IAM\Filament\Resources\UserResource\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Modules\Filament\Resources\Pages\Concerns\HasResourcePageTitle;
use Modules\Filament\Tables\HasScopedResizableColumns;
use Modules\Filament\Tables\TabCounts;
use Modules\IAM\Filament\Resources\UserResource;
use Modules\IAM\Models\BaseUser;
use Modules\IAM\Support\UserContext;
use Spatie\Permission\Models\Role;

class ListUsers extends ListRecords
{
    use HasResourcePageTitle;
    use HasScopedResizableColumns;

    protected static string $resource = UserResource::class;

    public function getTabs(): array
    {
        /** @var class-string<Role> $roleModel */
        $roleModel = UserContext::roleModel();

        $tabs = $roleModel::query()
            ->where('guard_name', UserContext::guard())
            ->get()
            ->mapWithKeys(function (Role $role) {
                return [
                    $role->name => Tab::make(ucfirst($role->name))
                        ->modifyQueryUsing(function (Builder $query) use ($role) {
                            /** @var Builder<BaseUser> $userQuery */
                            $userQuery = $query;

                            return $userQuery->role($role);
                        })
                        ->badgeColor('primary'),
                ];
            })->toArray();

        TabCounts::attach(array_diff_key($tabs, ['all' => true]), fn (): Builder => TabCounts::withoutTrashed(static::getResource()::getEloquentQuery()));

        return ['all' => Tab::make(__('iam::tabs.all'))] + $tabs;
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
