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

    public function testEachSheetTypeIsDetectedAndMapped(): void
    {
        $owners = $this->ownersWorkbook(['023']);

        $bookings = $this->workbook([
            'Income' => [
                self::INCOME_HEADERS,
                ['023', 'C1', '2026-11-01', '2026-11-05', 500],
            ],
            'Invoices' => [
                ['Apt', 'Description', 'Qnty', 'Net', 'VAT', 'Gross'],
                ['023', 'Cleaning', 2, 50, 10, 60],
            ],
            'Future' => [
                ['Apt', 'Conf.#', 'Arrival', 'Departure', 'Net Income'],
                ['023', 'F1', '2026-12-01', '2026-12-03', 300],
            ],
            'Balances' => [
                ['Apt', 'Text', 'Amount'],
                ['023', 'Brought forward', -25],
            ],
            // Unrecognised sheets are ignored, even with unknown Apts.
            'Notes' => [
                ['Apt', 'Comment'],
                ['999', 'Not a transaction'],
            ],
        ]);

        $apt = (new DataExtractor())
            ->extractApartments($owners, $bookings)['023'];

        $this->assertEquals([[
            'confirmation' => 'C1',
            'arrival' => '2026-11-01',
            'departure' => '2026-11-05',
            'amount' => 500,
        ]], $apt['income']);

        $this->assertEquals([[
            'description' => 'Cleaning',
            'quantity' => 2,
            'net' => 50,
            'vat' => 10,
            'gross' => 60,
        ]], $apt['invoices']);

        $this->assertEquals([[
            'confirmation' => 'F1',
            'arrival' => '2026-12-01',
            'departure' => '2026-12-03',
            'amount' => 300,
        ]], $apt['future_bookings']);

        $this->assertEquals([[
            'description' => 'Brought forward',
            'amount' => -25,
        ]], $apt['balances']);
    }

    public function testHeaderRowBelowTitleAndHeadingVariantsAreFound(): void
    {
        $owners = $this->workbook([
            'Owners' => [
                ['NGCA Apartment List'],
                [],
                ['APT #', 'first name', 'Last-Name', 'Email Address', 'Mobile Number'],
                ['023', 'Ada', 'Lovelace', 'ada@example.com', '07700 900000'],
            ],
        ]);

        $bookings = $this->workbook([
            'Income' => [
                ['November bookings'],
                ['apt', 'CONFIRMATION', 'ARRIVAL-DATE', 'departure_date', 'Amount'],
                ['023', 'C1', '2026-11-01', '2026-11-05', 500],
            ],
        ]);

        $apt = (new DataExtractor())
            ->extractApartments($owners, $bookings)['023'];

        $this->assertSame('Ada', $apt['details']['first_name']);
        $this->assertSame('Lovelace', $apt['details']['last_name']);
        $this->assertSame('ada@example.com', $apt['details']['email']);
        $this->assertSame('07700 900000', $apt['details']['phone']);
        $this->assertCount(1, $apt['income']);
    }

    public function testDuplicateApartmentInAptListIsRejected(): void
    {
        // "23" normalises to 023, so this is a duplicate.
        $owners = $this->ownersWorkbook(['023', '23']);

        $bookings = $this->workbook([
            'Income' => [self::INCOME_HEADERS],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'Duplicate apartment in Apartment List: 023'
        );

        (new DataExtractor())->extractApartments($owners, $bookings);
    }

    public function testAptListWithoutOwnerColumnsIsRejected(): void
    {
        $owners = $this->workbook([
            'Owners' => [
                ['Apt', 'Name'],
                ['023', 'Ada Lovelace'],
            ],
        ]);

        $bookings = $this->workbook([
            'Income' => [self::INCOME_HEADERS],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'No valid apartments were found in the Apartment List.'
        );

        (new DataExtractor())->extractApartments($owners, $bookings);
    }

    public function testUnreadableRowListIsCappedAtTen(): void
    {
        $owners = $this->ownersWorkbook(['023']);

        $rows = [self::INCOME_HEADERS];

        // Spreadsheet rows 2 to 13 are all unreadable.
        for ($i = 1; $i <= 12; $i++) {
            $rows[] = ['Studio ' . $i, 'C' . $i, '2026-11-01', '2026-11-05', 100];
        }

        $bookings = $this->workbook(['Income' => $rows]);

        try {
            (new DataExtractor())->extractApartments($owners, $bookings);
            $this->fail('Expected the upload to be rejected.');
        } catch (RuntimeException $error) {
            $message = $error->getMessage();

            $this->assertStringContainsString('Income row 2 ', $message);
            $this->assertStringContainsString('Income row 11 ', $message);
            $this->assertStringNotContainsString('Income row 12 ', $message);
            $this->assertStringContainsString('; and 2 more.', $message);
        }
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
