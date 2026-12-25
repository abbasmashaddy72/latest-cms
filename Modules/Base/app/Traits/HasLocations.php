<?php

declare(strict_types=1);

namespace Modules\Base\Traits;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Modules\Base\Models\Location;

/**
 * @mixin Model
 */
trait HasLocations
{
    /**
     * @return MorphMany<Location, $this>
     */
    public function locations(): MorphMany
    {
        return $this->morphMany(Location::class, 'locatable');
    }

    /**
     * @return MorphOne<Location, $this>
     */
    public function latestLocation(): MorphOne
    {
        return $this->morphOne(Location::class, 'locatable')
            ->ofMany([
                'captured_at' => 'max',
                'id' => 'max',
            ]);
    }
}
