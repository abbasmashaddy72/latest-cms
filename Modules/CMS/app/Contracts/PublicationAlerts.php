<?php

declare(strict_types=1);

namespace Modules\CMS\Contracts;

use Illuminate\Database\Eloquent\Model;
use Modules\CMS\Models\PublicationEvent;

interface PublicationAlerts
{
    /** Enqueue a minimal failure notice to currently authorized content operators. */
    public function enqueue(Model $content, PublicationEvent $event): bool;
}
