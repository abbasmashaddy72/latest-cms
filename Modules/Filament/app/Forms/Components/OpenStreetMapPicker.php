<?php

declare(strict_types=1);

namespace Modules\Filament\Forms\Components;

use Filament\Forms\Components\Field;
use Modules\Base\Settings\SettingsContextResolver;
use Modules\Base\Settings\SettingsScope;
use Modules\Filament\Rules\LocationPayload;

class OpenStreetMapPicker extends Field
{
    protected string $view = 'filament-infrastructure::forms.components.open-street-map-picker';

    protected array $defaultPosition = [
        20.5937,
        78.9629,
    ];

    protected int $defaultZoom = 5;

    protected int $selectedZoom = 16;

    protected int $height = 400;

    protected string|int|null $contextKey = null;

    protected bool $requiresGps = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rule(new LocationPayload);
    }

    public function defaultPosition(float $latitude, float $longitude): static
    {
        $this->defaultPosition = [
            $latitude,
            $longitude,
        ];

        return $this;
    }

    public function defaultZoom(int $zoom): static
    {
        $this->defaultZoom = max(1, min(19, $zoom));

        return $this;
    }

    public function selectedZoom(int $zoom): static
    {
        $this->selectedZoom = max(1, min(19, $zoom));

        return $this;
    }

    public function height(int $height): static
    {
        $this->height = max(100, min(1000, $height));

        return $this;
    }

    public function context(string|int|null $id): static
    {
        $this->contextKey = $id;

        return $this;
    }

    public function getContextKey(): string|int|null
    {
        return $this->contextKey;
    }

    public function getDefaultPosition(): array
    {
        return $this->defaultPosition;
    }

    public function getDefaultZoom(): int
    {
        return $this->defaultZoom;
    }

    public function getSelectedZoom(): int
    {
        return $this->selectedZoom;
    }

    public function getHeight(): int
    {
        return $this->height;
    }

    public function requireGps(bool $condition = true): static
    {
        $this->requiresGps = $condition;

        return $this;
    }

    public function getRequiresGps(): bool
    {
        return $this->requiresGps;
    }

    public function getSearchSource(): string
    {
        return 'search';
    }

    public function getGpsSource(): string
    {
        return 'gps';
    }

    public function getMapSource(): string
    {
        return 'map';
    }

    public function getHydrationEvent(): string
    {
        return 'location-hydrated';
    }

    public function getCapturedEvent(): string
    {
        return 'location-captured';
    }

    public function getCacheNamespace(): string
    {
        $context = app(SettingsContextResolver::class)->resolve(SettingsScope::Both);

        return 'location-' . ($context->tenantId ?? 'central') . '-' . hash('sha256', $this->getStatePath());
    }

    public function getAdjustmentReasonLabel(): string
    {
        return __('filament-infrastructure::labels.location.adjustment_reason');
    }
}
