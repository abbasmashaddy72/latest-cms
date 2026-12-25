<?php

declare(strict_types=1);

namespace Modules\Filament\Avatars;

use Filament\AvatarProviders\Contracts\AvatarProvider;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;

final class InitialsAvatarProvider implements AvatarProvider
{
    public function get(Model $record): string
    {
        $parts = preg_split('/\s+/u', trim(Filament::getNameForDefaultAvatar($record)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $initials = implode('', array_map(static fn (string $part): string => mb_strtoupper(mb_substr($part, 0, 1)), array_slice($parts, 0, 2)));
        $label = htmlspecialchars($initials !== '' ? $initials : '?', ENT_QUOTES | ENT_XML1, 'UTF-8');
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" rx="32" fill="#334155"/><text x="32" y="33" text-anchor="middle" dominant-baseline="middle" fill="#fff" font-family="sans-serif" font-size="24">' . $label . '</text></svg>';

        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }
}
