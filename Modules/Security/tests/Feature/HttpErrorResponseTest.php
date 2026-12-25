<?php

declare(strict_types=1);

namespace Modules\Security\Tests\Feature;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Modules\Base\Tests\Concerns\TenantTestFixtures;
use Modules\Tenant\Exceptions\ModuleUnavailable;
use RuntimeException;
use Tests\TestCase;

class HttpErrorResponseTest extends TestCase
{
    use TenantTestFixtures;

    public function test_routes_and_negotiation_preserve_status_allow_header_and_request_reference(): void
    {
        Route::post('/_error-contract/post-only', fn () => response()->noContent());

        $this->get('/_error-contract/post-only')
            ->assertStatus(405)
            ->assertHeader('Allow', 'POST')
            ->assertSee('Request method unavailable');
        $this->post('/_error-contract/post-only')->assertNoContent();
        $this->get('/_error-contract/missing')->assertNotFound()->assertSee('Page or record unavailable');

        $missing = $this->get('/api/_error-contract/missing', ['Accept' => 'text/html'])->assertNotFound();
        $missing->assertJsonPath('request_id', $missing->headers->get('X-Request-ID'))
            ->assertHeader('Content-Type', 'application/json');
        self::assertNotEmpty($missing->headers->get('X-Request-ID'));
    }

    public function test_debug_responses_do_not_disclose_internal_failures_or_record_identity(): void
    {
        config(['app.debug' => true]);
        Route::get('/api/_error-contract/failure', function (): never {
            throw new RuntimeException('SQLSTATE confidential workspace password');
        });
        Route::get('/_error-contract/concealed', function (): never {
            throw (new AuthorizationException('restricted customer identity'))->asNotFound();
        });

        $this->get('/api/_error-contract/failure')
            ->assertInternalServerError()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonMissingPath('trace')
            ->assertJsonMissingPath('file')
            ->assertDontSee('SQLSTATE');
        $this->get('/_error-contract/concealed')->assertNotFound()->assertDontSee('restricted customer identity');
    }

    public function test_authentication_validation_csrf_and_entitlements_keep_distinct_contracts(): void
    {
        Route::get('/api/_error-contract/login-required', function (): never {
            throw new AuthenticationException;
        });
        Route::post('/api/_error-contract/validation', fn (Request $request) => $request->validate(['label' => 'required']));
        Route::post('/livewire-testing/expired', function (): never {
            throw new TokenMismatchException('private session detail');
        });
        Route::get('/api/_error-contract/module', function (): never {
            throw new ModuleUnavailable('private-module-key');
        });

        $this->get('/api/_error-contract/login-required')->assertUnauthorized()->assertJsonPath('message', __('http.statuses.401.1'));
        $this->post('/api/_error-contract/validation')->assertUnprocessable()->assertJsonValidationErrors('label');
        $this->post('/livewire-testing/expired', [], ['X-Livewire' => '1'])
            ->assertStatus(419)
            ->assertJsonPath('message', __('http.statuses.419.1'))
            ->assertDontSee('private session detail');
        $this->get('/api/_error-contract/module')
            ->assertForbidden()
            ->assertJsonPath('code', 'module_unavailable')
            ->assertDontSee('private-module-key');
    }

    public function test_platform_maintenance_preserves_retry_after_and_json_format(): void
    {
        $maintenance = $this->app->maintenanceMode();
        $maintenance->activate(['status' => 503, 'retry' => 90]);

        try {
            $this->get('/api/_error-contract/maintenance')
                ->assertServiceUnavailable()
                ->assertHeader('Retry-After', '90')
                ->assertJsonPath('code', 'maintenance')
                ->assertHeader('X-Request-ID');
            $this->get('/_error-contract/maintenance')->assertServiceUnavailable()->assertSee('Maintenance in progress');
        } finally {
            $maintenance->deactivate();
        }
    }

    public function test_rate_limit_preserves_retry_after_for_html_and_json(): void
    {
        Route::get('/_error-contract/throttled', fn () => response()->noContent())->middleware('throttle:1,1');
        $this->get('/_error-contract/throttled')->assertNoContent();
        $this->get('/_error-contract/throttled')
            ->assertTooManyRequests()
            ->assertHeader('Retry-After')
            ->assertSee('Too many requests');
        $this->getJson('/_error-contract/throttled')
            ->assertTooManyRequests()
            ->assertHeader('Retry-After')
            ->assertJsonPath('message', __('http.statuses.429.1'));
    }
}
