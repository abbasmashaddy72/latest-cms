<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Feature;

use Filament\Forms\Components\Select;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Mockery;
use Tests\TestCase;

/** @internal */
enum ManyEnum: string
{
    case A = 'a';
    case B = 'b';
}

class SelectPreloadDefaultsTest extends TestCase
{
    public function test_static_options_are_preloaded_only_within_twenty_items(): void
    {
        self::assertTrue($this->select('small')->options(range(1, 20))->isPreloaded());
        self::assertFalse($this->select('large')->options(range(1, 21))->isPreloaded());
        self::assertTrue($this->select('grouped')
            ->options([
                'Group' => ['a' => 'A', 'b' => 'B'],
            ])->isPreloaded());
        self::assertFalse($this->select('empty')->options([])->isPreloaded());
    }

    public function test_enum_options_preload_and_dynamic_options_are_never_evaluated(): void
    {
        self::assertTrue($this->select('enum')->options(ManyEnum::class)->isPreloaded());

        $executed = false;
        $dynamic = $this->select('dynamic')
            ->options(function () use (&$executed): array {
                $executed = true;

                return ['a' => 'A'];
            });

        self::assertFalse($dynamic->isPreloaded());
        self::assertFalse($executed);
    }

    public function test_explicit_preload_overrides_the_global_policy(): void
    {
        self::assertTrue($this->select('large')
            ->options(range(1, 200))
            ->preload()
            ->isPreloaded());
        self::assertFalse($this->select('enum')
            ->options(ManyEnum::class)
            ->preload(false)
            ->isPreloaded());
    }

    private function select(string $name): Select
    {
        return Select::make($name)->container(Schema::make(Mockery::mock(HasSchemas::class)));
    }
}
