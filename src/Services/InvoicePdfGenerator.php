<?php

declare(strict_types=1);

namespace NGCA\Services;

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use RuntimeException;

final class InvoicePdfGenerator
{
    private const TEMPLATE = 'resources/invoice-template.xlsx';

    // Revised invoice template.
    private const FIRST_INVOICE_ROW = 22;
    private const LAST_INVOICE_ROW = 24;

    private const TOTAL_ROW = 26;
    private const VAT_START_ROW = 29;
    private const LAST_PRINT_ROW = 35;

    public function generate(
        array $statement,
        int $month,
        int $year
    ): string {
        $templatePath = dirname(__DIR__, 2)
            . '/' . self::TEMPLATE;

        if (!is_file($templatePath)) {
            throw new RuntimeException(
                'Invoice template not found.'
            );
        }

        $workbook = IOFactory::load($templatePath);
        $sheet = $workbook->getActiveSheet();

        $sheet->setCellValue('C9', 'Invoice no.: Pending');
        $sheet->setCellValue('C10', 'Date Created: ' . wp_date('d/m/Y'));

        $sheet->setCellValue('D9', null);
        $sheet->setCellValue('D10', null);

        $apt = (string) ($statement['apartment'] ?? '');
        $details = $statement['details'] ?? [];
        $totals = $statement['totals'] ?? [];
        $invoices = array_values(
            $statement['invoices'] ?? []
        );

        if ($apt === '') {
            throw new RuntimeException(
                'Invoice has no apartment number.'
            );
        }

        try {
            /*
             * 1. Owner information.
             *
             * The revised template has a merged contact
             * area in A10:A14.
             */
            $fullName = trim(implode(' ', array_filter([
                $details['first_name'] ?? '',
                $details['last_name'] ?? '',
            ], static fn ($value) =>
                trim((string) $value) !== ''
            )));

            $contactFields = [
                trim($apt . ' ' . $fullName),
                $details['address_line_1'] ?? '',
                $details['address_line_2'] ?? '',
                $details['city'] ?? '',
                $details['postcode'] ?? '',
                $details['country'] ?? '',
                $details['phone'] ?? '',
                $details['email'] ?? '',
            ];

            $contactFields = array_values(array_filter(
                array_map(
                    static fn ($value): string =>
                        trim((string) ($value ?? '')),
                    $contactFields
                ),
                static fn (string $value): bool =>
                    $value !== ''
            ));

            // Remove old contents from the former name cell.
            $sheet->setCellValue('A9', null);

            $sheet->setCellValueExplicit(
                'A10',
                implode("\n", $contactFields),
                DataType::TYPE_STRING
            );

            $sheet->getStyle('A10')
                ->getAlignment()
                ->setWrapText(true)
                ->setVertical(Alignment::VERTICAL_TOP);

            // Give the five merged rows enough total
            // height to show all contact-information lines.
            $contactRowHeight = max(
                15.75,
                ceil(count($contactFields) * 12 / 5)
            );

            for ($row = 10; $row <= 14; $row++) {
                $sheet->getRowDimension($row)
                    ->setRowHeight($contactRowHeight);
            }

            // Clear the template's example due date.
            // Do not invent a due date for new invoices.
            $sheet->setCellValue('C14', 'Due Date:');
            $sheet->setCellValue('D14', null);

            /*
             * 2. Clear the three original invoice rows.
             */
            for (
                $row = self::FIRST_INVOICE_ROW;
                $row <= self::LAST_INVOICE_ROW;
                $row++
            ) {
                foreach (
                    ['A', 'B', 'C', 'D', 'E']
                    as $column
                ) {
                    $sheet->setCellValue(
                        $column . $row,
                        null
                    );
                }
            }

            /*
             * 3. Expand invoice table.
             *
             * Insert rows before row 25 to preserve
             * the existing total and VAT sections.
             */
            $capacity = self::LAST_INVOICE_ROW
                - self::FIRST_INVOICE_ROW + 1;

            $extraRows = max(
                0,
                count($invoices) - $capacity
            );

            if ($extraRows > 0) {
                $this->expandInvoiceRows(
                    $sheet,
                    self::LAST_INVOICE_ROW + 1,
                    self::LAST_INVOICE_ROW,
                    $extraRows
                );
            }

            /*
             * 4. Populate every invoice charge.
             */
            foreach ($invoices as $index => $invoice) {
                $row = self::FIRST_INVOICE_ROW + $index;

                $description = (string) (
                    $invoice['description'] ?? ''
                );

                $sheet->setCellValueExplicit(
                    'A' . $row,
                    $description,
                    DataType::TYPE_STRING
                );

                $sheet->getStyle('A' . $row)
                    ->getAlignment()
                    ->setWrapText(true)
                    ->setVertical(
                        Alignment::VERTICAL_CENTER
                    );

                // Estimate wrapped lines using 80 characters
                // per line, including explicit line breaks.
                $estimatedLines = 0;

                foreach (
                    preg_split('/\R/u', $description) ?: [$description]
                    as $line
                ) {
                    $estimatedLines += max(
                        1,
                        (int) ceil(mb_strlen($line) / 80)
                    );
                }

                $sheet->getRowDimension($row)
                    ->setRowHeight(14 * $estimatedLines + 2);

                $quantity = $invoice['quantity']
                    ?? $invoice['qnty']
                    ?? null;

                if (!is_numeric($quantity)) {
                    throw new RuntimeException(
                        'Invalid invoice quantity for apartment ' .
                        $apt . ', line ' . ($index + 1)
                    );
                }

                $sheet->setCellValue(
                    'B' . $row,
                    (float) $quantity
                );

                foreach ([
                    'C' => 'net',
                    'D' => 'vat',
                    'E' => 'gross',
                ] as $column => $field) {
                    $value = $invoice[$field] ?? null;

                    if (!is_numeric($value)) {
                        throw new RuntimeException(
                            'Invalid invoice ' . $field .
                            ' for apartment ' . $apt .
                            ', line ' . ($index + 1)
                        );
                    }

                    $sheet->setCellValue(
                        $column . $row,
                        round(
                            (float) $value,
                            2,
                            PHP_ROUND_HALF_UP
                        )
                    );
                }
            }

            /*
             * 5. Invoice totals.
             *
             * These rows shift down automatically
             * after inserting extra invoice lines.
             */
            $totalRow = self::TOTAL_ROW + $extraRows;
            $vatStartRow =
                self::VAT_START_ROW + $extraRows;

            $lastPrintRow =
                self::LAST_PRINT_ROW + $extraRows;

            $sheet->setCellValue(
                'C' . $totalRow,
                (float) ($totals['invoice_net'] ?? 0)
            );

            $sheet->setCellValue(
                'D' . $totalRow,
                (float) ($totals['invoice_vat'] ?? 0)
            );

            $sheet->setCellValue(
                'E' . $totalRow,
                (float) ($totals['invoice_gross'] ?? 0)
            );

            /*
             * 6. VAT breakdown.
             */
            $vatBreakdown = $this->calculateVatBreakdown(
                $invoices,
                $apt
            );

            $vatRows = [
                '12.5' => 0,
                '5' => 1,
                '0' => 2,
                '20' => 3,
                '4' => 4,
            ];

            foreach ($vatRows as $rate => $offset) {
                $row = $vatStartRow + $offset;

                $values = $vatBreakdown[$rate]
                    ?? ['net' => 0, 'vat' => 0];

                $sheet->setCellValue(
                    'B' . $row,
                    $values['net'] / 100
                );

                $sheet->setCellValue(
                    'D' . $row,
                    $values['vat'] / 100
                );
            }

            /*
             * 7. PDF print settings.
             *
             * Use the original template's
             * fonts, logo, borders and footer.
             */
            $sheet->getPageSetup()
                ->setPaperSize(PageSetup::PAPERSIZE_A4)
                ->setOrientation(
                    PageSetup::ORIENTATION_PORTRAIT
                )
                ->setFitToWidth(1)
                ->setFitToHeight(1)
                ->setFitToPage(true);

            $sheet->getPageSetup()->setPrintArea(
                'A1:E' . $lastPrintRow
            );

            $sheet->getPageMargins()
                ->setLeft(0.2)
                ->setRight(0.2)
                ->setTop(0.2)
                ->setBottom(0.2);

            $sheet->getPageSetup()
                ->setHorizontalCentered(true);

            /*
             * 8. Convert Excel template to PDF.
             */
            $directory = sys_get_temp_dir()
                . '/ngca-invoice-'
                . bin2hex(random_bytes(12));

            if (!mkdir($directory, 0700)) {
                throw new RuntimeException(
                    'Could not create invoice temporary directory.'
                );
            }

            try {
                $xlsxPath = $directory . '/invoice.xlsx';
                $pdfPath = $directory . '/invoice.pdf';

                IOFactory::createWriter(
                    $workbook,
                    'Xlsx'
                )->save($xlsxPath);

                $workbook->disconnectWorksheets();

                $profile = $directory . '/lo-profile';

                $command =
                    'timeout 60s libreoffice ' .
                    '-env:UserInstallation=' .
                    escapeshellarg('file://' . $profile) . ' ' .
                    '--headless --convert-to pdf ' .
                    '--outdir ' .
                    escapeshellarg($directory) . ' ' .
                    escapeshellarg($xlsxPath) . ' 2>&1';

                $output = [];
                $exitCode = 0;

                exec($command, $output, $exitCode);

                if (
                    $exitCode !== 0 ||
                    !is_file($pdfPath)
                ) {
                    throw new RuntimeException(
                        'Could not convert invoice for apartment ' .
                        $apt . ' to PDF.'
                    );
                }

                $pdf = file_get_contents($pdfPath);

                if (
                    $pdf === false ||
                    substr($pdf, 0, 5) !== '%PDF-'
                ) {
                    throw new RuntimeException(
                        'Invalid invoice PDF for apartment ' .
                        $apt
                    );
                }

                return $pdf;

            } finally {
                $this->removeDirectory($directory);
            }

        } finally {
            $workbook->disconnectWorksheets();
        }
    }

