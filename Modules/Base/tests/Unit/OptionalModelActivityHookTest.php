<?php

declare(strict_types=1);

namespace Modules\Base\Tests\Unit;

use Modules\Base\Models\BaseModel;
use Modules\IAM\Models\BaseUser;
use Modules\InCore\Models\Customer;
use Modules\InCore\Models\SubAgent;
use ReflectionMethod;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Tests\TestCase;

class OptionalModelActivityHookTest extends TestCase
{
    public function test_base_model_logging_is_disabled_by_default_and_can_be_opted_in(): void
    {
        $disabled = new class extends BaseModel {};
        $enabled = new class extends BaseModel
        {
            protected function shouldLogActivity(): bool
            {
                return true;
            }
        };

        self::assertTrue((new ReflectionMethod($enabled, 'shouldLogActivity'))->invoke($enabled));
        self::assertFalse((new ReflectionMethod($disabled, 'shouldLogActivity'))->invoke($disabled));
        self::assertFalse((new ReflectionMethod($disabled, 'shouldLogEvent'))->invoke($disabled, 'updated'));
    }

    public function test_authentication_models_expose_the_same_opt_out_without_changing_audit_events(): void
    {
        foreach ([new class extends BaseUser {}, new Customer, new SubAgent] as $model) {
            $class = $model::class;
            $method = new ReflectionMethod($class, 'shouldLogActivity');
            self::assertTrue($method->isProtected(), $class);
            self::assertContains(LogsActivity::class, class_uses_recursive($class), $class);
            self::assertTrue($method->invoke($model), $class);
        }
    }
}
