<?php

declare(strict_types=1);

namespace Modules\CMS\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Modules\CMS\Filament\Resources\ReusableSectionResource;
use Modules\CMS\Models\ReusableSection;
use Modules\IAM\Authorization\AbstractShieldResourcePolicy;
use Modules\IAM\Authorization\Concerns\ShieldCrudAbilities;

class ReusableSectionPolicy extends AbstractShieldResourcePolicy
{
    use ShieldCrudAbilities;

    protected const RESOURCE = ReusableSectionResource::class;

    public function forceDelete(Authenticatable $user, Model $record): bool
    {
        return $record instanceof ReusableSection
            && ! $record->sections()->exists()
            && $this->permits($user, 'force_delete');
    }

    public function forceDeleteAny(Authenticatable $user): bool
    {
        // The section-usage constraint must be checked per record.
        return false;
    }
}
