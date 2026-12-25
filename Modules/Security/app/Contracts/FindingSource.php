<?php

declare(strict_types=1);

namespace Modules\Security\Contracts;

interface FindingSource
{
    public function explain(int $findingId): array;

    public function rememberAnalysis(int $findingId, array $analysis): void;
}
