<?php

declare(strict_types=1);

namespace Modules\CMS\Models;

use Illuminate\Database\Eloquent\Model;

class PublicationEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'content_type',
        'content_id',
        'schedule_key',
        'action',
        'outcome',
        'reason',
        'review_reason',
        'actor_id',
        'operation_hash',
        'created_at',
    ];

    protected $hidden = ['review_reason'];

    protected function casts(): array
    {
        return [
            'created_at' => 'immutable_datetime',
            'review_reason' => 'encrypted',
        ];
    }

    protected static function booted(): void
    {
        self::updating(fn () => abort(409, 'Publication events are immutable.'));
        self::deleting(fn () => abort(409, 'Publication events are immutable.'));
    }
}
