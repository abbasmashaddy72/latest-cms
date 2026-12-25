<?php

declare(strict_types=1);

namespace Modules\Base\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Model;

class UniqueBlindIndex implements ValidationRule
{
    public function __construct(private string $model, private string $column, private Closure $hash, private ?Model $ignore = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $query = $this->model::query()->where($this->column, ($this->hash)((string) $value));

        if ($this->ignore) {
            $query->whereKeyNot($this->ignore->getKey());
        }

        if ($query->exists()) {
            $fail('validation.unique')->translate(['attribute' => $attribute]);
        }
    }
}
