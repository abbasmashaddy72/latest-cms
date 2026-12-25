<?php

declare(strict_types=1);

namespace Modules\Security\Tests\Feature;

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class ServerCsrfRuntimeTest extends TestCase
{
    public static function invalidTokens(): iterable
    {
        yield 'missing token' => [null];

        yield 'wrong token' => ['invalid-token'];

        yield 'expired session' => ['previous-session'];
    }

    public function test_current_session_token_is_accepted_by_real_csrf_middleware(): void
    {
        $session = app('session')->driver();
        $session->start();
        $request = Request::create(config('app.url'), 'POST', ['_token' => $session->token()]);
        $request->setLaravelSession($session);
        $response = $this->middleware()
            ->handle($request, static fn (): Response => new Response('accepted'));
        self::assertSame('accepted', $response->getContent());
    }

    #[DataProvider('invalidTokens')]
    public function test_invalid_missing_and_rotated_session_tokens_are_rejected(?string $token): void
    {
        $session = app('session')->driver();
        $session->start();
        $oldToken = $session->token();
        $session->regenerateToken();
        $request = Request::create(config('app.url'), 'POST', ['_token' => $token === 'previous-session' ? $oldToken : $token]);
        $request->setLaravelSession($session);
        $this->expectException(TokenMismatchException::class);
        $this->middleware()
            ->handle($request, static fn (): Response => new Response('must not execute'));
    }

    private function middleware(): ValidateCsrfToken
    {
        return new class($this->app, $this->app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        };
    }
}
