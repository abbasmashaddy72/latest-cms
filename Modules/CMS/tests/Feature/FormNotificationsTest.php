<?php

declare(strict_types=1);

namespace Modules\CMS\Tests\Feature;

use Illuminate\Support\Facades\Notification;
use Modules\CMS\Jobs\DeliverSubmission;
use Modules\CMS\Mail\FormMessage;
use Modules\CMS\Models\FormDefinition;
use Modules\CMS\Models\FormSubmission;
use Modules\CMS\Notifications\FormReceived;
use Modules\CMS\Tests\Concerns\WebsiteTestCase;
use Modules\Comms\Contracts\EmailTransport;

class FormNotificationsTest extends WebsiteTestCase
{
    public function test_both_channels_use_configured_transport_and_explicit_recipients_only(): void
    {
        Notification::fake();
        $form = FormDefinition::create([
            'name' => 'Enquiry',
            'slug' => 'enquiry',
            'fields' => [[
                'name' => 'email',
                'label' => 'Email',
                'type' => 'email',
            ]],
            'notification_method' => 'both',
            'recipient_email' => 'team@example.test',
            'recipient_ids' => [$this->editor->id],
            'is_active' => true,
            'captcha' => true,
        ]);
        $submission = FormSubmission::create([
            'form_definition_id' => $form->id,
            'payload' => ['email' => 'customer@example.test'],
            'status' => 'new',
        ]);
        $transport = $this->createMock(EmailTransport::class);
        $transport->expects(self::once())->method('send')->with(self::isInstanceOf(FormMessage::class), 'team@example.test');
        app()->instance(EmailTransport::class, $transport);
        (new DeliverSubmission($submission->id, null))->handle();
        Notification::assertSentTo($this->editor, FormReceived::class);
        self::assertNotNull($submission->fresh()->delivered_at);
        (new DeliverSubmission($submission->id, null))->handle();
        Notification::assertSentToTimes($this->editor, FormReceived::class, 1);
    }
}
