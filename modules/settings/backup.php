<?php
/**
 * IvoryPOS - Database Backup
 */

require_once __DIR__ . '/../../includes/functions.php';
requireRole(['owner']);

$db = getDB();

// Handle backup download
if (isset($_GET['action']) && $_GET['action'] === 'download') {
    $backupFile = 'ivorypos_backup_' . date('Y-m-d_H-i-s') . '.sql';
    
    header('Content-Type: application/sql');
    header('Content-Disposition: attachment; filename="' . $backupFile . '"');
    
    // Simple database dump
    echo "-- IvoryPOS Database Backup\n";
    echo "-- Generated: " . date('Y-m-d H:i:s') . "\n\n";
    
    $tables = $db->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    
    foreach ($tables as $table) {
        echo "-- Table: $table\n";
        echo "DROP TABLE IF EXISTS `$table`;\n";
        
        $create = $db->query("SHOW CREATE TABLE `$table`")->fetch();
        echo $create['Create Table'] . ";\n\n";
        
        $rows = $db->query("SELECT * FROM `$table`")->fetchAll();
        if ($rows) {
            echo "INSERT INTO `$table` VALUES\n";
            $values = [];
            foreach ($rows as $row) {
                $rowValues = [];
                foreach ($row as $value) {
                    if ($value === null) {
                        $rowValues[] = 'NULL';
                    } else {
                        $rowValues[] = $db->quote($value);
                    }
                }
                $values[] = '(' . implode(', ', $rowValues) . ')';
            }
            echo implode(",\n", $values) . ";\n\n";
        }
    }
    
    logActivity('Backup', 'Settings', 'Database backup downloaded');
    exit;
}

$pageTitle = 'Database Backup';
$activeMenu = 'settings';
include __DIR__ . '/../../includes/header.php';
?>

<!-- Page Header -->
<div class="flex justify-between items-center mb-6">
    <h1 class="text-2xl font-bold text-gray-800">Database Backup</h1>
    <a href="<?php echo BASE_URL; ?>/modules/dashboard/index.php" 
        class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg">
        <i class="fas fa-arrow-left mr-2"></i>Back
    </a>
</div>

<?php showFlashMessage(); ?>

<div class="bg-white rounded-xl shadow-md p-8 text-center">
    <div class="w-24 h-24 bg-blue-100 rounded-full flex items-center justify-center mx-auto mb-6">
        <i class="fas fa-database text-4xl text-blue-500"></i>
    </div>
    
    <h2 class="text-2xl font-bold text-gray-800 mb-4">Backup Your Data</h2>
    <p class="text-gray-600 mb-8 max-w-lg mx-auto">
        Download a complete backup of your database. This file contains all your 
        invoices, products, customers, and other important data. Store it in a safe location.
    </p>
    
    <a href="<?php echo BASE_URL; ?>/modules/settings/backup.php?action=download" 
        class="inline-block bg-green-500 hover:bg-green-600 text-white px-8 py-4 rounded-lg font-medium text-lg">
        <i class="fas fa-download mr-2"></i>Download Backup
    </a>
    
    <div class="mt-8 p-4 bg-yellow-50 border border-yellow-200 rounded-lg text-left max-w-lg mx-auto">
        <h4 class="font-bold text-yellow-800 mb-2">
            <i class="fas fa-exclamation-triangle mr-2"></i>Important Notes:
        </h4>
        <ul class="text-yellow-700 text-sm list-disc list-inside space-y-1">
            <li>Backups do not include uploaded images/files</li>
            <li>Store backups in a secure location</li>
            <li>Regular backups are recommended</li>
            <li>To restore, import the SQL file into phpMyAdmin</li>
        </ul>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
