<?php

declare(strict_types=1);

namespace Modules\Base\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Base\Models\Concerns\CapturesAuthorizationContext;
use Modules\Base\Models\Concerns\ConfiguresModelActivity;
use Modules\Base\Models\Concerns\HasLifecycleHooks;
use Spatie\Activitylog\Support\LogOptions;

abstract class BaseModel extends Model
{
    use CapturesAuthorizationContext;
    use ConfiguresModelActivity;
    use HasLifecycleHooks;

    public function getActivitylogOptions(): LogOptions
    {
        $excluded = $this->getHidden();

        foreach ($this->getFillable() as $attribute) {
            if (preg_match('/password|secret|token|credential|api.?key/i', $attribute) || str_starts_with((string) ($this->getCasts()[$attribute] ?? ''), 'encrypted')) {
                $excluded[] = $attribute;
            }
        }

        return LogOptions::defaults()
            ->logFillable()->logExcept(array_values(array_unique($excluded)))->logOnlyDirty()->dontLogEmptyChanges();
    }
}
