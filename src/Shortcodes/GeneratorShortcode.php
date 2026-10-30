<?php
declare(strict_types=1);

namespace NGCA\Frontend;

final class DocumentGeneratorPage
{
    public function render(): string
    {
        if (!current_user_can('manage_options')) {
            return '<p>Access restricted to authorised administrators.</p>';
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
