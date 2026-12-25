<?php

declare(strict_types=1);

namespace Modules\CMS\Providers;

use Filament\Facades\Filament;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\RateLimiter;
use Modules\Base\Modules\ModuleDefinition;
use Modules\Base\Modules\ModuleRegistry;
use Modules\Base\Modules\ModuleServiceProvider;
use Modules\Base\Providers\Concerns\RegistersModelPolicies;
use Modules\CMS\Console\PruneImageVariants;
use Modules\CMS\Console\PublishDueContent;
use Modules\CMS\Database\Seeders\CMSDatabaseSeeder;
use Modules\CMS\Models\BlockType;
use Modules\CMS\Models\Category;
use Modules\CMS\Models\Collection;
use Modules\CMS\Models\FormDefinition;
use Modules\CMS\Models\FormSubmission;
use Modules\CMS\Models\Menu;
use Modules\CMS\Models\NewsletterSubscriber;
use Modules\CMS\Models\Page;
use Modules\CMS\Models\Post;
use Modules\CMS\Models\ReusableSection;
use Modules\CMS\Policies\BlockTypePolicy;
use Modules\CMS\Policies\CategoryPolicy;
use Modules\CMS\Policies\CollectionPolicy;
use Modules\CMS\Policies\FormDefinitionPolicy;
use Modules\CMS\Policies\FormSubmissionPolicy;
use Modules\CMS\Policies\MenuPolicy;
use Modules\CMS\Policies\NewsletterSubscriberPolicy;
use Modules\CMS\Policies\PagePolicy;
use Modules\CMS\Policies\PostPolicy;
use Modules\CMS\Policies\ReusableSectionPolicy;
use Modules\CMS\Providers\Internal\RouteServiceProvider;
use Modules\CMS\Services\DraftMedia;
use Modules\CMS\Services\SmartImage;
use Modules\CMS\Settings\WebsiteSettings;
use Modules\Filament\Settings\SettingsRegistry;
use Modules\Filament\Settings\SettingsSection;
use Modules\Filament\Support\PanelIds;
use Modules\IAM\Authorization\ShieldPermissionCatalogue;
use Nwidart\Modules\Traits\PathNamespace;

class CMSServiceProvider extends ModuleServiceProvider
{
    use PathNamespace;
    use RegistersModelPolicies;

    protected string $moduleKey = 'cms';

    protected bool $moduleDefaultConfig = false;

    protected bool $moduleDefaultRoutes = false;

    protected string $name = 'CMS';

    protected string $nameLower = 'cms';

    /**
     * Get the services provided by the provider.
     */
    public function provides(): array
    {
        return [];
    }

    /**
     * Register the service provider.
     */
    protected function registerModule(): void
    {
        $this->mergeConfigFrom(module_path('CMS', 'config/config.php'), 'cms');
        $this->app->scoped(SmartImage::class);
        $this->app->register(RouteServiceProvider::class);
    }

    /**
     * Boot the application events.
     */
    protected function bootModule(): void
    {
        RateLimiter::for('cms-form-challenges', fn (Request $request): Limit => Limit::perMinute(30)->by(app(DraftMedia::class)->context() . '|' . $request->ip()));
        RateLimiter::for('cms-form-submissions', fn (Request $request): Limit => Limit::perMinute(10)->by(app(DraftMedia::class)->context() . '|' . $request->ip()));
        app(ModuleRegistry::class)->contribute(new ModuleDefinition(key: 'cms', label: 'Website & Content', dependencies: ['iam'], permissions: app(ShieldPermissionCatalogue::class)->forModule('cms'), migrationPaths: [module_path('CMS', 'database/migrations')], seeders: [CMSDatabaseSeeder::class], panelId: 'cms'));
        app(SettingsRegistry::class)->register(new SettingsSection('website', __('cms::labels.settings.website'), WebsiteSettings::class, 'heroicon-o-globe-alt', visible: fn (): bool => Filament::getCurrentOrDefaultPanel()?->getId() === PanelIds::CMS && (! tenancy()->initialized || tenant()->hasModule('cms')), module: 'cms', editPermissions: ['manage_website_settings']));
        $this->registerModelPolicies();
        $this->registerCommands();
        $this->registerCommandSchedules();
    }

    /**
     * Register commands in the format of Command::class.
     */
    protected function registerCommands(): void
    {
        $this->commands([PublishDueContent::class, PruneImageVariants::class]);
    }

    /**
     * Register command Schedules.
     */
    protected function registerCommandSchedules(): void
    {
        $this->app->booted(function (): void {
            $this->app->make(Schedule::class)
                ->command('cms:publish-due --all-tenants --queued')
                ->everyMinute()
                ->withoutOverlapping()
                ->onOneServer();
        });
    }

    /**
     * Dynamically register all Blade components from View/Components.
     */
    protected function modelPolicies(): array
    {
        return [
            FormDefinition::class => FormDefinitionPolicy::class,
            FormSubmission::class => FormSubmissionPolicy::class,
            BlockType::class => BlockTypePolicy::class,
            Category::class => CategoryPolicy::class,
            Collection::class => CollectionPolicy::class,
            Menu::class => MenuPolicy::class,
            NewsletterSubscriber::class => NewsletterSubscriberPolicy::class,
            Page::class => PagePolicy::class,
            Post::class => PostPolicy::class,
            ReusableSection::class => ReusableSectionPolicy::class,
        ];
    }
}
