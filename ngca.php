<?php
/**
 * Plugin Name: Nell Gwynn Document Generator
 * Description: Client document generation from Excel workbooks.
 * Version: 0.3.0
 * Requires PHP: 8.3
 * Author: NGCA
 * Text Domain: ngca
 */
declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

define('NGCA_VERSION', '0.3.0');
define('NGCA_PLUGIN_PATH', plugin_dir_path(__FILE__));
define('NGCA_PLUGIN_URL', plugin_dir_url(__FILE__));

$autoload = NGCA_PLUGIN_PATH . 'vendor/autoload.php';

if (!is_readable($autoload)) {
    add_action('admin_notices', static function (): void {
        if (current_user_can('manage_options')) {
            echo '<div class="notice notice-error"><p>';
            echo esc_html(
                'Document Generator dependencies are missing. Run Composer install.'
            );
            echo '</p></div>';
        }
    });

    return;
}

require_once $autoload;

add_action('plugins_loaded', static function (): void {
    $plugin = new \NGCA\Plugin();
    $plugin->register();
});
