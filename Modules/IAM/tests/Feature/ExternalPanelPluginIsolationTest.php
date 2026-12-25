<?php

declare(strict_types=1);

namespace Modules\IAM\Tests\Feature;

use Filament\Panel;
use Modules\IAM\Plugins\IAMPlugin;
use Tests\TestCase;

class ExternalPanelPluginIsolationTest extends TestCase
{
    public function test_iam_plugin_never_registers_shield_on_external_panels(): void
    {
        foreach (['customer', 'sub_agent'] as $guard) {
            $panel = Panel::make()
                ->id(str_replace('_', '-', $guard))
                ->authGuard($guard);

            (new IAMPlugin)->register($panel);

            self::assertSame([], $panel->getPlugins());
        }
    }

    public function test_shield_commands_skip_external_panels(): void
    {
        foreach (['customer', 'sub-agent'] as $panel) {
            $this->artisan('permissions:generate', [
                '--scope' => 'tenant',
                '--panel' => $panel,
            ])->assertSuccessful();

            $this->artisan('permissions:audit-access', [
                '--scope' => 'tenant',
                '--panel' => $panel,
                '--strict' => true,
            ])->assertSuccessful();
        }
    }
}
