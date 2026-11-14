<?php
/**
 * IvoryPOS - Database Cleaner
 * Clears ALL data except USERS and COMPANY SETTINGS
 * Perfect for handing over to client with clean database
 * 
 * ⚠️ WARNING: This will DELETE ALL transactional data!
 * Always backup your database before running this script.
 */

// Enable error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once __DIR__ . '/../includes/functions.php';

// Only allow owner to run this script
requireRole(['owner']);

$db = getDB();

// Set time limit to unlimited
set_time_limit(0);

// Handle POST request from browser
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'clear') {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlashMessage('error', 'Invalid request. Please try again.');
        redirect(BASE_URL . '/scripts/clear_database.php');
    }
    
    if (!isset($_POST['confirm']) || $_POST['confirm'] !== 'yes') {
        setFlashMessage('warning', 'Operation cancelled. You must confirm to proceed.');
        redirect(BASE_URL . '/scripts/clear_database.php');
    }
    
    try {
        // Start transaction
        $db->beginTransaction();
        
        // ============================================
        // DISABLE FOREIGN KEY CHECKS
        // ============================================
        $db->exec("SET FOREIGN_KEY_CHECKS = 0");
        
        // Track what was deleted
        $deletedCounts = [];
        
        // ============================================
        // DELETE IN CORRECT ORDER
        // ============================================
        
        // 1. Delete vendor payments
        $stmt = $db->query("SELECT COUNT(*) FROM vendor_payments");
        $deletedCounts['vendor_payments'] = $stmt->fetchColumn();
        $db->exec("DELETE FROM vendor_payments");
        
        // 2. Delete customer payments
        $stmt = $db->query("SELECT COUNT(*) FROM customer_payments");
        $deletedCounts['customer_payments'] = $stmt->fetchColumn();
        $db->exec("DELETE FROM customer_payments");
        
        // 3. Delete debit note items
        $stmt = $db->query("SELECT COUNT(*) FROM debit_note_items");
        $deletedCounts['debit_note_items'] = $stmt->fetchColumn();
        $db->exec("DELETE FROM debit_note_items");
        
        // 4. Delete debit notes
        $stmt = $db->query("SELECT COUNT(*) FROM debit_notes");
        $deletedCounts['debit_notes'] = $stmt->fetchColumn();
        $db->exec("DELETE FROM debit_notes");
        
        // 5. Delete credit note items
        $stmt = $db->query("SELECT COUNT(*) FROM credit_note_items");
        $deletedCounts['credit_note_items'] = $stmt->fetchColumn();
        $db->exec("DELETE FROM credit_note_items");
        
        // 6. Delete credit notes
        $stmt = $db->query("SELECT COUNT(*) FROM credit_notes");
        $deletedCounts['credit_notes'] = $stmt->fetchColumn();
        $db->exec("DELETE FROM credit_notes");
        
        // 7. Delete bill items
        $stmt = $db->query("SELECT COUNT(*) FROM bill_items");
        $deletedCounts['bill_items'] = $stmt->fetchColumn();
        $db->exec("DELETE FROM bill_items");
        
        // 8. Delete bills
        $stmt = $db->query("SELECT COUNT(*) FROM bills");
        $deletedCounts['bills'] = $stmt->fetchColumn();
        $db->exec("DELETE FROM bills");
        
        // 9. Delete purchase order items
        $stmt = $db->query("SELECT COUNT(*) FROM purchase_order_items");
        $deletedCounts['purchase_order_items'] = $stmt->fetchColumn();
        $db->exec("DELETE FROM purchase_order_items");
        
        // 10. Delete purchase orders
        $stmt = $db->query("SELECT COUNT(*) FROM purchase_orders");
        $deletedCounts['purchase_orders'] = $stmt->fetchColumn();
        $db->exec("DELETE FROM purchase_orders");
        
        // 11. Delete invoice items
        $stmt = $db->query("SELECT COUNT(*) FROM invoice_items");
        $deletedCounts['invoice_items'] = $stmt->fetchColumn();
        $db->exec("DELETE FROM invoice_items");
        
        // 12. Delete invoices
        $stmt = $db->query("SELECT COUNT(*) FROM invoices");
        $deletedCounts['invoices'] = $stmt->fetchColumn();
        $db->exec("DELETE FROM invoices");
        
        // 13. Delete stock movements
        $stmt = $db->query("SELECT COUNT(*) FROM stock_movements");
        $deletedCounts['stock_movements'] = $stmt->fetchColumn();
        $db->exec("DELETE FROM stock_movements");
        
        // 14. Delete expenses
        $stmt = $db->query("SELECT COUNT(*) FROM expenses");
        $deletedCounts['expenses'] = $stmt->fetchColumn();
        $db->exec("DELETE FROM expenses");
        
        // 15. Delete activity logs
        $stmt = $db->query("SELECT COUNT(*) FROM activity_logs");
        $deletedCounts['activity_logs'] = $stmt->fetchColumn();
        $db->exec("DELETE FROM activity_logs");
        
        // 16. Delete product variants
        $stmt = $db->query("SELECT COUNT(*) FROM product_variants");
        $deletedCounts['product_variants'] = $stmt->fetchColumn();
        $db->exec("DELETE FROM product_variants");
        
        // 17. Delete products
        $stmt = $db->query("SELECT COUNT(*) FROM products");
        $deletedCounts['products'] = $stmt->fetchColumn();
        $db->exec("DELETE FROM products");
        
        // 18. Delete categories
        $stmt = $db->query("SELECT COUNT(*) FROM categories");
        $deletedCounts['categories'] = $stmt->fetchColumn();
        $db->exec("DELETE FROM categories");
        
        // 19. Delete customers
        $stmt = $db->query("SELECT COUNT(*) FROM customers");
        $deletedCounts['customers'] = $stmt->fetchColumn();
        $db->exec("DELETE FROM customers");
        
        // 20. Delete vendors
        $stmt = $db->query("SELECT COUNT(*) FROM vendors");
        $deletedCounts['vendors'] = $stmt->fetchColumn();
        $db->exec("DELETE FROM vendors");
        
        // 21. Delete expense categories
        $stmt = $db->query("SELECT COUNT(*) FROM expense_categories");
        $deletedCounts['expense_categories'] = $stmt->fetchColumn();
        $db->exec("DELETE FROM expense_categories");
        
        // 22. Delete payment methods (keep default ones)
        // We'll keep payment methods as they are important for the system
        // But we can reset them to defaults
        $db->exec("DELETE FROM payment_methods WHERE id NOT IN (1, 2, 3, 4, 5)");
        
        // ============================================
        // RESET AUTO_INCREMENT FOR ALL TABLES
        // ============================================
        
        $resetTables = [
            'activity_logs',
            'bills',
            'bill_items',
            'categories',
            'credit_notes',
            'credit_note_items',
            'customers',
            'customer_payments',
            'debit_notes',
            'debit_note_items',
            'expenses',
            'expense_categories',
            'invoices',
            'invoice_items',
            'products',
            'product_variants',
            'purchase_orders',
            'purchase_order_items',
            'stock_movements',
            'vendors',
            'vendor_payments'
        ];
        
        foreach ($resetTables as $table) {
            $db->exec("ALTER TABLE $table AUTO_INCREMENT = 1");
        }
        
        // ============================================
        // RE-ENABLE FOREIGN KEY CHECKS
        // ============================================
        $db->exec("SET FOREIGN_KEY_CHECKS = 1");
        
        // Commit transaction
        $db->commit();
        
        // ============================================
        // BUILD SUCCESS MESSAGE
        // ============================================
        
        $message = "✅ Database cleared successfully!\n\n";
        $message .= "📊 Records removed:\n";
        $totalRemoved = 0;
        foreach ($deletedCounts as $table => $count) {
            if ($count > 0) {
                $displayName = str_replace('_', ' ', ucfirst($table));
                $message .= "  - $displayName: " . number_format($count) . " records\n";
                $totalRemoved += $count;
            }
        }
        $message .= "\n📊 Total records removed: " . number_format($totalRemoved) . "\n";
        $message .= "\n✅ All auto-increment values reset to 1\n";
        $message .= "\n🔒 PRESERVED DATA:\n";
        $message .= "  ✅ Users (all user accounts)\n";
        $message .= "  ✅ Company Settings\n";
        $message .= "  ✅ Payment Methods (Cash, Card, Bank Transfer, Mobile Money, Check)\n";
        
        setFlashMessage('success', nl2br($message));
        redirect(BASE_URL . '/scripts/clear_database.php');
        
    } catch (Exception $e) {
        // Rollback if transaction is active
        try {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
        } catch (Exception $rollbackError) {
            // Ignore rollback errors
        }
        
        // Re-enable foreign key checks
        try {
            $db->exec("SET FOREIGN_KEY_CHECKS = 1");
        } catch (Exception $fkError) {
            // Ignore
        }
        
        setFlashMessage('error', 'Error clearing database: ' . $e->getMessage());
        redirect(BASE_URL . '/scripts/clear_database.php');
    }
}

