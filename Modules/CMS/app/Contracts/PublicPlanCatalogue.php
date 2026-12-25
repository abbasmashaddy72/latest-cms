<?php

declare(strict_types=1);

namespace Modules\CMS\Contracts;

interface PublicPlanCatalogue
{
    public function cards(): array;
}
