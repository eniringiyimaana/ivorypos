<?php
/**
 * IvoryPOS - Bills
 */

require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$db = getDB();
$company = getCompanySettings();
$currencySymbol = $company['currency_symbol'] ?? '$';

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;

// Filters
$statusFilter = $_GET['status'] ?? '';
$vendorFilter = isset($_GET['vendor_id']) ? (int)$_GET['vendor_id'] : 0;
$dateFrom = $_GET['date_from'] ?? '';
$dateTo = $_GET['date_to'] ?? '';

// Build query conditions
$conditions = [];
$params = [];

if ($statusFilter) {
    $conditions[] = "b.status = ?";
    $params[] = $statusFilter;
}

if ($vendorFilter) {
    $conditions[] = "b.vendor_id = ?";
    $params[] = $vendorFilter;
}

if ($dateFrom) {
    $conditions[] = "b.bill_date >= ?";
    $params[] = $dateFrom;
}

if ($dateTo) {
    $conditions[] = "b.bill_date <= ?";
    $params[] = $dateTo;
}

$whereClause = !empty($conditions) ? 'WHERE ' . implode(' AND ', $conditions) : '';

// Get total count
$countSql = "SELECT COUNT(*) FROM bills b $whereClause";
$countStmt = $db->prepare($countSql);
$countStmt->execute($params);
$totalItems = $countStmt->fetchColumn();

$pagination = getPagination($totalItems, $page);

// Get bills with vendor info
$sql = "
    SELECT b.*, v.name as vendor_name, v.vendor_code, po.po_number,
           (SELECT COALESCE(SUM(vp.amount), 0) FROM vendor_payments vp WHERE vp.bill_id = b.id) as total_paid
    FROM bills b
    LEFT JOIN vendors v ON b.vendor_id = v.id
    LEFT JOIN purchase_orders po ON b.po_id = po.id
    $whereClause
    ORDER BY b.bill_date DESC, b.id DESC
    LIMIT {$pagination['offset']}, {$pagination['items_per_page']}
";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$bills = $stmt->fetchAll();

// Get vendors for filter
$vendorsStmt = $db->query("SELECT id, name FROM vendors WHERE is_active = 1 AND is_deleted = 0 ORDER BY name");
$vendors = $vendorsStmt->fetchAll();

// Calculate totals for summary - Using COALESCE to handle NULL values
$summarySql = "
    SELECT 
        COUNT(*) as total_bills,
        COALESCE(SUM(CASE WHEN status = 'paid' THEN 1 ELSE 0 END), 0) as paid_bills,
        COALESCE(SUM(total_amount), 0) as total_amount,
        COALESCE(SUM(paid_amount), 0) as total_paid,
        COALESCE(SUM(balance_due), 0) as total_balance
    FROM bills
";
$summary = $db->query($summarySql)->fetch();

// Ensure all values are numeric
$summary['total_bills'] = (int)($summary['total_bills'] ?? 0);
$summary['paid_bills'] = (int)($summary['paid_bills'] ?? 0);
$summary['total_amount'] = (float)($summary['total_amount'] ?? 0);
$summary['total_paid'] = (float)($summary['total_paid'] ?? 0);
$summary['total_balance'] = (float)($summary['total_balance'] ?? 0);

$pageTitle = 'Bills';
$activeMenu = 'purchases';
include __DIR__ . '/../../includes/header.php';
?>

<!-- Page Header -->
<div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-6 gap-4">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">Bills</h1>
        <p class="text-sm text-gray-500">Manage vendor bills and payments</p>
    </div>
    <a href="<?php echo BASE_URL; ?>/modules/purchases/bill_create.php" 
        class="bg-blue-500 hover:bg-blue-600 text-white px-4 py-2 rounded-lg">
        <i class="fas fa-plus mr-2"></i>Create Bill
    </a>
</div>

<?php showFlashMessage(); ?>

