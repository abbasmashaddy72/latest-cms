<?php

declare(strict_types=1);

namespace Modules\Base\Settings;

use DateTimeInterface;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use LogicException;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionProperty;

abstract class Settings
{
    protected SettingsContext $context;

    private static array $propertyCache = [];

    public function __construct(protected SettingsRepository $repository, protected SettingsContextResolver $resolver, protected SettingCodec $codec)
    {
        $this->context = $resolver->resolve(static::scope());
        $properties = static::properties();
        $definitions = null;

        foreach ($repository->load($this->context, static::group()) as $key => $row) {
            if (! isset($properties[$key])) {
                continue;
            }
            $definitions ??= static::definitionMap();
            $definition = $definitions[$key] ?? static::defaultDefinition($key);
            $type = static::typeFor($key, $definition);

            if ($row['type'] !== $type && $row['type'] !== 'json') {
                throw new LogicException('Stored setting type differs from its definition: ' . $key);
            }
            $value = $row['value'];

            if ($definition->secret) {
                $value = $repository->decrypt(json_decode($value, true, 512, JSON_THROW_ON_ERROR));
            }
            $this->{$key} = $codec->decode($value, $type, static::propertyClass($key));
        }
    }

    public static function scope(): SettingsScope
    {
        return SettingsScope::Both;
    }

    public static function definitions(): array
    {
        return [];
    }

    public static function properties(): array
    {
        if (isset(self::$propertyCache[static::class])) {
            return self::$propertyCache[static::class];
        }
        $result = [];

        foreach ((new ReflectionClass(static::class))
            ->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            if (! $property->isStatic()) {
                $result[$property->name] = $property;
            }
        }

        return self::$propertyCache[static::class] = $result;
    }

    public static function definition(string $key): SettingDefinition
    {
        foreach (static::definitions() as $definition) {
            if ($definition->key === $key) {
                return $definition;
            }
        }

        return static::defaultDefinition($key);
    }

    public static function propertyClass(string $key): ?string
    {
        $type = static::properties()[$key]->getType();

        return $type instanceof ReflectionNamedType && ! $type->isBuiltin() ? $type->getName() : null;
    }

    public static function propertyType(string $key): string
    {
        return static::typeFor($key, static::definition($key));
    }

    abstract public static function group(): string;

    public function fill(array $values): static
    {
        $this->assertContext();
        $definitions = static::definitionMap();

        foreach (static::properties() as $key => $property) {
            if (! array_key_exists($key, $values)) {
                continue;
            }
            $definition = $definitions[$key] ?? static::defaultDefinition($key);
            $value = $values[$key];

            if ($definition->secret && ($value === '' || $value === null)) {
                continue;
            }
            $type = static::typeFor($key, $definition);
            if ($value === null && ! $property->getType()?->allowsNull()) {
                $value = match ($type) {
                    'string' => '',
                    'array' => [],
                    'boolean' => false,
                    default => $value,
                };
            }
            $this->{$key} = $this->codec->decode($this->codec->encode($value, $type), $type, static::propertyClass($key));
        }

        return $this;
    }

    public function toArray(bool $includeSecrets = false): array
    {
        return $this->serializeValues($includeSecrets, static::definitionMap());
    }

    public function save(): void
    {
        $this->assertContext();
        $this->repository->save($this->context, static::group(), $this->validatedValues());
    }

    protected function validatedValues(): array
    {
        $definitions = static::definitionMap();
        $data = $this->serializeValues(true, $definitions);
        $rules = [];
        $values = [];

        foreach (static::properties() as $key => $property) {
            $value = $data[$key] ?? null;
            $definition = $definitions[$key] ?? static::defaultDefinition($key);
            $type = static::typeFor($key, $definition);
            $rules[$key] = [
                $definition->required ? 'required' : 'nullable',
                ...$definition->rules,
            ];

            if (in_array($type, [
                'integer',
                'float',
                'decimal',
            ], true)) {
                $rules[$key][] = 'numeric';
            }

            if ($definition->minimum !== null) {
                $rules[$key][] = 'min:' . $definition->minimum;
            }

            if ($definition->maximum !== null) {
                $rules[$key][] = 'max:' . $definition->maximum;
            }

            if ($definition->options) {
                $rules[$key][] = Rule::in(array_keys($definition->options));
            }

            if (! array_key_exists($key, $data)) {
                continue;
            }
            $this->codec->decode($this->codec->encode($value, $type), $type, static::propertyClass($key));
            $encoded = $this->codec->encode($value, $type);
            $values[$key] = [
                'value' => $definition->secret ? json_encode($this->repository->encrypt($encoded), JSON_THROW_ON_ERROR) : $encoded,
                'type' => $type,
            ];
        }
        Validator::make($data, $rules)->validate();

        return $values;
    }

    protected function assertContext(): void
    {
        if ($this->resolver->resolve(static::scope()) != $this->context) {
            throw new LogicException('Settings cannot be reused across tenant contexts. Resolve a new instance.');
        }
    }

    private static function typeFor(string $key, SettingDefinition $definition): string
    {
        if ($definition->type) {
            return $definition->type;
        }
        $class = static::propertyClass($key);

        if ($class && enum_exists($class)) {
            return 'enum';
        }

        if ($class && is_a($class, DateTimeInterface::class, true)) {
            return 'datetime';
        }
        $name = static::properties()[$key]->getType()
            ?->getName() ?? 'json';

        return match ($name) {
            'int' => 'integer',
            'bool' => 'boolean',
            default => $name,
        };
    }

    /** @return array<string, SettingDefinition> */
    private static function definitionMap(): array
    {
        $definitions = [];
        foreach (static::definitions() as $definition) {
            $definitions[$definition->key] ??= $definition;
        }

        return $definitions;
    }

    private static function defaultDefinition(string $key): SettingDefinition
    {
        return SettingDefinition::make($key)->label(Str::headline($key));
    }

    /** @param array<string, SettingDefinition> $definitions */
    private function serializeValues(bool $includeSecrets, array $definitions): array
    {
        $result = [];

        foreach (static::properties() as $key => $property) {
            if (! $property->isInitialized($this)) {
                continue;
            }
            $value = $property->getValue($this);
            $definition = $definitions[$key] ?? static::defaultDefinition($key);
            $result[$key] = $definition->secret && ! $includeSecrets ? null : json_decode($this->codec->encode($value, static::typeFor($key, $definition)), true, 512, JSON_THROW_ON_ERROR);
        }

        return $result;
    }
}
