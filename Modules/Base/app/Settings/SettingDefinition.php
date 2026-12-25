<?php

declare(strict_types=1);

namespace Modules\Base\Settings;

class SettingDefinition
{
    public ?string $label = null;

    public ?string $description = null;

    public ?string $type = null;

    public ?string $suffix = null;

    public bool $required = false;

    public bool $secret = false;

    public int|float|null $minimum = null;

    public int|float|null $maximum = null;

    public array $options = [];

    public array $rules = [];

    private function __construct(public readonly string $key) {}

    public static function make(string $key): self
    {
        return new self($key);
    }

    public function label(string $label): self
    {
        $this->label = $label;

        return $this;
    }

    public function description(string $description): self
    {
        $this->description = $description;

        return $this;
    }

    public function type(string $type): self
    {
        $this->type = $type;

        return $this;
    }

    public function required(bool $condition = true): self
    {
        $this->required = $condition;

        return $this;
    }

    public function secret(bool $condition = true): self
    {
        $this->secret = $condition;

        return $this;
    }

    public function min(int|float $value): self
    {
        $this->minimum = $value;

        return $this;
    }

    public function max(int|float $value): self
    {
        $this->maximum = $value;

        return $this;
    }

    public function suffix(string $suffix): self
    {
        $this->suffix = $suffix;

        return $this;
    }

    public function options(array $options): self
    {
        $this->options = $options;

        return $this;
    }

    public function rules(array $rules): self
    {
        $this->rules = $rules;

        return $this;
    }
}
