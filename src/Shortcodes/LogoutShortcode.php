<?php

declare(strict_types=1);

namespace NGCA\Shortcodes;

final class LogoutShortcode
{
    public function render(): string
    {
        if (!is_user_logged_in()) {
            return '';
        }

        return sprintf(
            '<a class="ngca-logout-button" href="%s">Log out</a>',
            esc_url(wp_logout_url(home_url('/login/')))
        );
    }
}