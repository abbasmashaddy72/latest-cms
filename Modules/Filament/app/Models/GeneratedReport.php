<?php

declare(strict_types=1);

namespace Modules\Filament\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class GeneratedReport extends Model
{
    use HasUuids;

    protected $fillable = [
        'id',
        'user_type',
        'user_id',
        'scope',
        'scope_id',
        'permission',
        'title',
        'disk',
        'path',
        'filename',
        'expires_at',
    ];

    protected $hidden = [
        'path',
        'disk',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'immutable_datetime',
        ];
    }
}
