<?php
/**
 * Document generator form.
 *
 * Available variables:
 * @var string[] $months
 * @var int[]    $years
 */

defined('ABSPATH') || exit;

$status = isset($_GET['ngca_status'])
    ? sanitize_key(wp_unslash($_GET['ngca_status']))
    : '';

$aptRows = isset($_GET['ngca_apt_rows'])
    ? absint($_GET['ngca_apt_rows'])
    : 0;

$paymentRows = isset($_GET['ngca_payment_rows'])
    ? absint($_GET['ngca_payment_rows'])
    : 0;

$errorMessage = isset($_GET['ngca_message'])
    ? sanitize_text_field(wp_unslash($_GET['ngca_message']))
    : 'The upload failed.';
?>

<main class="ngca-app">

    <header class="ngca-header">
        <img
            src="<?php echo esc_url(NGCA_PLUGIN_URL . 'assets/images/ngca-logo-centred.svg'); ?>"
            alt="Nell Gwynn Chelsea Accommodation"
            class="ngca-logo"
            width="350"
        >
    </header>

    <?php if ($status === 'success') : ?>
        <div class="ngca-result" role="status">
            <strong>Workbook uploaded successfully.</strong>

            <p>
                Worksheets:
                <?php echo esc_html((string) absint($_GET['ngca_sheet_count'] ?? 0)); ?>
            </p>

            <p>
                Total populated rows:
                <?php echo esc_html((string) absint($_GET['ngca_total_rows'] ?? 0)); ?>
            </p>
        </div>
    <?php endif; ?>

    <form
        class="ngca-form"
        method="post"
        action="<?php echo esc_url(admin_url('admin-post.php')); ?>"
        enctype="multipart/form-data"
    >

        <?php wp_nonce_field('ngca_upload_excel', 'ngca_nonce'); ?>

        <input
            type="hidden"
            name="action"
            value="ngca_upload_excel"
        >

        <div class="ngca-field">
            <label for="ngca-month">
                Select Month / Year
            </label>

            <div class="ngca-selectors">

                <select
                    id="ngca-month"
                    name="ngca_month"
                    required
                >
                    <option value="">
                        Select month
                    </option>

                    <?php foreach ($months as $month) : ?>
                        <?php
                        $monthNumber = (int) date(
                            'n',
                            strtotime($month . ' 1')
                        );
                        ?>

                        <option
                            value="<?php echo esc_attr((string) $monthNumber); ?>"
                        >
                            <?php echo esc_html($month); ?>
                        </option>

                    <?php endforeach; ?>
                </select>

                <select
                    id="ngca-year"
                    name="ngca_year"
                    required
                >
                    <?php foreach ($years as $year) : ?>
                        <option
                            value="<?php echo esc_attr((string) $year); ?>"
                        >
                            <?php echo esc_html((string) $year); ?>
                        </option>
                    <?php endforeach; ?>
                </select>

            </div>
        </div>

        <div class="ngca-field">
            <label for="ngca-excel">
                Upload Data
            </label>

            <div class="ngca-upload">
                <p>Choose an Excel spreadsheet</p>

                <input
                    id="ngca-excel"
                    type="file"
                    name="ngca_excel"
                    accept=".xlsx"
                    required
                >

                <small>
                    Excel (.xlsx), maximum 10 MB
                </small>
            </div>
        </div>

        <button
            type="submit"
            class="ngca-button"
        >
            Proceed
        </button>

    </form>

</main>
