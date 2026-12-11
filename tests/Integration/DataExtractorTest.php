<?php

declare(strict_types=1);

namespace NGCA\Tests\Integration;

use NGCA\Services\DataExtractor;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Builds small workbooks on disk so the real templates and
 * owner data (kept out of git) are never needed.
 */
final class DataExtractorTest extends TestCase
{
    private const INCOME_HEADERS = [
        'Apt', 'Confirmation', 'Arrival Date', 'Departure Date', 'Amount',
    ];

    /** @var list<string> */
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }

        $this->files = [];
    }

    public function testEveryApartmentInAptListGetsAStatement(): void
    {
        $owners = $this->ownersWorkbook(['023', '101', '205']);

        $bookings = $this->workbook([
            'Income' => [
                self::INCOME_HEADERS,
                ['023', 'C1', '2026-11-01', '2026-11-05', 500],
                ['023', 'C2', '2026-11-10', '2026-11-12', 250.5],
            ],
            'Invoices' => [
                ['Apt', 'Description', 'Net', 'VAT', 'Gross'],
                ['101', 'Cleaning', 50, 10, 60],
            ],
        ]);

        $apartments = (new DataExtractor())
            ->extractApartments($owners, $bookings);

        // PHP stores keys like "101" as int 101, so compare as strings.
        $this->assertSame(
            ['023', '101', '205'],
            array_map('strval', array_keys($apartments))
        );
        $this->assertCount(2, $apartments['023']['income']);
        $this->assertCount(1, $apartments['101']['invoices']);
        $this->assertSame([], $apartments['205']['income']);
        $this->assertSame([], $apartments['205']['invoices']);
        $this->assertSame('Owner023', $apartments['023']['details']['last_name']);
    }

    public function testMissingApartmentIsRejected(): void
    {
        $owners = $this->ownersWorkbook(['023']);

        $bookings = $this->workbook([
            'Income' => [
                self::INCOME_HEADERS,
                ['023', 'C1', '2026-11-01', '2026-11-05', 500],
                ['512', 'C2', '2026-11-01', '2026-11-05', 300],
                ['404', 'C3', '2026-11-01', '2026-11-05', 300],
                ['404', 'C4', '2026-11-01', '2026-11-05', 100],
            ],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'These apartments are in the Bookings & Invoices file ' .
            'but not in the Apartment List: 404, 512. ' .
            'Add them to the Apartment List and upload both files again.'
        );

        (new DataExtractor())->extractApartments($owners, $bookings);
    }

    public function testUnreadableApartmentNumberIsRejectedWithItsRow(): void
    {
        $owners = $this->ownersWorkbook(['023']);

        $bookings = $this->workbook([
            'Income' => [
                self::INCOME_HEADERS,
                ['023', 'C1', '2026-11-01', '2026-11-05', 500],
                ['Studio 23', 'C2', '2026-11-01', '2026-11-05', 300],
            ],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Income row 3 ("Studio 23")');

        (new DataExtractor())->extractApartments($owners, $bookings);
    }

    public function testLetteredUnitIsNotTreatedAsTheNumberedApartment(): void
    {
        $owners = $this->ownersWorkbook(['023']);

        $bookings = $this->workbook([
            'Income' => [
                self::INCOME_HEADERS,
                ['23A', 'C1', '2026-11-01', '2026-11-05', 500],
            ],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Income row 2 ("23A")');

        (new DataExtractor())->extractApartments($owners, $bookings);
    }

    public function testBlankAndTotalRowsAreSkipped(): void
    {
        $owners = $this->ownersWorkbook(['023']);

        $bookings = $this->workbook([
            'Income' => [
                self::INCOME_HEADERS,
                ['023', 'C1', '2026-11-01', '2026-11-05', 500],
                [null, null, null, null, null],
                ['Total', null, null, null, 500],
                ['Grand Total', null, null, null, 500],
            ],
        ]);

        $apartments = (new DataExtractor())
            ->extractApartments($owners, $bookings);

        $this->assertCount(1, $apartments['023']['income']);
    }

    /**
     * Every documented format must reach apartment 023's statement.
     */
    #[DataProvider('apartmentFormats')]
    public function testApartmentFormatsAreNormalised(mixed $cell): void
    {
        $owners = $this->ownersWorkbook(['023']);

        $bookings = $this->workbook([
            'Income' => [
                self::INCOME_HEADERS,
                [$cell, 'C1', '2026-11-01', '2026-11-05', 500],
            ],
        ]);

        $apartments = (new DataExtractor())
            ->extractApartments($owners, $bookings);

        $this->assertCount(1, $apartments['023']['income']);
    }

    public static function apartmentFormats(): array
    {
        return [
            'hash with suffix' => ['#023,Two Bed+,Owner'],
            'apartment prefix' => ['Apartment 23'],
            'apt prefix' => ['Apt 23'],
            'apt. prefix' => ['Apt. 23'],
            'flat prefix' => ['Flat 23'],
            'bare string' => ['23'],
            'number cell' => [23],
        ];
    }

    /**
     * @param list<string> $apartments
     */
    private function ownersWorkbook(array $apartments): string
    {
        $rows = [['Apt', 'First Name', 'Last Name']];

        foreach ($apartments as $apt) {
            $rows[] = [$apt, 'Test', 'Owner' . $apt];
        }

        return $this->workbook(['Apartments' => $rows]);
    }

    /**
     * @param array<string, list<list<mixed>>> $sheets
     */
    private function workbook(array $sheets): string
    {
        $spreadsheet = new Spreadsheet();
        $spreadsheet->removeSheetByIndex(0);

        foreach ($sheets as $title => $rows) {
            $sheet = $spreadsheet->createSheet();
            $sheet->setTitle($title);

            foreach ($rows as $r => $row) {
                foreach ($row as $c => $value) {
                    if ($value !== null) {
                        // Explicit types keep "023" as text, not 23.
                        $sheet->setCellValueExplicit(
                            [$c + 1, $r + 1],
                            $value,
                            is_string($value)
                                ? \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING
                                : \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC
                        );
                    }
                }
            }
        }

        $path = tempnam(sys_get_temp_dir(), 'ngca-test-');
        $this->files[] = $path;

        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();

        return $path;
    }
}
