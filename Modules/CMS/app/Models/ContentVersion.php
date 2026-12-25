<?php

declare(strict_types=1);

namespace Modules\CMS\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

class ContentVersion extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'content_type',
        'content_id',
        'actor_id',
        'content_hash',
        'snapshot',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'snapshot' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        self::updating(fn () => throw new LogicException('Content history is immutable.'));
        self::deleting(fn () => throw new LogicException('Content history is retained.'));
    }
}
