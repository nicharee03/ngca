<?php

declare(strict_types=1);

namespace NGCA\Services;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;

final class OwnerPaymentReportGenerator
{
    public function generate(
        array $statements,
        int $month,
        int $year
    ): string {
        if ($month < 1 || $month > 12 || $year < 2020 || $year > 2100) {
            throw new RuntimeException('Invalid payment report period.');
        }

        $workbook = new Spreadsheet();

        try {
            $sheet = $workbook->getActiveSheet();
            $sheet->setTitle('Owner Payments');

            $monthName = date('F', mktime(0, 0, 0, $month, 1));

            $sheet->mergeCells('A1:C1');
            $sheet->setCellValue(
                'A1',
                "{$monthName} {$year} Owner Payment Report"
            );

            $headings = [
                'A2' => 'Apt Number',
                'B2' => 'Owner First Name + Last Name',
                'C2' => 'Amount to be Paid',
                'D2' => 'Amount Due to NGCA',
                'E2' => 'Email Address',
            ];

            foreach ($headings as $cell => $heading) {
                $sheet->setCellValue($cell, $heading);
            }

            // Yellow report title.
            $sheet->getStyle('A1:C1')->getFill()
                ->setFillType(Fill::FILL_SOLID)
                ->getStartColor()->setRGB('FFFF00');

            $sheet->getStyle('A1:E1')->getFont()
                ->setBold(true)->setSize(14);

            $sheet->getRowDimension(1)->setRowHeight(25);

            // Blue table headings.
            $sheet->getStyle('A2:E2')->getFont()
                ->setBold(true)
                ->getColor()->setRGB('FFFFFF');

            $sheet->getStyle('A2:E2')->getFill()
                ->setFillType(Fill::FILL_SOLID)
                ->getStartColor()->setRGB('4472C4');

            $sheet->getStyle('A2:E2')->getAlignment()
                ->setVertical(Alignment::VERTICAL_CENTER)
                ->setWrapText(true);

            $sheet->getRowDimension(2)->setRowHeight(30);

            $sheet->getColumnDimension('A')->setWidth(17);
            $sheet->getColumnDimension('B')->setWidth(39);
            $sheet->getColumnDimension('C')->setWidth(23);
            $sheet->getColumnDimension('D')->setWidth(25);
            $sheet->getColumnDimension('E')->setWidth(43);

            ksort($statements, SORT_NATURAL);

            $row = 3;
            $totalPayablePence = 0;
            $totalDuePence = 0;

            foreach ($statements as $apt => $statement) {
                $details = $statement['details'] ?? [];
                $totals = $statement['totals'] ?? [];

                $firstName = trim(
                    (string) ($details['first_name'] ?? '')
                );

                $lastName = trim(
                    (string) ($details['last_name'] ?? '')
                );

                $owner = trim($firstName . ' ' . $lastName);
                $email = (string) ($details['email'] ?? '');

                $payment = (float) (
                    $totals['net_payment_due'] ?? 0
                );

                if (!is_finite($payment)) {
                    throw new RuntimeException(
                        'Invalid payment for apartment ' . $apt
                    );
                }

                $paymentPence = (int) round(
                    $payment * 100,
                    0,
                    PHP_ROUND_HALF_UP
                );

                $sheet->setCellValueExplicit(
                    'A' . $row,
                    (string) $apt,
                    DataType::TYPE_STRING
                );

                $sheet->setCellValueExplicit(
                    'B' . $row,
                    $owner,
                    DataType::TYPE_STRING
                );

                $sheet->setCellValueExplicit(
                    'E' . $row,
                    $email,
                    DataType::TYPE_STRING
                );

                if ($paymentPence >= 0) {
                    $sheet->setCellValue(
                        'C' . $row,
                        $paymentPence / 100
                    );

                    $totalPayablePence += $paymentPence;
                } else {
                    $sheet->setCellValue(
                        'D' . $row,
                        $paymentPence / 100
                    );

                    $totalDuePence += $paymentPence;
                }

                // Alternating blue and white rows.
                if ($row % 2 === 1) {
                    $sheet->getStyle('A' . $row . ':E' . $row)
                        ->getFill()
                        ->setFillType(Fill::FILL_SOLID)
                        ->getStartColor()->setRGB('DCE6F1');
                }

                // Dark blue-grey text.
                $sheet->getStyle('A' . $row . ':E' . $row)
                    ->getFont()
                    ->getColor()->setRGB('243E50');

                $row++;
            }

            $totalRow = $row;

            $sheet->setCellValue('B' . $totalRow, 'TOTAL');

            $sheet->setCellValue(
                'C' . $totalRow,
                $totalPayablePence / 100
            );

            $sheet->setCellValue(
                'D' . $totalRow,
                $totalDuePence / 100
            );

            // Negative amounts appear in red.
            $sheet->getStyle(
                'C3:D' . $totalRow
            )->getNumberFormat()->setFormatCode(
                '#,##0.00;[Red](#,##0.00);0.00'
            );

            $sheet->getStyle(
                'A2:E' . $totalRow
            )->getBorders()->getBottom()
                ->setBorderStyle(Border::BORDER_HAIR);

            // Highlight the totals row.
            $sheet->getStyle(
                'A' . $totalRow . ':E' . $totalRow
            )->getFill()
                ->setFillType(Fill::FILL_SOLID)
                ->getStartColor()->setRGB('DCE6ED');

            $sheet->getStyle(
                'A' . $totalRow . ':E' . $totalRow
            )->getFont()->setBold(true);

            $sheet->getStyle(
                'A' . $totalRow . ':E' . $totalRow
            )->getFont()
                ->getColor()->setRGB('243E50');

            $sheet->getStyle(
                'D' . $totalRow
            )->getFont()
                ->getColor()->setRGB('FF0000');

            $sheet->getStyle(
                'A' . $totalRow . ':E' . $totalRow
            )->getBorders()->getTop()
                ->setBorderStyle(Border::BORDER_MEDIUM);

            $sheet->freezePane('A3');

            $sheet->getPageSetup()->setFitToWidth(1);

            $sheet->getPageSetup()->setPrintArea(
                'A1:E' . $totalRow
            );

            $tempPath = tempnam(
                sys_get_temp_dir(),
                'ngca-payment-'
            );

            if ($tempPath === false) {
                throw new RuntimeException(
                    'Could not create payment report.'
                );
            }

            try {
                (new Xlsx($workbook))->save($tempPath);

                $contents = file_get_contents($tempPath);

                if ($contents === false || $contents === '') {
                    throw new RuntimeException(
                        'Could not read payment report.'
                    );
                }

                return $contents;
            } finally {
                @unlink($tempPath);
            }
        } finally {
            $workbook->disconnectWorksheets();
        }
    }
}
