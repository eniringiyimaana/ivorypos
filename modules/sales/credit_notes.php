<?php
/**
 * IvoryPOS - Credit Notes List
 */

require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$db = getDB();
$company = getCompanySettings();
$currencySymbol = $company['currency_symbol'] ?? '$';

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$search = $_GET['search'] ?? '';
$status = $_GET['status'] ?? '';

// Build query
$where = ["cn.is_deleted = 0"];
$params = [];

if ($search) {
    $where[] = "(cn.credit_note_number LIKE ? OR c.name LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if ($status) {
    $where[] = "cn.status = ?";
    $params[] = $status;
}

$whereClause = implode(' AND ', $where);

// Get total count
$countStmt = $db->prepare("SELECT COUNT(*) FROM credit_notes cn LEFT JOIN customers c ON cn.customer_id = c.id WHERE $whereClause");
$countStmt->execute($params);
$totalItems = $countStmt->fetchColumn();

$pagination = getPagination($totalItems, $page);

// Get credit notes - only select columns that exist
$sql = "SELECT cn.id, cn.credit_note_number, cn.invoice_id, cn.customer_id, cn.credit_date, 
    cn.subtotal, cn.tax_amount, cn.total_amount, cn.reason, cn.status, 
    cn.created_by, cn.created_at, cn.updated_at,
    c.name as customer_name, c.email as customer_email, i.invoice_number 
    FROM credit_notes cn 
    LEFT JOIN customers c ON cn.customer_id = c.id 
    LEFT JOIN invoices i ON cn.invoice_id = i.id 
    WHERE $whereClause 
    ORDER BY cn.created_at DESC 
    LIMIT {$pagination['offset']}, {$pagination['items_per_page']}";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$creditNotes = $stmt->fetchAll();

// Calculate applied amounts for each credit note
foreach ($creditNotes as &$cn) {
    // Get total applied amount from credit_note_applications table (if exists)
    // Or calculate from customer_payments or other related tables
    // For now, set to 0 if not applied
    if ($cn['status'] === 'applied') {
        // If you have a table tracking applications, query it here
        // For now, assume fully applied when status is 'applied'
        $cn['applied_amount'] = $cn['total_amount'];
    } else {
        $cn['applied_amount'] = 0.00;
    }
    
    // Calculate balance
    $cn['balance_amount'] = $cn['total_amount'] - $cn['applied_amount'];
}
unset($cn); // Break reference

$pageTitle = 'Credit Notes';
$activeMenu = 'sales';
include __DIR__ . '/../../includes/header.php';
?>

<!-- Page Header -->
<div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-6 gap-4">
    <h1 class="text-2xl font-bold text-gray-800">Credit Notes</h1>
    <a href="<?php echo BASE_URL; ?>/modules/sales/credit_note_create.php" 
        class="bg-blue-500 hover:bg-blue-600 text-white px-4 py-2 rounded-lg">
        <i class="fas fa-plus mr-2"></i>Create Credit Note
    </a>
</div>

<?php showFlashMessage(); ?>

<!-- Filters -->
<div class="bg-white rounded-xl shadow-md p-4 mb-6">
    <form method="GET" class="flex flex-col md:flex-row gap-4">
        <div class="flex-1">
            <input type="text" name="search" value="<?php echo htmlspecialchars($search); ?>" 
                placeholder="Search credit note number or customer..."
                class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
        </div>
        <div class="w-full md:w-48">
            <select name="status" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                <option value="">All Status</option>
                <option value="draft" <?php echo $status === 'draft' ? 'selected' : ''; ?>>Draft</option>
                <option value="approved" <?php echo $status === 'approved' ? 'selected' : ''; ?>>Approved</option>
                <option value="applied" <?php echo $status === 'applied' ? 'selected' : ''; ?>>Applied</option>
            </select>
        </div>
        <button type="submit" class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-search mr-2"></i>Search
        </button>
        <?php if ($search || $status): ?>
        <a href="<?php echo BASE_URL; ?>/modules/sales/credit_notes.php" 
            class="bg-red-500 hover:bg-red-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-times mr-2"></i>Clear
        </a>
        <?php endif; ?>
    </form>
</div>

