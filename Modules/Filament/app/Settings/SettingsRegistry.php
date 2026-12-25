<?php

declare(strict_types=1);

namespace Modules\Filament\Settings;

use LogicException;
use Modules\Base\Contracts\ActorAuthorizer;
use Modules\Base\Contracts\ContextProvider;
use Modules\Base\Contracts\ModuleAccess;

class SettingsRegistry
{
    private array $sections = [];

    public function register(SettingsSection $section): void
    {
        if (isset($this->sections[$section->key])) {
            throw new LogicException('Duplicate settings section: ' . $section->key);
        }
        $this->sections[$section->key] = $section;
    }

    public function all(): array
    {
        return $this->ordered($this->sections);
    }

    /**
     * @phpstan-impure
     */
    public function sections(): array
    {
        $context = app(ContextProvider::class)->current();

        return array_filter($this->availableSections(), function (SettingsSection $section) use ($context): bool {
            $viewPermissions = $section->viewPermissions;
            $permissions = ($viewPermissions ? $viewPermissions : $section->editPermissions);

            return $permissions === [] || collect($permissions)->contains(fn (string $permission): bool => app(ActorAuthorizer::class)->allows($permission, $context));
        });
    }

    public function availableSections(): array
    {
        $context = app(ContextProvider::class)->current();

        return array_filter($this->ordered($this->sections), function (SettingsSection $section) use ($context): bool {
            if (($section->module && ! app(ModuleAccess::class)->decide($section->module, $context)->allowed()) || ($section->visible && ! ($section->visible)())) {
                return false;
            }

            return true;
        });
    }

    public function canEdit(SettingsSection $section): bool
    {
        if (! isset($this->sections()[$section->key])) {
            return false;
        }
        $context = app(ContextProvider::class)->current();
        $authorizer = app(ActorAuthorizer::class);

        foreach ($section->editPermissions as $permission) {
            if (! $authorizer->allows($permission, $context)) {
                return false;
            }
        }

        if ($section->editAnyPermissions !== []) {
            foreach ($section->editAnyPermissions as $permission) {
                if ($authorizer->allows($permission, $context)) {
                    return true;
                }
            }

            return false;
        }

        return true;
    }

    private function ordered(array $sections): array
    {
        $order = array_flip(['general', 'branding', 'theme', 'look_and_feel', 'localization', 'email', 'sms', 'contact', 'website']);
        uksort($sections, static fn (string $a, string $b): int => ($order[$a] ?? 100) <=> ($order[$b] ?? 100));

        return $sections;
    }
}
