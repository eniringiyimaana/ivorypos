<?php
/**
 * IvoryPOS - Expenses Management
 */

require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$db = getDB();
$company = getCompanySettings();
$currencySymbol = $company['currency_symbol'] ?? '$';

// Handle delete action
if (isset($_GET['action']) && $_GET['action'] === 'delete' && isset($_GET['id'])) {
    $id = $_GET['id'];
    
    try {
        $stmt = $db->prepare("DELETE FROM expenses WHERE id = ?");
        $stmt->execute([$id]);
        
        logActivity('Delete', 'Expense', "Deleted expense ID: $id");
        setFlashMessage('success', 'Expense deleted successfully.');
    } catch (Exception $e) {
        setFlashMessage('error', 'Error deleting expense: ' . $e->getMessage());
    }
    
    redirect(BASE_URL . '/modules/expenses/index.php');
}

// Pagination and filters
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$category = $_GET['category'] ?? '';
$fromDate = $_GET['from_date'] ?? '';
$toDate = $_GET['to_date'] ?? '';

// Build query
$where = ["1=1"];
$params = [];

if ($category) {
    $where[] = "e.category_id = ?";
    $params[] = $category;
}

if ($fromDate) {
    $where[] = "e.expense_date >= ?";
    $params[] = $fromDate;
}

if ($toDate) {
    $where[] = "e.expense_date <= ?";
    $params[] = $toDate;
}

$whereClause = implode(' AND ', $where);

// Get total count
$countStmt = $db->prepare("SELECT COUNT(*) FROM expenses e WHERE $whereClause");
$countStmt->execute($params);
$totalItems = $countStmt->fetchColumn();

$pagination = getPagination($totalItems, $page);

// Get expenses
$sql = "SELECT e.*, ec.name as category_name, v.name as vendor_name, pm.name as payment_method_name
    FROM expenses e 
    LEFT JOIN expense_categories ec ON e.category_id = ec.id 
    LEFT JOIN vendors v ON e.vendor_id = v.id 
    LEFT JOIN payment_methods pm ON e.payment_method_id = pm.id 
    WHERE $whereClause 
    ORDER BY e.expense_date DESC 
    LIMIT {$pagination['offset']}, {$pagination['items_per_page']}";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$expenses = $stmt->fetchAll();

// Get categories for filter
$stmt = $db->query("SELECT id, name FROM expense_categories WHERE is_deleted = 0 ORDER BY name");
$categories = $stmt->fetchAll();

// Get total expenses for the period
$totalStmt = $db->prepare("SELECT COALESCE(SUM(amount), 0) as total FROM expenses e WHERE $whereClause");
$totalStmt->execute($params);
$totalExpenses = $totalStmt->fetchColumn();

$pageTitle = 'Expenses';
$activeMenu = 'expenses';
include __DIR__ . '/../../includes/header.php';
?>

<!-- Page Header -->
<div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-6 gap-4">
    <h1 class="text-2xl font-bold text-gray-800">Expenses</h1>
    <a href="<?php echo BASE_URL; ?>/modules/expenses/add.php" 
        class="bg-blue-500 hover:bg-blue-600 text-white px-4 py-2 rounded-lg">
        <i class="fas fa-plus mr-2"></i>Add Expense
    </a>
</div>

<?php showFlashMessage(); ?>

<!-- Summary Card -->
<div class="bg-gradient-to-r from-red-500 to-pink-600 rounded-xl shadow-md p-6 mb-6 text-white">
    <div class="flex items-center justify-between">
        <div>
            <p class="text-red-100 text-sm">Total Expenses</p>
            <p class="text-3xl font-bold"><?php echo formatCurrency($totalExpenses, $currencySymbol); ?></p>
        </div>
        <div class="w-16 h-16 bg-white bg-opacity-20 rounded-full flex items-center justify-center">
            <i class="fas fa-wallet text-3xl"></i>
        </div>
    </div>
</div>

<!-- Filters -->
<div class="bg-white rounded-xl shadow-md p-4 mb-6">
    <form method="GET" class="flex flex-col md:flex-row gap-4">
        <div class="w-full md:w-48">
            <select name="category" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                <option value="">All Categories</option>
                <?php foreach ($categories as $cat): ?>
                <option value="<?php echo $cat['id']; ?>" <?php echo $category == $cat['id'] ? 'selected' : ''; ?>>
                    <?php echo $cat['name']; ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <input type="date" name="from_date" value="<?php echo $fromDate; ?>" 
                class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                placeholder="From Date">
        </div>
        <div>
            <input type="date" name="to_date" value="<?php echo $toDate; ?>" 
                class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                placeholder="To Date">
        </div>
        <button type="submit" class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-filter mr-2"></i>Filter
        </button>
        <?php if ($category || $fromDate || $toDate): ?>
        <a href="<?php echo BASE_URL; ?>/modules/expenses/index.php" 
            class="bg-red-500 hover:bg-red-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-times mr-2"></i>Clear
        </a>
        <?php endif; ?>
    </form>
</div>

<!-- Expenses Table -->
<div class="bg-white rounded-xl shadow-md overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Expense #</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Date</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Category</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Description</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Payment Method</th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">Amount</th>
                    <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
                <?php foreach ($expenses as $expense): ?>
                <tr class="hover:bg-gray-50">
                    <td class="px-6 py-4 font-medium text-gray-800">
                        <?php echo $expense['expense_number']; ?>
                    </td>
                    <td class="px-6 py-4 text-gray-600">
                        <?php echo formatDate($expense['expense_date']); ?>
                    </td>
                    <td class="px-6 py-4">
                        <span class="px-2 py-1 text-xs rounded-full bg-blue-100 text-blue-700">
                            <?php echo $expense['category_name']; ?>
                        </span>
                    </td>
                    <td class="px-6 py-4 text-gray-700">
                        <?php echo $expense['description'] ?: '-'; ?>
                    </td>
                    <td class="px-6 py-4 text-gray-600">
                        <?php echo $expense['payment_method_name'] ?: '-'; ?>
                    </td>
                    <td class="px-6 py-4 text-right font-medium text-red-600">
                        <?php echo formatCurrency($expense['amount'], $currencySymbol); ?>
                    </td>
                    <td class="px-6 py-4 text-center">
                        <div class="flex items-center justify-center space-x-2">
                            <a href="<?php echo BASE_URL; ?>/modules/expenses/edit.php?id=<?php echo $expense['id']; ?>" 
                                class="text-yellow-500 hover:text-yellow-700" title="Edit">
                                <i class="fas fa-edit"></i>
                            </a>
                            <a href="<?php echo BASE_URL; ?>/modules/expenses/index.php?action=delete&id=<?php echo $expense['id']; ?>" 
                                onclick="return confirmDelete()"
                                class="text-red-500 hover:text-red-700" title="Delete">
                                <i class="fas fa-trash"></i>
                            </a>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($expenses)): ?>
                <tr>
                    <td colspan="7" class="px-6 py-8 text-center text-gray-500">
                        <i class="fas fa-receipt text-4xl mb-4"></i>
                        <p>No expenses found</p>
                    </td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Pagination -->
<?php echo renderPagination($pagination, BASE_URL . '/modules/expenses/index.php' . ($category || $fromDate || $toDate ? '?category=' . $category . '&from_date=' . $fromDate . '&to_date=' . $toDate : '')); ?>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
