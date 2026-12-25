<?php

declare(strict_types=1);

namespace Modules\Base\Tests\Feature;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\Base\Traits\HasLocations;
use Tests\TestCase;

class LocatedRecord extends Model
{
    use HasLocations;

    protected $table = 'located_records';

    protected $fillable = [];
}
class LocationHistoryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('located_records', function (Blueprint $table): void {
            $table->id();
            $table->timestamps();
        });
        (require module_path('Base', 'database/migrations/2026_10_04_000038_create_locations_table.php'))->up();
    }

    public function test_polymorphic_history_and_latest_location(): void
    {
        $record = LocatedRecord::create();
        $other = LocatedRecord::create();
        $record->locations()->create([
            'latitude' => '17.3850',
            'longitude' => '78.4867',
            'provider' => 'openstreet_map',
            'source' => 'gps',
            'captured_at' => now()->subHour(),
        ]);
        $latest = $record->locations()->create([
            'latitude' => '17.4000',
            'longitude' => '78.5000',
            'provider' => 'openstreet_map',
            'source' => 'map',
            'captured_at' => now(),
        ]);
        self::assertSame(2, $record->locations()->count());
        self::assertSame($latest->id, $record->latestLocation->id);
        self::assertSame(0, $other->locations()->count());
    }

    public function test_invalid_coordinates_cannot_be_persisted(): void
    {
        $record = LocatedRecord::create();
        $this->expectException(ValidationException::class);
        $record->locations()->create([
            'latitude' => 91,
            'longitude' => 20,
        ]);
    }
}
