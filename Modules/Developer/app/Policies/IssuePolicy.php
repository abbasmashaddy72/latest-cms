<?php

declare(strict_types=1);

namespace Modules\Developer\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Developer\Filament\Central\Resources\IssueResource;
use Modules\Developer\Models\Issue;
use Modules\Developer\Services\DeveloperAccess;
use Modules\IAM\Authorization\AbstractShieldResourcePolicy;

class IssuePolicy extends AbstractShieldResourcePolicy
{
    protected const RESOURCE = IssueResource::class;

    public function viewAny(mixed $actor): bool
    {
        return $actor instanceof Authenticatable && app(DeveloperAccess::class)->allows('view_developer', $actor);
    }

    public function view(mixed $actor, Issue $issue): bool
    {
        return $this->viewAny($actor);
    }

    public function update(mixed $actor, Issue $issue): bool
    {
        return $actor instanceof Authenticatable && app(DeveloperAccess::class)->allows('manage_developer_issues', $actor);
    }

    public function create(mixed $actor): bool
    {
        return false;
    }

    public function delete(mixed $actor, Issue $issue): bool
    {
        return false;
    }
}
