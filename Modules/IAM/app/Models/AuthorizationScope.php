<?php

declare(strict_types=1);

namespace Modules\IAM\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\IAM\Authorization\RecordScope;
use Modules\IAM\Support\UserContext;

/**
 * @property RecordScope $scope
 * @property int|null $branch_id
 * @property list<int>|null $department_ids
 */
class AuthorizationScope extends Model
{
    protected $fillable = [
        'user_id',
        'resource_key',
        'scope',
        'department_ids',
        'branch_id',
    ];

    protected function casts(): array
    {
        return [
            'scope' => RecordScope::class,
            'department_ids' => 'array',
            'branch_id' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(UserContext::model());
    }
}
