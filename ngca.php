
<?php
/**
 * Plugin Name: Client Document Generator
 * Description: Generate client PDF documents from CSV and Excel files.
 * Version: 0.1.0
 * Author: NGCA
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('admin_menu', 'ngca_register_admin_menu');

function ngca_register_admin_menu() {
    add_menu_page(
        'Client Document Generator',
        'Document Generator',
        'manage_options',
        'ngca-generator',
        'ngca_render_admin_page',
        'dashicons-media-document',
        25
    );
}

function ngca_render_admin_page() {
    if (!current_user_can('manage_options')) {
        return;
    }
    ?>
    <div class="wrap">
        <h1>Client Document Generator</h1>
        <p>Welcome to your document generation dashboard.</p>
        <p>CSV/Excel upload and PDF generation will be added here.</p>
    </div>
    <?php
}
