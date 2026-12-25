<?php

declare(strict_types=1);

namespace Modules\Filament\Components\Actions;

use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

class AdjustDateAction extends Action
{
    /**
     * The target form field name to modify.
     */
    protected ?string $targetField = null;

    /**
     * Set up action properties and form for input.
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->label(__('filament-infrastructure::actions.adjust_date'))
            ->icon('ri-calendar-schedule-line')
            ->schema([
                Group::make()
                    ->schema([
                        TextInput::make('years')
                            ->label(__('filament-infrastructure::labels.years'))
                            ->default(1)
                            ->rule('gte:0')
                            ->numeric(),
                        TextInput::make('months')
                            ->label(__('filament-infrastructure::labels.months'))
                            ->default(0)
                            ->rule('gte:0')
                            ->numeric(),
                    ])
                    ->columns(2)
                    ->columnSpanFull(),
            ])
            ->action(function (Set $set, Get $get, array $data) {
                $yearsToAdd = (int) ($data['years'] ?? 1);
                $monthsToAdd = (int) ($data['months'] ?? 0);
                $initialDate = $get($this->targetField);

                if (! $initialDate) {
                    return;
                }
                $adjustedDate = Carbon::parse($initialDate)
                    ->addYears($yearsToAdd)->addMonths($monthsToAdd)->subDay()->format('Y-m-d');

                /** @var Field $component */
                $component = $this->getComponent();
                $set($component->getName(), $adjustedDate);
            });
    }

    /**
     * Get the default action name.
     */
    public static function getDefaultName(): ?string
    {
        return 'adjust_date_modal';
    }

    /**
     * Set the target field dynamically.
     */
    public function targetField(string $field): static
    {
        $this->targetField = $field;

        return $this;
    }
}
