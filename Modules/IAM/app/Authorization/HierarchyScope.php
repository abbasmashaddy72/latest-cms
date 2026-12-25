<?php

declare(strict_types=1);

namespace Modules\IAM\Authorization;

use Modules\IAM\DTOs\HierarchySnapshot;
use Modules\IAM\DTOs\ScopeSelection;
use Modules\Tenant\Services\TenantContext;

class HierarchyScope
{
    /** @param list<int> $selectedDepartments */
    public function select(?HierarchySnapshot $snapshot, RecordScope $scope, int $actorId, array $selectedDepartments = [], ?int $branchId = null): ScopeSelection
    {
        if (! $snapshot || app(TenantContext::class)->id() !== $snapshot->tenantId) {
            return new ScopeSelection(reason: 'tenant_or_adapter_mismatch');
        }

        if (! $this->validGraph($snapshot)) {
            return new ScopeSelection(reason: 'invalid_hierarchy');
        }
        $own = array_keys(array_filter($snapshot->memberships, fn (array $node): bool => $node['user'] === $actorId));

        if (! $own && ! in_array($scope, [
            RecordScope::All,
            RecordScope::Tenant,
        ], true)) {
            return new ScopeSelection(reason: 'missing_membership');
        }
        $departments = array_values(array_unique(array_map(fn (int $id): int => $snapshot->memberships[$id]['department'], $own)));
        $memberIds = match ($scope) {
            RecordScope::Self => $own,
            RecordScope::DirectReports => array_keys(array_filter($snapshot->memberships, fn (array $node): bool => in_array($node['manager'], $own, true))),
            RecordScope::Descendants => $this->descendants($snapshot->memberships, $own),
            RecordScope::Department, RecordScope::DepartmentDescendants, RecordScope::SelectedDepartments, RecordScope::Branch, RecordScope::Tenant, RecordScope::All => array_keys($snapshot->memberships),
        };
        $allowedDepartments = match ($scope) {
            RecordScope::Department => $departments,
            RecordScope::DepartmentDescendants => $this->departmentDescendants($snapshot->departments, $departments),
            RecordScope::SelectedDepartments => array_values(array_intersect($selectedDepartments, array_keys($snapshot->departments))),
            default => array_keys($snapshot->departments),
        };
        $members = array_filter($snapshot->memberships, fn (array $node, int $id): bool => in_array($id, $memberIds, true) && in_array($node['department'], $allowedDepartments, true) && ($scope !== RecordScope::Branch || $branchId !== null && $node['branch'] === $branchId), ARRAY_FILTER_USE_BOTH);
        $visibleDepartments = in_array($scope, [
            RecordScope::Department,
            RecordScope::DepartmentDescendants,
            RecordScope::SelectedDepartments,
            RecordScope::Tenant,
            RecordScope::All,
        ], true) ? $allowedDepartments : array_values(array_unique(array_column($members, 'department')));

        return new ScopeSelection(array_values(array_unique(array_column($members, 'user'))), $visibleDepartments, $members || $visibleDepartments ? $scope->value : 'empty_scope');
    }

    private function validGraph(HierarchySnapshot $snapshot): bool
    {
        if (count($snapshot->memberships) > 5000 || count($snapshot->departments) > 1000) {
            return false;
        }

        foreach ($snapshot->memberships as $id => $node) {
            if (! array_key_exists($node['department'], $snapshot->departments)) {
                return false;
            }
            $seen = [$id];
            $manager = $node['manager'];

            while ($manager !== null) {
                if (! isset($snapshot->memberships[$manager]) || in_array($manager, $seen, true)) {
                    return false;
                }
                $seen[] = $manager;
                $manager = $snapshot->memberships[$manager]['manager'];
            }
        }

        foreach ($snapshot->departments as $id => $parent) {
            $seen = [$id];

            while ($parent !== null) {
                if (! array_key_exists($parent, $snapshot->departments) || in_array($parent, $seen, true)) {
                    return false;
                }
                $seen[] = $parent;
                $parent = $snapshot->departments[$parent];
            }
        }

        return true;
    }

    /** @param array<int, array{manager: ?int}> $nodes @param list<int> $roots @return list<int> */
    private function descendants(array $nodes, array $roots): array
    {
        $selected = [];
        $frontier = $roots;

        while ($frontier) {
            $next = array_keys(array_filter($nodes, fn (array $node, int $id): bool => ! in_array($id, $selected, true) && in_array($node['manager'], $frontier, true), ARRAY_FILTER_USE_BOTH));
            $selected = [
                ...$selected,
                ...$next,
            ];
            $frontier = $next;
        }

        return array_values(array_unique($selected));
    }

    /** @param array<int, ?int> $nodes @param list<int> $roots @return list<int> */
    private function departmentDescendants(array $nodes, array $roots): array
    {
        $selected = $roots;

        do {
            $before = count($selected);

            foreach ($nodes as $id => $parent) {
                if (in_array($parent, $selected, true) && ! in_array($id, $selected, true)) {
                    $selected[] = $id;
                }
            }
        } while (count($selected) !== $before);

        return $selected;
    }
}
