
<?php
/**
 * NGCA document generator form.
 *
 * @var string[] $months
 * @var int[] $years
 */

defined('ABSPATH') || exit;

$status = isset($_GET['ngca_status'])
    ? sanitize_key(wp_unslash($_GET['ngca_status']))
    : '';

$hasAnalysis = isset($_GET['ngca_analysis'])
    && absint($_GET['ngca_analysis']) === 1
    && isset(
        $_GET['ngca_owner_count'],
        $_GET['ngca_apartment_count'],
        $_GET['ngca_matched'],
        $_GET['ngca_missing']
    );

$message = isset($_GET['ngca_message'])
    ? sanitize_text_field(wp_unslash($_GET['ngca_message']))
    : 'The upload failed.';

$monthNames = [
    1 => 'January',
    2 => 'February',
    3 => 'March',
    4 => 'April',
    5 => 'May',
    6 => 'June',
    7 => 'July',
    8 => 'August',
    9 => 'September',
    10 => 'October',
    11 => 'November',
    12 => 'December',
];

$reportFields = [
    'ngca_owner_count' => 'Owners',
    'ngca_apartment_count' => 'Apartments',
    'ngca_matched' => 'Matched apartments',
    'ngca_missing' => 'Apartments missing an owner',
    'ngca_duplicates' => 'Duplicate owner entries',
    'ngca_ambiguous' => 'Apartments with ambiguous owners',
    'ngca_income_count' => 'Income records',
    'ngca_invoice_count' => 'Invoice records',
    'ngca_future_count' => 'Future booking records',
];
?>

<main class="ngca-app">

    <header class="ngca-header">
        <img
            src="<?php echo esc_url(
                NGCA_PLUGIN_URL . 'assets/images/ngca-logo-centred.svg'
            ); ?>"
            alt="Nell Gwynn Chelsea Accommodation"
            class="ngca-logo"
            width="350"
        >
    </header>

    <?php if ($status === 'success' && $hasAnalysis) : ?>

        <div class="ngca-result" role="status">
            <strong>Spreadsheet analysis complete</strong>

            <?php foreach ($reportFields as $key => $label) : ?>
                <p>
                    <?php echo esc_html($label); ?>:
                    <strong>
                        <?php echo esc_html(
                            (string) absint($_GET[$key] ?? 0)
                        ); ?>
                    </strong>
                </p>
            <?php endforeach; ?>

            <?php
            $problemCount =
                absint($_GET['ngca_missing'] ?? 0) +
                absint($_GET['ngca_ambiguous'] ?? 0);
            ?>

            <?php if ($problemCount > 0) : ?>
                <p>
                    Some apartments have missing or ambiguous
                    owner details. These must be resolved
                    before generating statements.
                </p>
            <?php endif; ?>
        </div>

    <?php elseif ($status === 'error') : ?>

        <div class="ngca-error" role="alert">
            <?php echo esc_html($message); ?>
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
            <label for="ngca-month">Select Month / Year</label>

            <div class="ngca-selectors">
                <select
                    id="ngca-month"
                    name="ngca_month"
                    required
                >
                    <option value="">Select month</option>

                    <?php foreach ($months as $month) : ?>
                        <?php
                        $monthNumber = array_search(
                            $month,
                            $monthNames,
                            true
                        );

                        if ($monthNumber === false) {
                            continue;
                        }
                        ?>

                        <option
                            value="<?php echo esc_attr(
                                (string) $monthNumber
                            ); ?>"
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
                            value="<?php echo esc_attr(
                                (string) $year
                            ); ?>"
                        >
                            <?php echo esc_html(
                                (string) $year
                            ); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="ngca-field">
            <label for="ngca-owners">
                Upload Apartment List
            </label>

            <div class="ngca-upload">
                <p>Choose the apartment list spreadsheet</p>

                <input
                    id="ngca-owners"
                    type="file"
                    name="ngca_owners"
                    accept=".xlsx"
                    required
                >

                <small>Excel (.xlsx), maximum 10 MB</small>
            </div>
        </div>

        <div class="ngca-field">
            <label for="ngca-bookings">
                Upload Bookings &amp; Invoices
            </label>

            <div class="ngca-upload">
                <p>Choose the bookings and invoices spreadsheet</p>

                <input
                    id="ngca-bookings"
                    type="file"
                    name="ngca_bookings"
                    accept=".xlsx"
                    required
                >

                <small>Excel (.xlsx), maximum 10 MB</small>
            </div>
        </div>

        <button type="submit" class="ngca-button">
            Proceed
        </button>
    </form>

    
