<?php

declare(strict_types=1);

namespace NGCA\Services;

use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use RuntimeException;

final class DataExtractor
{
    /**
     * Analyse two workbooks and match records by apartment.
     *
     * No personal or financial data is returned.
     *
     * @return array<string, int>
     */
    public function analyse(
        string $apartmentListPath,
        string $bookingsPath
    ): array {
        $owners = [];
        $duplicateOwners = [];
        $apartments = [];

        $counts = [
            'income' => 0,
            'invoices' => 0,
            'future_income' => 0,
            'balances' => 0,
        ];

        $ownerSheetsFound = 0;
        $bookingSheetsFound = 0;

        // Read apartment list records.
        $this->readWorkbook(
            $apartmentListPath,
            function (
                array $headers,
                Worksheet $sheet,
                int $firstDataRow
            ) use (
                &$owners,
                &$duplicateOwners,
                &$ownerSheetsFound
            ): void {
                if (!isset(
                    $headers['apt'],
                    $headers['firstname'],
                    $headers['lastname']
                )) {
                    return;
                }

                $ownerSheetsFound++;

                foreach (
                    $this->rows($sheet, $firstDataRow, $headers)
                    as $row
                ) {
                    $apt = $this->normalizeApartment(
                        $row['apt'] ?? null
                    );

                    if ($apt === null) {
                        continue;
                    }

                    if (isset($owners[$apt])) {
                        $duplicateOwners[$apt] = true;
                    }

                    $owners[$apt] = true;
                }
            }
        );

        if ($ownerSheetsFound === 0) {
            throw new RuntimeException(
                'Apartment List must contain Apt, First Name and Last Name columns.'
            );
        }

        // Read income, invoice and future booking records.
        $this->readWorkbook(
            $bookingsPath,
            function (
                array $headers,
                Worksheet $sheet,
                int $firstDataRow
            ) use (
                &$apartments,
                &$counts,
                &$bookingSheetsFound
            ): void {
                if (!isset($headers['apt'])) {
                    return;
                }

                $type = $this->detectType($headers);

                if ($type === null) {
                    return;
                }

                $bookingSheetsFound++;

                foreach (
                    $this->rows($sheet, $firstDataRow, $headers)
                    as $row
                ) {
                    $apt = $this->normalizeApartment(
                        $row['apt'] ?? null
                    );

                    if ($apt === null) {
                        continue;
                    }

                    $apartments[$apt] = true;
                    $counts[$type]++;
                }
            }
        );

        if ($bookingSheetsFound === 0) {
            throw new RuntimeException(
                'No recognised income, invoice or future booking worksheets were found.'
            );
        }

        if (array_sum($counts) === 0) {
            throw new RuntimeException(
                'No valid apartment records were found in the bookings workbook.'
            );
        }

        $matched = 0;
        $missing = 0;
        $ambiguous = 0;

        foreach (array_keys($apartments) as $apt) {
            if (isset($duplicateOwners[$apt])) {
                $ambiguous++;
            } elseif (isset($owners[$apt])) {
                $matched++;
            } else {
                $missing++;
            }
        }

        return [
            'owners' => count($owners),
            'apartments' => count($apartments),
            'matched' => $matched,
            'missing_owners' => $missing,
            'duplicate_owners' => count($duplicateOwners),
            'ambiguous_apartments' => $ambiguous,
            'income_records' => $counts['income'],
            'invoice_records' => $counts['invoices'],
            'future_records' => $counts['future_income'],
        ];
    }

