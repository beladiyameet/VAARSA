<?php

declare(strict_types=1);

/**
 * Vaarsa Role-Based Admin Access Control & Governance Module
 */

function adminCurrentRole(): string
{
    return isset($_SESSION['admin_role']) && is_string($_SESSION['admin_role'])
        ? $_SESSION['admin_role']
        : 'super_admin';
}

function adminCurrentName(): string
{
    return isset($_SESSION['admin_name']) && is_string($_SESSION['admin_name'])
        ? $_SESSION['admin_name']
        : 'Administrator';
}

function adminCurrentEmail(): string
{
    return isset($_SESSION['admin_email']) && is_string($_SESSION['admin_email'])
        ? $_SESSION['admin_email']
        : 'admin@example.com';
}

function adminRoleLabel(string $role): string
{
    return match ($role) {
        'super_admin' => 'Super Administrator',
        'order_manager' => 'Order & Inventory Manager',
        'catalog_editor' => 'Catalog & Content Editor',
        'support' => 'Customer Care Specialist',
        default => 'Staff Administrator',
    };
}

function adminHasPermission(string $permission): bool
{
    $role = adminCurrentRole();

    // Super Admin has full unrestricted access across the entire admin panel
    if ($role === 'super_admin') {
        return true;
    }

    $permissionsMap = [
        'manage_admins'    => ['super_admin'],
        'system_backup'    => ['super_admin'],
        'system_health'    => ['super_admin'],
        'audit_logs'       => ['super_admin'],
        'view_reports'     => ['super_admin', 'order_manager'],
        'manage_orders'    => ['super_admin', 'order_manager'],
        'view_orders'      => ['super_admin', 'order_manager', 'support'],
        'update_orders'    => ['super_admin', 'order_manager'],
        'manage_stock'     => ['super_admin', 'order_manager'],
        'manage_inventory' => ['super_admin', 'order_manager'],
        'manage_catalog'   => ['super_admin', 'catalog_editor'],
        'edit_catalog'     => ['super_admin', 'catalog_editor'],
        'edit_pages'       => ['super_admin', 'catalog_editor'],
        'manage_content'   => ['super_admin', 'catalog_editor'],
        'manage_coupons'   => ['super_admin', 'catalog_editor'],
        'manage_returns'   => ['super_admin', 'order_manager', 'support'],
        'moderate_reviews' => ['super_admin', 'support', 'catalog_editor'],
        'view_inquiries'   => ['super_admin', 'support'],
        'view_messages'    => ['super_admin', 'support'],
        'view_users'       => ['super_admin', 'support', 'order_manager'],
    ];

    $allowedRoles = $permissionsMap[$permission] ?? ['super_admin'];
    return in_array($role, $allowedRoles, true);
}

function adminRequirePermission($connOrPermission, string $permissionOrRedirect = 'dashboard.php', string $fallbackRedirect = 'dashboard.php'): void
{
    if ($connOrPermission instanceof mysqli) {
        $permission = $permissionOrRedirect;
        $redirect = $fallbackRedirect;
    } else {
        $permission = (string) $connOrPermission;
        $redirect = $permissionOrRedirect !== '' ? $permissionOrRedirect : 'dashboard.php';
    }

    if (!adminHasPermission($permission)) {
        $_SESSION['admin_flash_error'] = 'Access restricted: Your administrative account (' . adminRoleLabel(adminCurrentRole()) . ') does not have permission to view that section.';
        header('Location: ' . $redirect);
        exit();
    }
}