<?php
    $ngcaJob = isset($_GET['ngca_job'])
        ? sanitize_text_field(wp_unslash($_GET['ngca_job']))
        : '';

    $ngcaBatch = null;

    if (
        current_user_can('ngca_generate_documents') &&
        preg_match('/^[a-f0-9]{32}$/', $ngcaJob)
    ) {
        $ngcaBatch = \NGCA\Controllers\BatchController::frontendConfig(
            $ngcaJob
        );
    }
    ?>

    <?php if ($ngcaBatch !== null) : ?>

    <div
        id="ngca-batch-progress"
        style="
            max-width: 650px;
            margin: 24px auto;
            padding: 24px;
            border: 1px solid #ddd;
            border-radius: 8px;
        "
    >
        <h3>Generating Statements and Invoices</h3>

        <p id="ngca-batch-status">
            Preparing statements...
        </p>

        <progress
            id="ngca-batch-bar"
            value="<?php echo esc_attr($ngcaBatch['completed']); ?>"
            max="<?php echo esc_attr($ngcaBatch['total']); ?>"
            style="width: 100%; height: 22px;"
        ></progress>

        <p id="ngca-batch-count">
            <?php
            echo esc_html(
                $ngcaBatch['completed'] .
                ' / ' .
                $ngcaBatch['total']
            );
            ?>
        </p>

        <a
            id="ngca-batch-download"
            href="<?php echo esc_url($ngcaBatch['downloadUrl']); ?>"
            style="
                display: none;
                padding: 12px 18px;
                background: #222;
                color: #fff;
                text-decoration: none;
                border-radius: 4px;
            "
        >
            Download All Statements (ZIP)
        </a>
    </div>

    <script>
    (() => {
        const config = <?php echo wp_json_encode($ngcaBatch); ?>;

        const status = document.getElementById('ngca-batch-status');
        const bar = document.getElementById('ngca-batch-bar');
        const count = document.getElementById('ngca-batch-count');
        const download = document.getElementById('ngca-batch-download');

        let completed = config.completed;
        const total = config.total;

        function updateProgress(value) {
            completed = value;

            bar.value = completed;
            count.textContent = `${completed} / ${total}`;
        }

        async function processNext() {
            while (completed < total) {
                status.textContent =
                    `Generating apartment ${completed + 1} of ${total}...`;

                const formData = new FormData();

                formData.append('action', 'ngca_batch_next');
                formData.append('job', config.job);
                formData.append('nonce', config.nonce);

                let response;
                let result;

                try {
                    response = await fetch(config.ajaxUrl, {
                        method: 'POST',
                        body: formData,
                        credentials: 'same-origin'
                    });

                    result = await response.json();
                } catch (error) {
                    status.textContent =
                        'Connection interrupted. Refresh this page to resume.';
                    return;
                }

                if (!result.success) {
                    const message = result.data?.message ||
                        'An unexpected error occurred.';

                    status.textContent = message;
                    return;
                }

                updateProgress(result.data.completed);

                if (result.data.apartment) {
                    status.textContent =
                        `Completed apartment ${result.data.apartment}`;
                }

                if (result.data.done) {
                    break;
                }
            }

            if (completed >= total) {
                status.textContent =
                    'All statements generated successfully.';

                download.style.display = 'inline-block';
            }
        }

        if (completed >= total) {
            status.textContent =
                'All statements generated successfully.';

            download.style.display = 'inline-block';
        } else {
            processNext();
        }
    })();
    </script>

    <?php endif; ?>
</main>
