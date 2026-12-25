<?php

declare(strict_types=1);

namespace Modules\Filament\Components\Actions;

use Filament\Actions\Action;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Utilities\Set;
use Modules\Base\Support\MoneyHelpers;

class PercentageCalculatorAction extends Action
{
    /**
     * Default amount for calculation.
     */
    protected ?string $amount = null;

    /**
     * Default percentage for calculation.
     */
    protected ?string $percentage = null;

    /**
     * Set up action properties and form for input.
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->hiddenLabel()
            ->icon('ri-calculator-line')
            ->schema([
                Group::make()
                    ->schema([
                        TextInput::make('amount')
                            ->label(__('filament-infrastructure::labels.amount'))
                            ->numeric()
                            ->required()
                            ->afterStateHydrated(fn (Set $set) => $set('amount', $this->amount)),
                        TextInput::make('percentage')
                            ->label(__('filament-infrastructure::labels.percentage'))
                            ->numeric()
                            ->required()
                            ->afterStateHydrated(fn (Set $set) => $set('percentage', $this->percentage)),
                    ])
                    ->columns(2),
            ])
            ->action(function (Set $set, array $data) {
                $calculatedAmount = MoneyHelpers::percentageOf($data['amount'] ?? 0, $data['percentage'] ?? 0);

                /** @var Field $component */
                $component = $this->getComponent();
                $set($component->getName(), $calculatedAmount);
            })
            ->modalHeading(__('filament-infrastructure::actions.percentage_calculator_modal.heading'));
    }

    /**
     * Default action name.
     */
    public static function getDefaultName(): ?string
    {
        return 'percentage_calculator_modal';
    }

    /**
     * Set the default amount dynamically.
     */
    public function amount(string|int|float $value): static
    {
        $this->amount = MoneyHelpers::normalize($value);

        return $this;
    }

    /**
     * Set the default percentage dynamically.
     */
    public function percentage(string|int|float $value): static
    {
        $this->percentage = MoneyHelpers::normalize($value);

        return $this;
    }
}
