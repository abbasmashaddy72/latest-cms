<?php

declare(strict_types=1);

namespace Modules\IAM\Filament\Actions;

use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Modules\IAM\Services\ExternalAccountGrants;

class ExternalAccessAction
{
    public static function make(Model&Authenticatable $account): Action
    {
        return Action::make('external_access_modal')
            ->label(__('iam::actions.external_access'))
            ->visible(fn (): bool => app(ExternalAccountGrants::class)->allowed($account))
            ->fillForm(fn (): array => app(ExternalAccountGrants::class)->formData($account))
            ->schema([
                CheckboxList::make('permissions')
                    ->label(__('iam::labels.permissions'))
                    ->options(fn (): array => app(ExternalAccountGrants::class)->options($account)),
                Toggle::make('remove_inherited_roles')
                    ->label(__('iam::labels.remove_inherited_roles'))
                    ->default(false)
                    ->helperText(__('iam::messages.remove_inherited_roles_help')),
                Textarea::make('reason')
                    ->label(__('iam::labels.external_access_reason'))
                    ->required()
                    ->minLength(15)
                    ->maxLength(2000),
            ])
            ->action(fn (array $data) => app(ExternalAccountGrants::class)->save($account, $data));
    }
}
