<?php
declare(strict_types=1);

/**
 * Attempt to get the client's MAC address
 * Note: This is very limited and may not work in many environments
 * MAC addresses are typically not sent over HTTP/HTTPS
 * This function tries to get it from ARP cache on the server (only works on local network)
 * 
 * @return string|null MAC address if found, null otherwise
 */
function get_client_mac_address(): ?string
{
    $ipAddress = $_SERVER['REMOTE_ADDR'] ?? null;

    if (!$ipAddress) {
        return null;
    }

    $macAddress = null;

    // Handle localhost (ARP doesn't work for localhost)
    if ($ipAddress === '127.0.0.1' || $ipAddress === '::1') {
        if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
            // For Windows localhost, use getmac
            $output = shell_exec("getmac");
            if ($output && preg_match('/([0-9A-Fa-f]{2}[:-]){5}([0-9A-Fa-f]{2})/', $output, $matches)) {
                $macAddress = $matches[0];
            }
        } else {
            // For Linux/Unix localhost, try to get from network interfaces
            // Try to read all interface addresses
            $output = shell_exec("cat /sys/class/net/*/address 2>&1");
            if (!$output) {
                $output = shell_exec("ifconfig -a || ip link");
            }

            if ($output && preg_match('/([0-9A-Fa-f]{2}[:-]){5}([0-9A-Fa-f]{2})/', $output, $matches)) {
                $macAddress = $matches[0];
            }
        }
    }
    // For non-localhost, try ARP cache
    else {
        // For Windows
        if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
            $output = shell_exec("arp -a $ipAddress");
            if ($output && preg_match('/([0-9A-Fa-f]{2}[:-]){5}([0-9A-Fa-f]{2})/', $output, $matches)) {
                $macAddress = $matches[0];
            }
        }
        // For Linux/Unix
        else {
            $output = shell_exec("arp -n $ipAddress");
            if ($output && preg_match('/([0-9A-Fa-f]{2}[:-]){5}([0-9A-Fa-f]{2})/', $output, $matches)) {
                $macAddress = $matches[0];
            }
        }
    }

    // Normalize MAC address format to XX:XX:XX:XX:XX:XX
    if ($macAddress) {
        $macAddress = strtoupper(str_replace('-', ':', $macAddress));
    }

    return $macAddress;
}

/**
 * Log an activity to the activity_log table
 * 
 * @param PDO $pdo Database connection
 * @param string $actionType Type of action (e.g., 'login', 'logout', 'lead_create', 'lead_update', 'lead_delete')
 * @param string|null $actionDescription Detailed description of the action
 * @param string|null $entityType Type of entity affected (e.g., 'lead', 'customer', 'user')
 * @param string|null $entityId ID of the affected entity
 * @param array|null $user Current user array (from session)
 * @param string|null $macAddress MAC address of the client device (if available)
 * @return void
 */
function log_activity(
    PDO $pdo,
    string $actionType,
    ?string $actionDescription = null,
    ?string $entityType = null,
    ?string $entityId = null,
    ?array $user = null,
    ?string $macAddress = null
): void {
    try {
        $userId = $user['profile_id'] ?? null;
        $userName = $user['full_name'] ?? $user['email'] ?? 'Unknown';
        $ipAddress = $_SERVER['REMOTE_ADDR'] ?? null;
        $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? null;

        // Auto-detect MAC address if not provided
        if ($macAddress === null) {
            $macAddress = get_client_mac_address();
        }

        $stmt = $pdo->prepare('
            INSERT INTO activity_log (
                id, user_id, user_name, action_type, action_description,
                entity_type, entity_id, ip_address, mac_address, user_agent
            ) VALUES (
                :id, :user_id, :user_name, :action_type, :action_description,
                :entity_type, :entity_id, :ip_address, :mac_address, :user_agent
            )
        ');

        $stmt->execute([
            ':id' => uuid(),
            ':user_id' => $userId,
            ':user_name' => $userName,
            ':action_type' => $actionType,
            ':action_description' => $actionDescription,
            ':entity_type' => $entityType,
            ':entity_id' => $entityId,
            ':ip_address' => $ipAddress,
            ':mac_address' => $macAddress,
            ':user_agent' => $userAgent,
        ]);
    } catch (Throwable $e) {
        // Silently fail to avoid breaking the application
        error_log('Failed to log activity: ' . $e->getMessage());
    }
}

/**
 * Get activity type label for display
 */
function get_activity_type_label(string $type): string
{
    $labels = [
        'login' => 'Login',
        'logout' => 'Logout',
        'lead_create' => 'Lead Created',
        'lead_update' => 'Lead Updated',
        'lead_delete' => 'Lead Deleted',
        'lead_status_change' => 'Lead Status Changed',
        'lead_bulk_assign' => 'Leads Bulk Assigned',
        'lead_bulk_delete' => 'Leads Bulk Deleted',
        'lead_import' => 'Leads Imported',
        'customer_create' => 'Customer Created',
        'customer_update' => 'Customer Updated',
        'payment_create' => 'Payment Created',
        'payment_update' => 'Payment Updated',
        'user_create' => 'User Created',
        'user_update' => 'User Updated',
        'user_delete' => 'User Deleted',
        'settings_update' => 'Settings Updated',
    ];

    return $labels[$type] ?? ucfirst(str_replace('_', ' ', $type));
}

/**
 * Get activity type badge color
 */
function get_activity_type_badge(string $type): string
{
    $badges = [
        'login' => 'success',
        'logout' => 'secondary',
        'lead_create' => 'primary',
        'lead_update' => 'info',
        'lead_delete' => 'danger',
        'lead_status_change' => 'warning',
        'lead_bulk_assign' => 'warning',
        'lead_bulk_delete' => 'danger',
        'lead_bulk_delete_staff' => 'danger',
        'lead_bulk_restore_staff' => 'success',
        'lead_import' => 'primary',
        'customer_create' => 'primary',
        'customer_update' => 'info',
        'payment_create' => 'success',
        'payment_update' => 'info',
        'user_create' => 'primary',
        'user_update' => 'info',
        'user_delete' => 'danger',
        'settings_update' => 'warning',
    ];

    return $badges[$type] ?? 'secondary';
}
