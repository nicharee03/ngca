<?php
declare(strict_types=1);

namespace NGCA\Services;

use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use RuntimeException;

final class SpreadsheetReader
{
    /**
     * Count populated rows in every worksheet.
     *
     * @return array<string, int>
     */
    public function countPopulatedRows(string $path): array
    {
        $reader = new Xlsx();
        $reader->setReadDataOnly(true);

        $workbook = $reader->load($path);

        try {
            $counts = [];

            foreach ($workbook->getWorksheetIterator() as $sheet) {
                $sheetName = $sheet->getTitle();
                $populated = 0;

                foreach ($sheet->getRowIterator() as $row) {
                    $hasValue = false;

                    $cells = $row->getCellIterator();
                    $cells->setIterateOnlyExistingCells(true);

                    foreach ($cells as $cell) {
                        $value = $cell->getValue();

                        if (
                            $value !== null &&
                            trim((string) $value) !== ''
                        ) {
                            $hasValue = true;
                            break;
                        }
                    }

                    if ($hasValue) {
                        $populated++;
                    }
                }

                $counts[$sheetName] = $populated;
            }

            if (empty($counts)) {
                throw new RuntimeException(
                    'The workbook contains no worksheets.'
                );
            }

            return $counts;
        } finally {
            $workbook->disconnectWorksheets();
        }
    }
}
