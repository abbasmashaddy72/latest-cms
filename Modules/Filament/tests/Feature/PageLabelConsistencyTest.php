<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Feature;

use Filament\Facades\Filament;
use Livewire\Livewire;
use Modules\Acct\Filament\Resources\PaymentMethodResource;
use Modules\Acct\Filament\Resources\RelatedTransactionResource;
use Modules\Acct\Filament\Resources\TransferResource;
use Modules\AI\Filament\Central\Pages\CreditTransactions;
use Modules\AI\Filament\Central\Widgets\UsageChart;
use Modules\AI\Filament\Tenant\Pages\CreditsAndUsage;
use Modules\Base\Contracts\ModulePermissionCatalogue;
use Modules\Base\Modules\ModuleRegistry;
use Modules\CMS\Filament\Resources\ReusableSectionResource;
use Modules\CMS\Models\ReusableSection;
use Modules\Comms\Filament\Resources\EventResource;
use Modules\Comms\Filament\Resources\SuppressionResource;
use Modules\Developer\Filament\Central\Pages\ComplianceFindings;
use Modules\Filament\Concerns\HasNavigationTitle;
use Modules\Filament\Pages\Theme;
use Modules\Filament\Resources\Pages\Concerns\HasResourcePageTitle;
use Modules\Filament\Widgets\DashboardComposition;
use Modules\Filament\Widgets\WidgetCatalogue;
use Modules\IAM\Filament\Resources\RoleResource;
use Modules\IAM\Filament\Resources\UserResource;
use Modules\InCore\Filament\Widgets\LineOfBusiness\CustomerPolicyOverview;
use Modules\InHealth\Filament\Resources\HealthRenewalPolicyResource;
use Modules\InLife\Filament\Resources\LifeRenewalPolicyResource;
use Modules\InMotor\Filament\Central\Resources\VehicleMakeResource;
use Modules\InMotor\Filament\Central\Resources\VehicleModelResource;
use Modules\InMotor\Filament\Resources\MotorClaimResource;
use Modules\InMotor\Filament\Resources\MotorPolicyResource;
use Modules\InMotor\Filament\Resources\MotorPolicyResource\Pages\ListMotorPolicies;
use Modules\InMotor\Filament\Resources\MotorRenewalPolicyResource;
use Modules\InSME\Filament\Resources\SmeRenewalPolicyResource;
use Modules\Tenant\Filament\Central\Pages\DataManagement;
use Modules\Tenant\Filament\Central\Resources\CheckoutSessionResource;
use Modules\Tenant\Filament\Central\Resources\PlanResource;
use Modules\Tenant\Filament\Central\Resources\TenantResource;
use Modules\Tenant\Filament\Central\Widgets\TenantOverview;
use ReflectionMethod;
use Tests\Support\FilamentRuntimeTestCase;

class PageLabelConsistencyTest extends FilamentRuntimeTestCase
{
    public function test_shared_navigation_titles_keep_translations_and_leave_contextual_titles_owned_by_their_pages(): void
    {
        $this->enterPanel('central');
        $count = 0;
        foreach (Filament::getPanels() as $panel) {
            Filament::setCurrentPanel($panel);
            foreach ($panel->getPages() as $page) {
                if (! in_array(HasNavigationTitle::class, class_uses_recursive($page), true)) {
                    continue;
                }
                self::assertSame($page::getNavigationLabel(), (new $page)->getTitle(), $page);
                self::assertStringNotContainsString('::', (string) (new $page)->getTitle(), $page);
                $count++;
            }
        }
        self::assertGreaterThan(15, $count);
        $method = new ReflectionMethod(DataManagement::class, 'getTitle');
        self::assertNotSame(HasNavigationTitle::class, $method->getDeclaringClass()->getName());
    }

