<?php

declare(strict_types=1);

namespace Modules\CMS\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Base\Models\BaseModel;
use Modules\IAM\Models\CentralUser;
use Modules\IAM\Models\TenantUser;
use Modules\Tenant\Concerns\DeterminesTenant;

/**
 * @property int|null $user_id
 */
class Comment extends BaseModel
{
    use DeterminesTenant;
    use SoftDeletes;

    protected $fillable = [
        'commentable_type',
        'commentable_id',
        'commenter_type',
        'commenter_id',
        'parent_id',
        'name',
        'email',
        'message',
        'approved',
        'approved_at',
    ];

    protected function casts(): array
    {
        return [
            'approved' => 'boolean',
            'approved_at' => 'datetime:Y-m-d H:i:s',
        ];
    }

    protected function performSaving(): void
    {
        $this->user_id ??= auth(tenancy()->initialized ? 'tenant' : 'web')->id();

        if ($this->approved) {
            $this->approved_at = now();
        }
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(tenancy()->initialized ? TenantUser::class : CentralUser::class);
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<self, $this>
     */
    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function commentable(): MorphTo
    {
        return $this->morphTo();
    }
}
