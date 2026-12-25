<?php

declare(strict_types=1);

namespace Modules\IAM\Auth;

use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Modules\Base\Contracts\IndexedCredentials;
use Modules\IAM\Services\ExternalAccountSessions;
use Modules\InCore\Models\Customer;
use Modules\InCore\Models\SubAgent;
use Modules\Tenant\Services\ModuleManager;
use SensitiveParameter;

class IndexedEloquentUserProvider extends EloquentUserProvider
{
    public function retrieveByCredentials(array $credentials): ?Authenticatable
    {
        if (! $this->contextAvailable()) {
            return null;
        }
        $model = $this->createModel();

        if ($model instanceof IndexedCredentials) {
            foreach ($credentials as $attribute => $value) {
                if (! is_string($value) || str_contains($attribute, 'password')) {
                    continue;
                }
                $index = $model->credentialIndex($attribute, $value);

                if ($index !== null) {
                    unset($credentials[$attribute]);
                    $credentials[$index[0]] = $index[1];
                }
            }
        }

        return $this->eligible(parent::retrieveByCredentials($credentials));
    }

    public function retrieveById($identifier): ?Authenticatable
    {
        if (! $this->contextAvailable()) {
            return null;
        }

        return $this->eligible(parent::retrieveById($identifier));
    }

    public function retrieveByToken($identifier, #[SensitiveParameter] $token): ?Authenticatable
    {
        if (! $this->contextAvailable()) {
            return null;
        }
        $actor = $this->eligible(parent::retrieveByToken($identifier, $token));

        $guard = $this->externalGuard($actor);

        if ($guard !== null) {
            /** @var Customer|SubAgent $actor */
            $saved = $actor->remember_authorization_hash;

            if (! is_string($saved) || ! hash_equals($saved, app(ExternalAccountSessions::class)->fingerprint($guard, $actor))) {
                return null;
            }
        }

        return $actor;
    }

    /**
     * @template T of Authenticatable&Model
     *
     * @param T|null $actor
     * @return T|null
     */
    private function eligible(?Authenticatable $actor): ?Authenticatable
    {
        $guard = $this->externalGuard($actor);

        if ($guard !== null) {
            if (! $actor instanceof Model || ! method_exists($actor, 'authorizationContextId')
                || ! tenancy()->initialized || ! tenant()?->is_active || ! $actor->getAttribute('is_active')
                || $actor->authorizationContextId() !== (string) tenant('id')
                || collect(config('auth.guards.' . $guard . '.required_modules', []))->contains(fn (string $module): bool => ! app(ModuleManager::class)->isAvailable($module))) {
                return null;
            }
        }

        return $actor;
    }

    private function contextAvailable(): bool
    {
        return $this->externalGuard($this->createModel()) === null || tenancy()->initialized;
    }

    private function externalGuard(?Authenticatable $actor): ?string
    {
        if (! $actor) {
            return null;
        }

        foreach (ExternalAccountSessions::GUARDS as $guard) {
            $provider = config('auth.guards.' . $guard . '.provider');

            if ($actor::class === config('auth.providers.' . $provider . '.model')) {
                return $guard;
            }
        }

        return null;
    }
}
