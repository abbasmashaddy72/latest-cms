<?php

declare(strict_types=1);

namespace Modules\Developer\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Base\Tests\Concerns\CommercialFixtures;
use Modules\Developer\Models\Deployment;
use Modules\Developer\Services\DeploymentHistory;
use Tests\TestCase;

class ModelNamingRegressionTest extends TestCase
{
    use CommercialFixtures;

    public function test_release_history_reads_existing_deployments_and_records_new_receipts_idempotently(): void
    {
        $data = [
            'identity' => str_repeat('a', 64),
            'release' => 'existing-release',
            'commit_reference' => str_repeat('b', 40),
            'source_hash' => str_repeat('c', 64),
            'state' => 'deployed',
            'reason' => 'Existing production deployment receipt.',
            'environment' => json_encode(['application' => 'testing'], JSON_THROW_ON_ERROR),
            'created_at' => '2026-01-01 00:00:00',
        ];
        DB::table('deployments')->insert($data);
        $before = (array) DB::table('deployments')->where('identity', str_repeat('a', 64))->sole();
        self::assertSame('existing-release', Deployment::query()->sole()->getAttribute('release'));
        $history = app(DeploymentHistory::class);

        $first = $history->record('new-release', str_repeat('d', 40), 'deployed', 'Verified isolated naming regression receipt.');
        $second = $history->record('new-release', str_repeat('d', 40), 'deployed', 'Verified isolated naming regression receipt.');

        self::assertSame($first->getKey(), $second->getKey());
        self::assertSame(2, DB::table('deployments')->count());
        self::assertSame($before, (array) DB::table('deployments')->where('identity', str_repeat('a', 64))->sole());
        self::assertFalse(Schema::hasTable('developer_deployments'));
    }
}
