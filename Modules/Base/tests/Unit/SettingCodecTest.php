<?php

declare(strict_types=1);

namespace Modules\Base\Tests\Unit;

use DateTimeImmutable;
use InvalidArgumentException;
use Modules\Base\Settings\SettingCodec;
use Modules\Base\Settings\SettingsContext;
use PHPUnit\Framework\TestCase;

enum TestSettingStatus: string
{
    case Active = 'active';
}
class SettingCodecTest extends TestCase
{
    public function test_round_trip_types_and_decimal_precision(): void
    {
        $codec = new SettingCodec;

        foreach ([
            [
                'text',
                'string',
            ],
            [
                42,
                'integer',
            ],
            [
                4.25,
                'float',
            ],
            [
                '999999999999999999.0123',
                'decimal',
            ],
            [
                false,
                'boolean',
            ],
            [
                [
                    1,
                    2,
                ],
                'array',
            ],
            [
                ['key' => ['nested' => true]],
                'json',
            ],
        ] as [$value, $type]) {
            self::assertSame($value, $codec->decode($codec->encode($value, $type), $type));
        }
    }

    public function test_enum_and_dates_preserve_values(): void
    {
        $codec = new SettingCodec;
        $date = new DateTimeImmutable('2026-10-04T20:00:00+05:30');
        self::assertEquals($date, $codec->decode($codec->encode($date, 'datetime'), 'datetime'));
        self::assertSame(TestSettingStatus::Active, $codec->decode($codec->encode(TestSettingStatus::Active, 'enum'), 'enum', TestSettingStatus::class));
        self::assertSame('2026-10-04', $codec->decode($codec->encode($date, 'date'), 'date')->format('Y-m-d'));
    }

    public function test_boolean_strings_are_not_silently_true(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new SettingCodec)->decode('"false"', 'boolean');
    }

    public function test_invalid_integer_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new SettingCodec)->decode('1.5', 'integer');
    }

    public function test_settings_cache_keys_are_scoped(): void
    {
        self::assertSame('settings:central:general', (new SettingsContext('central', 'central'))->cacheKey('general'));
        self::assertNotSame((new SettingsContext('tenant', 'tenant', 'A'))
            ->cacheKey('general'), (new SettingsContext('tenant', 'tenant', 'B'))->cacheKey('general'));
    }

    public function test_invalid_calendar_dates_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new SettingCodec)->decode('"2026-02-31"', 'date');
    }

    public function test_integer_backed_enums_accept_numeric_form_state(): void
    {
        self::assertSame(IntSettingFixture::First, (new SettingCodec)->decode('"1"', 'enum', IntSettingFixture::class));
    }
}
enum IntSettingFixture: int
{
    case First = 1;
}
