<?php

declare(strict_types=1);

namespace Modules\CMS\Tests\Unit;

use Modules\CMS\Enums\FormNotificationMethodEnum;
use Modules\CMS\Enums\FormSubmissionStatusEnum;
use Tests\TestCase;

class FormChoiceEnumsTest extends TestCase
{
    public function test_notification_choices_preserve_values_and_translations(): void
    {
        self::assertSame(['email', 'database', 'both'], array_keys(FormNotificationMethodEnum::options()));
        self::assertSame(__('cms::enum_labels.form_notification_method_enum.email'), FormNotificationMethodEnum::Email->getLabel());
        self::assertSame(__('cms::enum_labels.form_notification_method_enum.database'), FormNotificationMethodEnum::Database->getLabel());
        self::assertSame(__('cms::enum_labels.form_notification_method_enum.both'), FormNotificationMethodEnum::Both->getLabel());
        self::assertTrue(FormNotificationMethodEnum::Both->sendsEmail());
        self::assertTrue(FormNotificationMethodEnum::Both->sendsDatabase());
        self::assertFalse(FormNotificationMethodEnum::Email->sendsDatabase());
        self::assertFalse(FormNotificationMethodEnum::Database->sendsEmail());
    }

    public function test_submission_choices_preserve_existing_labels_and_values(): void
    {
        self::assertSame(['new', 'reviewed', 'closed'], array_keys(FormSubmissionStatusEnum::options()));
        self::assertSame(__('cms::enum_labels.form_submission_status_enum.new'), FormSubmissionStatusEnum::New->getLabel());
        self::assertSame(__('cms::enum_labels.form_submission_status_enum.closed'), FormSubmissionStatusEnum::Closed->getLabel());
    }
}
