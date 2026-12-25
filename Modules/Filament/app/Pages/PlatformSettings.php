<?php

declare(strict_types=1);

namespace Modules\Filament\Pages;

use BackedEnum;
use Filament\Schemas\Schema;
use Modules\Base\Models\SettingAsset;
use Modules\Filament\Concerns\AuthorizesPage;
use Modules\Filament\Concerns\HasNavigationTitle;

class PlatformSettings extends SettingsPage
{
    use AuthorizesPage;
    use HasNavigationTitle;

    protected static ?int $navigationSort = 13;

    protected static ?string $slug = 'platform-settings';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    public static function getNavigationGroup(): ?string
    {
        return __('cms::navigations.groups.general_settings');
    }

    public static function getNavigationLabel(): string
    {
        return __('Platform Settings');
    }

    public function getTitle(): string
    {
        return __('Platform Settings');
    }

    public function form(Schema $schema): Schema
    {
        return parent::form($schema)->model(SettingAsset::branding(true));
    }
}
