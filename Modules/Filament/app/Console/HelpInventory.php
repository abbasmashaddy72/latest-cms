<?php

declare(strict_types=1);

namespace Modules\Filament\Console;

use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Filament\Widgets\Widget;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Modules\Base\Contracts\ResourcePermissionNames;
use Modules\Base\Modules\ModuleRegistry;
use Modules\Filament\Help\PageHelpRegistry;
use ReflectionClass;

class HelpInventory extends Command
{
    protected $signature = 'help:inventory {--json : Emit the complete panel/class/operation inventory as JSON} {--strict : Fail if a registered surface lacks approved help}';

    protected $description = 'Validate module-owned UX manifests and report contextual help coverage without executing pages or business actions';

    public function handle(PageHelpRegistry $help, ModuleRegistry $modules): int
    {
        $topics = $help->catalogue();
        $rows = [];
        $errors = [];
        $add = function (string $class, string $panel, string $kind, string $origin, bool $declaredOnly = false) use (&$rows, $topics): void {
            $topic = collect($topics)->first(fn (array $topic): bool => $topic['class'] === $class && in_array($panel, $topic['panels'], true));
            $key = $panel . ':' . $class;
            $reason = ! isset(Filament::getPanels()[$panel]) ? 'Panel identifier is not registered in this runtime.' : null;

            if ($declaredOnly && $kind !== 'widget' && ! isset($rows[$key])) {
                $reason ??= 'Declared component has no registered page/resource in this panel.';
            }

            if (class_exists($class) && (new ReflectionClass($class))->isAbstract()) {
                $reason = 'Abstract component base; not an executable page/widget.';
            }
            $operations = $reason === null && is_subclass_of($class, Resource::class) ? array_map(fn ($page): string => $page->getPage(), $class::getPages()) : [];
            $permissionNames = [];

            if ($reason === null && is_subclass_of($class, Resource::class)) {
                foreach ([
                    'view',
                    'view_any',
                    'create',
                    'update',
                    'delete',
                    'restore',
                    'force_delete',
                    'export',
                    'import',
                    'replicate',
                ] as $prefix) {
                    $permissionNames[$prefix] = app(ResourcePermissionNames::class)->permission($class, $prefix);
                }
            }
            $rows[$key] = [
                'panel' => $panel,
                'module' => $topic['module'] ?? (explode('\\', $class)[1] ?? 'application'),
                'class' => $class,
                'kind' => $kind,
                'origin' => array_values(array_unique([...($rows[$key]['origin'] ?? []), $origin])),
                'pages' => $operations,
                'guide' => $topic ? 'Modules/' . $topic['guide_module'] . '/docs/ux/' . $topic['md'] : null,
                'operations' => $topic['operations'] ?? [],
                'permission_names' => $permissionNames,
                'images' => $topic['image_specs'] ?? [],
                'applicable' => $reason === null,
                'applicability_reason' => $reason,
                'status' => $reason !== null ? 'not-applicable' : ($topic['review']['status'] ?? 'missing'),
                'browser_status' => $topic['review']['browser'] ?? 'not-visited',
                'note' => 'Registration is source inventory; actor visibility and live operation behavior require separate browser evidence.',
            ];
        };

        foreach (Filament::getPanels() as $id => $panel) {
            foreach ([
                'resource' => $panel->getResources(),
                'page' => $panel->getPages(),
                'widget' => $panel->getWidgets(),
            ] as $kind => $classes) {
                foreach ($classes as $class) {
                    if (is_string($class)) {
                        $add($class, $id, $kind, 'registered-panel');
                    }
                }
            }
        }

        foreach ($modules->all() as $module) {
            foreach ($module->surfaces as $surface) {
                if (! in_array($surface->kind, ['resource', 'page', 'widget'], true) || ! $surface->implementation) {
                    continue;
                }

                foreach ($surface->panels as $panel) {
                    $add($surface->implementation, $panel, $surface->kind, 'module-surface');
                }
            }
        }

        foreach (glob(base_path('Modules/*/module.json')) ?: [] as $manifestFile) {
            $manifest = json_decode(file_get_contents($manifestFile), true, 512, JSON_THROW_ON_ERROR);

            foreach ([
                'resources' => 'resource',
                'pages' => 'page',
                'widgets' => 'widget',
            ] as $group => $kind) {
                foreach ($manifest['surfaces'][$group] ?? [] as $surface) {
                    if (! is_string($surface['class'] ?? null)) {
                        continue;
                    }

                    foreach ($surface['panels'] ?? [] as $panelId) {
                        $add($surface['class'], $panelId, $kind, 'declared-module-component', true);
                    }
                }
            }
        }

        foreach ($topics as $topic) {
            if (is_subclass_of($topic['class'], Widget::class)) {
                foreach ($topic['panels'] as $panelId) {
                    $add($topic['class'], $panelId, 'widget', 'reviewed-widget-context');
                }
            }

            if (! class_exists($topic['class'])) {
                $errors[] = 'Unknown class for topic ' . $topic['id'];
            }
            $markdown = file_get_contents($help->source($topic['root'], $topic['md']));
            $headings = [];
            preg_match_all('/^## (.+)$/m', $markdown, $headings);
            $anchors = array_map(fn (string $heading): string => Str::slug($heading), $headings[1]);

            foreach (['overview', ...array_values($topic['operations'])] as $anchor) {
                if (! in_array($anchor, $anchors, true)) {
                    $errors[] = 'Missing anchor ' . $anchor . ' for topic ' . $topic['id'];
                }
            }

            foreach ($topic['review']['sources'] ?? [] as $source) {
                if (! is_file(base_path($source))) {
                    $errors[] = 'Missing review source for topic ' . $topic['id'] . ': ' . $source;
                }
            }

            if (($topic['review']['status'] ?? '') === 'approved' && empty($topic['review']['sources'])) {
                $errors[] = 'Approved topic requires source evidence: ' . $topic['id'];
            }
        }
        $routes = [];

        foreach (app('router')->getRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true) || ! preg_match('/^filament\.([^.]+)\./', (string) $route->getName(), $match)) {
                continue;
            }
            $class = explode('@', $route->getActionName())[0];
            $candidates = array_filter($rows, fn (array $row): bool => $row['panel'] === $match[1] && $row['applicable']
                && ($row['class'] === $class || in_array($class, $row['pages'], true)));

