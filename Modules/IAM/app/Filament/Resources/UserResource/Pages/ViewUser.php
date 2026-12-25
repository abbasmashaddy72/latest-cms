<?php

declare(strict_types=1);

namespace Modules\IAM\Filament\Resources\UserResource\Pages;

use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\ViewRecord;
use Modules\IAM\Authorization\RecordScope;
use Modules\IAM\Authorization\ScopeGrantManager;
use Modules\IAM\Filament\Resources\UserResource;
use Modules\IAM\Models\BaseUser;

/**
 * @property BaseUser $record
 */
class ViewUser extends ViewRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
            Action::make('assign_scope_modal')
                ->label(__('iam::actions.assign_scope'))
                ->visible(fn (): bool => tenancy()->initialized && auth('tenant')->user()
                    ?->can('assign_scope_user') && auth('tenant')->user()
                    ->can('scope_all_records'))
                ->schema([
                    TextInput::make('resource')
                        ->label(__('iam::labels.resource'))
                        ->required()
                        ->maxLength(120)
                        ->helperText(__('iam::messages.resource_helper_text')),
                    Select::make('scope')
                        ->label(__('iam::labels.view_user_scope'))
                        ->options(collect(RecordScope::cases())->mapWithKeys(fn ($scope) => [$scope->value => ucfirst(str_replace('_', ' ', $scope->value))]))
                        ->required(),
                    TextInput::make('department_ids')
                        ->label(__('iam::labels.view_department_ids'))
                        ->helperText(__('iam::messages.departments_helper_text')),
                    TextInput::make('branch_id')
                        ->label(__('iam::labels.view_branch_id'))
                        ->integer(),
                ])
                ->action(function (array $data): void {
                    $departments = array_values(array_filter(array_map('intval', explode(',', $data['department_ids'] ?? ''))));
                    app(ScopeGrantManager::class)->assign(auth('tenant')->user(), (int) $this->record->id, $data['resource'], RecordScope::from($data['scope']), $departments, filled($data['branch_id'] ?? null) ? (int) $data['branch_id'] : null);
                }),
        ];
    }
}
