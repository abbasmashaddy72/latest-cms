<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Feature;

use Filament\Infolists\Components\Entry;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Mockery;
use Modules\CMS\Enums\StatusEnum;
use Modules\CMS\Filament\Resources\CategoryResource;
use Modules\CMS\Filament\Resources\MenuResource;
use Modules\CMS\Filament\Resources\PageResource;
use Modules\CMS\Filament\Resources\PostResource;
use Modules\CMS\Models\Category;
use Modules\CMS\Models\Menu;
use Modules\CMS\Models\Page;
use Modules\CMS\Models\Post;
use Modules\Filament\Tests\Fixtures\InfrastructureForm;
use Modules\IAM\Filament\Resources\UserResource;
use Modules\InHealth\Filament\Resources\HealthClaimResource;
use Modules\InLife\Filament\Resources\LifeClaimResource;
use Modules\InMotor\Filament\Resources\MotorClaimResource;
use Modules\InSME\Filament\Resources\SmeClaimResource;
use Modules\Tenant\Filament\Central\Resources\PlanResource;
use Modules\Tenant\Models\Plan;
use Tests\TestCase;

class ResourceUiStandardizationTest extends TestCase
{
    public function test_parent_names_are_text_and_preserve_numeric_looking_identifiers(): void
    {
        foreach ([CategoryResource::class => 'parent.title', MenuResource::class => 'parent.name'] as $resource => $name) {
            $table = $resource::table(new Table(Mockery::mock(HasTable::class)));
            $column = $table->getColumns()[$name];
            self::assertSame('Parent Category', $column->formatState('Parent Category'));
            self::assertSame('00123', $column->formatState('00123'));
        }
    }

    public function test_user_view_is_an_infolist_and_never_exposes_credentials(): void
    {
        $entries = $this->entries(UserResource::class);

        foreach (['name', 'email', 'roles.name', 'is_active', 'email_verified_at'] as $name) {
            self::assertArrayHasKey($name, $entries);
        }
        self::assertInstanceOf(IconEntry::class, $entries['is_active']);

        foreach (['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'] as $name) {
            self::assertArrayNotHasKey($name, $entries);
        }
    }

    public function test_claim_views_use_native_entries_and_retain_line_specific_information(): void
    {
        foreach ([
            MotorClaimResource::class => 'driver_name',
            HealthClaimResource::class => 'patient_name',
            LifeClaimResource::class => 'beneficiary_name',
            SmeClaimResource::class => 'incident_date',
        ] as $resource => $specific) {
            $entries = $this->entries($resource);

            foreach (['claim_number', 'status', 'settled_amount', 'remarks', $specific] as $name) {
                self::assertArrayHasKey($name, $entries, $resource . ':' . $name);
            }
            self::assertTrue($entries['status']->isBadge());
            self::assertSame('₹1,234.50', $entries['settled_amount']->formatState('1234.50'));
            self::assertNull($entries['settled_amount']->formatState(null));
        }
    }

    public function test_plan_prices_use_the_record_currency_and_optional_details_are_native(): void
    {
        $plan = new Plan([
            'title' => 'Native plan',
            'price' => '100.00',
            'currency' => 'USD',
            'discounts' => [],
            'enabled_modules' => [],
        ]);
        $schema = PlanResource::infolist(Schema::make(new InfrastructureForm)->record($plan));
        $price = collect($schema->getFlatComponents(withHidden: true))->first(fn ($entry): bool => $entry instanceof TextEntry && $entry->getName() === 'price');
        self::assertInstanceOf(TextEntry::class, $price);
        self::assertSame('$100.00', $price->formatState($price->getState()));
        $plan->currency = 'INR';
        self::assertSame('₹100.00', $price->formatState('100.00'));
    }

    public function test_menu_native_details_follow_the_records_selected_translation_locale(): void
    {
        $menu = new Menu;
        $menu->setTranslations('name', ['en' => 'Menu English', 'it' => 'Menu Italiano']);
        $menu->setLocale('it');
        $schema = MenuResource::infolist(Schema::make(new InfrastructureForm)->record($menu));
        $name = collect($schema->getFlatComponents(withHidden: true))->first(fn ($entry): bool => $entry instanceof TextEntry && $entry->getName() === 'name');
        self::assertSame('Menu Italiano', $name->getState());
    }

    public function test_cms_badges_use_existing_enum_labels_and_colors_without_changing_stored_status(): void
    {
        foreach ([
            PageResource::class => Page::class,
            PostResource::class => Post::class,
            CategoryResource::class => Category::class,
        ] as $resource => $model) {
            $record = new $model(['status' => 'Published']);
            $column = $resource::table(new Table(Mockery::mock(HasTable::class)))->getColumns()['status']->record($record);
            self::assertSame(StatusEnum::Published, $column->getState());
            self::assertSame('Published', $column->formatState($column->getState()));
            self::assertSame('success', $column->getColor($column->getState()));
            self::assertSame('Published', $record->getRawOriginal('status') ?? $record->getAttributes()['status']);
            $record->status = 'historical_unknown';
            self::assertSame('historical_unknown', $column->getState());
        }
    }

    /** @return array<string, Entry> */
    private function entries(string $resource): array
    {
        $schema = $resource::infolist(Schema::make(new InfrastructureForm));
        $entries = [];

        foreach ($schema->getFlatComponents(withHidden: true) as $component) {
            if ($component instanceof Entry) {
                $entries[$component->getName()] = $component;
            }
        }

        return $entries;
    }
}
