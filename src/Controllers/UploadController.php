<?php

declare(strict_types=1);

namespace NGCA\Controllers;

use NGCA\Services\SpreadsheetReader;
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
        if (!current_user_can('manage_options')) {
            wp_die('You do not have permission to upload spreadsheets.', 'Access denied', ['response' => 403]);
        }

        check_admin_referer('ngca_upload_excel', 'ngca_nonce');

        $redirect = wp_validate_redirect(
            wp_get_referer() ?: home_url('/'),
            home_url('/')
        );
        $redirect = remove_query_arg(['ngca_status', 'ngca_message', 'ngca_apt_rows', 'ngca_payment_rows'], $redirect);

        try {
            $month = isset($_POST['ngca_month']) ? absint(wp_unslash($_POST['ngca_month'])) : 0;
            $year = isset($_POST['ngca_year']) ? absint(wp_unslash($_POST['ngca_year'])) : 0;
            if ($month < 1 || $month > 12 || $year < 2020 || $year > 2100) {
                throw new RuntimeException('Select a valid month and year.');
            }

            if (!isset($_FILES['ngca_excel']) || !is_array($_FILES['ngca_excel'])) {
                throw new RuntimeException('Choose an Excel file.');
            }

            $upload = $_FILES['ngca_excel'];
            if (is_array($upload['error'] ?? null) || (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                throw new RuntimeException('The Excel upload failed. Please select the file again.');
            }

            $tmp = $upload['tmp_name'] ?? null;
            $filename = $upload['name'] ?? null;
            $size = $upload['size'] ?? null;
            if (!is_string($tmp) || !is_uploaded_file($tmp) || !is_string($filename) || !is_numeric($size)) {
                throw new RuntimeException('Invalid upload.');
            }
            if ((int) $size <= 0 || (int) $size > self::MAX_FILE_BYTES) {
                throw new RuntimeException('The Excel file must be smaller than 10 MB.');
            }
            if (strtolower(pathinfo($filename, PATHINFO_EXTENSION)) !== 'xlsx') {
                throw new RuntimeException('Upload an .xlsx Excel workbook.');
            }

            $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($tmp);
            if (!in_array($mime, [
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'application/zip',
                'application/octet-stream',
            ], true)) {
                throw new RuntimeException('The selected file is not a valid .xlsx workbook.');
            }

            $counts = (new SpreadsheetReader())->countPopulatedRows($tmp);
            // PHP removes the uploaded temporary file after this request.
            // Only counts are placed in the redirect URL; no client details are stored.
            wp_safe_redirect(add_query_arg([
                'ngca_status' => 'success',
                'ngca_sheet_count' => count($counts),
                'ngca_total_rows' => array_sum($counts),
            ], $redirect));
            exit;
        } catch (RuntimeException $error) {
            $message = $error->getMessage();
        } catch (Throwable $error) {
            // Avoid logging workbook contents or revealing exception internals to visitors.
            $message = 'Could not read this workbook. Check that it is a valid .xlsx file.';
        }

        wp_safe_redirect(add_query_arg([
            'ngca_status' => 'error',
            'ngca_message' => $message,
        ], $redirect));
        exit;
    }
}
