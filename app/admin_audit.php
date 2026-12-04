<?php

declare(strict_types=1);

/**
 * Vaarsa Admin Audit Logging Module
 * Records, tracks, and audits all administrative actions for security and compliance.
 */

function adminAuditSchemaAvailable(mysqli $conn): bool
{
    static $available = null;
    if ($available !== null) {
        return $available;
    }

    $result = $conn->query("SHOW TABLES LIKE 'admin_audit_logs'");
    $available = $result && $result->num_rows === 1;
    if ($result) {
        $result->free();
    }

    return $available;
}

/**
 * Record an administrative activity in the audit ledger.
 *
 * @param mysqli $conn
 * @param string $adminUsername Username or email of the acting admin
 * @param string $action Action key (e.g., 'product_create', 'order_status_update', etc.)
 * @param string $entityType Entity category ('product', 'order', 'user', 'inventory', etc.)
 * @param int|null $entityId Associated entity ID (or null)
 * @param string|null $details Human-readable details or JSON metadata
 * @param string|null $ipAddress Client IP address (auto-detected if null)
 * @return bool True if logged, False otherwise
 */
function logAdminActivity(
    mysqli $conn,
    string $adminUsername,
    string $action,
    string $entityType,
    ?int $entityId = null,
    ?string $details = null,
    ?string $ipAddress = null
): bool {
    if (!adminAuditSchemaAvailable($conn)) {
        return false;
    }

    $adminUsername = trim($adminUsername);
    if ($adminUsername === '') {
        $adminUsername = 'unknown_admin';
    }
    if (strlen($adminUsername) > 100) {
        $adminUsername = substr($adminUsername, 0, 100);
    }

    $action = trim($action);
    if ($action === '' || strlen($action) > 100) {
        $action = 'unspecified_action';
    }

    $entityType = trim($entityType);
    if ($entityType === '' || strlen($entityType) > 50) {
        $entityType = 'system';
    }

    if ($ipAddress === null) {
        $rawIp = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        $ipAddress = filter_var($rawIp, FILTER_VALIDATE_IP) ? $rawIp : 'unknown';
    }
    if (strlen($ipAddress) > 45) {
        $ipAddress = substr($ipAddress, 0, 45);
    }

    if ($details !== null && strlen($details) > 65535) {
        $details = substr($details, 0, 65535);
    }

    $stmt = $conn->prepare(
        'INSERT INTO admin_audit_logs (admin_username, action, entity_type, entity_id, details, ip_address, created_at)
         VALUES (?, ?, ?, ?, ?, ?, NOW())'
    );
    $stmt->bind_param('sssiss', $adminUsername, $action, $entityType, $entityId, $details, $ipAddress);
    $success = $stmt->execute();
    $stmt->close();

    return $success;
}

/**
 * Retrieve recent audit log entries with optional action filtering.
 *
 * @param mysqli $conn
 * @param int $limit
 * @param string|null $actionFilter
 * @return array<int, array{id: int, admin_username: string, action: string, entity_type: string, entity_id: ?int, details: ?string, ip_address: ?string, created_at: string}>
 */
function adminAuditGetRecentLogs(mysqli $conn, int $limit = 50, ?string $actionFilter = null): array
{
    if (!adminAuditSchemaAvailable($conn)) {
        return [];
    }

    $limit = max(1, min(250, $limit));
    if ($actionFilter !== null && trim($actionFilter) !== '') {
        $cleanFilter = trim($actionFilter);
        $stmt = $conn->prepare(
            'SELECT id, admin_username, action, entity_type, entity_id, details, ip_address, created_at
             FROM admin_audit_logs
             WHERE action = ?
             ORDER BY id DESC
             LIMIT ?'
        );
        $stmt->bind_param('si', $cleanFilter, $limit);
    } else {
        $stmt = $conn->prepare(
            'SELECT id, admin_username, action, entity_type, entity_id, details, ip_address, created_at
             FROM admin_audit_logs
             ORDER BY id DESC
             LIMIT ?'
        );
        $stmt->bind_param('i', $limit);
    }

    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $output = [];
    foreach ($rows as $r) {
        $output[] = [
            'id' => (int) $r['id'],
            'admin_username' => (string) $r['admin_username'],
            'action' => (string) $r['action'],
            'entity_type' => (string) $r['entity_type'],
            'entity_id' => $r['entity_id'] !== null ? (int) $r['entity_id'] : null,
            'details' => $r['details'] !== null ? (string) $r['details'] : null,
            'ip_address' => $r['ip_address'] !== null ? (string) $r['ip_address'] : null,
            'created_at' => (string) $r['created_at'],
        ];
    }

    return $output;
}

/**
 * Retrieve distinct action types recorded in audit logs.
 *
 * @param mysqli $conn
 * @return array<int, string>
 */
function adminAuditGetActions(mysqli $conn): array
{
    if (!adminAuditSchemaAvailable($conn)) {
        return [];
    }

    $res = $conn->query('SELECT DISTINCT action FROM admin_audit_logs ORDER BY action ASC');
    if (!$res) {
        return [];
    }

    $actions = [];
    while ($row = $res->fetch_assoc()) {
        $actions[] = (string) $row['action'];
    }
    $res->free();

    return $actions;
}
