<?php

declare(strict_types=1);

namespace Modules\IAM\Tests\Unit;

use Illuminate\Support\Facades\Event;
use Modules\IAM\Authorization\HierarchyScope;
use Modules\IAM\Authorization\RecordScope;
use Modules\IAM\DTOs\HierarchySnapshot;
use Modules\Tenant\Models\Tenant;
use PHPUnit\Framework\Attributes\DataProvider;
use Stancl\Tenancy\Events\TenancyEnded;
use Stancl\Tenancy\Events\TenancyInitialized;
use Tests\TestCase;

class HierarchyScopeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([
            TenancyInitialized::class,
            TenancyEnded::class,
        ]);
        tenancy()->initialize(new Tenant(['id' => 'tenant-a']));
    }

    protected function tearDown(): void
    {
        tenancy()->end();
        parent::tearDown();
    }

    public static function scopes(): array
    {
        return [
            'self' => [
                RecordScope::Self,
                [1],
            ],
            'direct' => [
                RecordScope::DirectReports,
                [2],
            ],
            'deep' => [
                RecordScope::Descendants,
                [
                    2,
                    3,
                ],
            ],
            'department' => [
                RecordScope::Department,
                [
                    1,
                    2,
                ],
            ],
            'department_children' => [
                RecordScope::DepartmentDescendants,
                [
                    1,
                    2,
                    3,
                ],
            ],
            'selected' => [
                RecordScope::SelectedDepartments,
                [4],
            ],
            'branch' => [
                RecordScope::Branch,
                [
                    1,
                    2,
                ],
            ],
            'tenant' => [
                RecordScope::Tenant,
                [
                    1,
                    2,
                    3,
                    4,
                ],
            ],
            'explicit_all' => [
                RecordScope::All,
                [
                    1,
                    2,
                    3,
                    4,
                ],
            ],
        ];
    }

    #[DataProvider('scopes')]
    public function test_all_scope_shapes_use_one_resolver(RecordScope $scope, array $expected): void
    {
        self::assertSame($expected, app(HierarchyScope::class)->select($this->snapshot(), $scope, 1, [200], 5)->users);
    }

    public function test_missing_adapter_missing_manager_cycles_and_foreign_tenant_deny(): void
    {
        $resolver = app(HierarchyScope::class);
        self::assertSame([], $resolver->select(null, RecordScope::All, 1)->users);
        self::assertSame([], $resolver->select($this->snapshot('tenant-b'), RecordScope::All, 1)->users);
        self::assertSame([], $resolver->select($this->snapshot(), RecordScope::Self, 99)->users);
        $snapshot = $this->snapshot();
        $nodes = $snapshot->memberships;
        $nodes[10]['manager'] = 12;
        self::assertSame('invalid_hierarchy', $resolver->select(new HierarchySnapshot('tenant-a', $nodes, $snapshot->departments), RecordScope::All, 1)->reason);
        $nodes[10]['manager'] = 999;
        self::assertSame('invalid_hierarchy', $resolver->select(new HierarchySnapshot('tenant-a', $nodes, $snapshot->departments), RecordScope::Descendants, 1)->reason);
        self::assertSame('invalid_hierarchy', $resolver->select(new HierarchySnapshot('tenant-a', $snapshot->memberships, [
            100 => 101,
            101 => 100,
            200 => null,
        ]), RecordScope::All, 1)->reason);
    }

    private function snapshot(string $tenant = 'tenant-a'): HierarchySnapshot
    {
        return new HierarchySnapshot($tenant, [
            10 => [
                'user' => 1,
                'department' => 100,
                'manager' => null,
                'branch' => 5,
            ],
            11 => [
                'user' => 2,
                'department' => 100,
                'manager' => 10,
                'branch' => 5,
            ],
            12 => [
                'user' => 3,
                'department' => 101,
                'manager' => 11,
                'branch' => 6,
            ],
            13 => [
                'user' => 4,
                'department' => 200,
                'manager' => null,
                'branch' => 7,
            ],
        ], [
            100 => null,
            101 => 100,
            200 => null,
        ]);
    }
}
