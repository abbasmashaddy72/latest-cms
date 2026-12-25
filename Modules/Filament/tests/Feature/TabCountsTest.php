<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Feature;

use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Filament\Tables\TabCounts;
use Tests\TestCase;

class TabCountsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('tab_count_rows', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('workspace_id');
            $table->string('status');
            $table->json('channels');
            $table->softDeletes();
        });
        DB::table('tab_count_rows')->insert([
            [
                'workspace_id' => 1,
                'status' => 'pending',
                'channels' => '["mail","database"]',
                'deleted_at' => null,
            ],
            [
                'workspace_id' => 1,
                'status' => 'ready',
                'channels' => '["mail"]',
                'deleted_at' => null,
            ],
            [
                'workspace_id' => 1,
                'status' => 'pending',
                'channels' => '["database"]',
                'deleted_at' => now(),
            ],
            [
                'workspace_id' => 2,
                'status' => 'pending',
                'channels' => '["mail"]',
                'deleted_at' => null,
            ],
        ]);
    }

    public function test_grouped_badges_query_once_and_rebuild_for_the_next_tab_set(): void
    {
        $source = fn (): Builder => TabCounts::withoutTrashed(TabCountRow::withTrashed()->where('workspace_id', 1));
        $count = TabCounts::grouped($source, 'status');

        DB::enableQueryLog();
        self::assertSame(1, $count('pending'));
        self::assertSame(1, $count('ready'));
        self::assertSame(0, $count('missing'));
        self::assertCount(1, DB::getQueryLog());
        DB::disableQueryLog();

        DB::table('tab_count_rows')->where('id', 2)->update(['status' => 'pending']);
        self::assertSame(2, TabCounts::grouped($source, 'status')('pending'));
        self::assertSame(1, TabCounts::grouped(fn (): Builder => TabCountRow::where('workspace_id', 2), 'status')('pending'));
    }

    public function test_conditional_badges_match_overlapping_tab_predicates_with_one_query(): void
    {
        $source = fn (): Builder => TabCountRow::where('workspace_id', 1)->orderBy('id');
        $tabs = [
            'all' => Tab::make('All'),
            'email' => Tab::make('Email')->modifyQueryUsing(fn (Builder $query): Builder => $query->whereJsonContains('channels', 'mail')),
            'pending_or_database' => Tab::make('Pending or Database')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where(
                    fn (Builder $group): Builder => $group->where('status', 'pending')->orWhereJsonContains('channels', 'database'),
                )),
            'empty' => Tab::make('Empty')->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'missing')),
        ];

        DB::enableQueryLog();
        $expected = array_map(fn (Tab $tab): int => $tab->modifyQuery($source())
            ->count(), $tabs);
        self::assertSame([
            'all' => 2,
            'email' => 2,
            'pending_or_database' => 1,
            'empty' => 0,
        ], $expected);
        self::assertCount(4, DB::getQueryLog());

        DB::flushQueryLog();
        TabCounts::attach($tabs, $source);
        self::assertSame($expected, array_map(fn (Tab $tab): int => (int) $tab->getBadge(), $tabs));
        self::assertCount(1, DB::getQueryLog());
        DB::disableQueryLog();
    }
}

class TabCountRow extends Model
{
    use SoftDeletes;

    protected $table = 'tab_count_rows';
}