$pageTitle = 'Clear Database';
$activeMenu = 'settings';
include __DIR__ . '/../includes/header.php';
?>

<!-- Page Header -->
<div class="flex justify-between items-center mb-6">
    <h1 class="text-2xl font-bold text-gray-800">Clear Database</h1>
    <a href="<?php echo BASE_URL; ?>/modules/dashboard/index.php" 
        class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg">
        <i class="fas fa-arrow-left mr-2"></i>Back
    </a>
</div>

<?php showFlashMessage(); ?>

<!-- Warning Box -->
<div class="bg-red-50 border border-red-200 rounded-xl p-6 mb-6">
    <div class="flex items-start">
        <div class="flex-shrink-0">
            <i class="fas fa-exclamation-triangle text-red-600 text-3xl"></i>
        </div>
        <div class="ml-4">
            <h3 class="text-xl font-bold text-red-800">⚠️ DANGER: This Will Delete ALL Data!</h3>
            <p class="text-red-700 mt-2">
                This action is <strong>PERMANENT</strong> and <strong>CANNOT BE UNDONE</strong>!
            </p>
            <p class="text-red-700 font-bold mt-1">
                Only <strong>USERS</strong> and <strong>COMPANY SETTINGS</strong> will be preserved.
            </p>
        </div>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
    <!-- What will be DELETED -->
    <div class="bg-red-50 rounded-xl shadow-md p-6 border border-red-200">
        <h3 class="text-lg font-bold text-red-700 border-b border-red-200 pb-2 mb-4">
            <i class="fas fa-trash mr-2"></i>Will Be DELETED
        </h3>
        <ul class="space-y-2 text-gray-700">
            <li class="flex items-center">
                <i class="fas fa-times-circle text-red-500 w-6"></i>
                <span>All products and variants</span>
            </li>
            <li class="flex items-center">
                <i class="fas fa-times-circle text-red-500 w-6"></i>
                <span>All categories</span>
            </li>
            <li class="flex items-center">
                <i class="fas fa-times-circle text-red-500 w-6"></i>
                <span>All customers</span>
            </li>
            <li class="flex items-center">
                <i class="fas fa-times-circle text-red-500 w-6"></i>
                <span>All vendors</span>
            </li>
            <li class="flex items-center">
                <i class="fas fa-times-circle text-red-500 w-6"></i>
                <span>All invoices and invoice items</span>
            </li>
            <li class="flex items-center">
                <i class="fas fa-times-circle text-red-500 w-6"></i>
                <span>All bills and bill items</span>
            </li>
            <li class="flex items-center">
                <i class="fas fa-times-circle text-red-500 w-6"></i>
                <span>All purchase orders and purchase order items</span>
            </li>
            <li class="flex items-center">
                <i class="fas fa-times-circle text-red-500 w-6"></i>
                <span>All customer and vendor payments</span>
            </li>
            <li class="flex items-center">
                <i class="fas fa-times-circle text-red-500 w-6"></i>
                <span>All credit notes and debit notes</span>
            </li>
            <li class="flex items-center">
                <i class="fas fa-times-circle text-red-500 w-6"></i>
                <span>All expenses and expense categories</span>
            </li>
            <li class="flex items-center">
                <i class="fas fa-times-circle text-red-500 w-6"></i>
                <span>All stock movements</span>
            </li>
            <li class="flex items-center">
                <i class="fas fa-times-circle text-red-500 w-6"></i>
                <span>All activity logs</span>
            </li>
        </ul>
    </div>
    
    <!-- What will be PRESERVED -->
    <div class="bg-green-50 rounded-xl shadow-md p-6 border border-green-200">
        <h3 class="text-lg font-bold text-green-700 border-b border-green-200 pb-2 mb-4">
            <i class="fas fa-shield-alt mr-2"></i>Will Be PRESERVED
        </h3>
        <ul class="space-y-2 text-gray-700">
            <li class="flex items-center">
                <i class="fas fa-check-circle text-green-500 w-6"></i>
                <span>Users (all user accounts)</span>
            </li>
            <li class="flex items-center">
                <i class="fas fa-check-circle text-green-500 w-6"></i>
                <span>Company Settings</span>
            </li>
            <li class="flex items-center">
                <i class="fas fa-check-circle text-green-500 w-6"></i>
                <span>Payment Methods (Cash, Card, etc.)</span>
            </li>
        </ul>
    </div>
