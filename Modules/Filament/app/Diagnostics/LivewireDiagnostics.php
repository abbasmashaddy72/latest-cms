<?php

declare(strict_types=1);

namespace Modules\Filament\Diagnostics;

use Filament\Resources\Pages\Page;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Context;
use Livewire\Component;
use Livewire\Livewire;
use Modules\Base\Diagnostics\DiagnosticPolicy;
use Modules\Base\Diagnostics\Diagnostics;
use Throwable;
use WeakMap;

/** Observe Livewire's hooks without replacing component or action callbacks. */
final class LivewireDiagnostics
{
    private ?WeakMap $components = null;

    private ?WeakMap $actions = null;

    public static function register(): void
    {
        Livewire::listen('mount', function (Component $component) {
            app(self::class)->start($component);

            return function ($html) use ($component) {
                app(self::class)->finish($component);

                return $html;
            };
        });
        Livewire::listen('hydrate', function (Component $component): void {
            $attributes = request()->attributes;
            $components = $attributes->get('diagnostics_livewire_components');
            if (is_array($components) && count($components) < 8) {
                $components[$component::class] = true;
                $attributes->set('diagnostics_livewire_components', $components);
            }

            app(self::class)->start($component);
        });
        Livewire::listen('dehydrate', function (Component $component, $context): void {
            app(self::class)->finish($component);
            $module = Diagnostics::moduleFor($component::class);
            $policy = app(DiagnosticPolicy::class);

            if ($policy->browser($module, 'livewire', 'livewire.response') || $policy->browser($module, 'livewire', 'livewire.failed')) {
                $context->addEffect('insure360Diagnostics', ['module' => $module, 'request_id' => Context::get('request_id')]);
            }
        });
        Livewire::listen('call', function (Component $component, string $method) {
            $start = hrtime(true);
            $module = Diagnostics::moduleFor($component::class);
            app(self::class)->actions ??= new WeakMap;
            app(self::class)->actions[$component] = $method;
            Diagnostics::record($module, 'actions', 'action.started', fn (): array => [
                'component' => $component::class,
                'action' => $method,
                'result' => 'started',
            ]);

            return function ($result) use ($component, $method, $module, $start) {
                unset(app(self::class)->actions[$component]);
                Diagnostics::record($module, 'actions', 'action.completed', fn (): array => [
                    'component' => $component::class,
                    'action' => $method,
                    'result' => 'completed',
                    'duration_ms' => round((hrtime(true) - $start) / 1000000, 2),
                ]);

                return $result;
            };
        });
        Livewire::listen('exception', function (Component $component, Throwable $exception): void {
            $instance = app(self::class);

            if (isset($instance->actions[$component])) {
                $method = $instance->actions[$component];
                unset($instance->actions[$component]);
                Diagnostics::record(Diagnostics::moduleFor($component::class), 'actions', 'action.failed', fn (): array => [
                    'component' => $component::class,
                    'action' => $method,
                    'exception_class' => $exception::class,
                    'result' => 'failed',
                ], 'notice');
            }
            $instance->finish($component, $exception);
        });
    }

    public function start(Component $component): void
    {
        $this->components ??= new WeakMap;
        $module = Diagnostics::moduleFor($component::class);
        $previous = Context::get('diagnostics_component_module');
        Context::add('diagnostics_component_module', $module);
        $this->components[$component] = ['start' => hrtime(true), 'previous' => $previous];
        Diagnostics::record($module, 'livewire', 'component.started', fn (): array => ['component' => $component::class, 'result' => 'started']);
        $category = $this->category($component);

        if ($category !== null) {
            Diagnostics::record($module, $category, 'component.started', fn (): array => ['component' => $component::class, 'result' => 'started']);
        }
    }

    public function finish(Component $component, ?Throwable $exception = null): void
    {
        if (! isset($this->components[$component])) {
            return;
        }
        $entry = $this->components[$component];
        unset($this->components[$component]);
        $module = Diagnostics::moduleFor($component::class);
        $result = $exception === null ? 'completed' : 'failed';
        $severity = $exception === null ? 'debug' : 'notice';
        $details = fn (): array => [
            'component' => $component::class,
            'duration_ms' => round((hrtime(true) - $entry['start']) / 1000000, 2),
            'result' => $result,
            'exception_class' => $exception === null ? null : $exception::class,
        ];
        Diagnostics::record($module, 'livewire', 'component.' . $result, $details, $severity);
        $category = $this->category($component);

        if ($category !== null) {
            Diagnostics::record($module, $category, 'component.' . $result, $details, $severity);
        }
        $entry['previous'] === null ? Context::forget('diagnostics_component_module') : Context::add('diagnostics_component_module', $entry['previous']);
    }

    private function category(Component $component): ?string
    {
        return match (true) {
            $component instanceof Page => 'resources',
            $component instanceof Widget => 'widgets',
            default => null,
        };
    }
}