<!-- Summary Cards -->
<div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
    <div class="bg-white rounded-xl shadow-md p-4">
        <p class="text-sm text-gray-500 mb-1">Total Bills</p>
        <p class="text-2xl font-bold text-gray-800"><?php echo number_format($summary['total_bills']); ?></p>
    </div>
    <div class="bg-white rounded-xl shadow-md p-4">
        <p class="text-sm text-gray-500 mb-1">Total Amount</p>
        <p class="text-2xl font-bold text-blue-600"><?php echo formatCurrency($summary['total_amount'], $currencySymbol); ?></p>
    </div>
    <div class="bg-white rounded-xl shadow-md p-4">
        <p class="text-sm text-gray-500 mb-1">Total Paid</p>
        <p class="text-2xl font-bold text-green-600"><?php echo formatCurrency($summary['total_paid'], $currencySymbol); ?></p>
    </div>
    <div class="bg-white rounded-xl shadow-md p-4">
        <p class="text-sm text-gray-500 mb-1">Balance Due</p>
        <p class="text-2xl font-bold text-red-600"><?php echo formatCurrency($summary['total_balance'], $currencySymbol); ?></p>
    </div>
</div>

<!-- Filters -->
<div class="bg-white rounded-xl shadow-md p-4 mb-6">
    <form method="GET" class="flex flex-wrap gap-4 items-end">
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Status</label>
            <select name="status" class="border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500">
                <option value="">All Statuses</option>
                <option value="draft" <?php echo $statusFilter === 'draft' ? 'selected' : ''; ?>>Draft</option>
                <option value="received" <?php echo $statusFilter === 'received' ? 'selected' : ''; ?>>Received</option>
                <option value="partial" <?php echo $statusFilter === 'partial' ? 'selected' : ''; ?>>Partial</option>
                <option value="paid" <?php echo $statusFilter === 'paid' ? 'selected' : ''; ?>>Paid</option>
                <option value="overdue" <?php echo $statusFilter === 'overdue' ? 'selected' : ''; ?>>Overdue</option>
            </select>
        </div>
        
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Vendor</label>
            <select name="vendor_id" class="border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500">
                <option value="">All Vendors</option>
                <?php foreach ($vendors as $vendor): ?>
                <option value="<?php echo $vendor['id']; ?>" <?php echo $vendorFilter === $vendor['id'] ? 'selected' : ''; ?>>
                    <?php echo htmlspecialchars($vendor['name']); ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
        
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Date From</label>
            <input type="date" name="date_from" value="<?php echo $dateFrom; ?>" 
                class="border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500">
        </div>
        
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Date To</label>
            <input type="date" name="date_to" value="<?php echo $dateTo; ?>" 
                class="border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500">
        </div>
        
        <div class="flex gap-2">
            <button type="submit" class="bg-gray-800 hover:bg-gray-900 text-white px-4 py-2 rounded-lg">
                <i class="fas fa-filter mr-2"></i>Filter
            </button>
            <a href="<?php echo BASE_URL; ?>/modules/purchases/bills.php" 
                class="bg-gray-200 hover:bg-gray-300 text-gray-700 px-4 py-2 rounded-lg">
                <i class="fas fa-times"></i>
            </a>
        </div>
    </form>
</div>

