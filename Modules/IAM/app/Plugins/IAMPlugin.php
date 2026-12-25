<?php

declare(strict_types=1);

namespace Modules\IAM\Plugins;

use BezhanSalleh\FilamentShield\FilamentShieldPlugin;
use Filament\Contracts\Plugin;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Panel;
use Jeffgreco13\FilamentBreezy\BreezyCore;
use Modules\Filament\Forms\UploadHelp;
use Modules\Filament\Navigation\ModuleNavigationGroups;
use Modules\Filament\Plugins\Concerns\HasModuleNavigationGroups;
use Modules\Filament\Plugins\Concerns\HasPluginPanel;
use Modules\IAM\Livewire\CustomPersonalInfo;
use Modules\IAM\Livewire\CustomSessionComponent;

class IAMPlugin implements Plugin
{
    use HasModuleNavigationGroups;
    use HasPluginPanel;

    public static function make(): static
    {
        return app(static::class);
    }

    public static function get(): static
    {
        /** @var static $plugin */
        $plugin = filament(app(static::class)->getId());

        return $plugin;
    }

    public function getId(): string
    {
        return 'user-management-plugin';
    }

    public function register(Panel $panel): void
    {
        // Customer and sub-agent portals have their own authentication boundary.
        // Never register IAM administration, Shield UI, or its resources there.
        if (in_array($panel->getAuthGuard(), ['customer', 'sub_agent'], true)) {
            return;
        }

        $this->rememberPanel($panel);
        ModuleNavigationGroups::register($panel, [
            static::navigationGroup('user_management'),
            static::navigationGroup('access_management'),
        ]);

        $breezy = BreezyCore::make()
            ->enableTwoFactorAuthentication()
            ->myProfileComponents([CustomSessionComponent::class]);

        if ($panel->getAuthGuard() === 'tenant') {
            $breezy->myProfile(hasAvatars: true, shouldRegisterNavigation: false)
                ->avatarUploadComponent(fn () => SpatieMediaLibraryFileUpload::make('avatar')
                    ->helperText(fn ($component): string => UploadHelp::for($component))
                    ->label(__('iam::labels.avatar'))
                    ->collection('avatars')
                    ->acceptedFileTypes([
                        'image/jpeg',
                        'image/jpg',
                        'image/png',
                    ])->avatar())
                ->withoutMyProfileComponents(['personal_info'])
                ->myProfileComponents([
                    CustomPersonalInfo::class,
                    CustomSessionComponent::class,
                ]);
        } else {
            $breezy->myProfile(
                shouldRegisterUserMenu: true,
                shouldRegisterNavigation: false,
            );
        }
        $panel->plugins([
            $breezy,
            FilamentShieldPlugin::make()
                ->gridColumns([
                    'default' => 1,
                    'sm' => 1,
                    'lg' => 2,
                    'xl' => 2,
                    '2xl' => 2,
                ])
                ->sectionColumnSpan(1)
                ->checkboxListColumns([
                    'default' => 1,
                    'sm' => 3,
                ])
                ->resourceCheckboxListColumns([
                    'default' => 1,
                    'sm' => 2,
                ]),
        ]);

        if ($panel->getAuthGuard() === 'tenant') {
            $panel->discoverPages(in: module_path('IAM', 'app/Filament/Pages'), for: 'Modules\IAM\Filament\Pages');
        }

        $panel->discoverResources(in: module_path('IAM', 'app/Filament/Resources'), for: 'Modules\IAM\Filament\Resources')
            ->discoverWidgets(in: module_path('IAM', 'app/Filament/Widgets'), for: 'Modules\IAM\Filament\Widgets');
    }

    public function boot(Panel $panel): void {}

    /** @return array<string, array{0: string, 1: string|null}> */
    protected static function navigationGroupDefinitions(): array
    {
        return [
            'user_management' => ['iam::navigations.groups.user_management', 'tabler-user-cog'],
            'access_management' => ['iam::navigations.groups.access_management', 'tabler-lock'],
        ];
    }
}
