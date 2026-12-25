<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Feature;

use Livewire\Livewire;
use Modules\Base\Models\Country;
use Modules\Filament\Central\Resources\CountryResource\Pages\ManageCountries;
use Tests\Support\FilamentRuntimeTestCase;
use Tests\Support\TestRecordSeeder;

class CountryFilterRuntimeTest extends FilamentRuntimeTestCase
{
    public function test_nullable_geography_does_not_create_invalid_filter_labels_or_hide_records(): void
    {
        $this->enterPanel('central');
        $unclassified = TestRecordSeeder::create(Country::class, [
            'name' => 'Runtime Unclassified',
            'region' => null,
            'subregion' => null,
        ]);
        $classified = TestRecordSeeder::create(Country::class, [
            'name' => 'Runtime Classified',
            'region' => 'Runtime Region',
            'subregion' => 'Runtime Subregion',
        ]);
        $component = Livewire::test(ManageCountries::class)
            ->assertSuccessful()
            ->call('loadTable')
            ->assertCanSeeTableRecords([$unclassified, $classified]);

        foreach (['region' => 'Runtime Region', 'subregion' => 'Runtime Subregion'] as $field => $label) {
            $options = $component->instance()->getTable()->getFilter($field)->getOptions();
            self::assertArrayHasKey($label, $options);
            self::assertNotContains(null, $options);
            $component->filterTable($field, $label)
                ->assertCanSeeTableRecords([$classified])
                ->assertCanNotSeeTableRecords([$unclassified])
                ->removeTableFilter($field);
        }

        $component->assertCanSeeTableRecords([$unclassified, $classified]);
    }
}
