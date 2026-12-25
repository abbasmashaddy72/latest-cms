<?php

declare(strict_types=1);

namespace Modules\Filament\Actions\Imports;

use Filament\Actions\Imports\Importer;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

abstract class AuthorizedImporter extends Importer
{
    public function getJobQueue(): ?string
    {
        return 'imports';
    }

    public function fillRecord(): void
    {
        $this->authorizeRecord();
        parent::fillRecord();
    }

    public function saveRecord(): void
    {
        $this->authorizeRecord();
        parent::saveRecord();
    }

    protected function authorizeRecord(): void
    {
        $linkedUser = $this->import->getRelationValue('user');
        $user = $linkedUser instanceof Model ? $linkedUser->fresh() : null;
        abort_unless($user instanceof Authenticatable && (bool) $user->getAttribute('is_active'), 403);
        app(ImportAuthorization::class)->authorize($user, static::getModel());

        if ($this->record->exists) {
            $original = $this->record->newQueryWithoutScopes()
                ->lockForUpdate()
                ->findOrFail($this->record->getKey());
            Gate::forUser($user)->authorize('update', $original);
        }
    }
}