</div>

<!-- Current Record Counts -->
<div class="mt-8 bg-white rounded-xl shadow-md p-6">
    <h3 class="text-lg font-bold text-gray-800 mb-4">Current Record Counts</h3>
    <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4">
        <?php
        $countTables = [
            'Products' => 'products',
            'Customers' => 'customers',
            'Vendors' => 'vendors',
            'Invoices' => 'invoices',
            'Bills' => 'bills',
            'Purchase Orders' => 'purchase_orders',
            'Payments' => 'customer_payments',
            'Expenses' => 'expenses',
            'Stock Movements' => 'stock_movements',
            'Activity Logs' => 'activity_logs',
            'Credit Notes' => 'credit_notes',
            'Debit Notes' => 'debit_notes',
            'Categories' => 'categories',
            'Vendor Payments' => 'vendor_payments',
        ];
        foreach ($countTables as $label => $table):
            $stmt = $db->query("SELECT COUNT(*) FROM $table");
            $count = $stmt->fetchColumn();
        ?>
        <div class="bg-gray-50 rounded-lg p-3 text-center">
            <p class="text-2xl font-bold <?php echo $count > 0 ? 'text-red-600' : 'text-gray-400'; ?>">
                <?php echo number_format($count); ?>
            </p>
            <p class="text-xs text-gray-500"><?php echo $label; ?></p>
        </div>
        <?php endforeach; ?>
    </div>
