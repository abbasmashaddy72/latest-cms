<?php

declare(strict_types=1);

namespace Modules\CMS\Notifications;

use Illuminate\Notifications\Notification;
use Modules\CMS\Models\FormSubmission;

class FormReceived extends Notification
{
    public function __construct(private FormSubmission $submission) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'title' => __('cms::labels.website.new_submission'),
            'body' => $this->submission->formDefinition->name,
            'submission_id' => $this->submission->id,
        ];
    }
}
