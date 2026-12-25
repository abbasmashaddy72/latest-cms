<?php

declare(strict_types=1);

namespace Modules\Security\Tests\Feature;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ForbiddenPageEnvironmentTest extends TestCase
{
    public function test_local_forbidden_page_keeps_diagnostics_private_and_advises_contacting_an_administrator(): void
    {
        app()->detectEnvironment(static fn (): string => 'local');
        $response = app(ExceptionHandler::class)->render(
            Request::create('/__tests/forbidden-local'),
            new HttpException(403, 'test permission denial'),
        );

        self::assertSame(403, $response->getStatusCode());
        self::assertStringNotContainsString('Local authorization diagnostics', (string) $response->getContent());
        self::assertStringNotContainsString('test permission denial', (string) $response->getContent());
        self::assertStringContainsString('Ask your administrator to grant access', (string) $response->getContent());
    }

    public function test_production_forbidden_page_keeps_the_safe_user_facing_design(): void
    {
        app()->detectEnvironment(static fn (): string => 'production');
        $response = app(ExceptionHandler::class)->render(
            Request::create('/__tests/forbidden-production'),
            new HttpException(403, 'private diagnostic detail'),
        );

        self::assertSame(403, $response->getStatusCode());
        self::assertStringContainsString('You don’t have access to this action', (string) $response->getContent());
        self::assertStringContainsString('Ask your administrator to grant access', (string) $response->getContent());
        self::assertStringNotContainsString('Local authorization diagnostics', (string) $response->getContent());
        self::assertStringNotContainsString('private diagnostic detail', (string) $response->getContent());
    }

    public function test_json_forbidden_response_does_not_disclose_local_diagnostics(): void
    {
        app()->detectEnvironment(static fn (): string => 'local');
        $request = Request::create('/__tests/forbidden-json', server: ['HTTP_ACCEPT' => 'application/json']);
        $response = app(ExceptionHandler::class)->render($request, new HttpException(403, 'private diagnostic detail'));
        $payload = json_decode((string) $response->getContent(), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame(403, $response->getStatusCode());
        self::assertSame('permission_denied', $payload['code']);
        self::assertArrayNotHasKey('authorization_debug', $payload);
        self::assertArrayNotHasKey('source', $payload);
        self::assertStringNotContainsString('private diagnostic detail', $payload['message']);
    }
}
