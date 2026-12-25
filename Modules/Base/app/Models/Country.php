<?php

declare(strict_types=1);

namespace Modules\Base\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Base\Models\Concerns\RetainsBusinessRecord;
use Modules\Base\Support\MoneyHelpers;

class Country extends BaseModel
{
    use RetainsBusinessRecord;

    protected $fillable = [
        'name',
        'iso3',
        'numeric_code',
        'iso2',
        'phonecode',
        'capital',
        'currency',
        'currency_name',
        'currency_symbol',
        'tld',
        'native',
        'region',
        'region_id',
        'subregion',
        'subregion_id',
        'nationality',
        'timezones',
        'translations',
        'latitude',
        'longitude',
        'emoji',
        'emojiU',
        'flag',
        'wikiDataId',
    ];

    protected function casts(): array
    {
        return [
            'timezones' => 'array',
            'translations' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::updated(function (self $country): void {
            if ($country->wasChanged('currency_symbol')) {
                MoneyHelpers::clearCurrencySymbolCache();
            }
        });
    }

    public function getConnectionName(): ?string
    {
        return config('base.geography_connection');
    }

    /**
     * @return HasMany<State, $this>
     */
    public function states(): HasMany
    {
        return $this->hasMany(State::class);
    }

    /**
     * @return HasMany<City, $this>
     */
    public function cities(): HasMany
    {
        return $this->hasMany(City::class);
    }
}
