<?php

declare(strict_types=1);

namespace Modules\CMS\Filament\Widgets;

use BezhanSalleh\FilamentShield\Traits\HasWidgetShield;
use Filament\Facades\Filament;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Modules\CMS\Models\BlockType;
use Modules\CMS\Models\Category;
use Modules\CMS\Models\Collection;
use Modules\CMS\Models\Page;
use Modules\CMS\Models\Post;
use Modules\CMS\Models\ReusableSection;
use Modules\CMS\Models\Section;
use Modules\CMS\Models\SeoMeta;
use Modules\IAM\Authorization\ActorBoundary;
use Modules\Tenant\Services\ModuleFeatureCatalogue;
use Modules\Tenant\Services\ModuleManager;

class PublishingHealth extends StatsOverviewWidget
{
    use HasWidgetShield {
        canView as private shieldCanView;
    }

    protected ?string $pollingInterval = '60s';

    public static function canView(): bool
    {
        if (app(ModuleFeatureCatalogue::class)->disabledClass(static::class, 'widget') !== null) {
            return false;
        }

        if (! Filament::auth()->check() || ! static::shieldCanView()) {
            return false;
        }

        $actor = auth(tenancy()->initialized ? 'tenant' : 'web')->user();

        return config('cms.enabled') && app(ModuleManager::class)->isAvailable('cms') && app(ActorBoundary::class)->allows($actor)
            && Gate::forUser($actor)->allows('viewAny', Page::class);
    }

    protected function getStats(): array
    {
        if (! self::canView()) {
            return [
                Stat::make(__('cms::dashboard.widget.stats.publishing_health.website_content.title'), __('cms::dashboard.unavailable'))
                    ->icon('heroicon-o-question-mark-circle')
                    ->color('gray')
                    ->description(__('cms::dashboard.widget.stats.publishing_health.website_content.description')),
            ];
        }
        $counts = [
            'drafts' => 0,
            'scheduled' => 0,
            'failed' => 0,
            'broken_blocks' => 0,
            'missing_media' => 0,
        ];
        $actor = auth(tenancy()->initialized ? 'tenant' : 'web')->user();

        foreach ([Page::class, Post::class, Category::class, ReusableSection::class] as $class) {
            if (! Gate::forUser($actor)->allows('viewAny', $class)) {
                continue;
            }
            $counts['drafts'] += $class::whereIn('status', ['draft', 'review', 'Draft', 'Review'])
                ->count();
            $counts['scheduled'] += $class::whereNull('publishing_error')
                ->where(fn ($query) => $query->whereNotNull('publish_at')->orWhereNotNull('unpublish_at'))
                ->count();
            $counts['failed'] += $class::whereNotNull('publishing_error')->count();
        }

        $sections = Section::query()
            ->with('sectionable')
            ->orderBy('id')
            ->limit(100)
            ->get();
        $types = BlockType::query()
            ->where('is_active', true)
            ->whereIn('block_name', config('cms.blocks'))
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        foreach ($sections as $section) {
            $owner = $section->sectionable;

            if (! $owner || ! app(ActorBoundary::class)->allows($actor, $owner) || ! Gate::forUser($actor)->allows('view', $owner)) {
                continue;
            }

            foreach ($section->blocks ?? [] as $block) {
                if (! in_array((int) ($block['block_type_id'] ?? 0), $types, true) || ! in_array($block['schema_version'] ?? 1, [1, '1'], true)) {
                    $counts['broken_blocks']++;
                }
            }
        }

        if (Gate::forUser($actor)->allows('viewAny', Collection::class)) {
            $mediaClass = config('media-library.media_model');
            $media = $mediaClass::whereIn('model_type', [Collection::class, Section::class, SeoMeta::class, Post::class, Category::class])
                ->with('model')
                ->orderBy('id')
                ->limit(100)
                ->get();

            foreach ($media as $file) {
                $owner = match (true) {
                    $file->model instanceof Section => $file->model->sectionable, $file->model instanceof SeoMeta => $file->model->seoable, default => $file->model
                };

                if (! $owner || ! app(ActorBoundary::class)->allows($actor, $owner) || ! Gate::forUser($actor)->allows('view', $owner)) {
                    continue;
                }
                $path = $file->getPathRelativeToRoot();

                if ($file->model && ! str_contains($path, '..') && ! str_starts_with($path, '/') && ! Storage::disk($file->disk)->exists($path)) {
                    $counts['missing_media']++;
                }
            }
        }

        return [
            Stat::make(__('cms::dashboard.widget.stats.publishing_health.drafts_and_review.title'), $counts['drafts'])
                ->icon('heroicon-o-pencil-square')
                ->color('warning')
                ->description(__('cms::dashboard.widget.stats.publishing_health.drafts_and_review.description')),
            Stat::make(__('cms::dashboard.widget.stats.publishing_health.publication_schedules.title'), $counts['scheduled'])
                ->icon('heroicon-o-calendar-days')
                ->color('info')
                ->description(__('cms::dashboard.widget.stats.publishing_health.publication_schedules.description')),
            Stat::make(__('cms::dashboard.widget.stats.publishing_health.publishing_needs_review.title'), $counts['failed'])
                ->icon('heroicon-o-exclamation-circle')
                ->color($counts['failed'] ? 'danger' : 'success')
                ->description(__('cms::dashboard.widget.stats.publishing_health.publishing_needs_review.description')),
            Stat::make(__('cms::dashboard.widget.stats.publishing_health.broken_block_sample.title'), $counts['broken_blocks'])
                ->icon('heroicon-o-puzzle-piece')
                ->color($counts['broken_blocks'] ? 'warning' : 'success')
                ->description(__('cms::dashboard.widget.stats.publishing_health.broken_block_sample.description')),
            Stat::make(__('cms::dashboard.widget.stats.publishing_health.missing_media_sample.title'), $counts['missing_media'])
                ->icon('heroicon-o-photo')
                ->color($counts['missing_media'] ? 'danger' : 'success')
                ->description(__('cms::dashboard.widget.stats.publishing_health.missing_media_sample.description')),
        ];
    }
}
