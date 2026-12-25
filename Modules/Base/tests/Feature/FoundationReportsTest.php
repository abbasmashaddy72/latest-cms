<?php

declare(strict_types=1);

namespace Modules\Base\Tests\Feature;

use DateTimeImmutable;
use InvalidArgumentException;
use Maatwebsite\Excel\Excel;
use Modules\Base\Excel\Sheets\BaseSheet;
use Modules\Base\Payments\CapturedPayment;
use Modules\Base\ValueObjects\Money;
use OverflowException;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;

class FoundationReportsTest extends TestCase
{
    public function test_formula_like_strings_are_text_but_numeric_money_and_dates_remain_numeric(): void
    {
        $sheet = new class('Fixture', collect()) extends BaseSheet {};
        $book = new Spreadsheet;
        $worksheet = $book->getActiveSheet();

        foreach ([
            '=SUM(1,2)',
            '+cmd',
            '-cmd',
            '@cmd',
            " \t=1+1",
            '﻿=1+1',
            '-12.34',
        ] as $index => $value) {
            $cell = $worksheet->getCell('A' . ($index + 1));
            $sheet->bindValue($cell, $value);
            self::assertSame(DataType::TYPE_STRING, $cell->getDataType());
            self::assertSame($value, $cell->getValue());
        }
        $sheet->bindValue($worksheet->getCell('B1'), -12.34);
        $date = Date::PHPToExcel(new DateTimeImmutable('2026-10-06T00:00:00Z'));
        $sheet->bindValue($worksheet->getCell('B2'), $date);
        self::assertSame(DataType::TYPE_NUMERIC, $worksheet->getCell('B1')->getDataType());
        self::assertSame(-12.34, $worksheet->getCell('B1')->getValue());
        self::assertSame(DataType::TYPE_NUMERIC, $worksheet->getCell('B2')->getDataType());
        self::assertSame($date, $worksheet->getCell('B2')->getValue());
        $book->disconnectWorksheets();
    }

    public function test_actual_workbook_notes_legend_and_untrusted_data_cannot_be_formulas(): void
    {
        $sheet = new class('Fixture', collect([['=1+1', 12.34]]), ['Untrusted', 'Amount'], legendRows: [['@hidden', -9.25]], notesRow: '+unsafe') extends BaseSheet {};
        $bytes = app('excel')->raw($sheet, Excel::XLSX);
        $path = tempnam(sys_get_temp_dir(), 'foundation_workbook_');
        file_put_contents($path, $bytes);

        try {
            // The export library leaves its custom binder globally selected.
            // The reader must use its own binder when verifying numeric file values.
            Cell::setValueBinder(new DefaultValueBinder);
            $book = IOFactory::load($path);
            $worksheet = $book->getActiveSheet();
            self::assertSame(DataType::TYPE_STRING, $worksheet->getCell('A1')->getDataType());
            self::assertSame('+unsafe', $worksheet->getCell('A1')->getValue());
            self::assertSame(DataType::TYPE_STRING, $worksheet->getCell('A3')->getDataType());
            self::assertSame('@hidden', $worksheet->getCell('A3')->getValue());
            self::assertSame(DataType::TYPE_STRING, $worksheet->getCell('A5')->getDataType());
            self::assertSame('=1+1', $worksheet->getCell('A5')->getValue());
            self::assertSame(12.34, $worksheet->getCell('B5')->getValue());
            self::assertSame(-9.25, $worksheet->getCell('B3')->getValue());
            self::assertSame(DataType::TYPE_NUMERIC, $worksheet->getCell('B3')->getDataType());
            $book->disconnectWorksheets();
        } finally {
            unlink($path);
        }
    }

    public function test_money_value_object_reuses_exact_decimal_arithmetic_and_event_amounts(): void
    {
        $a = Money::fromDecimal('0.10', 'INR');
        $b = Money::fromDecimal('0.20', 'INR');
        self::assertSame(30, $a->plus($b)->minorUnits);
        self::assertSame('0.30', $a->plus($b)->decimal());
        self::assertSame('-0.01', Money::fromDecimal('-0.01', 'INR')->decimal());
        self::assertSame('12.34', (new CapturedPayment('order-1', 'payment-1', 1234, 'INR'))->money()->decimal());
        $this->expectException(InvalidArgumentException::class);
        $a->plus(Money::fromDecimal('0.20', 'USD'));
    }

    public function test_owned_numeric_formats_preserve_negative_decimal_money_without_accepting_formulas(): void
    {
        $sheet = new class('Fixture', collect()) extends BaseSheet
        {
            public function columnFormats(): array
            {
                return ['B' => '0.00'];
            }
        };
        $book = new Spreadsheet;
        $worksheet = $book->getActiveSheet();
        $sheet->bindValue($worksheet->getCell('B1'), '-12.34');
        $sheet->bindValue($worksheet->getCell('B2'), '-1+cmd');
        $sheet->bindValue($worksheet->getCell('A1'), '-12.34');
        $sheet->bindValue($worksheet->getCell('C1'), new Money(-1234, 'INR'));
        self::assertSame(DataType::TYPE_NUMERIC, $worksheet->getCell('B1')->getDataType());
        self::assertSame(-12.34, $worksheet->getCell('B1')->getValue());
        self::assertSame(DataType::TYPE_STRING, $worksheet->getCell('B2')->getDataType());
        self::assertSame(DataType::TYPE_STRING, $worksheet->getCell('A1')->getDataType());
        self::assertSame(DataType::TYPE_NUMERIC, $worksheet->getCell('C1')->getDataType());
        self::assertSame(-12.34, $worksheet->getCell('C1')->getValue());
        $book->disconnectWorksheets();
    }

    public function test_money_overflow_is_rejected_instead_of_cast_to_float(): void
    {
        $this->expectException(OverflowException::class);
        (new Money(PHP_INT_MAX, 'INR'))->plus(new Money(1, 'INR'));
    }
}
