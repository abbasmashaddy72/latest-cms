<?php

declare(strict_types=1);

namespace Modules\Base\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Modules\Base\Contracts\IndexedCredentials;

class UniqueEncryptedRule implements ValidationRule
{
    protected string $modelClass;

    protected string $column;

    protected ?Model $ignorable;

    protected string $displayColumn;

    /**
     * @param string $modelClass The model class to query against
     * @param string $column The column to check uniqueness on
     * @param Model|null $ignorable A model to ignore during uniqueness check
     * @param string|null $displayColumn Optional column to display in error message (default: 'name')
     */
    public function __construct(string $modelClass, string $column, ?Model $ignorable = null, ?string $displayColumn = 'name')
    {
        $this->modelClass = $modelClass;
        $this->column = $column;
        $this->ignorable = $ignorable;
        $this->displayColumn = $displayColumn ?? 'name';
    }

    /**
     * Run the validation rule.
     *
     * Validates whether a given value is unique within an encrypted column,
     * considering a potential record to ignore.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! (bool) ($value ?? null)) {
            return;
        }

        if (! is_subclass_of($this->modelClass, Model::class)) {
            throw new InvalidArgumentException("The class {$this->modelClass} is not a valid Eloquent model.");
        }
        $query = $this->modelClass::query()->when($this->ignorable, fn ($q) => $q->whereKeyNot($this->ignorable->getKey()));

        if (in_array(SoftDeletes::class, class_uses_recursive($this->modelClass), true)) {
            $query->withTrashed();
        }
        $model = new $this->modelClass;
        $index = $model instanceof IndexedCredentials ? $model->credentialIndex($this->column, $value) : null;
        $matched = $index !== null ? $query->where($index[0], $index[1])->first() : $query->cursor()
            ->first(fn ($row) => $row->{$this->column} === $value);

        if ($matched) {
            $formattedAttribute = Str::of($attribute)
                ->afterLast('.')
                ->replace('_', ' ')
                ->lcfirst();
            $params = [
                'attribute' => (string) $formattedAttribute,
                'existing' => $matched->{$this->displayColumn} ?? null,
            ];
            $fail(__('base::messages.rules.unique_encrypted', $params));
        }
    }
}