</div>

<!-- Confirmation Form -->
<div class="mt-8 bg-white rounded-xl shadow-md p-6">
    <h3 class="text-lg font-bold text-gray-800 mb-4">Confirmation</h3>
    
    <form method="POST" action="" onsubmit="return confirm('⚠️ ARE YOU ABSOLUTELY SURE?\n\nThis will DELETE ALL DATA!\nOnly users and company settings will be preserved.\n\nThis action CANNOT be undone!');">
        <?php echo csrfField(); ?>
        <input type="hidden" name="action" value="clear">
        
        <div class="flex items-center mb-4">
            <input type="checkbox" id="confirm" name="confirm" value="yes" required
                class="w-5 h-5 text-red-600 border-2 border-red-300 rounded focus:ring-red-500">
            <label for="confirm" class="ml-3 text-gray-700 font-medium">
                I understand that this action is <strong>PERMANENT</strong> and <strong>CANNOT BE UNDONE</strong>.
                All data will be deleted forever.
            </label>
        </div>
        
        <div class="flex items-center mb-6">
            <input type="checkbox" id="confirmBackup" name="confirm_backup" value="yes" required
                class="w-5 h-5 text-red-600 border-2 border-red-300 rounded focus:ring-red-500">
            <label for="confirmBackup" class="ml-3 text-gray-700 font-medium">
                I have created a <strong>database backup</strong> before proceeding.
            </label>
        </div>
        
        <div class="flex justify-end space-x-4">
            <a href="<?php echo BASE_URL; ?>/modules/dashboard/index.php" 
                class="bg-gray-500 hover:bg-gray-600 text-white px-6 py-3 rounded-lg">
                Cancel
            </a>
            <button type="submit" 
                class="bg-red-600 hover:bg-red-700 text-white px-6 py-3 rounded-lg font-medium">
                <i class="fas fa-trash mr-2"></i>Delete All Data
            </button>
        </div>
    </form>
</div>

<!-- Backup Reminder -->
<div class="mt-6 bg-yellow-50 border border-yellow-200 rounded-xl p-4">
    <div class="flex items-start">
        <i class="fas fa-database text-yellow-600 text-xl mr-3 mt-1"></i>
        <div>
            <h4 class="font-bold text-yellow-800">⚠️ Important: Backup First!</h4>
            <p class="text-yellow-700 text-sm mt-1">
                <strong>BEFORE PROCEEDING:</strong> 
                <a href="<?php echo BASE_URL; ?>/modules/settings/backup.php" class="text-blue-600 hover:text-blue-800 underline font-medium">Create a database backup</a> 
                to preserve your data. This is your only way to recover if something goes wrong.
            </p>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>