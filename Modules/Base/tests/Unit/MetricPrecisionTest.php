<?php

declare(strict_types=1);

namespace Modules\Base\Tests\Unit;

use Illuminate\Support\Collection;
use Modules\Base\Traits\DynamicMetrics;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

class MetricPrecisionTest extends TestCase
{
    public function test_metric_sums_and_cross_model_merges_preserve_decimal_values_at_the_database_limit(): void
    {
        $metrics = new class
        {
            use DynamicMetrics;

            public array $filters = [];

            public function group(Collection $records): array
            {
                return $this->processMetricGroup($records, [
                    'total' => ['amount', 'sum'],
                    'minimum' => ['amount', 'min'],
                    'maximum' => ['amount', 'max'],
                    'rows' => ['id', 'count'],
                ]);
            }
        };
        self::assertSame([
            'total' => '9999999999999.99',
            'minimum' => '0.10',
            'maximum' => '9999999999999.89',
            'rows' => 2,
        ], $metrics->group(collect([
            ['id' => 1, 'amount' => '9999999999999.89'],
            ['id' => 2, 'amount' => '0.10'],
        ])));
        $merged = (new ReflectionMethod($metrics, 'deepMerge'))->invoke($metrics, ['total' => '9999999999999.89', 'count' => 1], ['total' => '0.10', 'count' => 2]);
        self::assertSame(['total' => '9999999999999.99', 'count' => 3], $merged);
        self::assertSame('9999999999999.99', (new ReflectionMethod($metrics, 'normalizeDatabaseMetricValue'))->invoke($metrics, 'sum', '9999999999999.99'));
    }
}
