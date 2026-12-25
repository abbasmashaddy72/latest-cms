<?php

declare(strict_types=1);

namespace Modules\Developer\Tests\Feature;

use Modules\Developer\Services\NativeAcceptanceRunner;
use RuntimeException;
use Tests\TestCase;

class NativeAcceptanceSafetyTest extends TestCase
{
    public function test_production_cannot_start_native_acceptance(): void
    {
        $this->app['env'] = 'production';

        try {
            $this->expectException(RuntimeException::class);
            app(NativeAcceptanceRunner::class)->run();
        } finally {
            $this->app['env'] = 'testing';
        }
    }

    public function test_tenant_context_cannot_start_native_acceptance(): void
    {
        $state = tenancy();
        $state->initialized = true;

        try {
            $this->expectException(RuntimeException::class);
            app(NativeAcceptanceRunner::class)->run();
        } finally {
            $state->initialized = false;
        }
    }
}
