<?php

declare(strict_types=1);

namespace Modules\IAM\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Modules\IAM\Authorization\AuthorizedBatch;
use Modules\IAM\Contracts\QueuedRecordMutation;
use Modules\IAM\Support\UserContext;
use Modules\Tenant\Services\TenantContext;

class AuthorizeRecordMutation implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    /** @param class-string<Model> $model @param list<int> $ids */
    public function __construct(public string $tenantKey, public int $actorId, public string $model, public array $ids, public string $ability) {}

    public function handle(QueuedRecordMutation $mutation): void
    {
        app(TenantContext::class)->assert($this->tenantKey);
        abort_unless(is_subclass_of($this->model, Model::class) && count($this->ids) > 0 && count($this->ids) <= 1000, 403);
        $actor = UserContext::model()::findOrFail($this->actorId);
        $records = $this->model::whereKey($this->ids)->get();
        abort_unless($records->count() === count(array_unique($this->ids)), 403);
        app(AuthorizedBatch::class)->run($actor, $this->ability, $records, fn ($fresh) => $mutation->apply($fresh));
    }
}
