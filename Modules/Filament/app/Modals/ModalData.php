<?php

declare(strict_types=1);

namespace Modules\Filament\Modals;

use Filament\Facades\Filament;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Modules\Base\Settings\SettingsContextResolver;
use Modules\Base\Settings\SettingsScope;

class ModalData
{
    public function store(string $title, array $data, string $widget): string
    {
        abort_unless(is_a($widget, Widget::class, true) && $widget::canView(), 403);
        abort_if(strlen(json_encode($data, JSON_THROW_ON_ERROR, 32)) > 2000000, 413);
        $token = (string) Str::uuid();
        Cache::put($this->key($token), [
            'title' => $title,
            'data' => $data,
            'widget' => $widget,
        ], now()->addMinutes(5));

        return $token;
    }

    public function resolve(string $token): array
    {
        abort_unless(Str::isUuid($token), 404);
        $payload = Cache::get($this->key($token));
        abort_unless(is_array($payload), 404);
        $widget = $payload['widget'];
        abort_unless(is_a($widget, Widget::class, true) && $widget::canView(), 403);

        return $payload;
    }

    private function key(string $token): string
    {
        $guard = Filament::getCurrentOrDefaultPanel()?->getAuthGuard() ?? config('auth.defaults.guard');
        $user = auth($guard)->user();
        abort_unless($user !== null, 401);
        $context = app(SettingsContextResolver::class)->resolve(SettingsScope::Both);
        $owner = hash('sha256', implode(':', [
            $context->scope,
            $context->tenantId ?? 'central',
            $guard,
            $user::class,
            $user->getAuthIdentifier(),
        ]));

        return "modal-data:{$owner}:{$token}";
    }
}