<!-- Bills Table -->
<div class="bg-white rounded-xl shadow-md overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Bill #</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Vendor</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">PO Ref</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Bill Date</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Due Date</th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">Total</th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">Paid</th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">Balance</th>
                    <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase">Status</th>
                    <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
                <?php foreach ($bills as $bill): 
                    $isOverdue = $bill['status'] !== 'paid' && $bill['due_date'] && strtotime($bill['due_date']) < strtotime('today');
                ?>
                <tr class="hover:bg-gray-50 <?php echo $isOverdue ? 'bg-red-50' : ''; ?>">
                    <td class="px-6 py-4 font-medium text-gray-800">
                        <?php echo $bill['bill_number']; ?>
                    </td>
                    <td class="px-6 py-4">
                        <div class="font-medium text-gray-800"><?php echo htmlspecialchars($bill['vendor_name']); ?></div>
                        <div class="text-xs text-gray-500"><?php echo $bill['vendor_code']; ?></div>
                    </td>
                    <td class="px-6 py-4">
                        <?php if ($bill['po_number']): ?>
                        <a href="<?php echo BASE_URL; ?>/modules/purchases/po_view.php?id=<?php echo $bill['po_id']; ?>" 
                            class="text-blue-500 hover:text-blue-700 text-sm">
                            <?php echo $bill['po_number']; ?>
                        </a>
                        <?php else: ?>
                        <span class="text-gray-400 text-sm">-</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-6 py-4 text-gray-600">
                        <?php echo formatDate($bill['bill_date']); ?>
                    </td>
                    <td class="px-6 py-4">
                        <?php if ($bill['due_date']): ?>
                            <span class="<?php echo $isOverdue ? 'text-red-600 font-medium' : 'text-gray-600'; ?>">
                                <?php echo formatDate($bill['due_date']); ?>
                                <?php if ($isOverdue): ?>
                                    <i class="fas fa-exclamation-circle ml-1" title="Overdue"></i>
                                <?php endif; ?>
                            </span>
                        <?php else: ?>
                            <span class="text-gray-400">-</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-6 py-4 text-right font-medium">
                        <?php echo formatCurrency($bill['total_amount'], $currencySymbol); ?>
                    </td>
                    <td class="px-6 py-4 text-right text-green-600">
                        <?php echo formatCurrency($bill['paid_amount'] ?? 0, $currencySymbol); ?>
                    </td>
                    <td class="px-6 py-4 text-right font-medium <?php echo ($bill['balance_due'] ?? 0) > 0 ? 'text-red-600' : 'text-gray-400'; ?>">
                        <?php echo formatCurrency($bill['balance_due'] ?? 0, $currencySymbol); ?>
                    </td>
                    <td class="px-6 py-4 text-center">
                        <?php
                        $statusColors = [
                            'draft' => 'bg-gray-100 text-gray-700',
                            'received' => 'bg-blue-100 text-blue-700',
                            'partial' => 'bg-yellow-100 text-yellow-700',
                            'paid' => 'bg-green-100 text-green-700',
                            'overdue' => 'bg-red-100 text-red-700',
                            'cancelled' => 'bg-red-100 text-red-700'
                        ];
                        $displayStatus = $isOverdue ? 'overdue' : $bill['status'];
                        $statusClass = $statusColors[$displayStatus] ?? 'bg-gray-100 text-gray-700';
                        ?>
                        <span class="px-2 py-1 text-xs rounded-full <?php echo $statusClass; ?>">
                            <?php echo ucfirst($displayStatus); ?>
                        </span>
                    </td>
                    <td class="px-6 py-4 text-center">
                        <div class="flex items-center justify-center space-x-2">
                            <a href="<?php echo BASE_URL; ?>/modules/purchases/bill_view.php?id=<?php echo $bill['id']; ?>" 
                                class="text-blue-500 hover:text-blue-700" title="View">
                                <i class="fas fa-eye"></i>
                            </a>
                            <?php if (($bill['balance_due'] ?? 0) > 0): ?>
                            <a href="<?php echo BASE_URL; ?>/modules/purchases/bill_payment.php?id=<?php echo $bill['id']; ?>" 
                                class="text-green-500 hover:text-green-700" title="Record Payment">
                                <i class="fas fa-dollar-sign"></i>
                            </a>
                            <?php endif; ?>
                            <a href="<?php echo BASE_URL; ?>/modules/purchases/bill_print.php?id=<?php echo $bill['id']; ?>" 
                                class="text-gray-500 hover:text-gray-700" title="Print" target="_blank">
                                <i class="fas fa-print"></i>
                            </a>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($bills)): ?>
                <tr>
                    <td colspan="10" class="px-6 py-8 text-center text-gray-500">
                        <i class="fas fa-file-invoice-dollar text-4xl mb-4 text-gray-300"></i>
                        <p>No bills found</p>
                    </td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Pagination -->
<?php echo renderPagination($pagination, BASE_URL . '/modules/purchases/bills.php'); ?>

<?php include __DIR__ . '/../../includes/footer.php'; ?>