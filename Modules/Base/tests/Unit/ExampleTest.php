<?php

namespace Modules\Base\Tests\Unit;

use PHPUnit\Framework\TestCase;

class ExampleTest extends TestCase
{
    /**
     * A basic test example.
     */
    public function test_that_true_is_true(): void
    {
        $this->assertTrue(filter_var('true', FILTER_VALIDATE_BOOLEAN));
    }
}
