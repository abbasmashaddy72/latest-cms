<?php

declare(strict_types=1);

namespace Modules\Filament\Plugins\Concerns;

use Filament\Facades\Filament;
use Filament\Panel;
use LogicException;
use Modules\Filament\Support\PanelIds;

/**
 * Module plugins operate on the actual Panel passed to register().
 * getPanel($panelId) is for explicitly resolving a different panel outside registration,
 * such as an email or public checkout page, where no current panel is mounted.
 */
trait HasPluginPanel
{
    private ?Panel $registeredPanel = null;

    public static function getPanel(string $panelId): Panel
    {
        return Filament::getPanel($panelId);
    }

    public function registeredPanel(): Panel
    {
        return $this->registeredPanel ?? throw new LogicException('This plugin has not been registered on a panel.');
    }

    protected function rememberPanel(Panel $panel): void
    {
        $this->registeredPanel = $panel;
    }

    protected function isCentralPanel(Panel $panel): bool
    {
        return $panel->getId() === PanelIds::CENTRAL;
    }

    protected function isTenantWorkspacePanel(Panel $panel): bool
    {
        return $panel->getId() === PanelIds::TENANT;
    }

    protected function panelNamespace(Panel $panel): string
    {
        return $this->isCentralPanel($panel) ? 'Central' : 'Tenant';
    }
}
