<?php

declare(strict_types=1);

namespace NGCA\Controllers;

use NGCA\Services\StatementPdfGenerator;
use NGCA\Services\InvoicePdfGenerator;
use NGCA\Services\OwnerPaymentReportGenerator;
use RuntimeException;
use Throwable;
use ZipArchive;

final class BatchController
{
    private const JOB_LIFETIME = 86400; // 24 hours

    public function register(): void
    {
        add_action(
            'wp_ajax_ngca_batch_next',
            [$this, 'processNext']
        );

        add_action(
            'admin_post_ngca_download_batch',
            [$this, 'download']
        );

        add_action(
            'ngca_cleanup_batches',
            [$this, 'cleanupExpired']
        );

        if (!wp_next_scheduled('ngca_cleanup_batches')) {
            wp_schedule_event(
                time() + HOUR_IN_SECONDS,
                'hourly',
                'ngca_cleanup_batches'
            );
        }
    }

    /**
     * Create a private batch job containing all apartment statements.
     */
    public static function createJob(array $statements): string
    {
        if (empty($statements)) {
            throw new RuntimeException(
                'No statements to generate.'
            );
        }

        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException(
                'The PHP ZIP extension is unavailable.'
            );
        }

        ksort($statements, SORT_NATURAL);

        $id = bin2hex(random_bytes(16));
        $dir = self::jobDirectory($id);

        if (!mkdir($dir, 0700, true)) {
            throw new RuntimeException(
                'Could not create a private statement batch.'
            );
        }

        $state = [
            'user_id' => get_current_user_id(),
            'created' => time(),
            'apartments' => array_keys($statements),
            'next' => 0,
            'month' => 0,
            'year' => 0,
        ];

        try {
            self::writeJson(
                $dir . '/statements.json',
                $statements
            );

            self::writeJson(
                $dir . '/state.json',
                $state
            );

        } catch (Throwable $error) {
            self::deleteDirectory($dir);
            throw $error;
        }

