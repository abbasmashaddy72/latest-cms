<?php

declare(strict_types=1);

namespace Modules\CMS\Traits;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

trait PublishedScope
{
    private bool $applyingPublicationSchedule = false;

    public function isApplyingPublicationSchedule(): bool
    {
        return $this->applyingPublicationSchedule;
    }

    public function applyPublicationSchedule(callable $callback): mixed
    {
        $this->applyingPublicationSchedule = true;

        try {
            return $callback($this);
        } finally {
            $this->applyingPublicationSchedule = false;
        }
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->whereIn('status', ['published', 'Published'])
            ->whereNull('publish_at')
            ->where(fn (Builder $q): Builder => $q->whereNull('unpublish_at')->orWhere('unpublish_at', '>', now()));
    }

    protected static function bootPublishedScope(): void
    {
        static::saving(function ($model): void {
            $status = strtolower((string) $model->status);
            abort_unless(in_array($status, ['draft', 'published', 'review', 'unpublished'], true), 422);
            $model->status = $status;

            if ($model->isDirty(['publish_at', 'unpublish_at']) && ! $model->isApplyingPublicationSchedule()) {
                $actor = auth(tenancy()->initialized ? 'tenant' : 'web')->user();

                if ($model->publish_at || $model->unpublish_at) {
                    abort_unless($actor !== null, 403);
                    $model->scheduled_by_id = $actor->getAuthIdentifier();
                    abort_unless(! $model->publish_at || ! $model->unpublish_at || $model->unpublish_at->gt($model->publish_at), 422);
                }
                $model->schedule_key = $model->publish_at || $model->unpublish_at ? (string) Str::uuid() : null;
                $model->scheduled_by_id = $model->schedule_key ? $actor->getAuthIdentifier() : null;
                $model->publishing_error = null;
            }
        });
    }
}
