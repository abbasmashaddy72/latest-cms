<?php

declare(strict_types=1);

namespace Modules\IAM\Filament\Resources\UserResource\Pages;

use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Str;
use Modules\Base\Diagnostics\Diagnostics;
use Modules\IAM\Contracts\AccountInvitation;
use Modules\IAM\Filament\Resources\UserResource;
use Modules\IAM\Models\CentralUser;
use Modules\IAM\Models\TenantUser;
use Modules\IAM\Services\CentralAccountSetupMailService;
use Throwable;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['password'] = Str::password(48);
        $data['force_renew_password'] = true;

        return $data;
    }

    protected function afterCreate(): void
    {
        $record = $this->getRecord();

        try {
            if ($record instanceof TenantUser) {
                app(AccountInvitation::class)->sendInvitation($record, 'insure360', 'tenant_users');

                return;
            }

            if ($record instanceof CentralUser) {
                app(CentralAccountSetupMailService::class)->send($record, Filament::getCurrentPanel());
            }
        } catch (Throwable $exception) {
            Diagnostics::caught('iam', 'user_creation', 'account.setup_dispatch_failed', $exception);
            Notification::make()
                ->warning()
                ->title(__('iam::notifications.create_user_attention_title'))
                ->body(__('iam::notifications.create_user_activation_description'))
                ->persistent()
                ->send();
        }
    }
}
