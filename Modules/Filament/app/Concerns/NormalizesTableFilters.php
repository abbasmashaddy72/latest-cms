<?php

declare(strict_types=1);

namespace Modules\Filament\Concerns;

trait NormalizesTableFilters
{
    public function mountNormalizesTableFilters(): void
    {
        $this->normalizeTableFilters();
    }

    public function hydrateNormalizesTableFilters(): void
    {
        $this->normalizeTableFilters();
    }

    private function normalizeTableFilters(): void
    {
        foreach (['tableFilters', 'tableDeferredFilters'] as $property) {
            if (property_exists($this, $property) && $this->{$property} === null) {
                $this->{$property} = [];
            }
        }
    }
}
