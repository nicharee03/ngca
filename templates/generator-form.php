
<?php
/**
 * Document generator form.
 *
 * Available variables:
 * @var string[] $months
 * @var int[]    $years
 */

defined('ABSPATH') || exit;
?>

<main class="ngca-app">
    <header class="ngca-header">
        <h1>NELL GWYNN</h1>
        <p>CHELSEA ACCOMMODATION</p>
        <small>Nell Gwynn Chelsea Accommodation Limited</small>
    </header>

    <form class="ngca-form" method="post" enctype="multipart/form-data">
        <?php wp_nonce_field('ngca_upload', 'ngca_nonce'); ?>

        <div class="ngca-field">
            <label for="ngca-month">Select Month / Year</label>

            <div class="ngca-selectors">
                <select id="ngca-month" name="ngca_month" required>
                    <option value="">Select month</option>
                    <?php foreach ($months as $month) : ?>
                        <option value="<?php echo esc_attr($month); ?>">
                            <?php echo esc_html($month); ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <select id="ngca-year" name="ngca_year" required>
                    <?php foreach ($years as $year) : ?>
                        <option value="<?php echo esc_attr((string) $year); ?>">
                            <?php echo esc_html((string) $year); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="ngca-field">
            <label for="ngca-excel">Upload Data</label>

            <div class="ngca-upload">
                <p>Choose an Excel spreadsheet</p>
                <input
                    id="ngca-excel"
                    type="file"
                    name="ngca_excel"
                    accept=".xlsx"
                    required
                >
                <small>Excel (.xlsx), maximum 5 MB</small>
            </div>
        </div>

        <button class="ngca-button" type="button" disabled>
            PROCEED
        </button>

        <p class="ngca-hint">
            Excel processing will be enabled in the next development stage.
        </p>
    </form>
</main>
