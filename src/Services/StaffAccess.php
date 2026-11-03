<?php

declare(strict_types=1);

namespace NGCA\Services;

final class StaffAccess
{
    public function register(): void
    {
        add_action('init', [$this, 'ensureRoles']);
    }

    public function ensureRoles(): void
    {
        if (!get_role('ngca_staff')) {
            add_role('ngca_staff', 'NGCA Staff', [
                'read' => true,
                'ngca_generate_documents' => true,
            ]);
        }

        $admin = get_role('administrator');

        if (
            $admin &&
            !$admin->has_cap('ngca_generate_documents')
        ) {
            $admin->add_cap('ngca_generate_documents');
        }
    }
}
