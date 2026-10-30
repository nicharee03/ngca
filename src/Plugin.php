<?php
declare(strict_types=1);

namespace NGCA;

use NGCA\Shortcodes\GeneratorShortcode;

final class Plugin
{
    public function register(): void
    {
        $generator = new GeneratorShortcode();

        add_shortcode(
            'ngca_generator',
            [$generator, 'render']
        );

        add_action(
            'wp_enqueue_scripts',
            [$this, 'registerAssets']
        );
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
