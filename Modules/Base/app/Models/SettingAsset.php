<?php

declare(strict_types=1);

namespace Modules\Base\Models;

use Illuminate\Database\Eloquent\Model;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class SettingAsset extends Model implements HasMedia
{
    use InteractsWithMedia;

    protected $fillable = [
        'group',
        'key',
        'value',
        'type',
    ];

    public function getConnectionName(): ?string
    {
        return config('base.central_connection');
    }

    public static function branding(bool $create = false): ?self
    {
        $identity = [
            'group' => '_media',
            'key' => 'branding',
        ];

        return $create ? static::firstOrCreate($identity, [
            'value' => 'null',
            'type' => 'json',
        ]) : static::query()
            ->where($identity)
            ->with('media')
            ->first();
    }

    public function registerMediaCollections(): void
    {
        foreach ([
            'light_logo',
            'dark_logo',
            'favicon',
        ] as $collection) {
            $this->addMediaCollection($collection)->singleFile();
        }
    }
}
