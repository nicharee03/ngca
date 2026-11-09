<?php

declare(strict_types=1);

namespace NGCA\Services;

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use RuntimeException;

final class StatementPdfGenerator
{
    private const TEMPLATE = 'resources/statement-template.xlsx';

    public function generate(
        array $statement,
        int $month,
        int $year
    ): string {
        $pluginDir = dirname(__DIR__, 2);
        $templatePath = $pluginDir . '/' . self::TEMPLATE;

        if (!is_file($templatePath)) {
            throw new RuntimeException('Statement template not found.');
        }

        $workbook = IOFactory::load($templatePath);
        $sheet = $workbook->getActiveSheet();

        // Increase font sizes.
        $sheet->getStyle('A8:D24')->getFont()->setSize(11);
        $sheet->getStyle('A29:D49')->getFont()->setSize(10);

        $apt = (string) $statement['apartment'];
        $details = $statement['details'] ?? [];
        $totals = $statement['totals'] ?? [];

        $name = trim(implode(' ', array_filter([
            $details['first_name'] ?? '',
            $details['last_name'] ?? '',
        ], static fn ($value) => trim((string) $value) !== '')));

        // Recipient, property and statement period.
        $sheet->setCellValue(
            'A8',
            'For the Attention of: ' . $name
        );

        $sheet->setCellValue(
            'A9',
            sprintf(
                'PROPERTY: FLAT %s, Nell Gwynn House, Sloane Avenue, London, SW3 3AU',
                $apt
            )
        );

        $sheet->setCellValue(
            'C10',
            strtoupper(date('M', mktime(0, 0, 0, $month, 1)))
        );

        $sheet->setCellValue('D10', $year);

        // Financial fields.
        $sheet->setCellValue(
            'D13',
            (float) ($totals['gross_rental_income'] ?? 0)
        );

        $sheet->setCellValue(
            'D14',
            -(float) ($totals['agency_commission'] ?? 0)
        );

        $sheet->setCellValue(
            'D15',
            (float) ($totals['commissionable_income'] ?? 0)
        );

        $sheet->setCellValue(
            'B20',
            (float) ($totals['invoice_vat'] ?? 0)
        );

        $sheet->setCellValue(
            'C20',
            (float) ($totals['invoice_gross'] ?? 0)
        );

        // Use the calculator's rounded financial totals.
        $sheet->setCellValue(
            'C17',
            (float) ($totals['ngca_commission'] ?? 0)
        );

        $sheet->setCellValue(
            'C18',
            (float) ($totals['commission_vat'] ?? 0)
        );

        $sheet->setCellValue(
            'C19',
            round(
                (float) ($totals['ngca_commission'] ?? 0) +
                (float) ($totals['commission_vat'] ?? 0),
                2
            )
        );

        $sheet->setCellValue(
            'C21',
            (float) ($totals['total_deductions'] ?? 0)
        );

        // Includes carried-forward balances from StatementCalculator.
        $netPayment = (float) ($totals['net_payment_due'] ?? 0);

        $sheet->setCellValue(
            'D23',
            $netPayment
        );

        $sheet->setCellValue('A30', 'Apartment ' . $apt);
        $sheet->setCellValue('A41', 'Apartment ' . $apt);

        // Clear example current-booking data.
        for ($row = 32; $row <= 37; $row++) {
            foreach (['A', 'B', 'C', 'D'] as $column) {
                $sheet->setCellValue($column . $row, null);
            }
        }

        // Clear example future-booking data.
        for ($row = 43; $row <= 48; $row++) {
            foreach (['A', 'B', 'C', 'D'] as $column) {
                $sheet->setCellValue($column . $row, null);
            }
        }

        $currentBookings = $statement['income'] ?? [];
        $futureBookings = $statement['future_bookings'] ?? [];

        // Expand current bookings if more than six records exist.
        $extraCurrentRows = max(
            0,
            count($currentBookings) - 6
        );

        if ($extraCurrentRows > 0) {
            $this->expandBookingRows(
                $sheet,
                38,
                37,
                $extraCurrentRows
            );
        }

        // Current-booking insertions move future bookings down.
        $futureStartRow = 43 + $extraCurrentRows;

        // Expand the future bookings table if necessary.
        $extraFutureRows = max(
            0,
            count($futureBookings) - 6
        );

        if ($extraFutureRows > 0) {
            $this->expandBookingRows(
                $sheet,
                49 + $extraCurrentRows,
                48 + $extraCurrentRows,
                $extraFutureRows
            );
        }

        // Populate booking records.
        $this->fillBookings(
            $sheet,
            $currentBookings,
            32
        );

        $this->fillBookings(
            $sheet,
            $futureBookings,
            $futureStartRow
        );

        // Update the Current Bookings total after inserting extra rows.
        $currentBookingsTotalRow = 38 + $extraCurrentRows;

        $sheet->setCellValue(
            'D' . $currentBookingsTotalRow,
            (float) ($totals['gross_rental_income'] ?? 0)
        );

        /*
         * Insert carried-forward balances after Sub Total.
         *
         * Row 19 is the expenditure subtotal.
         * Row 20 originally contains invoice charges.
         */
        $balances = $statement['balances'] ?? [];
        $balanceRowCount = count($balances);

        if ($balanceRowCount > 0) {
            $sheet->insertNewRowBefore(20, $balanceRowCount);

            foreach (array_values($balances) as $index => $balance) {
                $row = 20 + $index;

                $description = (string) (
                    $balance['description'] ?? ''
                );

                $amount = (float) (
                    $balance['amount'] ?? 0
                );

                // Copy the original row 20 cell formatting.
                $sourceRow = 20 + $balanceRowCount;

                foreach (['A', 'B', 'C', 'D'] as $column) {
                    $sheet->duplicateStyle(
                        $sheet->getStyle($column . $sourceRow),
                        $column . $row
                    );
                }

                // Description comes from the Balances worksheet.
                $sheet->setCellValue(
                    'A' . $row,
                    $description
                );

                // Preserve the amount's original sign.
                $sheet->setCellValue(
                    'C' . $row,
                    $amount
                );

                $sheet->getStyle('A' . $row)
                    ->getAlignment()
                    ->setWrapText(true)
                    ->setVertical(Alignment::VERTICAL_CENTER);

                $sheet->getStyle('C' . $row)
                    ->getNumberFormat()
                    ->setFormatCode('#,##0.00;-#,##0.00');

                // Negative balance: red description and amount.
                $color = $amount < 0 ? 'FF0000' : '000000';

                foreach (['A', 'C'] as $column) {
                    $sheet->getStyle($column . $row)
                        ->getFont()
                        ->getColor()
                        ->setRGB($color);
                }

                $sheet->getRowDimension($row)
                    ->setRowHeight(18);
            }
        }

        /*
         * Update the payment message if the final balance is negative.
         *
         * Rows below the inserted balances have shifted down.
         * Preserve the original template's text alignment and layout.
         */
        if ($netPayment < 0) {
            $paymentRow = 23 + $balanceRowCount;
            $messageRow = 24 + $balanceRowCount;

            foreach (['A', 'B', 'C', 'D'] as $column) {
                $paymentCell = $column . $paymentRow;
                $paymentText = (string) $sheet
                    ->getCell($paymentCell)
                    ->getValue();

                if (stripos($paymentText, 'PAYMENT DUE') !== false) {
                    $sheet->setCellValue(
                        $paymentCell,
                        'Net PAYMENT DUE TO NGCA:'
                    );

                    $sheet->getStyle($paymentCell)
                        ->getFont()
                        ->getColor()
                        ->setRGB('FF0000');
                }

                $messageCell = $column . $messageRow;
                $messageText = (string) $sheet
                    ->getCell($messageCell)
                    ->getValue();

                if (
                    stripos($messageText, 'To be Paid') !== false ||
                    stripos($messageText, 'Bank Account') !== false
                ) {
                    $sheet->setCellValue(
                        $messageCell,
                        'To be taken from your Future Bookings Income'
                    );

                    $sheet->getStyle($messageCell)
                        ->getFont()
                        ->getColor()
                        ->setRGB('FF0000');
                }
            }

            // Negative payment amount also appears in red.
            $sheet->getStyle('D' . $paymentRow)
                ->getFont()
                ->getColor()
                ->setRGB('FF0000');
        }

        // Include all inserted rows in the print area.
        $lastRow = 60 +
            $extraCurrentRows +
            $extraFutureRows +
            $balanceRowCount;

        $sheet->getPageSetup()
            ->setPaperSize(PageSetup::PAPERSIZE_A4)
            ->setOrientation(PageSetup::ORIENTATION_PORTRAIT)
            ->setFitToWidth(1)
            ->setFitToHeight(1)
            ->setFitToPage(true);

        $sheet->getPageSetup()->setPrintArea(
            'A1:D' . $lastRow
        );

        $sheet->getPageMargins()
            ->setLeft(0.2)
            ->setRight(0.2)
            ->setTop(0.2)
            ->setBottom(0.2);

        $sheet->getPageSetup()
            ->setHorizontalCentered(true);

        // Create a private temporary directory.
        $directory = sys_get_temp_dir() .
            '/ngca-' . bin2hex(random_bytes(12));

        if (!mkdir($directory, 0700) && !is_dir($directory)) {
            $workbook->disconnectWorksheets();

            throw new RuntimeException(
                'Unable to create temporary PDF directory.'
            );
        }

        $xlsxPath = $directory . '/statement.xlsx';
        $pdfPath = $directory . '/statement.pdf';

        try {
            $writer = IOFactory::createWriter(
                $workbook,
                'Xlsx'
            );

            $writer->save($xlsxPath);

            $workbook->disconnectWorksheets();

            // Use a separate LibreOffice profile per conversion.
            $profile = $directory . '/lo-profile';

            $command =
                'timeout 60s libreoffice ' .
                '-env:UserInstallation=' .
                escapeshellarg('file://' . $profile) . ' ' .
                '--headless --convert-to pdf ' .
                '--outdir ' . escapeshellarg($directory) . ' ' .
                escapeshellarg($xlsxPath) . ' 2>&1';

            $output = [];
            $exitCode = 0;

            exec($command, $output, $exitCode);

            if ($exitCode !== 0 || !is_file($pdfPath)) {
                throw new RuntimeException(
                    'Unable to convert the statement template to PDF.'
                );
            }

            $pdf = file_get_contents($pdfPath);

            if (
                $pdf === false ||
                substr($pdf, 0, 5) !== '%PDF-'
            ) {
                throw new RuntimeException(
                    'The PDF conversion produced an invalid file.'
                );
            }

            return $pdf;

        } finally {
            $workbook->disconnectWorksheets();

            // Remove generated files and LibreOffice profile.
            $this->removeDirectory($directory);
        }
    }

