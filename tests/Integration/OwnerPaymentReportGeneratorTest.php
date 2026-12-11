<?php

declare(strict_types=1);

namespace NGCA\Tests\Integration;

use NGCA\Services\OwnerPaymentReportGenerator;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class OwnerPaymentReportGeneratorTest extends TestCase
{
    public function testReportListsPaymentsAndAmountsDue(): void
    {
        // Deliberately out of order: the report sorts by apartment.
        $sheet = $this->generate([
            '205' => $this->statement('Grace', 'Hopper', 'grace@example.com', 0),
            '101' => $this->statement('Alan', 'Turing', 'alan@example.com', 250.5),
            '023' => $this->statement('Ada', 'Lovelace', 'ada@example.com', -40.25),
        ], 11, 2026);

        $this->assertSame(
            'November 2026 Owner Payment Report',
            $sheet->getCell('A1')->getValue()
        );

        // Apartment numbers stay text, so 023 keeps its leading zero.
        $this->assertSame('023', $sheet->getCell('A3')->getValue());
        $this->assertSame('101', $sheet->getCell('A4')->getValue());
        $this->assertSame('205', $sheet->getCell('A5')->getValue());

        $this->assertSame('Ada Lovelace', $sheet->getCell('B3')->getValue());
        $this->assertSame('ada@example.com', $sheet->getCell('E3')->getValue());

        // An owner who owes money goes in "Amount Due to NGCA".
        $this->assertNull($sheet->getCell('C3')->getValue());
        $this->assertEquals(-40.25, $sheet->getCell('D3')->getValue());

        $this->assertEquals(250.5, $sheet->getCell('C4')->getValue());
        $this->assertNull($sheet->getCell('D4')->getValue());

        // Zero counts as a payment, not an amount due.
        $this->assertEquals(0, $sheet->getCell('C5')->getValue());
        $this->assertNull($sheet->getCell('D5')->getValue());

        $this->assertSame('TOTAL', $sheet->getCell('B6')->getValue());
        $this->assertEquals(250.5, $sheet->getCell('C6')->getValue());
        $this->assertEquals(-40.25, $sheet->getCell('D6')->getValue());
    }

    public function testTotalsAreAddedInPence(): void
    {
        $sheet = $this->generate([
            '023' => $this->statement('A', 'One', '', 0.1),
            '101' => $this->statement('B', 'Two', '', 0.2),
        ], 1, 2026);

        // 0.1 + 0.2 in floats is 0.30000000000000004.
        $this->assertSame(0.3, (float) $sheet->getCell('C5')->getValue());
    }

    #[DataProvider('invalidPeriods')]
    public function testInvalidPeriodIsRejected(int $month, int $year): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Invalid payment report period.');

        (new OwnerPaymentReportGenerator())->generate([], $month, $year);
    }

    public static function invalidPeriods(): array
    {
        return [
            'month 0' => [0, 2026],
            'month 13' => [13, 2026],
            'year too early' => [1, 2019],
            'year too late' => [1, 2101],
        ];
    }

    private function statement(
        string $first,
        string $last,
        string $email,
        float $netPaymentDue
    ): array {
        return [
            'details' => [
                'first_name' => $first,
                'last_name' => $last,
                'email' => $email,
            ],
            'totals' => [
                'net_payment_due' => $netPaymentDue,
            ],
        ];
    }

    /**
     * Generate the report and read it back as a worksheet.
     */
    private function generate(array $statements, int $month, int $year): Worksheet
    {
        $contents = (new OwnerPaymentReportGenerator())
            ->generate($statements, $month, $year);

        $path = tempnam(sys_get_temp_dir(), 'ngca-test-');

        try {
            file_put_contents($path, $contents);

            return (new Xlsx())->load($path)->getActiveSheet();
        } finally {
            @unlink($path);
        }
    }
}
