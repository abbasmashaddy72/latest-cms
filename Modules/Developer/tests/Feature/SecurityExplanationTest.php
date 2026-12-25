<?php

declare(strict_types=1);

namespace Modules\Developer\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Livewire\Livewire;
use Modules\Developer\Services\SecurityExplanation;
use Modules\IAM\Models\CentralUser;
use Modules\Security\Services\SecurityRecorder;
use Spatie\Permission\Models\Permission;
use Tests\Support\TestRecordSeeder;
use Tests\TestCase;

class SecurityExplanationTest extends TestCase
{
    public function test_guarded_explanation_uses_sanitized_findings_and_missing_ai_is_truthful(): void
    {
        config(['activitylog.enabled' => false]);
        self::assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $actor = TestRecordSeeder::create(CentralUser::class, []);

        foreach ([
            'view_security_findings',
            'analyze_security_findings',
        ] as $name) {
            $actor->givePermissionTo(Permission::findOrCreate($name, 'web'));
        }
        $this->actingAs($actor, 'web');
        $finding = app(SecurityRecorder::class)->record('authentication.failed', ['token' => 'PRIVATE']);
        $explanation = app(SecurityExplanation::class)->explain($finding->id);
        self::assertArrayHasKey('verification_steps', $explanation);
        self::assertStringNotContainsString('PRIVATE', json_encode($explanation));
        self::assertSame('unavailable', app(SecurityExplanation::class)->analyze($finding->id)['status']);
        $component = Livewire::test(\Modules\Developer\Livewire\SecurityExplanation::class, ['findingId' => $finding->id])->assertOk()->assertSee('Explain security issue');
        $actor->revokePermissionTo('view_security_findings');
        $component->call('$refresh')->assertForbidden();
    }
}
