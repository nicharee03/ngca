<?php

declare(strict_types=1);

namespace NGCA\Controllers;

final class LoginController
{
    public function register(): void
    {
        add_shortcode('ngca_login', [$this, 'render']);

        add_action(
            'admin_post_nopriv_ngca_login',
            [$this, 'login']
        );

        add_action(
            'admin_post_ngca_login',
            [$this, 'login']
        );
    }

    public function render(): string
    {
        if (is_user_logged_in()) {
            return sprintf(
                '<div class="ngca-login-card">
                    <h2>You are signed in</h2>
                    <p><a href="%s">Go to Document Generator</a></p>
                </div>',
                esc_url(home_url('/'))
            );
        }

        $error = isset($_GET['login_error']);

        ob_start();
        ?>

        <div class="ngca-login-card">
            <img
                class="ngca-login-logo"
                src="<?php echo esc_url('https://staging.ngch.uk/wp-content/uploads/2026/11/ngca-logo-centred.png'); ?>"
                alt="NGCA"
            >
            <p class="ngca-login-subtitle">Staff Portal</p>

            <?php if ($error): ?>
                <p class="ngca-login-error" role="alert">
                    Invalid username or password.
                </p>
            <?php endif; ?>

            <form
                method="post"
                action="<?php echo esc_url(admin_url('admin-post.php')); ?>"
            >
                <input
                    type="hidden"
                    name="action"
                    value="ngca_login"
                >

                <?php
                wp_nonce_field('ngca_login', 'ngca_login_nonce');
                ?>

                <label for="ngca-username">
                    Username
                </label>

                <input
                    id="ngca-username"
                    type="text"
                    name="username"
                    autocomplete="username"
                    required
                >

                <label for="ngca-password">
                    Password
                </label>

                <input
                    id="ngca-password"
                    type="password"
                    name="password"
                    autocomplete="current-password"
                    required
                >

                <button type="submit">
                    Sign in
                </button>
            </form>

            <p class="ngca-login-footer">
                Authorised NGCA staff only
            </p>
        </div>

        <?php
        return (string) ob_get_clean();
    }

    public function login(): void
    {
        if (
            !isset($_POST['ngca_login_nonce']) ||
            !wp_verify_nonce(
                sanitize_text_field(
                    wp_unslash($_POST['ngca_login_nonce'])
                ),
                'ngca_login'
            )
        ) {
            wp_die(
                'Security check failed.',
                'Login Error',
                ['response' => 403]
            );
        }

        $username = isset($_POST['username'])
            && is_string($_POST['username'])
            ? sanitize_text_field(wp_unslash($_POST['username']))
            : '';

        $password = isset($_POST['password'])
            && is_string($_POST['password'])
            ? wp_unslash($_POST['password'])
            : '';

        $user = wp_signon([
            'user_login' => $username,
            'user_password' => $password,
            'remember' => false,
        ], is_ssl());

        if (is_wp_error($user)) {
            wp_safe_redirect(
                add_query_arg(
                    'login_error',
                    '1',
                    home_url('/login/')
                )
            );
            exit;
        }

        wp_safe_redirect(home_url('/'));
        exit;
    }
}
