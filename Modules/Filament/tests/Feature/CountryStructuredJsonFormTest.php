<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Feature;

use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;
use Modules\Base\Models\Country;
use Modules\Filament\Central\Resources\CountryResource\Pages\ManageCountries;
use Tests\Support\FilamentRuntimeTestCase;
use Tests\Support\TestRecordSeeder;

class CountryStructuredJsonFormTest extends FilamentRuntimeTestCase
{
    public function test_country_array_fields_are_readable_and_round_trip_without_losing_structure(): void
    {
        $this->enterPanel('central');

        $timezones = [[
            'zoneName' => 'America/Lower_Princes',
            'gmtOffset' => -14400,
            'gmtOffsetName' => 'UTC-04:00',
            'abbreviation' => 'AST',
            'tzName' => 'Atlantic Standard Time',
            'additionalData' => ['preserve' => true],
        ]];
        $translations = ['en' => 'Sint Maarten', 'fr' => 'Saint-Martin'];
        $record = TestRecordSeeder::create(Country::class, [
            'timezones' => $timezones,
            'translations' => $translations,
        ]);

        $formattedTimezones = json_encode($timezones, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $formattedTranslations = json_encode($translations, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        Livewire::test(ManageCountries::class)
            ->mountAction(TestAction::make('edit')
                ->table($record))
            ->assertSchemaStateSet([
                'timezones' => $formattedTimezones,
                'translations' => $formattedTranslations,
            ])
            ->callMountedAction()
            ->assertHasNoFormErrors();

        self::assertSame($timezones, $record->fresh()->timezones);
        self::assertSame($translations, $record->fresh()->translations);
    }

    public function test_country_json_fields_accept_valid_edits_and_reject_invalid_structures(): void
    {
        $this->enterPanel('central');
        $record = TestRecordSeeder::create(Country::class, [
            'timezones' => [['zoneName' => 'Europe/London']],
            'translations' => ['en' => 'United Kingdom'],
        ]);
        $updatedZones = [['zoneName' => 'Europe/London', 'gmtOffset' => 3600]];
        $updatedTranslations = ['en' => 'United Kingdom', 'es' => 'Reino Unido'];

        Livewire::test(ManageCountries::class)
            ->callAction(TestAction::make('edit')
                ->table($record), data: [
                    'timezones' => json_encode($updatedZones, JSON_THROW_ON_ERROR),
                    'translations' => json_encode($updatedTranslations, JSON_THROW_ON_ERROR),
                ])
            ->assertHasNoFormErrors();

        self::assertSame($updatedZones, $record->fresh()->timezones);
        self::assertSame($updatedTranslations, $record->fresh()->translations);

        Livewire::test(ManageCountries::class)
            ->callAction(TestAction::make('edit')
                ->table($record->fresh()), data: ['timezones' => '{bad json'])
            ->assertHasFormErrors(['timezones' => 'json']);

        Livewire::test(ManageCountries::class)
            ->callAction(TestAction::make('edit')
                ->table($record->fresh()), data: ['translations' => '"scalar"'])
            ->assertHasFormErrors(['translations']);

        self::assertSame($updatedZones, $record->fresh()->timezones);
        self::assertSame($updatedTranslations, $record->fresh()->translations);
    }
}
