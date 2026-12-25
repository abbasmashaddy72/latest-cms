<?php

declare(strict_types=1);

namespace Modules\Base\Tests\Unit;

use Modules\Base\Models\BaseModel;
use Modules\CMS\Models\Page;
use Modules\Comms\Models\MessageOutbox;
use Modules\IAM\Models\CentralUser;
use ReflectionClass;
use ReflectionMethod;
use Tests\TestCase;

class ModelActivityDefaultsTest extends TestCase
{
    public function test_automatic_model_logging_requires_an_explicit_opt_in(): void
    {
        self::assertFalse((new ReflectionMethod(BaseModel::class, 'shouldLogActivity'))->invoke(new class extends BaseModel {}));
        self::assertTrue((new ReflectionMethod(Page::class, 'shouldLogActivity'))->invoke((new ReflectionClass(Page::class))->newInstanceWithoutConstructor()));
        self::assertFalse((new ReflectionMethod(MessageOutbox::class, 'shouldLogActivity'))->invoke((new ReflectionClass(MessageOutbox::class))->newInstanceWithoutConstructor()));
        self::assertTrue((new ReflectionMethod(CentralUser::class, 'shouldLogActivity'))->invoke((new ReflectionClass(CentralUser::class))->newInstanceWithoutConstructor()));
    }
}
