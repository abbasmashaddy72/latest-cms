<?php

declare(strict_types=1);

namespace Modules\Base\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Base\Enums\LocationProviderEnum;
use Modules\Base\Enums\LocationSourceEnum;
use Modules\Base\Models\Concerns\RetainsBusinessRecord;

class Location extends Model
{
    use RetainsBusinessRecord;

    protected $fillable = [
        'latitude',
        'longitude',
        'accuracy',
        'address',
        'provider',
        'source',
        'captured_at',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:8',
            'longitude' => 'decimal:8',
            'accuracy' => 'float',
            'provider' => LocationProviderEnum::class,
            'source' => LocationSourceEnum::class,
            'captured_at' => 'immutable_datetime',
            'metadata' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $location): void {
            self::validateCoordinates($location->getAttributes());
        });
    }

    public static function validateCoordinates(array $data): void
    {
        validator($data, [
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'accuracy' => 'nullable|numeric|min:0',
        ])->validate();
    }

    public function locatable(): MorphTo
    {
        return $this->morphTo();
    }
}
