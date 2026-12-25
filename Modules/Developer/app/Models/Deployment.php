<?php

declare(strict_types=1);

namespace Modules\Developer\Models;

use Illuminate\Database\Eloquent\Model;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

class Deployment extends Model
{
    use CentralConnection;

    public $timestamps = false;

    protected $fillable = [
        'identity',
        'release',
        'commit_reference',
        'source_hash',
        'state',
        'reason',
        'environment',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'immutable_datetime',
            'environment' => 'array',
        ];
    }

    protected static function booted(): void
    {
        self::updating(fn () => abort(403, 'Deployment history is immutable.'));
        self::deleting(fn () => abort(403, 'Deployment history is immutable.'));
    }
}
