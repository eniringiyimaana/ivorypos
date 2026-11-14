<?php
/**
 * IvoryPOS - Edit Expense
 */

require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$db = getDB();
$company = getCompanySettings();
$currencySymbol = $company['currency_symbol'] ?? '$';

// Get expense ID
$expenseId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if (!$expenseId) {
    setFlashMessage('error', 'Invalid expense ID.');
    redirect(BASE_URL . '/modules/expenses/index.php');
}

// Get expense details
$stmt = $db->prepare("
    SELECT e.*, ec.name as category_name, v.name as vendor_name, pm.name as payment_method_name
    FROM expenses e 
    LEFT JOIN expense_categories ec ON e.category_id = ec.id 
    LEFT JOIN vendors v ON e.vendor_id = v.id 
    LEFT JOIN payment_methods pm ON e.payment_method_id = pm.id 
    WHERE e.id = ?
");
$stmt->execute([$expenseId]);
$expense = $stmt->fetch();

if (!$expense) {
    setFlashMessage('error', 'Expense not found.');
    redirect(BASE_URL . '/modules/expenses/index.php');
}

// Get expense categories
$stmt = $db->query("SELECT id, name FROM expense_categories WHERE is_deleted = 0 AND is_active = 1 ORDER BY name");
$categories = $stmt->fetchAll();

// Get vendors
$stmt = $db->query("SELECT id, name FROM vendors WHERE is_deleted = 0 AND is_active = 1 ORDER BY name");
$vendors = $stmt->fetchAll();

// Get payment methods
$paymentMethods = getPaymentMethods();

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid request. Please try again.';
    } else {
        $categoryId = $_POST['category_id'];
        $expenseDate = $_POST['expense_date'];
        $amount = floatval($_POST['amount']);
        $description = cleanInput($_POST['description']);
        $vendorId = $_POST['vendor_id'] ?: null;
        $paymentMethodId = $_POST['payment_method_id'] ?: null;
        $referenceNumber = cleanInput($_POST['reference_number']);
        
        if (empty($categoryId) || $amount <= 0) {
            $error = 'Please select a category and enter a valid amount.';
        } else {
            try {
                $stmt = $db->prepare("UPDATE expenses SET
                    category_id = ?,
                    expense_date = ?,
                    amount = ?,
                    description = ?,
                    vendor_id = ?,
                    payment_method_id = ?,
                    reference_number = ?,
                    updated_at = NOW()
                    WHERE id = ?");
                
                $stmt->execute([
                    $categoryId, $expenseDate, $amount, $description,
                    $vendorId, $paymentMethodId, $referenceNumber, $expenseId
                ]);
                
                logActivity('Update', 'Expense', "Updated expense: {$expense['expense_number']}");
                
                setFlashMessage('success', 'Expense updated successfully!');
                redirect(BASE_URL . '/modules/expenses/index.php');
                
            } catch (Exception $e) {
                $error = 'Error updating expense: ' . $e->getMessage();
            }
        }
    }
}

$pageTitle = 'Edit Expense - ' . $expense['expense_number'];
$activeMenu = 'expenses';
include __DIR__ . '/../../includes/header.php';
?>

<!-- Page Header -->
<div class="flex justify-between items-center mb-6">
    <div>
        <div class="flex items-center gap-2 text-sm text-gray-500 mb-2">
            <a href="<?php echo BASE_URL; ?>/modules/expenses/index.php" class="hover:text-blue-500">Expenses</a>
            <i class="fas fa-chevron-right text-xs"></i>
            <span>Edit</span>
        </div>
        <h1 class="text-2xl font-bold text-gray-800">Edit Expense</h1>
        <p class="text-gray-500 text-sm"><?php echo $expense['expense_number']; ?></p>
    </div>
    <a href="<?php echo BASE_URL; ?>/modules/expenses/index.php" 
        class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg">
        <i class="fas fa-arrow-left mr-2"></i>Back
    </a>
</div>

<?php if ($error): ?>
<div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4">
    <i class="fas fa-exclamation-circle mr-2"></i><?php echo $error; ?>
</div>
<?php endif; ?>

<form method="POST" action="" class="bg-white rounded-xl shadow-md p-6">
    <?php echo csrfField(); ?>
    
    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
        <div class="space-y-4">
            <div>
                <label class="block text-gray-700 font-medium mb-2">Category *</label>
                <select name="category_id" required
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                    <option value="">Select Category</option>
                    <?php foreach ($categories as $cat): ?>
                    <option value="<?php echo $cat['id']; ?>" <?php echo $expense['category_id'] == $cat['id'] ? 'selected' : ''; ?>>
                        <?php echo $cat['name']; ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Expense Date *</label>
                <input type="date" name="expense_date" required 
                    value="<?php echo $expense['expense_date']; ?>"
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
            </div>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Amount *</label>
                <div class="relative">
                    <span class="absolute left-3 top-2 text-gray-500"><?php echo $currencySymbol; ?></span>
                    <input type="number" name="amount" step="0.01" min="0.01" required
                        value="<?php echo $expense['amount']; ?>"
                        class="w-full px-4 py-2 pl-8 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                        placeholder="0.00">
                </div>
            </div>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Description</label>
                <textarea name="description" rows="3" 
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                    placeholder="Enter expense description"><?php echo htmlspecialchars($expense['description']); ?></textarea>
            </div>
        </div>
        
        <div class="space-y-4">
            <div>
                <label class="block text-gray-700 font-medium mb-2">Vendor (Optional)</label>
                <select name="vendor_id"
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                    <option value="">Select Vendor</option>
                    <?php foreach ($vendors as $v): ?>
                    <option value="<?php echo $v['id']; ?>" <?php echo $expense['vendor_id'] == $v['id'] ? 'selected' : ''; ?>>
                        <?php echo $v['name']; ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Payment Method</label>
                <select name="payment_method_id"
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                    <option value="">Select Method</option>
                    <?php foreach ($paymentMethods as $pm): ?>
                    <option value="<?php echo $pm['id']; ?>" <?php echo $expense['payment_method_id'] == $pm['id'] ? 'selected' : ''; ?>>
                        <?php echo $pm['name']; ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Reference Number</label>
                <input type="text" name="reference_number" 
                    value="<?php echo htmlspecialchars($expense['reference_number']); ?>"
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                    placeholder="Receipt/Check number">
            </div>
            
            <!-- Expense Info Card -->
            <div class="bg-gray-50 rounded-lg p-4 mt-4">
                <h3 class="text-sm font-medium text-gray-700 mb-2">Expense Information</h3>
                <div class="space-y-1 text-sm">
                    <div class="flex justify-between">
                        <span class="text-gray-500">Created:</span>
                        <span><?php echo formatDate($expense['created_at'], true); ?></span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-500">Last Updated:</span>
                        <span><?php echo formatDate($expense['updated_at'], true); ?></span>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <div class="flex justify-end space-x-4 mt-6 pt-6 border-t">
        <a href="<?php echo BASE_URL; ?>/modules/expenses/index.php" 
            class="bg-gray-500 hover:bg-gray-600 text-white px-6 py-3 rounded-lg">
            Cancel
        </a>
        <button type="submit" 
            class="bg-blue-500 hover:bg-blue-600 text-white px-6 py-3 rounded-lg font-medium">
            <i class="fas fa-save mr-2"></i>Update Expense
        </button>
    </div>
</form>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
