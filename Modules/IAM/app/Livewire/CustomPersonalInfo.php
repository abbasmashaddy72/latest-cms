<?php

declare(strict_types=1);

namespace Modules\IAM\Livewire;

use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Jeffgreco13\FilamentBreezy\Livewire\PersonalInfo as BasePersonalInfo;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/** @property-read Schema $form */
class CustomPersonalInfo extends BasePersonalInfo
{
    public function submit(): void
    {
        $data = collect($this->form->getState())->only($this->only)->all();
        $this->user->update($data);

        if (! ($this->hasAvatars && isset($this->data['avatar']) && $this->data['avatar'])) {
            $this->sendNotification();

            return;
        }
        $avatar = reset($this->data['avatar']);

        if ($avatar instanceof TemporaryUploadedFile) {
            $avatarPath = $avatar->store('avatars', 'public');
            $this->user->clearMediaCollection('avatars');
            $this->user->addMediaFromDisk($avatarPath, 'public')->toMediaCollection('avatars');
        } else {
            Notification::make()
                ->title(__('notifications.avatar.error.title'))
                ->danger()
                ->send();
        }
        $this->sendNotification();
    }
}
