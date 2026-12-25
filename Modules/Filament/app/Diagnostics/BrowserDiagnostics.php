<?php

declare(strict_types=1);

namespace Modules\Filament\Diagnostics;

use Modules\Base\Diagnostics\DiagnosticPolicy;
use Modules\Base\Diagnostics\Diagnostics;

final readonly class BrowserDiagnostics
{
    public function __construct(private DiagnosticPolicy $policy) {}

    public function configuration(): array
    {
        if (config('diagnostics.browser.enabled', false) !== true) {
            return [
                'active' => false,
                'module' => Diagnostics::currentModule(),
                'modules' => [],
                'maxEvents' => 0,
            ];
        }
        $features = [
            'javascript' => ['browser.error', 'browser.promise_rejected'],
            'alpine' => ['alpine.initialized', 'alpine.expression_failed'],
            'livewire' => ['livewire.response', 'livewire.failed'],
            'requests' => ['browser.request_completed', 'browser.request_failed'],
        ];
        $modules = [];
        $active = false;

        foreach ((array) config('diagnostics.modules', []) as $module => $definition) {
            foreach ($features as $feature => $nativeEvents) {
                $category = (array) ($definition['categories']['frontend'][$feature] ?? []);
                $events = array_unique([...$nativeEvents, ...array_keys((array) ($category['events'] ?? []))]);
                $enabled = $this->policy->browser($module, $feature);
                $entry = [
                    'enabled' => $enabled,
                    'level' => $this->policy->level($module, 'frontend.' . $feature),
                    'events' => [],
                ];
                $active = $active || $enabled;

                foreach ($events as $event) {
                    $eventEnabled = $this->policy->browser($module, $feature, $event);
                    $entry['events'][$event] = [
                        'enabled' => $eventEnabled,
                        'level' => $this->policy->level($module, 'frontend.' . $feature, $event),
                    ];
                    $active = $active || $eventEnabled;
                }
                $modules[$module][$feature] = $entry;
            }
        }

        return [
            'active' => $active,
            'aliases' => (array) config('diagnostics.aliases', []),
            'modules' => $modules,
            'module' => Diagnostics::currentModule(),
            'request_id' => app()->bound('request') ? request()->attributes->get('request_id') : null,
            'panel' => app()->bound('request') ? request()->attributes->get('diagnostics_panel') : null,
            'maxEvents' => max(0, min(500, (int) config('diagnostics.browser.max_events', 50))),
        ];
    }
}
