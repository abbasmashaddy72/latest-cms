<?php

declare(strict_types=1);

namespace Modules\Filament\Settings;

use Closure;

readonly class SettingsSection
{
    public function __construct(public string $key, public string $label, public string $settingsClass, public ?string $icon = null, public ?Closure $fields = null, public ?Closure $visible = null, public ?string $module = null, public array $editPermissions = [], public array $viewPermissions = [], public ?Closure $actions = null, public ?Closure $applyDefaults = null, public ?array $copyableFields = null, public array $editAnyPermissions = []) {}
}
