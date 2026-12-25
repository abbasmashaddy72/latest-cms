<?php

declare(strict_types=1);

namespace Modules\IAM\Tests\Unit;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\SoftDeletes;
use Mockery;
use Modules\CMS\Models\FormDefinition;
use Modules\CMS\Models\FormSubmission;
use Modules\CMS\Models\ReusableSection;
use Modules\CMS\Policies\FormDefinitionPolicy;
use Modules\CMS\Policies\FormSubmissionPolicy;
use Modules\Tenant\Models\Tenant;
use Modules\Tenant\Policies\TenantPolicy;
use Tests\TestCase;

class SelectiveSoftDeleteContractTest extends TestCase
{
    public function test_only_eligible_models_have_soft_delete_lifecycle(): void
    {
        self::assertContains(SoftDeletes::class, class_uses_recursive(ReusableSection::class));
        self::assertNotContains(SoftDeletes::class, class_uses_recursive(FormDefinition::class));
        self::assertNotContains(SoftDeletes::class, class_uses_recursive(FormSubmission::class));
        self::assertNotContains(SoftDeletes::class, class_uses_recursive(Tenant::class));
    }

    public function test_stale_grants_cannot_restore_or_force_delete_non_soft_deletable_models(): void
    {
        $actor = Mockery::mock(Authenticatable::class);

        self::assertFalse((new FormDefinitionPolicy)->restore($actor, new FormDefinition));
        self::assertFalse((new FormDefinitionPolicy)->forceDelete($actor, new FormDefinition));
        self::assertFalse((new FormSubmissionPolicy)->restore($actor, new FormSubmission));
        self::assertFalse((new FormSubmissionPolicy)->forceDelete($actor, new FormSubmission));
        self::assertFalse((new TenantPolicy)->restore($actor, new Tenant));
        self::assertFalse((new TenantPolicy)->forceDelete($actor, new Tenant));
    }

    public function test_unsupported_cms_and_tenant_permissions_are_not_declared(): void
    {
        foreach ([
            'CMS' => ['FormDefinitionResource', 'FormSubmissionResource', 'BlockTypeResource'],
            'Tenant' => ['TenantResource'],
        ] as $module => $resources) {
            $manifest = json_decode(file_get_contents(module_path($module, 'module.json')), true, 512, JSON_THROW_ON_ERROR);

            foreach ($manifest['surfaces']['resources'] as $entry) {
                if (! in_array(class_basename($entry['class'] ?? ''), $resources, true)) {
                    continue;
                }

                self::assertSame([], array_intersect(
                    ['restore', 'restore_any', 'force_delete', 'force_delete_any', 'delete', 'delete_any'],
                    $entry['permissions']['prefixes'],
                ), $module . ': ' . $entry['class']);
            }
        }
    }
}