    /**
     * Extract statement data grouped by apartment number.
     *
     * Every apartment in the Apartment List is retained.
     *
     * @return array<string, array<string, mixed>>
     */
    public function extractApartments(
        string $apartmentListPath,
        string $bookingsPath
    ): array {
        $apartments = [];
        $unknownApartments = [];
        $unreadableRows = [];
        $ownerSheetsFound = 0;

        // 1. Read the Apartment List as the master list.
        $this->readWorkbook(
            $apartmentListPath,
            function (
                array $headers,
                Worksheet $sheet,
                int $firstDataRow
            ) use (&$apartments, &$ownerSheetsFound): void {
                if (!isset(
                    $headers['apt'],
                    $headers['firstname'],
                    $headers['lastname']
                )) {
                    return;
                }

                $ownerSheetsFound++;

                foreach (
                    $this->rows($sheet, $firstDataRow, $headers)
                    as $row
                ) {
                    $apt = $this->normalizeApartment(
                        $row['apt'] ?? null
                    );

                    if ($apt === null) {
                        continue;
                    }

                    if (isset($apartments[$apt])) {
                        throw new RuntimeException(
                            'Duplicate apartment in Apartment List: ' . $apt
                        );
                    }

                    // Creates a statement even if there are no transactions.
                    $apartments[$apt] = $this->emptyApartment($apt);

                    $apartments[$apt]['details'] = [
                        'salutation' => $row['salutation'] ?? null,
                        'first_name' => $row['firstname'] ?? null,
                        'last_name' => $row['lastname'] ?? null,
                        'address_line_1' => $row['addressline1'] ?? null,
                        'address_line_2' => $row['adrdresline2']
                            ?? $row['addressline2']
                            ?? null,
                        'city' => $row['city'] ?? null,
                        'postcode' => $row['postcode'] ?? null,
                        'country' => $row['counttry']
                            ?? $row['country']
                            ?? null,

                        'phone' => $row['phone']
                            ?? $row['phonenumber']
                            ?? $row['telephone']
                            ?? $row['telephonenumber']
                            ?? $row['mobile']
                            ?? $row['mobilenumber']
                            ?? $row['contactnumber']
                            ?? null,

                        'email' => $row['email']
                            ?? $row['emailaddress']
                            ?? null,
                    ];
                }
            }
        );

        if ($ownerSheetsFound === 0 || $apartments === []) {
            throw new RuntimeException(
                'No valid apartments were found in the Apartment List.'
            );
        }

        // 2. Read transactions and reject unknown apartments.
        $this->readWorkbook(
            $bookingsPath,
            function (
                array $headers,
                Worksheet $sheet,
                int $firstDataRow
            ) use (
                &$apartments,
                &$unknownApartments,
                &$unreadableRows
            ): void {
                if (!isset($headers['apt'])) {
                    return;
                }

                $type = $this->detectType($headers);

                if ($type === null) {
                    return;
                }

                foreach (
                    $this->rows($sheet, $firstDataRow, $headers)
                    as $rowNumber => $row
                ) {
                    $apt = $this->normalizeApartment(
                        $row['apt'] ?? null
                    );

                    if ($apt === null) {
                        // Skipping a transaction would silently change
                        // an owner's payment, so only blank and
                        // totals rows may be ignored.
                        if (!$this->isIgnorableApartmentCell(
                            $row['apt'] ?? null
                        )) {
                            $unreadableRows[] = sprintf(
                                '%s row %d ("%s")',
                                $sheet->getTitle(),
                                $rowNumber,
                                trim((string) $row['apt'])
                            );
                        }

                        continue;
                    }

                    if (!isset($apartments[$apt])) {
                        $unknownApartments[$apt] = true;
                        continue;
                    }

                    if ($type === 'income') {
                        $apartments[$apt]['income'][] = [
                            'confirmation' => $row['confirmation'] ?? null,
                            'arrival' => $row['arrivaldate'] ?? null,
                            'departure' => $row['departuredate'] ?? null,
                            'amount' => $row['amount'] ?? null,
                        ];

                    } elseif ($type === 'invoices') {
                        $apartments[$apt]['invoices'][] = [
                            'description' => $row['description'] ?? null,
                            'quantity' => $row['qnty'] ?? null,
                            'net' => $row['net'] ?? null,
                            'vat' => $row['vat'] ?? null,
                            'gross' => $row['gross'] ?? null,
                        ];

                    } elseif ($type === 'future_income') {
                        $apartments[$apt]['future_bookings'][] = [
                            'confirmation' => $row['conf'] ?? null,
                            'arrival' => $row['arrival'] ?? null,
                            'departure' => $row['departure'] ?? null,
                            'amount' => $row['netincome'] ?? null,
                        ];

                    } elseif ($type === 'balances') {
                        $apartments[$apt]['balances'][] = [
                            'description' => $row['text'] ?? '',
                            'amount' => $row['amount'] ?? null,
                        ];
                    }
                }
            }
        );

        // 3. Stop the entire batch if any apartment number is unreadable.
        if ($unreadableRows !== []) {
            $shown = array_slice($unreadableRows, 0, 10);
            $more = count($unreadableRows) - count($shown);

            throw new RuntimeException(
                'The apartment number could not be read in: ' .
                implode('; ', $shown) .
                ($more > 0 ? '; and ' . $more . ' more' : '') .
                '. Correct the Apt column and upload again.'
            );
        }

        // 4. Stop the entire batch if any apartment is missing.
        if ($unknownApartments !== []) {
            $missing = array_keys($unknownApartments);
            sort($missing, SORT_NATURAL);

            throw new RuntimeException(
                'Following Apts need to be added and please reupload ' .
                'the Apt List file once done: ' .
                implode(', ', $missing)
            );
        }

        ksort($apartments, SORT_NATURAL);

        return $apartments;
    }

    /**
     * Create a consistent apartment record.
     */
    private function emptyApartment(string $apt): array
    {
        return [
            'apartment' => $apt,
            'details' => [],
            'income' => [],
            'invoices' => [],
            'future_bookings' => [],
            'balances' => [],
        ];
    }

