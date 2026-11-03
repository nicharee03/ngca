<?php
declare(strict_types=1);

namespace NGCA\Shortcodes;

final class GeneratorShortcode
{
    public function render(): string
    {
        if (!is_user_logged_in()) {
            return sprintf(
                '<div class="ngca-login" style="text-align:center;">
                    <p>Please sign in to access the Document Generator.</p>
                    <p><a class="ngca-login-button" href="%s">Log in</a></p>
                </div>',
                esc_url(home_url('/login/'))
            );
        }

        if (!current_user_can('ngca_generate_documents')) {
            return '<p>You do not have permission to access the Document Generator.</p>';
        }

        wp_enqueue_style('ngca-generator');

        $months = [
            'January',
            'February',
            'March',
            'April',
            'May',
            'June',
            'July',
            'August',
            'September',
            'October',
            'November',
            'December',
        ];

        $currentYear = (int) wp_date('Y');
        $years = range($currentYear - 1, $currentYear + 2);

        ob_start();

        require NGCA_PLUGIN_PATH . 'templates/generator-form.php';

        return (string) ob_get_clean();
    }
}