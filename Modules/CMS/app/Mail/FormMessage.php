<?php

declare(strict_types=1);

namespace Modules\CMS\Mail;

use Illuminate\Mail\Mailable;
use Modules\CMS\Models\FormSubmission;

class FormMessage extends Mailable
{
    public function __construct(public FormSubmission $submission) {}

    public function build(): static
    {
        return $this->subject(__('cms::labels.website.new_submission') . ': ' . $this->submission->formDefinition->name)
            ->view('cms::mail.form-submission', ['values' => $this->submission->payload]);
    }
}
