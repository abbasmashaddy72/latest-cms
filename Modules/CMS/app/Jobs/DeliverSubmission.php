<?php

declare(strict_types=1);

namespace Modules\CMS\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Modules\CMS\Enums\FormNotificationMethodEnum;
use Modules\CMS\Mail\FormMessage;
use Modules\CMS\Models\FormSubmission;
use Modules\CMS\Notifications\FormReceived;
use Modules\Comms\Contracts\EmailTransport;
use Modules\IAM\Models\CentralUser;
use Modules\IAM\Models\TenantUser;
use Modules\Tenant\Models\Tenant;
use Modules\Base\Contracts\ModuleAccess;
use Modules\Tenant\Services\TenantContext;

class DeliverSubmission implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [
        30,
        120,
        300,
    ];

    public function __construct(public int $submissionId, public ?string $tenantId) {}

    public function handle(): void
    {
        $deliver = function (): void {
            $submission = FormSubmission::query()->with('formDefinition')->findOrFail($this->submissionId);

            if ($submission->delivered_at) {
                return;
            }

            if (! app(ModuleAccess::class)->decide('cms')->allowed()) {
                return;
            }
            $form = $submission->formDefinition;

            $method = FormNotificationMethodEnum::tryFrom((string) $form->notification_method);

            if ($method?->sendsEmail() && $form->recipient_email) {
                app(EmailTransport::class)->send(new FormMessage($submission), $form->recipient_email);
            }

            if ($method?->sendsDatabase()) {
                $class = $this->tenantId === null ? CentralUser::class : TenantUser::class;

                foreach ($class::query()->whereKey($form->recipient_ids ?? [])->get() as $user) {
                    $user->notify(new FormReceived($submission));
                }
            }
            $submission->forceFill(['delivered_at' => now()])->save();
        };

        if ($this->tenantId !== null) {
            $tenant = Tenant::find($this->tenantId);

            if ($tenant === null || ! $tenant->is_active) {
                return;
            }
            $tenant->run($deliver);
        } else {
            app(TenantContext::class)->central($deliver);
        }
    }
}
