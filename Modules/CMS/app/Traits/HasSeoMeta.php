<?php

declare(strict_types=1);

namespace Modules\CMS\Traits;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Modules\CMS\Models\SeoMeta;

/**
 * @mixin Model
 */
trait HasSeoMeta
{
    /**
     * @return MorphOne<SeoMeta, $this>
     */
    public function seoMeta(): MorphOne
    {
        return $this->morphOne(SeoMeta::class, 'seoable');
    }

    protected static function bootHasSeoMeta()
    {
        static::forceDeleted(function ($model) {
            $model->seoMeta()->delete();
        });
    }
}
