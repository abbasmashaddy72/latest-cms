<?php

declare(strict_types=1);

namespace Modules\Base\Models\Concerns;

use Modules\Base\Contracts\TenantIdentifier;

trait CapturesAuthorizationContext
{
    private ?string $authorizationContextId = null;

    public static function bootCapturesAuthorizationContext(): void
    {
        $capture = static function (self $record): void {
            $record->authorizationContextId = app(TenantIdentifier::class)->id();
        };
        static::retrieved($capture);
        static::created($capture);
    }

    public function authorizationContextId(): ?string
    {
        return $this->authorizationContextId;
    }
}