    /**
     * Read every worksheet without relying on its name.
     */
    private function readWorkbook(
        string $path,
        callable $callback
    ): void {
        $reader = new Xlsx();
        $reader->setReadDataOnly(true);

        $workbook = $reader->load($path);

        try {
            foreach ($workbook->getWorksheetIterator() as $sheet) {
                $headerRow = $this->findHeaderRow($sheet);

                if ($headerRow === null) {
                    continue;
                }

                $callback(
                    $headerRow['headers'],
                    $sheet,
                    $headerRow['row'] + 1
                );
            }
        } finally {
            $workbook->disconnectWorksheets();
        }
    }

    /**
     * Find a header row near the top of a worksheet.
     *
     * @return array{headers: array<string, int>, row: int}|null
     */
    private function findHeaderRow(Worksheet $sheet): ?array
    {
        $lastRow = min($sheet->getHighestDataRow(), 15);

        for ($row = 1; $row <= $lastRow; $row++) {
            $values = $sheet->rangeToArray(
                'A' . $row . ':' .
                $sheet->getHighestDataColumn() . $row,
                null,
                false,
                false,
                false
            )[0] ?? [];

            $headers = [];

            foreach ($values as $index => $value) {
                $key = $this->normalizeHeading($value);

                if ($key !== '') {
                    $headers[$key] = $index + 1;
                }
            }

            if (
                isset($headers['apt']) &&
                (
                    isset(
                        $headers['firstname'],
                        $headers['lastname']
                    ) ||
                    $this->detectType($headers) !== null
                )
            ) {
                return [
                    'headers' => $headers,
                    'row' => $row,
                ];
            }
        }

        return null;
    }

    /**
     * Yield the fields identified by the header row.
     */
    private function rows(
        Worksheet $sheet,
        int $firstDataRow,
        array $headers
    ): iterable {
        $lastRow = $sheet->getHighestDataRow();

        for (
            $rowNumber = $firstDataRow;
            $rowNumber <= $lastRow;
            $rowNumber++
        ) {
            $result = [];

            foreach ($headers as $field => $column) {
                $value = $sheet->getCell(
                    [$column, $rowNumber]
                )->getCalculatedValue();

                $result[$field] = $value;
            }

            // Keyed by spreadsheet row number for error messages.
            yield $rowNumber => $result;
        }
    }

    /**
     * Standardise headings by removing spaces and punctuation.
     */
    private function normalizeHeading(mixed $value): string
    {
        $text = strtolower(trim((string) ($value ?? '')));

        return preg_replace('/[^a-z0-9]+/', '', $text) ?? '';
    }

    /**
     * Identify dataset type from its columns.
     */
    private function detectType(array $headers): ?string
    {
        // Balances: Apt#, Text, Amount
        if (
            isset($headers['text']) &&
            isset($headers['amount'])
        ) {
            return 'balances';
        }

        // Future Income: Conf.#, Arrival, Departure, Net Income
        if (
            isset($headers['conf']) &&
            isset($headers['arrival']) &&
            isset($headers['departure']) &&
            isset($headers['netincome'])
        ) {
            return 'future_income';
        }

        // Invoices: Description, Net, VAT, Gross
        if (
            isset($headers['description']) &&
            isset($headers['net']) &&
            isset($headers['vat']) &&
            isset($headers['gross'])
        ) {
            return 'invoices';
        }

        // Income: Confirmation, Arrival Date, Departure Date, Amount
        if (
            isset($headers['confirmation']) &&
            isset($headers['arrivaldate']) &&
            isset($headers['departuredate']) &&
            isset($headers['amount'])
        ) {
            return 'income';
        }

        return null;
    }

    /**
     * Convert apartment references to a consistent key.
     *
     * Examples:
     * "#023,Two Bed+,Owner" => "023"
     * "Apartment 23"       => "023"
     * "Apt. 23"            => "023"
     * "23"                 => "023"
     * "23A"                => null (a lettered unit is not apartment 023)
     */
    private function normalizeApartment(mixed $value): ?string
    {
        if (!is_string($value) && !is_numeric($value)) {
            return null;
        }

        $text = trim((string) $value);

        if (!preg_match(
            '/^(?:#|apartment\s*|apt\.?\s*|flat\s*)?(\d{1,4})(?![a-z0-9])/i',
            $text,
            $matches
        )) {
            return null;
        }

        $number = ltrim($matches[1], '0');

        if ($number === '') {
            return null;
        }

        return str_pad($number, 3, '0', STR_PAD_LEFT);
    }

    /**
     * Whether a transaction row without an apartment number may be
     * skipped: a blank cell or a totals row such as "Grand Total".
     */
    private function isIgnorableApartmentCell(mixed $value): bool
    {
        $text = trim((string) ($value ?? ''));

        return $text === '' ||
            preg_match('/^(?:grand\s+|sub\s*-?\s*)?totals?\b/i', $text) === 1;
    }
}
