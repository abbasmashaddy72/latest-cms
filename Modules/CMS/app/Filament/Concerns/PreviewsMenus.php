<?php

declare(strict_types=1);

namespace Modules\CMS\Filament\Concerns;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Modules\CMS\Models\Menu;
use Modules\CMS\Models\Page;
use Modules\CMS\Services\PublicWebsitePayload;
use Modules\CMS\Services\WebsiteSeo;
use Modules\IAM\Authorization\ActorBoundary;
use Modules\Tenant\Services\ModuleManager;

trait PreviewsMenus
{
    public function getFooter(): ?View
    {
        return view('cms::filament.preview');
    }

    public function renderUnsavedPreview(): string
    {
        $actor = auth(tenancy()->initialized ? 'tenant' : 'web')->user();
        $record = $this->record ?? null;
        abort_unless(app(ActorBoundary::class)->allows($actor, $record) && app(ModuleManager::class)->isAvailable('cms'), 403);
        Gate::forUser($actor)->authorize($record ? 'update' : 'create', $record ?? Menu::class);
        $menus = Menu::query()
            ->whereNull('parent_id')
            ->with('children')
            ->ordered()
            ->get()
            ->map(function ($menu) {
                $state = $menu->attributesToArray();
                $state['name'] = (string) $menu->name;
                $state['url'] = (string) $menu->url;
                $state['children'] = $menu->children->map(fn ($child) => [
                    'name' => (string) $child->name,
                    'url' => (string) $child->url,
                    'type' => $child->type->value,
                    'is_active' => $child->is_active,
                ])->all();

                return $state;
            })->all();
        $state = (array) $this->form->getRawState();
        $found = false;

        foreach ($menus as &$menu) {
            if ($record && (int) $menu['id'] === (int) $record->id) {
                $menu = array_replace($menu, $state);
                $found = true;
            }
        }
        unset($menu);

        if (! $found) {
            $menus[] = $state;
        }
        $page = Page::published()->where('is_front_page', true)->first() ?? new Page(['title' => __('cms::labels.website.navigation')]);
        $payload = app(PublicWebsitePayload::class)->make($page, 'page', preview: true, menuState: $menus);

        return view('cms::app', ['payload' => $payload, 'seo' => app(WebsiteSeo::class)->prepare($page->seoMeta, $page)])->render();
    }
}
