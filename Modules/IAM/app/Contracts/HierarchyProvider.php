<?php

declare(strict_types=1);

namespace Modules\IAM\Contracts;

use Modules\IAM\DTOs\HierarchySnapshot;

interface HierarchyProvider
{
    public function snapshot(): ?HierarchySnapshot;
}
