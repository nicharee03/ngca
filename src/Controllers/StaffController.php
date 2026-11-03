<?php

declare(strict_types=1);

namespace NGCA\Controllers;

final class StaffController
{
    public function register(): void
    {
        add_action('admin_menu', [$this, 'registerMenu']);
        add_action('admin_post_ngca_create_staff', [$this, 'createStaff']);
    }

    public function registerMenu(): void
    {
        add_users_page(
            'NGCA Staff Management',
            'NGCA Staff',
            'manage_options',
            'ngca-staff',
            [$this, 'render']
        );
    }

    public function render(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die('Access denied.');
        }

        $status = isset($_GET['ngca_status'])
            ? sanitize_key(wp_unslash($_GET['ngca_status']))
            : '';

        $messages = [
            'created' => 'Staff account created successfully.',
            'duplicate' => 'This username is already taken.',
            'invalid' => 'Enter a valid username and a password of at least 7 characters.',
            'error' => 'Could not create the account.',
        ];

        $staff = get_users([
            'role' => 'ngca_staff',
            'orderby' => 'login',
            'order' => 'ASC',
        ]);
        ?>

        <div class="wrap">
            <h1>NGCA Staff Management</h1>

            <?php if (isset($messages[$status])): ?>
                <div class="notice notice-<?php echo $status === 'created' ? 'success' : 'error'; ?>">
                    <p><?php echo esc_html($messages[$status]); ?></p>
                </div>
            <?php endif; ?>

            <h2>Add Staff Member</h2>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="ngca_create_staff">

                <?php wp_nonce_field('ngca_create_staff'); ?>

                <table class="form-table">
                    <tr>
                        <th>
                            <label for="ngca_username">Username</label>
                        </th>
                        <td>
                            <input
                                type="text"
                                id="ngca_username"
                                name="username"
                                class="regular-text"
                                autocomplete="off"
                                required
                            >
                        </td>
                    </tr>

                    <tr>
                        <th>
                            <label for="ngca_password">Password</label>
                        </th>
                        <td>
                            <input
                                type="password"
                                id="ngca_password"
                                name="password"
                                class="regular-text"
                                autocomplete="new-password"
                                minlength="7"
                                required
                            >
                            <p class="description">
                                Minimum 7 characters. No email address required.
                            </p>
                        </td>
                    </tr>
                </table>

                <?php submit_button('Create Staff Account'); ?>
            </form>

            <hr>

            <h2>Existing Staff</h2>

            <table class="widefat striped">
                <thead>
                    <tr>
                        <th>Username</th>
                        <th>Role</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($staff)): ?>
                        <tr>
                            <td colspan="3">No staff accounts yet.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($staff as $user): ?>
                            <tr>
                                <td><?php echo esc_html($user->user_login); ?></td>
                                <td>NGCA Staff</td>
                                <td>
                                    <a href="<?php echo esc_url(
                                        get_edit_user_link($user->ID)
                                    ); ?>">
                                        Edit account
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php
    }

    public function createStaff(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die('Access denied.', '', ['response' => 403]);
        }

        check_admin_referer('ngca_create_staff');

        $username = isset($_POST['username']) && is_string($_POST['username'])
            ? sanitize_user(wp_unslash($_POST['username']), true)
            : '';

        $password = isset($_POST['password']) && is_string($_POST['password'])
            ? wp_unslash($_POST['password'])
            : '';

        $status = 'error';

        if (
            $username === '' ||
            !validate_username($username) ||
            strlen($password) < 7
        ) {
            $status = 'invalid';
        } elseif (username_exists($username)) {
            $status = 'duplicate';
        } elseif (get_role('ngca_staff')) {
            $result = wp_insert_user([
                'user_login' => $username,
                'user_pass' => $password,
                'user_email' => '',
                'role' => 'ngca_staff',
            ]);

            if (!is_wp_error($result)) {
                $status = 'created';
            }
        }

        wp_safe_redirect(
            add_query_arg(
                'ngca_status',
                $status,
                admin_url('users.php?page=ngca-staff')
            )
        );
        exit;
    }
}
