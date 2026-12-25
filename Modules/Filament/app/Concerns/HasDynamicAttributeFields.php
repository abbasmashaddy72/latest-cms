<?php

declare(strict_types=1);

namespace Modules\Filament\Concerns;

use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Modules\Base\Enums\AttributeTypeEnum;
use Modules\Base\Models\DynamicAttribute;

trait HasDynamicAttributeFields
{
    /**
     * Build the Fieldset component for dynamic attributes.
     */
    public static function createFieldSetComponent(string $attributableType, string $attributableId): array
    {
        return [
            Fieldset::make('attributes')
                ->label(__('filament-infrastructure::labels.fieldsets.attributes.title'))
                ->relationship('attributeValues')
                ->reactive()
                ->schema(fn (Get $get) => $get($attributableId) ? self::generateDynamicFields(self::fetchDynamicAttributes($attributableType, $get($attributableId))) : [])
                ->visible(fn (Get $get) => $get($attributableId) && self::fetchDynamicAttributes($attributableType, $get($attributableId))
                    ->isNotEmpty())
                ->columns(2),
        ];
    }

    /**
     * Build attribute form builder for dynamic attributes.
     */
    public static function buildAttributeForm(): Repeater
    {
        return Repeater::make('attributes')
            ->label(__('filament-infrastructure::labels.repeaters.attributes.title'))
            ->relationship('attributes')
            ->orderColumn('display_order')
            ->schema([
                ToggleButtons::make('is_required')
                    ->label(__('filament-infrastructure::labels.is_required'))
                    ->boolean()
                    ->grouped()
                    ->required()
                    ->default(false),
                ToggleButtons::make('is_repeater')
                    ->label(__('filament-infrastructure::labels.is_repeater'))
                    ->boolean()
                    ->grouped()
                    ->required()
                    ->default(false),
                Select::make('type')
                    ->label(__('filament-infrastructure::labels.type'))
                    ->reactive()
                    ->required()
                    ->options(collect(AttributeTypeEnum::cases())
                        ->mapWithKeys(fn (AttributeTypeEnum $type): array => [$type->value => $type->getLabel()])
                        ->all()),
                TextInput::make('name')
                    ->label(__('filament-infrastructure::labels.name'))
                    ->required(),
                Repeater::make('options')
                    ->label(__('filament-infrastructure::labels.repeaters.options.title'))
                    ->simple(TextInput::make('options')
                        ->label(__('filament-infrastructure::labels.repeaters.options.title'))
                        ->required())
                    ->addActionLabel(__('filament-infrastructure::labels.repeaters.options.add'))
                    ->visible(fn (Get $get) => in_array($get('type'), [
                        'select',
                        'radio',
                    ]))
                    ->required(fn (Get $get) => in_array($get('type'), [
                        'select',
                        'radio',
                    ])),
            ])->collapsible()
            ->collapsed()
            ->itemLabel(fn (array $state): ?string => isset($state['type'], $state['name']) && is_string($state['type']) ? AttributeTypeEnum::tryFrom($state['type'])
                ?->getLabel() . ': ' . $state['name'] : null)
            ->defaultItems(0)
            ->columns([
                'default' => 1,
                'md' => 2,
                'xl' => 3,
            ])
            ->addActionLabel(__('filament-infrastructure::labels.repeaters.attributes.add'))
            ->columnSpanFull();
    }

    /**
     * Fetch dynamic attributes for the attributable model.
     */
    private static function fetchDynamicAttributes(string $attributableType, int|string $attributableId): Collection
    {
        return DynamicAttribute::where('attributable_type', $attributableType)
            ->where('attributable_id', $attributableId)
            ->orderBy('display_order')
            ->get();
    }

    /**
     * Dynamically generate form fields based on attributes.
     */
    private static function generateDynamicFields(Collection $attributes): array
    {
        $fields = [];
        $repeaterFields = [];

        foreach ($attributes as $attribute) {
            $fieldComponent = self::createFieldComponent($attribute);

            if ($attribute->is_repeater && $fieldComponent) {
                $repeaterFields[] = $fieldComponent;
            } else {
                $fields[] = $fieldComponent;
            }
        }

        if (! (bool) $repeaterFields) {
            return $fields;
        }
        $fields[] = Repeater::make('attributes.repeater_fields')
            ->label(__('filament-infrastructure::labels.repeaters.repeater_fields.title'))
            ->schema($repeaterFields)
            ->minItems(1)
            ->addActionLabel(__('filament-infrastructure::labels.repeaters.repeater_fields.add'))
            ->columns(2);

        return $fields;
    }

    /**
     * Create field component based on the attribute type.
     */
    private static function createFieldComponent($attribute)
    {
        $fieldName = 'attributes.' . Str::slug($attribute->name);
        $baseField = fn ($component) => $component->label($attribute->name)
            ->required($attribute->is_required);

        switch ($attribute->type) {
            case AttributeTypeEnum::Text:
                return $baseField(TextInput::make($fieldName));

            case AttributeTypeEnum::Number:
                return $baseField(TextInput::make($fieldName)->numeric());

            case AttributeTypeEnum::Date:
                return $baseField(DatePicker::make($fieldName));

            case AttributeTypeEnum::DateTime:
                return $baseField(DateTimePicker::make($fieldName));

            case AttributeTypeEnum::Select:
                return $baseField(Select::make($fieldName)->options($attribute->options));

            case AttributeTypeEnum::Radio:
                return $baseField(Radio::make($fieldName)->options($attribute->options));

            case AttributeTypeEnum::Checkbox:
                return $baseField(Checkbox::make($fieldName));

            case AttributeTypeEnum::TextArea:
                return $baseField(Textarea::make($fieldName));

            default:
                return null;
        }
    }
}