        return $id;
    }

    /**
     * Store the selected statement month and year.
     */
    public static function setPeriod(
        string $job,
        int $month,
        int $year
    ): void {
        $dir = self::jobDirectory($job);

        $state = self::readJson(
            $dir . '/state.json'
        );

        $state['month'] = $month;
        $state['year'] = $year;

        self::writeJson(
            $dir . '/state.json',
            $state
        );
    }

    /**
     * Provide progress information to the frontend.
     */
    public static function frontendConfig(string $job): ?array
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $job)) {
            return null;
        }

        try {
            $state = self::getAuthorisedState($job);
        } catch (Throwable $error) {
            return null;
        }

        $downloadUrl = add_query_arg([
            'action' => 'ngca_download_batch',
            'job' => $job,
            '_wpnonce' => wp_create_nonce(
                'ngca_download_batch_' . $job
            ),
        ], admin_url('admin-post.php'));

        return [
            'job' => $job,
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce(
                'ngca_batch_' . $job
            ),
            'downloadUrl' => $downloadUrl,
            'total' => count($state['apartments']),
            'completed' => (int) $state['next'],
        ];
    }

    /**
     * Generate one apartment's statement AND invoice per request.
     */
    public function processNext(): void
    {
        if (!current_user_can('ngca_generate_documents')) {
            wp_send_json_error(
                ['message' => 'Access denied.'],
                403
            );
        }

        $job = isset($_POST['job'])
            ? sanitize_text_field(wp_unslash($_POST['job']))
            : '';

        if (!preg_match('/^[a-f0-9]{32}$/', $job)) {
            wp_send_json_error(
                ['message' => 'Invalid batch ID.'],
                400
            );
        }

        if (!check_ajax_referer(
            'ngca_batch_' . $job,
            'nonce',
            false
        )) {
            wp_send_json_error(
                ['message' => 'Security check failed.'],
                403
            );
        }

        $dir = self::jobDirectory($job);
        $lock = null;

        try {
            $state = self::getAuthorisedState($job);

            $lock = fopen(
                $dir . '/job.lock',
                'c'
            );

            if ($lock === false) {
                throw new RuntimeException(
                    'Could not lock the batch.'
                );
            }

            if (!flock($lock, LOCK_EX | LOCK_NB)) {
                fclose($lock);

                wp_send_json_error(
                    [
                        'message' =>
                            'Another statement is processing.',
                    ],
                    409
                );
            }

            // Read the latest progress under the lock.
            $state = self::getAuthorisedState($job);

            $apartments = $state['apartments'];
            $next = (int) $state['next'];
            $total = count($apartments);

            if ($next >= $total) {
                flock($lock, LOCK_UN);
                fclose($lock);

                wp_send_json_success([
                    'completed' => $total,
                    'total' => $total,
                    'done' => true,
                ]);
            }

            $apt = (string) $apartments[$next];

            $statements = self::readJson(
                $dir . '/statements.json'
            );

            if (!isset($statements[$apt])) {
                throw new RuntimeException(
                    'Statement data missing for apartment ' . $apt
                );
            }

            $statement = $statements[$apt];

            $month = (int) $state['month'];
            $year = (int) $state['year'];

            /*
             * 1. Generate the owner statement PDF.
             */
            $statementGenerator = new StatementPdfGenerator();

            $statementPdf = $statementGenerator->generate(
                $statement,
                $month,
                $year
            );

            if (substr($statementPdf, 0, 5) !== '%PDF-') {
                throw new RuntimeException(
                    'Invalid statement PDF for apartment ' . $apt
                );
            }

            /*
             * 2. Generate the invoice PDF.
             *
             * Uses the same apartment data and invoice
             * records already extracted from the workbook.
             */
            $invoiceGenerator = new InvoicePdfGenerator();

            $invoicePdf = $invoiceGenerator->generate(
                $statement,
                $month,
                $year
            );

            if (substr($invoicePdf, 0, 5) !== '%PDF-') {
                throw new RuntimeException(
                    'Invalid invoice PDF for apartment ' . $apt
                );
            }

            /*
             * 3. Add both PDFs to the same ZIP.
             */
            $zip = new ZipArchive();
            $zipPath = $dir . '/statements.zip';

            $result = $zip->open(
                $zipPath,
                ZipArchive::CREATE
            );

            if ($result !== true) {
                throw new RuntimeException(
                    'Could not open the batch ZIP.'
                );
            }

            $monthName = date('F', mktime(0, 0, 0, (int) $state['month'], 1));
            $year = (int) $state['year'];

            $statementFilename = sprintf(
                '%s Statement %s %d.pdf',
                $apt,
                $monthName,
                $year
            );

            $invoiceFilename = sprintf(
                '%s Invoice %s %d.pdf',
                $apt,
                $monthName,
                $year
            );

            if (!$zip->addFromString(
                $statementFilename,
                $statementPdf
            )) {
                $zip->close();

                throw new RuntimeException(
                    'Could not add statement for apartment ' .
                    $apt . ' to ZIP.'
                );
            }

            if (!$zip->addFromString(
                $invoiceFilename,
                $invoicePdf
            )) {
                $zip->close();

                throw new RuntimeException(
                    'Could not add invoice for apartment ' .
                    $apt . ' to ZIP.'
                );
            }

            // Add the owner payment report after the final apartment.
            if ($next + 1 === $total) {
                $paymentReport = (new OwnerPaymentReportGenerator())
                    ->generate($statements, $month, $year);

                $reportFilename = sprintf(
                    '%s %d Owner Payment Report.xlsx',
                    $monthName,
                    $year
                );

                if (!$zip->addFromString(
                    $reportFilename,
                    $paymentReport
                )) {
                    $zip->close();

                    throw new RuntimeException(
                        'Could not add the owner payment report to ZIP.'
                    );
                }

                unset($paymentReport);
            }

            if (!$zip->close()) {
                throw new RuntimeException(
                    'Could not finish writing the ZIP.'
                );
            }

            unset(
                $statementPdf,
                $invoicePdf,
                $statement,
                $statements
            );

            /*
             * 4. Update progress only after BOTH PDFs
             * have been successfully saved in the ZIP.
             */
            $state['next'] = $next + 1;

            self::writeJson(
                $dir . '/state.json',
                $state
            );

            // Once all PDFs have been generated, the extracted
            if ($state['next'] >= $total) {
                $statementsPath = $dir . '/statements.json';

                if (is_file($statementsPath)) {
                    unlink($statementsPath);
                }
            }

            flock($lock, LOCK_UN);
            fclose($lock);

            wp_send_json_success([
                'apartment' => $apt,
                'completed' => $state['next'],
                'total' => $total,
                'done' => $state['next'] >= $total,
            ]);

        } catch (Throwable $error) {
            if (is_resource($lock)) {
                flock($lock, LOCK_UN);
                fclose($lock);
            }

            error_log(
                'NGCA batch ' . $job . ': ' .
                get_class($error) . ': ' .
                $error->getMessage()
            );

            wp_send_json_error([
                'message' =>
                    'PDF generation failed for apartment ' .
                    ($apt ?? 'unknown') . ': ' .
                    $error->getMessage(),
            ], 500);
        }
    }

    /**
     * Download the finished ZIP containing two PDFs per apartment.
     */
    public function download(): void
    {
        if (!current_user_can('ngca_generate_documents')) {
            wp_die(
                'Access denied.',
                'Error',
                ['response' => 403]
            );
        }

        $job = isset($_GET['job'])
            ? sanitize_text_field(wp_unslash($_GET['job']))
            : '';

        if (!preg_match('/^[a-f0-9]{32}$/', $job)) {
            wp_die(
                'Invalid batch.',
                'Error',
                ['response' => 400]
            );
        }

        check_admin_referer(
            'ngca_download_batch_' . $job
        );

        try {
            $state = self::getAuthorisedState($job);

            $dir = self::jobDirectory($job);
            $zipPath = $dir . '/statements.zip';

            $expectedApartments = count(
                $state['apartments']
            );

            if (
                (int) $state['next'] !==
                $expectedApartments
            ) {
                throw new RuntimeException(
                    'The batch is not complete.'
                );
            }

            if (!is_file($zipPath)) {
                throw new RuntimeException(
                    'The ZIP archive could not be found.'
                );
            }

            $zip = new ZipArchive();

            if ($zip->open($zipPath) !== true) {
                throw new RuntimeException(
                    'The ZIP archive cannot be opened.'
                );
            }

            $entryCount = $zip->numFiles;

            $zip->close();

            // Two PDFs per apartment, plus one Excel payment report.
            if ($entryCount !== ($expectedApartments * 2) + 1) {
                throw new RuntimeException(
                    'The ZIP contains an unexpected number of files.'
                );
            }

            $filename = sprintf(
                'NGCA-Statements-and-Invoices-%s-%d.zip',
                date('F', mktime(0, 0, 0, (int) $state['month'], 1)),
                (int) $state['year']
            );

            while (ob_get_level() > 0) {
                ob_end_clean();
            }

            nocache_headers();

            header('Content-Type: application/zip');

            header(
                'Content-Disposition: attachment; filename="' .
                $filename . '"'
            );

            header(
                'Content-Length: ' .
                filesize($zipPath)
            );

            header('X-Content-Type-Options: nosniff');

            $bytesSent = readfile($zipPath);

            if (
                $bytesSent !== false &&
                $bytesSent === filesize($zipPath)
            ) {
                // Remove the ZIP and remaining job metadata.
                self::deleteDirectory($dir);
            }

            exit;

        } catch (Throwable $error) {
            wp_die(
                esc_html($error->getMessage()),
                'NGCA Download Error',
                ['response' => 400]
            );
        }
    }

    /**
     * Read job progress and check ownership and expiry.
     */
    private static function getAuthorisedState(
        string $job
    ): array {
        if (!preg_match('/^[a-f0-9]{32}$/', $job)) {
            throw new RuntimeException(
                'Invalid batch ID.'
            );
        }

        $state = self::readJson(
            self::jobDirectory($job) . '/state.json'
        );

        if (
            (int) ($state['user_id'] ?? 0) !==
            get_current_user_id()
        ) {
            throw new RuntimeException(
                'This batch belongs to another user.'
            );
        }

        if (
            time() - (int) ($state['created'] ?? 0) >
            self::JOB_LIFETIME
        ) {
            throw new RuntimeException(
                'This batch has expired. Please upload again.'
            );
        }

        return $state;
    }

    private static function jobDirectory(
        string $job
    ): string {
        return sys_get_temp_dir() .
            '/ngca-private-jobs/' . $job;
    }

    /**
     * Save batch state atomically.
     */
    private static function writeJson(
        string $path,
        array $data
    ): void {
        $json = wp_json_encode($data);

        if ($json === false) {
            throw new RuntimeException(
                'Could not encode batch data.'
            );
        }

        $temp = $path . '.tmp-' .
            bin2hex(random_bytes(4));

        if (
            file_put_contents(
                $temp,
                $json,
                LOCK_EX
            ) === false
        ) {
            throw new RuntimeException(
                'Could not write batch data.'
            );
        }

        chmod($temp, 0600);

        if (!rename($temp, $path)) {
            @unlink($temp);

            throw new RuntimeException(
                'Could not save batch progress.'
            );
        }
    }

    /**
     * Load private batch JSON.
     */
    private static function readJson(
        string $path
    ): array {
        if (!is_file($path)) {
            throw new RuntimeException(
                'Batch information not found.'
            );
        }

        $json = file_get_contents($path);

        if ($json === false) {
            throw new RuntimeException(
                'Could not read batch information.'
            );
        }

        $data = json_decode($json, true);

        if (!is_array($data)) {
            throw new RuntimeException(
                'Invalid batch information.'
            );
        }

        return $data;
    }

    /**
     * Remove a private batch directory.
     */
    private static function deleteDirectory(
        string $directory
    ): void {
        if (!is_dir($directory)) {
            return;
        }

        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(
                $directory,
                \FilesystemIterator::SKIP_DOTS
            ),
            \RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($files as $file) {
            if ($file->isDir()) {
                @rmdir($file->getPathname());
            } else {
                @unlink($file->getPathname());
            }
        }

        @rmdir($directory);
    }

    /**
     * Delete expired batches after 24 hours.
     */
    public function cleanupExpired(): void
    {
        $base = sys_get_temp_dir() .
            '/ngca-private-jobs';

        if (!is_dir($base)) {
            return;
        }

        foreach (
            glob($base . '/*', GLOB_ONLYDIR) ?: []
            as $dir
        ) {
            $job = basename($dir);

            if (!preg_match('/^[a-f0-9]{32}$/', $job)) {
                continue;
            }

            $statePath = $dir . '/state.json';

            try {
                $state = self::readJson($statePath);

                $created = (int) (
                    $state['created'] ?? 0
                );

            } catch (Throwable $error) {
                $created = (int) filemtime($dir);
            }

            if (
                time() - $created <
                self::JOB_LIFETIME
            ) {
                continue;
            }

            $lock = fopen(
                $dir . '/job.lock',
                'c'
            );

            if ($lock === false) {
                continue;
            }

            if (flock($lock, LOCK_EX | LOCK_NB)) {
                foreach (
                    glob($dir . '/*') ?: []
                    as $path
                ) {
                    if (
                        $path !== $dir . '/job.lock' &&
                        is_file($path)
                    ) {
                        @unlink($path);
                    }
                }

                flock($lock, LOCK_UN);
                fclose($lock);

                @unlink($dir . '/job.lock');
                @rmdir($dir);

            } else {
                fclose($lock);
            }
        }
    }
}