    /**
     * Insert additional booking rows while preserving formatting.
     */
    private function expandBookingRows(
        Worksheet $sheet,
        int $insertBeforeRow,
        int $copyFromRow,
        int $numberOfRows
    ): void {
        if ($numberOfRows <= 0) {
            return;
        }

        // Insert new rows without deleting existing
        // totals, notes or subsequent sections.
        $sheet->insertNewRowBefore(
            $insertBeforeRow,
            $numberOfRows
        );

        // Copy the original booking-row style.
        for ($i = 0; $i < $numberOfRows; $i++) {
            $newRow = $insertBeforeRow + $i;

            foreach (['A', 'B', 'C', 'D'] as $column) {
                $sheet->duplicateStyle(
                    $sheet->getStyle($column . $copyFromRow),
                    $column . $newRow
                );
            }

            // Preserve the original row height.
            $sheet->getRowDimension($newRow)
                ->setRowHeight(
                    $sheet->getRowDimension($copyFromRow)
                        ->getRowHeight()
                );
        }
    }

    /**
     * Populate booking rows in the Excel template.
     */
    private function fillBookings(
        Worksheet $sheet,
        array $bookings,
        int $startRow
    ): void {
        foreach (array_values($bookings) as $index => $booking) {
            $row = $startRow + $index;

            // Booking confirmation number.
            $sheet->setCellValue(
                'A' . $row,
                (string) ($booking['confirmation'] ?? '')
            );

            // Arrival and departure dates.
            foreach ([
                'B' => 'arrival',
                'C' => 'departure',
            ] as $column => $field) {
                $value = $booking[$field] ?? null;

                if ($value !== null && $value !== '') {
                    if ($value instanceof \DateTimeInterface) {
                        $value = Date::PHPToExcel($value);
                    }

                    if (!is_numeric($value)) {
                        throw new RuntimeException(
                            'Invalid booking date in the spreadsheet.'
                        );
                    }

                    $sheet->setCellValue(
                        $column . $row,
                        (float) $value
                    );

                    $sheet->getStyle($column . $row)
                        ->getNumberFormat()
                        ->setFormatCode('dd/mm/yyyy');
                }
            }

            // Booking income.
            $sheet->setCellValue(
                'D' . $row,
                (float) ($booking['amount'] ?? 0)
            );
        }
    }

    /**
     * Remove temporary Excel/PDF files and folders.
     */
    private function removeDirectory(
        string $directory
    ): void {
        if (!is_dir($directory)) {
            return;
        }

        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(
                $directory,
                \FilesystemIterator::SKIP_DOTS
            ),
            \RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($items as $item) {
            if ($item->isDir()) {
                rmdir($item->getPathname());
            } else {
                unlink($item->getPathname());
            }
        }

        rmdir($directory);
    }
}
