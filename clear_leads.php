<?php
/**
 * Clear Leads Script
 * WARNING: This will delete ALL leads from the database
 * Use this ONLY for testing purposes
 */

require_once __DIR__ . '/includes/db.php';

echo "=== Clear Leads Script ===\n\n";

// Count current leads
$count = $pdo->query('SELECT COUNT(*) as c FROM leads')->fetch()['c'];
echo "Current leads in database: $count\n\n";

if ($count == 0) {
    echo "No leads to delete.\n";
    exit;
}

echo "This will DELETE ALL $count leads from the database.\n";
echo "Are you sure you want to continue? (yes/no): ";

$handle = fopen("php://stdin", "r");
$line = trim(fgets($handle));
fclose($handle);

if (strtolower($line) !== 'yes') {
    echo "\nOperation cancelled.\n";
    exit;
}

echo "\nDeleting leads...\n";

try {
    // Delete related records first
    $pdo->exec('DELETE FROM lead_notes');
    echo "✓ Deleted lead notes\n";

    $pdo->exec('DELETE FROM lead_status_history');
    echo "✓ Deleted lead status history\n";

    $pdo->exec('DELETE FROM lead_imports');
    echo "✓ Deleted lead import history\n";

    // Delete leads
    $deleted = $pdo->exec('DELETE FROM leads');
    echo "✓ Deleted $deleted leads\n";

    echo "\n✅ All leads cleared successfully!\n";
    echo "You can now import fresh data from geetha.xlsx\n";

} catch (Exception $e) {
    echo "\n❌ Error: " . $e->getMessage() . "\n";
}