    /**
     * Expand the invoice table using the formatting
     * from the last correctly formatted row (24).
     */
    private function expandInvoiceRows(
        Worksheet $sheet,
        int $insertBeforeRow,
        int $copyFromRow,
        int $numberOfRows
    ): void {
        $sheet->insertNewRowBefore(
            $insertBeforeRow,
            $numberOfRows
        );

        for ($i = 0; $i < $numberOfRows; $i++) {
            $row = $insertBeforeRow + $i;

            foreach (
                ['A', 'B', 'C', 'D', 'E']
                as $column
            ) {
                $sheet->duplicateStyle(
                    $sheet->getStyle(
                        $column . $copyFromRow
                    ),
                    $column . $row
                );
            }

            $sheet->getRowDimension($row)
                ->setRowHeight(14);
        }
    }

    /**
     * Group invoice charges by applicable VAT rate.
     * All arithmetic uses integer pence.
     */
    private function calculateVatBreakdown(
        array $invoices,
        string $apt
    ): array {
        $rates = [0, 4, 5, 12.5, 20];
        $groups = [];

        foreach ($invoices as $invoice) {
            foreach (['net', 'vat'] as $field) {
                if (!is_numeric($invoice[$field] ?? null)) {
                    throw new RuntimeException(
                        'Invalid ' . $field .
                        ' in invoice for apartment ' . $apt
                    );
                }
            }

            $net = (int) round(
                (float) $invoice['net'] * 100,
                0,
                PHP_ROUND_HALF_UP
            );

            $vat = (int) round(
                (float) $invoice['vat'] * 100,
                0,
                PHP_ROUND_HALF_UP
            );

            $matchedRate = null;

            foreach ($rates as $rate) {
                $expectedVat = (int) round(
                    $net * $rate / 100,
                    0,
                    PHP_ROUND_HALF_UP
                );

                if (abs($expectedVat - $vat) <= 1) {
                    $matchedRate = $rate;
                    break;
                }
            }

            if ($matchedRate === null) {
                throw new RuntimeException(
                    'Unrecognised VAT rate for apartment ' .
                    $apt
                );
            }

            $key = (string) $matchedRate;

            $groups[$key] ??= [
                'net' => 0,
                'vat' => 0,
            ];

            $groups[$key]['net'] += $net;
            $groups[$key]['vat'] += $vat;
        }

        return $groups;
    }

    /**
     * Delete temporary files after conversion.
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
                @rmdir($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }

        @rmdir($directory);
    }
}
