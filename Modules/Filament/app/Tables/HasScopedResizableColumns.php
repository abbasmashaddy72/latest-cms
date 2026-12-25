<?php

declare(strict_types=1);

namespace Modules\Filament\Tables;

use Asmit\ResizedColumn\HasResizableColumn;
use Filament\Facades\Filament;
use Modules\Base\Settings\SettingsContextResolver;
use Modules\Base\Settings\SettingsRepository;
use Modules\Base\Settings\SettingsScope;

trait HasScopedResizableColumns
{
    use HasResizableColumn {
        updateColumnWidth as private updatePackageColumnWidth;
        updateColumnOrder as private updatePackageColumnOrder;
    }

    public function updateColumnWidth(string $columnName, string $newWidth): void
    {
        abort_unless(array_key_exists($columnName, $this->getTable()->getColumns()) && preg_match('/^\d{1,4}(?:\.\d+)?$/D', $newWidth), 422);
        $this->updatePackageColumnWidth($columnName, $newWidth);
    }

    public function updateColumnOrder(array $order): void
    {
        $allowed = array_keys($this->getTable()->getColumns());
        $this->updatePackageColumnOrder(array_values(array_unique(array_intersect($order, $allowed))));
    }

    protected function getSessionKey(): string
    {
        return 'resized_columns.' . $this->columnPreferenceGroup();
    }

    protected function loadColumnWidthsFromSession(): void
    {
        $rows = app(SettingsRepository::class)->load(app(SettingsContextResolver::class)->resolve(SettingsScope::Both), $this->columnPreferenceGroup());
        $this->hydrateFromBlob(isset($rows['layout']) ? json_decode($rows['layout']['value'], true, 512, JSON_THROW_ON_ERROR) : []);
    }

    protected function persistColumnWidthsToSession(): void
    {
        app(SettingsRepository::class)
            ->save(app(SettingsContextResolver::class)->resolve(SettingsScope::Both), $this->columnPreferenceGroup(), ['layout' => ['type' => 'json', 'value' => json_encode($this->persistBlob(), JSON_THROW_ON_ERROR)]]);
    }

    private function columnPreferenceGroup(): string
    {
        return 'table_' . hash('sha256', implode(':', [
            tenancy()->initialized ? tenant('id') : 'central',
            Filament::getCurrentOrDefaultPanel()?->getId(),
            Filament::getCurrentOrDefaultPanel()?->getAuthGuard(),
            Filament::auth()->id(),
            static::class,
        ]));
    }
}
