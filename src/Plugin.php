<?php
declare(strict_types=1);

namespace NGCA;

use NGCA\Controllers\UploadController;
use NGCA\Shortcodes\GeneratorShortcode;

final class Plugin
{
    public function register(): void
    {
        // Register the document generator shortcode.
        $generator = new GeneratorShortcode();

        add_shortcode(
            'ngca_generator',
            [$generator, 'render']
        );

        // Register frontend assets.
        add_action(
            'wp_enqueue_scripts',
            [$this, 'registerAssets']
        );

        // Register the Excel upload handler.
        $uploadController = new UploadController();
        $uploadController->register();
        (new \NGCA\Controllers\BatchController())->register();
    }

    public function registerAssets(): void
    {
        wp_register_style(
            'ngca-generator',
            NGCA_PLUGIN_URL . 'assets/css/generator.css',
            [],
            NGCA_VERSION
        );
    }
}
