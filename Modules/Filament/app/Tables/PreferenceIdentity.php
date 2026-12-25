<?php

declare(strict_types=1);

namespace Modules\Filament\Tables;

use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Builder;

class PreferenceIdentity
{
    public static function panel(): string
    {
        $panel = Filament::getCurrentOrDefaultPanel();
        abort_unless($panel !== null && Filament::auth()->check(), 403);

        return $panel->getId();
    }

    public static function scope(Builder $query): Builder
    {
        return $query->where('panel', self::panel());
    }
}