<!-- Credit Notes Table -->
<div class="bg-white rounded-xl shadow-md overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Credit Note #</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Invoice #</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Customer</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Date</th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">Total</th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">Applied</th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">Balance</th>
                    <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase">Status</th>
                    <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
                <?php foreach ($creditNotes as $cn): ?>
                <tr class="hover:bg-gray-50">
                    <td class="px-6 py-4">
                        <a href="<?php echo BASE_URL; ?>/modules/sales/credit_note_view.php?id=<?php echo $cn['id']; ?>" 
                            class="text-blue-500 hover:text-blue-700 font-medium">
                            <?php echo $cn['credit_note_number']; ?>
                        </a>
                    </td>
                    <td class="px-6 py-4">
                        <?php if ($cn['invoice_number']): ?>
                        <a href="<?php echo BASE_URL; ?>/modules/sales/invoice_view.php?id=<?php echo $cn['invoice_id']; ?>" 
                            class="text-gray-600 hover:text-gray-800">
                            <?php echo $cn['invoice_number']; ?>
                        </a>
                        <?php else: ?>
                        <span class="text-gray-400">-</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-6 py-4">
                        <?php if ($cn['customer_name']): ?>
                            <div class="font-medium text-gray-800"><?php echo $cn['customer_name']; ?></div>
                            <div class="text-sm text-gray-500"><?php echo $cn['customer_email']; ?></div>
                        <?php else: ?>
                            <span class="text-gray-500">Walk-in Customer</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-6 py-4 text-gray-600">
                        <?php echo formatDate($cn['credit_date']); ?>
                    </td>
                    <td class="px-6 py-4 text-right font-medium">
                        <?php echo formatCurrency($cn['total_amount'], $currencySymbol); ?>
                    </td>
                    <td class="px-6 py-4 text-right text-gray-600">
                        <?php echo formatCurrency($cn['applied_amount'], $currencySymbol); ?>
                    </td>
                    <td class="px-6 py-4 text-right">
                        <?php echo formatCurrency($cn['balance_amount'], $currencySymbol); ?>
                    </td>
                    <td class="px-6 py-4 text-center">
                        <?php
                        $statusColors = [
                            'draft' => 'bg-gray-100 text-gray-700',
                            'approved' => 'bg-blue-100 text-blue-700',
                            'applied' => 'bg-green-100 text-green-700'
                        ];
                        $statusClass = $statusColors[$cn['status']] ?? 'bg-gray-100 text-gray-700';
                        ?>
                        <span class="px-2 py-1 text-xs rounded-full <?php echo $statusClass; ?>">
                            <?php echo ucfirst($cn['status']); ?>
                        </span>
                    </td>
                    <td class="px-6 py-4 text-center">
                        <div class="flex items-center justify-center space-x-2">
                            <a href="<?php echo BASE_URL; ?>/modules/sales/credit_note_view.php?id=<?php echo $cn['id']; ?>" 
                                class="text-blue-500 hover:text-blue-700" title="View">
                                <i class="fas fa-eye"></i>
                            </a>
                            <a href="<?php echo BASE_URL; ?>/modules/sales/credit_note_print.php?id=<?php echo $cn['id']; ?>" 
                                target="_blank" class="text-gray-500 hover:text-gray-700" title="Print">
                                <i class="fas fa-print"></i>
                            </a>
                            <?php if ($cn['balance_amount'] > 0 && $cn['status'] !== 'draft'): ?>
                            <a href="<?php echo BASE_URL; ?>/modules/sales/credit_note_apply.php?id=<?php echo $cn['id']; ?>" 
                                class="text-green-500 hover:text-green-700" title="Apply to Invoice">
                                <i class="fas fa-check-circle"></i>
                            </a>
                            <?php endif; ?>
                            <?php if (hasRole(['owner', 'manager']) && $cn['status'] === 'draft'): ?>
                            <a href="<?php echo BASE_URL; ?>/modules/sales/credit_note_edit.php?id=<?php echo $cn['id']; ?>" 
                                class="text-orange-500 hover:text-orange-700" title="Edit">
                                <i class="fas fa-edit"></i>
                            </a>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($creditNotes)): ?>
                <tr>
                    <td colspan="9" class="px-6 py-8 text-center text-gray-500">
                        <i class="fas fa-inbox text-4xl mb-4"></i>
                        <p>No credit notes found</p>
                    </td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Pagination -->
<?php echo renderPagination($pagination, BASE_URL . '/modules/sales/credit_notes.php' . ($search || $status ? '?search=' . urlencode($search) . '&status=' . $status : '')); ?>

<?php include __DIR__ . '/../../includes/footer.php'; ?>