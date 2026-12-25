<?php

declare(strict_types=1);

namespace Modules\Filament\Help;

use DOMDocument;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Resources\Pages\CreateRecord;
use Filament\Resources\Pages\EditRecord;
use Filament\Resources\Pages\ListRecords;
use Filament\Resources\Pages\ViewRecord;
use Filament\Resources\Resource;
use Filament\Widgets\Widget;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Modules\Base\Contracts\ContextProvider;
use Modules\Base\Contracts\ModuleAccess;
use Modules\Base\Modules\ModuleRegistry;

/** Panel help reads only explicitly reviewed UX sources; developer publishing is independent. */
class PageHelpRegistry
{
    private string $fingerprint = '';

    private array $definitions = [];

    public function __construct(private readonly ?string $moduleDirectory = null) {}

    /** @return array<int, array<string, mixed>> */
    public function catalogue(): array
    {
        $directory = realpath($this->moduleDirectory ?? base_path('Modules'));

        if ($directory === false) {
            throw new InvalidArgumentException('Unknown UX module directory.');
        }
        $files = glob($directory . '/*/docs/ux/manifest.json') ?: [];
        sort($files);
        $fingerprint = hash('sha256', implode('', array_map(fn (string $file): string => $file . hash_file('sha256', $file), $files)));

        if ($fingerprint === $this->fingerprint) {
            return $this->definitions;
        }
        $definitions = [];
        $keys = [];
        $imageSpecs = [];

        foreach ($files as $file) {
            $manifest = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);

            if (! is_array($manifest) || ($manifest['schema_version'] ?? null) !== 1 || ! is_array($manifest['topics'] ?? null)) {
                throw new InvalidArgumentException('Invalid UX help manifest.');
            }
            $root = realpath(dirname($file));
            $module = basename(dirname($file, 3));

            if ($root !== $directory . '/' . $module . '/docs/ux' || is_link($file)) {
                throw new InvalidArgumentException('Escaping UX manifest root.');
            }

            $imageSpecs[$module] = $manifest['images'] ?? [];

            if (! is_array($imageSpecs[$module])) {
                throw new InvalidArgumentException('Invalid UX image specifications.');
            }
            $topicIds = [];

            foreach ($manifest['topics'] as $topic) {
                if (! is_array($topic)) {
                    throw new InvalidArgumentException('Invalid UX topic.');
                }

                if (! is_string($topic['class'] ?? null) || ! is_array($topic['panels'] ?? null)
                    || ! is_string($topic['id'] ?? null) || ! preg_match('/^[a-z][a-z0-9-]*$/D', $topic['id'])
                    || ! is_string($topic['md'] ?? null)
                    || ! is_string($topic['title'] ?? null) || ! is_array($topic['operations'] ?? null)) {
                    throw new InvalidArgumentException('Invalid UX topic mapping.');
                }

                if ($topic['panels'] === [] || ! array_is_list($topic['panels']) || trim($topic['title']) === ''
                    || isset($topicIds[$topic['id']]) || ! is_array($topic['review'] ?? null)
                    || ! is_array($topic['review']['sources'] ?? []) || ! is_array($topic['permissions'] ?? []) || ! is_array($topic['operation_permissions'] ?? [])
                    || ! is_array($topic['operation_modules'] ?? []) || ! is_array($topic['related'] ?? []) || ! is_array($topic['images'] ?? [])) {
                    throw new InvalidArgumentException('Incomplete UX review or access metadata.');
                }
                $topicIds[$topic['id']] = true;

                foreach ($topic['related'] ?? [] as $reference) {
                    if (! is_string($reference) || ! preg_match('/^[A-Z][A-Za-z0-9]*:[a-z][a-z0-9-]*$/D', $reference)) {
                        throw new InvalidArgumentException('Invalid related UX topic.');
                    }
                }

                foreach ($topic['operations'] as $name => $anchor) {
                    if (! is_string($name) || ! is_string($anchor) || ! preg_match('/^[a-z0-9][a-z0-9-]*$/D', $anchor)) {
                        throw new InvalidArgumentException('Invalid UX operation anchor.');
                    }
                }

                foreach ([
                    $topic['review']['sources'] ?? [],
                    $topic['permissions'] ?? [],
                    ...array_values($topic['operation_permissions'] ?? []),
                    ...array_values($topic['operation_modules'] ?? []),
                ] as $requirements) {
                    if (! is_array($requirements) || ! array_is_list($requirements)
                        || count(array_filter($requirements, fn ($value): bool => ! is_string($value) || trim($value) === '')) > 0) {
                        throw new InvalidArgumentException('Invalid UX access requirements.');
                    }
                }

                if (($topic['review']['status'] ?? '') === 'approved' && empty($topic['review']['sources'])) {
                    throw new InvalidArgumentException('Reviewed UX help requires source evidence.');
                }
                $guideModule = $topic['guide_module'] ?? $module;

                if (! is_string($guideModule) || ! preg_match('/^[A-Z][A-Za-z0-9]*$/D', $guideModule)) {
                    throw new InvalidArgumentException('Unknown UX guide owner.');
                }
                $guideRoot = realpath($directory . '/' . $guideModule . '/docs/ux');

                if ($guideRoot !== $directory . '/' . $guideModule . '/docs/ux') {
                    throw new InvalidArgumentException('Escaping shared UX guide root.');
                }
                $this->source($guideRoot, $topic['md'] ?? '');

                foreach ($topic['panels'] as $panel) {
                    if (! is_string($panel) || ! in_array($panel, ['insure360', 'central', 'cms', 'customer', 'sub-agent'], true)
                        || isset($keys[$panel . ':' . $topic['class']])) {
                        throw new InvalidArgumentException('Duplicate or unknown UX panel mapping.');
                    }
                    $keys[$panel . ':' . $topic['class']] = true;
                }
                $definitions[] = [
                    ...$topic,
                    'root' => $guideRoot,
                    'module' => $module,
                    'guide_module' => $guideModule,
                ];
            }
        }

