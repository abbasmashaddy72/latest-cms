<?php

declare(strict_types=1);

namespace Modules\Base\Contracts;

interface ProjectsMetrics
{
    public function metricExpression(string $field): string;

    public function metricValue(string $field): mixed;
}
