<?php

declare(strict_types=1);

namespace Modules\Base\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Base\Models\Concerns\RetainsBusinessRecord;

class City extends BaseModel
{
    use RetainsBusinessRecord;

    protected $fillable = [
        'name',
        'state_id',
        'state_code',
        'country_id',
        'country_code',
        'latitude',
        'longitude',
        'flag',
        'wikiDataId',
    ];

    public function getConnectionName(): ?string
    {
        return config('base.geography_connection');
    }

    /**
     * @return BelongsTo<State, $this>
     */
    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class);
    }

    /**
     * @return BelongsTo<Country, $this>
     */
    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }
}
