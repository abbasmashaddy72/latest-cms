<?php

declare(strict_types=1);

namespace Modules\Filament\Models;

use Modules\Base\Models\BaseModel;

class DashboardLayout extends BaseModel
{
    protected $fillable = [
        'user_id',
        'panel',
        'widget_ids',
        'schema_version',
    ];

    protected function casts(): array
    {
        return [
            'widget_ids' => 'array',
            'schema_version' => 'integer',
        ];
    }
}
