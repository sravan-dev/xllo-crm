<?php
declare(strict_types=1);
require_once __DIR__ . '/_layout.php';

$u = current_user();

// Only superadmin can access this page
if (($u['role'] ?? 'staff') !== 'superadmin') {
    header('Location: ?page=dashboard');
    exit;
}

$email = 'karthika@metahiresolutions.com';

// Get profile info
$profileStmt = $pdo->prepare('SELECT id FROM profiles WHERE email = :email');
$profileStmt->execute([':email' => $email]);
$profile = $profileStmt->fetch();

if (!$profile) {
    die('Profile not found');
}

// Get all leads for Karthika
$leadsStmt = $pdo->prepare('
    SELECT l.* 
    FROM leads l
    WHERE l.assigned_to = :profile_id
    ORDER BY l.created_at DESC
');
$leadsStmt->execute([':profile_id' => $profile['id']]);
$leads = $leadsStmt->fetchAll();

// Set headers for file download
header('Content-Type: text/plain');
header('Content-Disposition: attachment; filename="karthika_leads_insert_' . date('Y-m-d_His') . '.sql"');
header('Pragma: no-cache');
header('Expires: 0');

// Output SQL file header
echo "-- ============================================================================\n";
echo "-- Lead Insert Statements for karthika@metahiresolutions.com\n";
echo "-- Generated: " . date('Y-m-d H:i:s') . "\n";
echo "-- Total Leads: " . count($leads) . "\n";
echo "-- ============================================================================\n";
echo "-- Instructions:\n";
echo "-- 1. Review these INSERT statements\n";
echo "-- 2. Run them on the target database (cdb1) to add missing leads\n";
echo "-- 3. Make sure to update the assigned_to UUID to match Karthika's profile in cdb1\n";
echo "-- ============================================================================\n\n";

echo "-- Set the profile ID for karthika@metahiresolutions.com in the target database\n";
echo "SET @karthika_profile_id = (SELECT id FROM profiles WHERE email = 'karthika@metahiresolutions.com' LIMIT 1);\n\n";

echo "-- Disable foreign key checks temporarily\n";
echo "SET FOREIGN_KEY_CHECKS = 0;\n\n";

// Generate INSERT statements
foreach ($leads as $lead) {
    echo "-- Lead: " . trim(($lead['first_name'] ?? '') . ' ' . ($lead['last_name'] ?? '')) . "\n";
    echo "INSERT INTO leads (\n";
    echo "    id, campaign_id, first_name, last_name, email, phone,\n";
    echo "    company, position, status, notes, assigned_to, assigned_at,\n";
    echo "    created_by, created_at, updated_at, import_id\n";
    echo ") VALUES (\n";

    // Helper function to escape and quote values
    $escape = function ($value) use ($pdo) {
        if ($value === null) {
            return 'NULL';
        }
        return $pdo->quote($value);
    };

    echo "    " . $escape($lead['id']) . ",\n";
    echo "    " . $escape($lead['campaign_id']) . ",\n";
    echo "    " . $escape($lead['first_name']) . ",\n";
    echo "    " . $escape($lead['last_name']) . ",\n";
    echo "    " . $escape($lead['email']) . ",\n";
    echo "    " . $escape($lead['phone']) . ",\n";
    echo "    " . $escape($lead['company']) . ",\n";
    echo "    " . $escape($lead['position']) . ",\n";
    echo "    " . $escape($lead['status']) . ",\n";
    echo "    " . $escape($lead['notes']) . ",\n";
    echo "    @karthika_profile_id,\n"; // Use variable for target database
    echo "    " . $escape($lead['assigned_at']) . ",\n";
    echo "    " . $escape($lead['created_by']) . ",\n";
    echo "    " . $escape($lead['created_at']) . ",\n";
    echo "    " . $escape($lead['updated_at']) . ",\n";
    echo "    " . $escape($lead['import_id']) . "\n";
    echo ");\n\n";
}

echo "-- Re-enable foreign key checks\n";
echo "SET FOREIGN_KEY_CHECKS = 1;\n\n";

echo "-- ============================================================================\n";
echo "-- Summary\n";
echo "-- ============================================================================\n";
echo "-- Total INSERT statements: " . count($leads) . "\n";
echo "-- Generated from database: " . $pdo->query('SELECT DATABASE()')->fetchColumn() . "\n";
echo "-- ============================================================================\n";

exit;