    public function test_page_and_widget_names_keep_business_labels_urls_and_existing_grants(): void
    {
        $this->enterPanel('central');
        $transactions = CreditTransactions::class;
        $usage = CreditsAndUsage::class;
        $chart = UsageChart::class;

        self::assertSame('Transactions', (new $transactions)->getTitle());
        self::assertSame('AI Credits & Usage', (new $usage)->getTitle());
        self::assertSame('ai-credits', $transactions::getSlug());
        self::assertSame('credits', $usage::getSlug());
        foreach ([$transactions, $usage] as $page) {
            self::assertSame('page_AICreditsDashboard', app(ModulePermissionCatalogue::class)->surfacePermission($page, 'pages'));
        }

        $widgets = app(WidgetCatalogue::class)->eligible('central');
        self::assertSame($chart, $widgets['ai_spendchart']['definition']->capability);
        self::assertSame('AI Usage — Last 30 Days', $widgets['ai_spendchart']['definition']->getLabel());
        self::assertSame('Theme', (new Theme)->getTitle());
        self::assertSame('Manage Widgets', (new \Modules\Filament\Pages\WidgetCatalogue)->getTitle());

        app('translator')->addLines(['navigations.theme' => 'Thème', 'navigations.manage_widgets' => 'Gérer les widgets'], 'fr', 'filament-infrastructure');
        app()->setLocale('fr');
        self::assertSame('Thème', (new Theme)->getTitle());
        self::assertSame('Gérer les widgets', (new \Modules\Filament\Pages\WidgetCatalogue)->getTitle());
        app()->setLocale('en');
    }

    public function test_registered_resource_names_match_models_or_explicit_workflow_responsibilities(): void
    {
        $this->enterPanel('insure360');
        $workflowModels = [
            RelatedTransactionResource::class => ['Transaction'],
            TransferResource::class => ['Transaction'],
            EventResource::class => ['MailEvent'],
            SuppressionResource::class => ['MailEvent'],
            UserResource::class => ['CentralUser', 'TenantUser'],
            HealthRenewalPolicyResource::class => ['HealthPolicy'],
            LifeRenewalPolicyResource::class => ['LifePolicy'],
            MotorRenewalPolicyResource::class => ['MotorPolicy'],
            SmeRenewalPolicyResource::class => ['SmePolicy'],
        ];
        $checked = [];

        foreach (Filament::getPanels() as $panel) {
            Filament::setCurrentPanel($panel);

            foreach ($panel->getResources() as $resource) {
                if (! str_starts_with($resource, 'Modules\\')) {
                    continue;
                }

                $modelName = class_basename($resource::getModel());
                if (isset($workflowModels[$resource])) {
                    self::assertContains($modelName, $workflowModels[$resource], $resource);
                } else {
                    self::assertSame($modelName . 'Resource', class_basename($resource), $resource);
                }
                $checked[$resource] = true;
            }
        }

        self::assertArrayHasKey(ReusableSectionResource::class, $checked);
        self::assertSame(ReusableSection::class, ReusableSectionResource::getModel());
        self::assertGreaterThan(75, count($checked));
    }

    public function test_central_client_widgets_use_client_terminology(): void
    {
        $this->enterPanel('central');
        Livewire::test(TenantOverview::class)
            ->assertSuccessful()
            ->assertSee('Total clients')
            ->assertDontSee('Total tenants');
        self::assertSame('Client distribution', __('tenant::dashboard.distribution'));
    }

    public function test_resource_captions_describe_the_managed_entity_and_resolve_at_runtime(): void
    {
        $this->enterPanel('central');
        self::assertSame('Checkout Session', CheckoutSessionResource::getModelLabel());
        self::assertSame('Checkout Sessions', CheckoutSessionResource::getPluralModelLabel());
        self::assertSame('Vehicle Make', VehicleMakeResource::getModelLabel());
        self::assertSame('Vehicle Makes', VehicleMakeResource::getPluralModelLabel());
        self::assertSame('Vehicle Model', VehicleModelResource::getModelLabel());
        self::assertSame('Vehicle Models', VehicleModelResource::getPluralModelLabel());
        self::assertFalse(VehicleModelResource::shouldRegisterNavigation());

        app('translator')->addLines(['navigations.singular.vehicle_make' => 'Fabricant'], 'fr', 'inmotor');
        app()->setLocale('fr');
        self::assertSame('Fabricant', VehicleMakeResource::getModelLabel());
        app()->setLocale('en');
        self::assertSame('Vehicle Make', VehicleMakeResource::getModelLabel());
    }

    public function test_resource_record_titles_use_business_attributes_instead_of_generic_labels(): void
    {
        $this->enterPanel('central');
        foreach ([
            TenantResource::class => ['company_name', 'Example Client'],
            PlanResource::class => ['title', 'Example Plan'],
            VehicleMakeResource::class => ['name', 'Example Make'],
            VehicleModelResource::class => ['name', 'Example Model'],
            PaymentMethodResource::class => ['name', 'Example Method'],
            MotorPolicyResource::class => ['policy_number', 'POL-EXAMPLE'],
            MotorClaimResource::class => ['claim_number', 'CLAIM-EXAMPLE'],
            \Modules\Portal\Filament\Resources\MotorPolicyResource::class => ['policy_number', 'PORTAL-POL-EXAMPLE'],
        ] as $resource => [$attribute, $title]) {
            $model = new ($resource::getModel());
            $model->setRawAttributes([$attribute => $title]);
            self::assertSame($title, $resource::getRecordTitle($model), $resource);
        }
    }

