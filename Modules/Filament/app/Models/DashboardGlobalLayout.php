<?php

declare(strict_types=1);

namespace Modules\Filament\Models;

use Modules\Base\Models\BaseModel;

class DashboardGlobalLayout extends BaseModel
{
    protected $fillable = [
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

    public function getConnectionName(): ?string
    {
        // Platform-wide defaults are central records, never tenant database records.
        return (string) config('base.central_connection');
    }
}
