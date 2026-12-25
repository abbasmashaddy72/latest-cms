<?php

declare(strict_types=1);

namespace Modules\Filament\Settings;

use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Base\Settings\SettingDefinition;

class SettingsFieldFactory
{
    private array $overrides = [];

    public function override(string $settingsClass, string $key, callable $factory): void
    {
        $this->overrides[$settingsClass][$key] = $factory;
    }

    public function normalizeState(string $class, array $state, string $path): array
    {
        foreach ($class::properties() as $key => $property) {
            if (! array_key_exists($key, $state) || $state[$key] !== null || $property->getType()
                ?->allowsNull() || $class::definition($key)->secret) {
                continue;
            }
            $state[$key] = match ($class::propertyType($key)) {
                'string' => '',
                'array', 'json' => [],
                default => throw ValidationException::withMessages([$path . '.' . $key => __('validation.required', ['attribute' => $class::definition($key)->label ?? $key])]),
            };
        }

        return $state;
    }

    public function fields(string $class): array
    {
        $fields = [];

        foreach (array_keys($class::properties()) as $key) {
            $definition = $class::definition($key);
            $type = $class::propertyType($key);
            $options = $type === 'enum' ? $this->enumOptions($class, $key) : $definition->options;
            $field = $this->makeField($class, $key, $type, $definition, $options);
            $this->configureField($field, $type, $definition, $key);
            $fields[] = $field;
        }

        return $fields;
    }

    private function enumOptions(string $class, string $key): array
    {
        $options = [];

        foreach ($class::propertyClass($key)::cases() as $case) {
            $options[$case instanceof BackedEnum ? $case->value : $case->name] = method_exists($case, 'getLabel') ? $case->getLabel() : $case->name;
        }

        return $options;
    }

    private function makeField(string $class, string $key, string $type, SettingDefinition $definition, array $options): Field
    {
        if (isset($this->overrides[$class][$key])) {
            return ($this->overrides[$class][$key])($key, $definition);
        }

        return match (true) {
            $type === 'boolean' => Toggle::make($key),
            $type === 'date' => DatePicker::make($key),
            $type === 'datetime' => DateTimePicker::make($key),
            $options !== [] && count($options) <= 4 => ToggleButtons::make($key)
                ->options($options)
                ->inline(),
            $options !== [] => Select::make($key)->options($options),
            $type === 'array' => TagsInput::make($key),
            $type === 'json' => KeyValue::make($key),
            default => TextInput::make($key),
        };
    }

    private function configureField(Field $field, string $type, SettingDefinition $definition, string $key): void
    {
        $field->label($definition->label ?? Str::headline($key))
            ->required($definition->required)
            ->helperText($definition->description)
            ->rules($definition->rules);

        if (! $field instanceof TextInput) {
            return;
        }

        $this->configureTextInput($field, $type, $definition);
    }

    private function configureTextInput(TextInput $field, string $type, SettingDefinition $definition): void
    {
        if (in_array($type, ['integer', 'float', 'decimal'], true)) {
            $field->numeric();

            if ($type === 'integer') {
                $field->integer();
            }

            if ($definition->minimum !== null) {
                $field->minValue($definition->minimum);
            }

            if ($definition->maximum !== null) {
                $field->maxValue($definition->maximum);
            }
        }

        // String limits apply to the input as well as to Settings::validatedValues().
        // Without a form rule, the backend's ValidationException loses the
        // named rule when mapped to the Livewire form error bag.
        if (! in_array($type, ['integer', 'float', 'decimal'], true) && $definition->maximum !== null) {
            $field->maxLength((int) $definition->maximum);
        }

        if ($definition->suffix) {
            $field->suffix($definition->suffix);
        }

        if ($definition->secret) {
            $field->password()
                ->autocomplete('new-password')
                ->helperText(__('filament-infrastructure::messages.settings.secret_hint'));
        }
    }
}
