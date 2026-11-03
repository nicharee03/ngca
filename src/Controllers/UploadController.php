<?php

declare(strict_types=1);

namespace NGCA\Controllers;

use NGCA\Services\DataExtractor;
use NGCA\Services\StatementCalculator;
use RuntimeException;
use Throwable;

final class UploadController
{
    private const MAX_FILE_BYTES = 10 * 1024 * 1024; // 10 MiB

    public function register(): void
    {
        add_action('admin_post_ngca_upload_excel', [$this, 'handle']);
        // Deliberately no admin_post_nopriv handler.
    }

    public function handle(): void
    {
        if (!current_user_can('ngca_generate_documents')) {
            wp_die(
                'You do not have permission to upload spreadsheets.',
                'Access denied',
                ['response' => 403]
            );
        }

        check_admin_referer('ngca_upload_excel', 'ngca_nonce');

        $redirect = wp_validate_redirect(
            wp_get_referer() ?: home_url('/'),
            home_url('/')
        );

        $redirect = remove_query_arg([
            'ngca_status',
            'ngca_message',
            'ngca_apt_rows',
            'ngca_payment_rows',
            'ngca_sheet_count',
            'ngca_total_rows',
            'ngca_owner_rows',
            'ngca_booking_rows',
            'ngca_analysis',
            'ngca_owner_count',
            'ngca_apartment_count',
            'ngca_matched',
            'ngca_missing',
            'ngca_duplicates',
            'ngca_ambiguous',
            'ngca_income_count',
            'ngca_invoice_count',
            'ngca_future_count',
            'ngca_calculated_count',
            'ngca_job',
        ], $redirect);

        try {
            $month = isset($_POST['ngca_month'])
                ? absint(wp_unslash($_POST['ngca_month']))
                : 0;

            $year = isset($_POST['ngca_year'])
                ? absint(wp_unslash($_POST['ngca_year']))
                : 0;

            if (
                $month < 1 ||
                $month > 12 ||
                $year < 2020 ||
                $year > 2100
            ) {
                throw new RuntimeException(
                    'Select a valid month and year.'
                );
            }

            $paths = [];

            foreach ([
                'ngca_owners' => 'Apartment List',
                'ngca_bookings' => 'Bookings & Invoices',
            ] as $field => $label) {

                if (
                    !isset($_FILES[$field]) ||
                    !is_array($_FILES[$field])
                ) {
                    throw new RuntimeException(
                        'Choose ' . $label . '.'
                    );
                }

                $upload = $_FILES[$field];

                if (
                    is_array($upload['error'] ?? null) ||
                    (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE)
                        !== UPLOAD_ERR_OK
                ) {
                    throw new RuntimeException(
                        'The upload failed: ' . $label . '.'
                    );
                }

                $tmp = $upload['tmp_name'] ?? null;
                $filename = $upload['name'] ?? null;
                $size = $upload['size'] ?? null;

                if (
                    !is_string($tmp) ||
                    !is_uploaded_file($tmp) ||
                    !is_string($filename) ||
                    !is_numeric($size)
                ) {
                    throw new RuntimeException(
                        'Invalid upload: ' . $label . '.'
                    );
                }

                if (
                    (int) $size <= 0 ||
                    (int) $size > self::MAX_FILE_BYTES
                ) {
                    throw new RuntimeException(
                        $label . ' must be smaller than 10 MB.'
                    );
                }

                if (
                    strtolower(
                        pathinfo($filename, PATHINFO_EXTENSION)
                    ) !== 'xlsx'
                ) {
                    throw new RuntimeException(
                        $label . ' must be an .xlsx workbook.'
                    );
                }

                $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($tmp);

                if (!in_array($mime, [
                    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    'application/zip',
                    'application/octet-stream',
                ], true)) {
                    throw new RuntimeException(
                        $label . ' is not a valid .xlsx workbook.'
                    );
                }

                $paths[$field] = $tmp;
            }

            // Extract and match all apartment records.
            $extractor = new DataExtractor();

            $apartments = $extractor->extractApartments(
                $paths['ngca_owners'],
                $paths['ngca_bookings']
            );

            // Excel records are already filtered by statement period.
            $statements = (new StatementCalculator())
                ->calculate($apartments);

            if (empty($statements)) {
                throw new RuntimeException(
                    'No apartment statements were found.'
                );
            }

            // Create a private batch job.
            // PDF generation happens in separate AJAX requests.

            // TEMPORARY: Generate PDFs for apartment 023 only.
            // $statements = array_intersect_key($statements, ['023' => true]);

            $job = BatchController::createJob($statements);

            BatchController::setPeriod(
                $job,
                $month,
                $year
            );

            // Redirect to the generator page.
            // JavaScript starts the batch and displays progress.
            wp_safe_redirect(add_query_arg([
                'ngca_job' => $job,
            ], $redirect));

            exit;

        } catch (RuntimeException $error) {
            $message = $error->getMessage();

        } catch (Throwable $error) {
            error_log(
                'NGCA batch creation error: ' .
                get_class($error) . ': ' .
                $error->getMessage()
            );

            $message =
                'Could not prepare the statements. ' .
                'Check the server error log for details.';
        }

        wp_safe_redirect(add_query_arg([
            'ngca_status' => 'error',
            'ngca_message' => $message,
        ], $redirect));

        exit;
    }
}
