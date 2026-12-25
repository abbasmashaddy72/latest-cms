<?php

declare(strict_types=1);

namespace Modules\CMS\Models;

use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Base\Models\BaseModel;
use Modules\Base\Support\StringHelpers;

class NewsletterSubscriber extends BaseModel
{
    use SoftDeletes;

    protected $fillable = [
        'name',
        'email',
        'is_active',
        'subscription_date',
        'unsubscription_date',
        'unsubscription_reason',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'subscription_date' => 'datetime:Y-m-d H:i:s',
            'unsubscription_date' => 'datetime:Y-m-d H:i:s',
        ];
    }

    protected function performCreating(): void
    {
        $this->name = StringHelpers::sanitizeAndFormat($this->name);
        $this->email = StringHelpers::sanitizeAndFormat($this->email, true, true);
    }

    protected function performSaving(): void
    {
        if ($this->isDirty('is_active') && ! $this->is_active && is_null($this->unsubscription_date)) {
            $this->unsubscription_date = now();
        }
    }
}