    public function test_shared_panel_configuration_disables_global_search_with_meaningful_record_titles(): void
    {
        $this->enterPanel('insure360');
        self::assertTrue(PaymentMethodResource::canAccess());
        self::assertSame('name', PaymentMethodResource::getRecordTitleAttribute());

        foreach (Filament::getPanels() as $panel) {
            self::assertNull($panel->getGlobalSearchProvider(), $panel->getId());
        }
    }

    public function test_renamed_customer_widgets_preserve_grants_saved_ids_and_translated_catalogue_labels(): void
    {
        $this->enterPanel('insure360');
        self::assertSame('widget_StatCustomerRetentionWidget', app(ModulePermissionCatalogue::class)->surfacePermission(CustomerPolicyOverview::class, 'widgets'));
        self::assertSame('Customers & Payments', RoleResource::getWidgetOptions()['widget_StatCustomerRetentionWidget']);
        $composition = app(DashboardComposition::class);
        $key = 'motor_stat_customer_retention_widget';
        $class = CustomerPolicyOverview::class;
        $composition->saveForDashboard('insure360', 'motor-dashboard', [$key], [$class]);
        $widgets = $composition->widgetsForDashboard('insure360', 'motor-dashboard', [], [$class]);
        self::assertSame($class, $widgets[0]->widget);
        self::assertSame(['lineOfBusiness' => 'motor', 'catalogueWidgetId' => $key], $widgets[0]->getProperties());
        foreach (app(ModuleRegistry::class)->all() as $module) {
            foreach ($module->widgets as $widget) {
                self::assertStringNotContainsString('::', $widget->getLabel(), $widget->key);
                if ($widget->capability === $class) {
                    self::assertSame('Customers & Payments', $widget->getLabel());
                    app('translator')->addLines(['dashboard.headings.stat.customer_overview' => 'Clients et paiements'], 'fr', 'incore');
                    app()->setLocale('fr');
                    self::assertSame('Clients et paiements', $widget->getLabel());
                    app()->setLocale('en');
                    self::assertSame('Customers & Payments', $widget->getLabel());
                }
            }
        }
    }

    public function test_registered_resource_names_breadcrumbs_and_standardized_titles_resolve_across_panels(): void
    {
        $this->enterPanel('insure360');
        $checked = 0;
        $titles = 0;

        foreach (Filament::getPanels() as $panel) {
            Filament::setCurrentPanel($panel);

            foreach ($panel->getResources() as $resource) {
                foreach ([
                    $resource::getModelLabel(),
                    $resource::getPluralModelLabel(),
                    $resource::getNavigationLabel(),
                    $resource::getBreadcrumb(),
                ] as $label) {
                    self::assertNotSame('', trim((string) $label), $resource);
                    self::assertStringNotContainsString('::', (string) $label, $resource);
                }

                foreach ($resource::getPages() as $registration) {
                    $page = $registration->getPage();

                    if (in_array(HasResourcePageTitle::class, class_uses_recursive($page), true)) {
                        self::assertSame((string) $resource::getNavigationLabel(), (string) (new $page)->getTitle(), $page);
                        $titles++;
                    }
                }
                $checked++;
            }
        }
        self::assertGreaterThan(75, $checked);
        self::assertGreaterThan(50, $titles);
    }

    public function test_compliance_page_heading_uses_its_translated_navigation_caption(): void
    {
        $this->enterPanel('central');
        self::assertSame(ComplianceFindings::getNavigationLabel(), (new ComplianceFindings)->getTitle());
        self::assertStringNotContainsString('::', (new ComplianceFindings)->getTitle());
    }

    public function test_policy_register_heading_uses_navigation_terminology_in_the_rendered_page(): void
    {
        $this->enterPanel('insure360');
        $page = Livewire::test(ListMotorPolicies::class)->assertSuccessful();
        self::assertSame(1, preg_match('/<h1[^>]*>(.*?)<\/h1>/s', $page->html(), $heading));
        self::assertSame(MotorPolicyResource::getNavigationLabel(), trim(html_entity_decode(strip_tags($heading[1]))));
    }
}
