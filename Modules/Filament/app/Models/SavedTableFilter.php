<?php

declare(strict_types=1);

namespace Modules\Filament\Models;

use Modules\Base\Models\BaseModel;

class SavedTableFilter extends BaseModel
{
    protected $fillable = [
        'user_id',
        'table_name',
        'panel',
        'name',
        'filters',
        'is_default',
        'is_shared',
    ];

    protected function casts(): array
    {
        return [
            'filters' => 'array',
            'is_default' => 'boolean',
            'is_shared' => 'boolean',
        ];
    }
}