            if (count($candidates) !== 1) {
                continue;
            }
            $surface = array_values($candidates)[0];
            $topic = collect($topics)->first(fn (array $entry): bool => $entry['class'] === $surface['class'] && in_array($match[1], $entry['panels'], true));
            $routes[] = [
                'name' => $route->getName(),
                'panel' => $match[1],
                'uri' => '/' . ltrim($route->uri(), '/'),
                'class' => $class,
                'topic_class' => $surface['class'],
                'title' => $topic['title'] ?? null,
                'operation' => $help->operation([$class]),
                'requires_record' => str_contains($route->uri(), '{'),
            ];
        }

        ksort($rows);
        $counts = array_count_values(array_column($rows, 'status'));
        $result = [
            'panels' => array_keys(Filament::getPanels()),
            'counts' => $counts,
            'topics' => count($topics),
            'surfaces' => array_values($rows),
            'errors' => $errors,
            'routes' => $routes,
        ];

        if ($this->option('json')) {
            $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        } else {
            $this->table(['Panel', 'Kind', 'Class', 'Help'], array_map(fn (array $row): array => [$row['panel'], $row['kind'], $row['class'], $row['status']], $rows));
            $this->line(json_encode([
                'counts' => $counts,
                'topics' => count($topics),
                'errors' => $errors,
            ], JSON_THROW_ON_ERROR));
        }

        return $errors !== [] || ($this->option('strict') && count(array_filter($rows, fn (array $row): bool => $row['applicable'] && $row['status'] !== 'approved')) > 0) ? self::FAILURE : self::SUCCESS;
    }
}
