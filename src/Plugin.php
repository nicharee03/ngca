<?php
declare(strict_types=1);

namespace NGCA;

use NGCA\Controllers\UploadController;
use NGCA\Shortcodes\GeneratorShortcode;
use NGCA\Controllers\LoginController;
use NGCA\Controllers\StaffController;
use NGCA\Services\StaffAccess;
use NGCA\Shortcodes\LogoutShortcode;

final class Plugin
{
    public function register(): void
    {
        // Register the shortcodes.
        $generator = new GeneratorShortcode();

        add_shortcode(
            'ngca_generator',
            [$generator, 'render']
        );

        add_shortcode(
            'ngca_logout',
            [(new LogoutShortcode()), 'render']
        );

        // Register frontend assets.
        add_action(
            'wp_enqueue_scripts',
            [$this, 'registerAssets']
        );

        // Register
        $uploadController = new UploadController();
        $uploadController->register();
        (new \NGCA\Controllers\BatchController())->register();
        (new LoginController())->register();
        (new StaffAccess())->register();
        (new StaffController())->register();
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
