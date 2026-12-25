<?php

declare(strict_types=1);

namespace Modules\CMS\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Base\Models\BaseModel;
use Modules\Base\Models\Concerns\RetainsBusinessRecord;
use Modules\CMS\Enums\FormNotificationMethodEnum;
use Modules\CMS\Services\FormSchema;

class FormDefinition extends BaseModel
{
    use RetainsBusinessRecord;

    protected $attributes = [
        'notification_method' => FormNotificationMethodEnum::Database->value,
        'is_active' => true,
        'captcha' => true,
    ];

    protected $fillable = [
        'name',
        'slug',
        'fields',
        'success_message',
        'notification_method',
        'recipient_email',
        'recipient_ids',
        'is_active',
        'captcha',
    ];

    protected function casts(): array
    {
        return [
            'fields' => 'array',
            'recipient_ids' => 'array',
            'is_active' => 'boolean',
            'captcha' => 'boolean',
        ];
    }

    protected function performSaving(): void
    {
        app(FormSchema::class)->validate($this->attributesToArray());
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(FormSubmission::class, 'form_definition_id');
    }

    protected function shouldLogActivity(): bool
    {
        return true;
    }
}