        foreach ($definitions as &$definition) {
            $specs = $imageSpecs[$definition['guide_module']] ?? [];
            $definition['image_specs'] = [];

            foreach ($definition['images'] ?? [] as $filename) {
                if (! is_string($filename)) {
                    throw new InvalidArgumentException('Invalid UX image reference.');
                }
                $specification = collect($specs)->first(fn ($spec): bool => is_array($spec) && ($spec['filename'] ?? null) === $filename);

                if ($specification === null) {
                    throw new InvalidArgumentException('Unknown UX image specification.');
                }
                $this->asset($definition['root'], $specification);
                $definition['image_specs'][] = $specification;
            }
        }
        unset($definition);
        $references = array_fill_keys(array_map(fn (array $topic): string => $topic['module'] . ':' . $topic['id'], $definitions), true);

        foreach ($definitions as $topic) {
            foreach (array_unique($topic['related'] ?? []) as $reference) {
                if (! isset($references[$reference])) {
                    throw new InvalidArgumentException('Unknown related UX topic.');
                }
            }
        }
        $this->definitions = $definitions;
        $this->fingerprint = $fingerprint;

        return $definitions;
    }

    /** @param array<class-string> $scopes */
    public function forScopes(array $scopes, bool $withRelated = true): ?array
    {
        $panel = Filament::getCurrentPanel();

        if ($panel === null || Filament::auth()->guest()) {
            return null;
        }
        $operation = $this->operation($scopes);
        $contextScopes = [];

        foreach ($scopes as $scope) {
            $contextScopes[] = $scope;

            if (! is_subclass_of($scope, \Filament\Resources\Pages\Page::class)) {
                continue;
            }
            $resource = $scope::getResource();
            $registered = array_values(array_filter($panel->getResources(), fn (string $candidate): bool => is_a($candidate, $resource, true)
                && collect($candidate::getPages())->contains(fn ($registration): bool => $registration->getPage() === $scope)));

            if (count($registered) === 1) {
                $contextScopes[] = $registered[0];
            }
            $contextScopes[] = $resource;
        }
        $scopes = array_values(array_unique($contextScopes));
        $topics = $this->catalogue();
        usort($topics, fn (array $first, array $second): int => (array_search($first['class'], $scopes, true) === false ? PHP_INT_MAX : array_search($first['class'], $scopes, true)) <=> (array_search($second['class'], $scopes, true) === false ? PHP_INT_MAX : array_search($second['class'], $scopes, true)));

        foreach ($topics as $topic) {
            if (($topic['review']['status'] ?? null) !== 'approved'
                || ! in_array($topic['class'], $scopes, true)
                || ! in_array($panel->getId(), $topic['panels'], true)
                || ! $this->authorized($topic)) {
                continue;
            }
            $markdown = file_get_contents($this->source($topic['root'], $topic['md']));
            $sections = $this->sections($markdown, $topic, $operation);
            $id = 'ux-help-' . substr(hash('sha256', $panel->getId() . ':' . $topic['class']), 0, 16);
            $html = '';
            $toc = [];
            $active = $topic['operations'][$operation] ?? 'overview';
            $active = isset($sections[$active]) ? $active : array_key_first($sections);

            foreach ($sections as $anchor => $section) {
                $sectionId = $id . '-' . $anchor;
                $toc[] = [
                    'id' => $sectionId,
                    'title' => $section['title'],
                    'active' => $anchor === $active,
                ];
                $html .= '<section id="' . e($sectionId) . '" tabindex="-1"><h2>' . e($section['title']) . '</h2>' . $this->render($section['body'], $topic['root'], $id, $topic['image_specs']) . '</section>';
            }

            if ($toc === []) {
                return null;
            }

            return [
                'id' => $id,
                'title' => $topic['title'],
                'html' => new HtmlString($html),
                'toc' => $toc,
                'active' => $id . '-' . $active,
                'module' => app(ModuleRegistry::class)->get(strtolower($topic['module']))->label,
                'operation' => $operation,
                'related' => $withRelated ? $this->related($topic, $id) : [],
            ];
        }

        return null;
    }

    /** Infer context from Filament's page classes, never from URL substrings. */
    public function operation(array $scopes): string
    {
        foreach ($scopes as $scope) {
            if (is_subclass_of($scope, \Filament\Resources\Pages\Page::class)) {
                foreach ($scope::getResource()::getPages() as $key => $registration) {
                    if ($registration->getPage() === $scope) {
                        return $key === 'index' ? 'list' : $key;
                    }
                }
            }

            foreach ([
                CreateRecord::class => 'create',
                EditRecord::class => 'edit',
                ViewRecord::class => 'view',
                ListRecords::class => 'list',
            ] as $base => $operation) {
                if (is_a($scope, $base, true)) {
                    return $operation;
                }
            }
        }

        return 'overview';
    }

    public function source(string $root, string $relative): string
    {
        if (! preg_match('~^[a-zA-Z0-9][a-zA-Z0-9/_-]*\.md$~D', $relative)) {
            throw new InvalidArgumentException('Unsafe UX source path.');
        }
        $path = realpath($root . '/' . $relative);

        if ($path === false || ! str_starts_with($path, $root . DIRECTORY_SEPARATOR)) {
            throw new InvalidArgumentException('Missing or escaping UX source.');
        }

        return $path;
    }

    public function asset(string $root, array $specification): ?string
    {
        $filename = $specification['filename'] ?? '';
        $status = $specification['status'] ?? '';

        if (! is_string($filename) || ! preg_match('~^assets/[a-zA-Z0-9_-]+\.(png|jpe?g|webp)$~D', $filename)
            || ! in_array($status, ['approved', 'pending-image'], true)
            || ! is_string($specification['alt'] ?? null) || trim($specification['alt']) === '') {
            throw new InvalidArgumentException('Invalid UX image specification.');
        }

        if ($status === 'pending-image') {
            return null;
        }
        $path = realpath($root . '/' . $filename);

        if ($path === false || ! str_starts_with($path, $root . '/assets/') || ! is_file($path) || filesize($path) > 2 * 1024 * 1024) {
            throw new InvalidArgumentException('Missing or escaping approved UX image.');
        }
        $size = @getimagesize($path);

        if (! $size || ! in_array($size['mime'], ['image/png', 'image/jpeg', 'image/webp'], true)) {
            throw new InvalidArgumentException('Invalid approved UX image format.');
        }

        return $path;
    }

    private function related(array $topic, string $parentId): array
    {
        $result = [];

        foreach (array_unique($topic['related'] ?? []) as $reference) {
            [$module, $key] = explode(':', $reference, 2);
            $definition = collect($this->catalogue())->first(fn (array $entry): bool => $entry['module'] === $module && $entry['id'] === $key);

            if ($definition === null || $definition['class'] === $topic['class']
                || ! in_array(Filament::getCurrentPanel()->getId(), $definition['panels'], true)) {
                continue;
            }
            $help = $this->forScopes([$definition['class']], false);

            if ($help === null) {
                continue;
            }
            $result[] = [
                'title' => $help['title'],
                'html' => new HtmlString(str_replace($help['id'], $parentId . '-related-' . $help['id'], (string) $help['html'])),
            ];
        }

        return $result;
    }

    private function authorized(array $topic): bool
    {
        $class = $topic['class'];

        if (! class_exists($class)) {
            return false;
        }

        foreach ($topic['permissions'] ?? [] as $permission) {
            if (! Filament::auth()->user()->can($permission)) {
                return false;
            }
        }

        if (! app(ModuleAccess::class)->decide(strtolower($topic['module']), app(ContextProvider::class)->current())->allowed()) {
            return false;
        }

        return match (true) {
            is_subclass_of($class, Resource::class) => $class::canAccess(),
            is_subclass_of($class, Page::class) => $class::canAccess(),
            is_subclass_of($class, Widget::class) => $class::canView(),
            default => false,
        };
    }

    private function sections(string $markdown, array $topic, string $operation): array
    {
        $sections = [];
        $parts = preg_split('/^## (.+)$/m', $markdown, -1, PREG_SPLIT_DELIM_CAPTURE);
        $allowed = ['overview'];
        $class = $topic['class'];

        if (collect($topic['operation_permissions'][$operation] ?? [])->every(fn (string $permission): bool => Filament::auth()->user()->can($permission))
            && ($operation !== 'create' || ! is_subclass_of($class, Resource::class) || $class::canCreate())) {
            $allowed[] = $topic['operations'][$operation] ?? 'overview';
        }

        if (is_subclass_of($class, Resource::class)) {
            if ($class::canViewAny()) {
                $allowed[] = $topic['operations']['list'] ?? 'overview';
            }

            if ($class::canCreate()) {
                $allowed[] = $topic['operations']['create'] ?? 'overview';
            }
        }

        if (! is_subclass_of($class, Resource::class)) {
            foreach ($topic['operations'] as $name => $anchor) {
                if (! isset($topic['operation_permissions'][$name])) {
                    $allowed[] = $anchor;
                }
            }
        }

        foreach ($topic['operation_permissions'] ?? [] as $name => $permissions) {
            if ($permissions !== [] && ($name !== 'create' || ! is_subclass_of($class, Resource::class) || $class::canCreate())
                && collect($permissions)->every(fn (string $permission): bool => Filament::auth()->user()->can($permission))) {
                $allowed[] = $topic['operations'][$name] ?? 'overview';
            }
        }

        for ($index = 1; $index < count($parts); $index += 2) {
            $title = trim($parts[$index]);
            $anchor = Str::slug($title);

            if (! in_array($anchor, $allowed, true)) {
                continue;
            }
            $operationNames = array_keys($topic['operations'], $anchor, true);
            $requiredModules = array_merge(...array_map(fn (string $name): array => $topic['operation_modules'][$name] ?? [], $operationNames));

            if (! collect($requiredModules)->every(fn (string $module): bool => app(ModuleAccess::class)->decide($module, app(ContextProvider::class)->current())->allowed())) {
                continue;
            }
            $sections[$anchor] = ['title' => $title, 'body' => $parts[$index + 1] ?? ''];
        }

        return $sections;
    }

    private function render(string $markdown, string $root, string $id, array $images): string
    {
        $html = Str::markdown($markdown, ['html_input' => 'strip', 'allow_unsafe_links' => false]);
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);

        try {
            $document->loadHTML('<?xml encoding="utf-8" ?><div>' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);

            foreach ($document->getElementsByTagName('a') as $link) {
                $href = $link->getAttribute('href');

                if (preg_match('/^#[a-z0-9-]+$/D', $href)) {
                    $link->setAttribute('href', '#' . $id . '-' . substr($href, 1));
                } else {
                    $link->removeAttribute('href');
                }
            }

            foreach (iterator_to_array($document->getElementsByTagName('img')) as $image) {
                $relative = $image->getAttribute('src');
                $specification = collect($images)->first(fn (array $spec): bool => $spec['filename'] === $relative && $spec['status'] === 'approved');
                $path = $specification !== null ? $this->asset($root, $specification) : null;

                if ($path === null || trim($image->getAttribute('alt')) === '') {
                    $image->parentNode->removeChild($image);

                    continue;
                }
                $image->setAttribute('src', 'data:' . getimagesize($path)['mime'] . ';base64,' . base64_encode(file_get_contents($path)));
                $image->setAttribute('loading', 'lazy');
            }
            $body = $document->getElementsByTagName('div')->item(0);

            return implode('', array_map(fn ($node): string => $document->saveHTML($node), iterator_to_array($body->childNodes)));
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }
}
