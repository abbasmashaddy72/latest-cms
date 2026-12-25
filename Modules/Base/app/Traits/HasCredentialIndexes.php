<?php

declare(strict_types=1);

namespace Modules\Base\Traits;

use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;
use LogicException;

trait HasCredentialIndexes
{
    /** @return array{0: string, 1: ?string}|null */
    public function credentialIndex(string $attribute, mixed $value): ?array
    {
        $column = $this->indexedCredentials()[$attribute] ?? null;

        if ($column === null) {
            return null;
        }

        if ($value === null || trim((string) $value) === '') {
            return [
                $column,
                null,
            ];
        }
        $configuredKey = config('base.identity_hash_key');
        $key = (string) (($configuredKey ? $configuredKey : config('app.key')));

        if ($key === '') {
            throw new LogicException('Configure an identity hash key before storing indexed credentials.');
        }
        $value = mb_strtolower(trim((string) $value));

        if (str_contains($attribute, 'number')) {
            $value = preg_replace('/[\s()-]+/', '', $value);
        }

        return [
            $column,
            hash_hmac('sha256', static::class . ':' . $attribute . ':' . $value, $key),
        ];
    }

    public function scopeWhereCredential(Builder $query, string $attribute, string $value): Builder
    {
        $index = $this->credentialIndex($attribute, $value);

        if ($index === null) {
            throw new InvalidArgumentException('The credential is not indexed by this model.');
        }

        return $query->where($index[0], $index[1]);
    }

    protected static function bootHasCredentialIndexes(): void
    {
        static::saving(function ($model): void {
            foreach ($model->indexedCredentials() as $attribute => $column) {
                if (! array_key_exists($attribute, $model->getAttributes())) {
                    // Omitted nullable credentials are empty on creation. An
                    // existing partial projection must preserve the stored index.
                    if (! $model->exists) {
                        $model->setAttribute($column, null);
                    }

                    continue;
                }
                $model->setAttribute($column, $model->credentialIndex($attribute, $model->getAttribute($attribute))[1]);
            }
        });
    }

    /** @return array<string, string> */
    abstract protected function indexedCredentials(): array;
}
