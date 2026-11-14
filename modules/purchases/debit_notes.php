<?php
/**
 * IvoryPOS - Debit Notes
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
    $conditions[] = "dn.status = ?";
    $params[] = $statusFilter;
}

if ($vendorFilter) {
    $conditions[] = "dn.vendor_id = ?";
    $params[] = $vendorFilter;
}

if ($dateFrom) {
    $conditions[] = "dn.debit_date >= ?";
    $params[] = $dateFrom;
}

if ($dateTo) {
    $conditions[] = "dn.debit_date <= ?";
    $params[] = $dateTo;
}

$whereClause = !empty($conditions) ? 'WHERE ' . implode(' AND ', $conditions) : '';

// Get total count
$countSql = "SELECT COUNT(*) FROM debit_notes dn $whereClause";
$countStmt = $db->prepare($countSql);
$countStmt->execute($params);
$totalItems = $countStmt->fetchColumn();

$pagination = getPagination($totalItems, $page);

// Get debit notes with vendor and bill info
$sql = "
    SELECT dn.*, v.name as vendor_name, v.vendor_code, b.bill_number
    FROM debit_notes dn
    LEFT JOIN vendors v ON dn.vendor_id = v.id
    LEFT JOIN bills b ON dn.bill_id = b.id
    $whereClause
    ORDER BY dn.debit_date DESC, dn.id DESC
    LIMIT {$pagination['offset']}, {$pagination['items_per_page']}
";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$debitNotes = $stmt->fetchAll();

// Get vendors for filter
$vendorsStmt = $db->query("SELECT id, name FROM vendors WHERE is_active = 1 AND is_deleted = 0 ORDER BY name");
$vendors = $vendorsStmt->fetchAll();

// Calculate totals for summary - Using COALESCE to handle NULL values
$summarySql = "
    SELECT 
        COUNT(*) as total_notes,
        COALESCE(SUM(CASE WHEN status = 'applied' THEN 1 ELSE 0 END), 0) as applied_notes,
        COALESCE(SUM(total_amount), 0) as total_amount,
        COALESCE(SUM(CASE WHEN status = 'draft' THEN total_amount ELSE 0 END), 0) as draft_amount,
        COALESCE(SUM(CASE WHEN status = 'approved' THEN total_amount ELSE 0 END), 0) as approved_amount,
        COALESCE(SUM(CASE WHEN status = 'applied' THEN total_amount ELSE 0 END), 0) as applied_amount
    FROM debit_notes
";
$summary = $db->query($summarySql)->fetch();

// Ensure all values are numeric
$summary['total_notes'] = (int)($summary['total_notes'] ?? 0);
$summary['applied_notes'] = (int)($summary['applied_notes'] ?? 0);
$summary['total_amount'] = (float)($summary['total_amount'] ?? 0);
$summary['draft_amount'] = (float)($summary['draft_amount'] ?? 0);
$summary['approved_amount'] = (float)($summary['approved_amount'] ?? 0);
$summary['applied_amount'] = (float)($summary['applied_amount'] ?? 0);

$pageTitle = 'Debit Notes';
$activeMenu = 'purchases';
include __DIR__ . '/../../includes/header.php';
?>

<!-- Page Header -->
<div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-6 gap-4">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">Debit Notes</h1>
        <p class="text-sm text-gray-500">Manage vendor debit notes and returns</p>
    </div>
    <a href="<?php echo BASE_URL; ?>/modules/purchases/debit_note_create.php" 
        class="bg-blue-500 hover:bg-blue-600 text-white px-4 py-2 rounded-lg">
        <i class="fas fa-plus mr-2"></i>Create Debit Note
    </a>
</div>

<?php showFlashMessage(); ?>

<!-- Summary Cards -->
<div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
    <div class="bg-white rounded-xl shadow-md p-4">
        <p class="text-sm text-gray-500 mb-1">Total Notes</p>
        <p class="text-2xl font-bold text-gray-800"><?php echo number_format($summary['total_notes']); ?></p>
    </div>
    <div class="bg-white rounded-xl shadow-md p-4">
        <p class="text-sm text-gray-500 mb-1">Draft Amount</p>
        <p class="text-2xl font-bold text-gray-600"><?php echo formatCurrency($summary['draft_amount'], $currencySymbol); ?></p>
    </div>
    <div class="bg-white rounded-xl shadow-md p-4">
        <p class="text-sm text-gray-500 mb-1">Approved Amount</p>
        <p class="text-2xl font-bold text-yellow-600"><?php echo formatCurrency($summary['approved_amount'], $currencySymbol); ?></p>
    </div>
    <div class="bg-white rounded-xl shadow-md p-4">
        <p class="text-sm text-gray-500 mb-1">Applied Amount</p>
        <p class="text-2xl font-bold text-green-600"><?php echo formatCurrency($summary['applied_amount'], $currencySymbol); ?></p>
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
                <option value="approved" <?php echo $statusFilter === 'approved' ? 'selected' : ''; ?>>Approved</option>
                <option value="applied" <?php echo $statusFilter === 'applied' ? 'selected' : ''; ?>>Applied</option>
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
            <a href="<?php echo BASE_URL; ?>/modules/purchases/debit_notes.php" 
                class="bg-gray-200 hover:bg-gray-300 text-gray-700 px-4 py-2 rounded-lg">
                <i class="fas fa-times"></i>
            </a>
        </div>
    </form>
</div>

<!-- Debit Notes Table -->
<div class="bg-white rounded-xl shadow-md overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">DN #</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Vendor</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Bill Ref</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Date</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Reason</th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">Total</th>
                    <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase">Status</th>
                    <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
                <?php foreach ($debitNotes as $note): ?>
                <tr class="hover:bg-gray-50">
                    <td class="px-6 py-4 font-medium text-gray-800">
                        <?php echo $note['debit_note_number']; ?>
                    </td>
                    <td class="px-6 py-4">
                        <div class="font-medium text-gray-800"><?php echo htmlspecialchars($note['vendor_name']); ?></div>
                        <div class="text-xs text-gray-500"><?php echo $note['vendor_code']; ?></div>
                    </td>
                    <td class="px-6 py-4">
                        <?php if ($note['bill_number']): ?>
                        <a href="<?php echo BASE_URL; ?>/modules/purchases/bill_view.php?id=<?php echo $note['bill_id']; ?>" 
                            class="text-blue-500 hover:text-blue-700 text-sm">
                            <?php echo $note['bill_number']; ?>
                        </a>
                        <?php else: ?>
                        <span class="text-gray-400 text-sm">-</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-6 py-4 text-gray-600">
                        <?php echo formatDate($note['debit_date']); ?>
                    </td>
                    <td class="px-6 py-4 text-gray-600 text-sm max-w-xs truncate">
                        <?php echo htmlspecialchars($note['reason'] ?? '-'); ?>
                    </td>
                    <td class="px-6 py-4 text-right font-medium">
                        <?php echo formatCurrency($note['total_amount'] ?? 0, $currencySymbol); ?>
                    </td>
                    <td class="px-6 py-4 text-center">
                        <?php
                        $statusColors = [
                            'draft' => 'bg-gray-100 text-gray-700',
                            'approved' => 'bg-yellow-100 text-yellow-700',
                            'applied' => 'bg-green-100 text-green-700'
                        ];
                        $statusClass = $statusColors[$note['status']] ?? 'bg-gray-100 text-gray-700';
                        ?>
                        <span class="px-2 py-1 text-xs rounded-full <?php echo $statusClass; ?>">
                            <?php echo ucfirst($note['status']); ?>
                        </span>
                    </td>
                    <td class="px-6 py-4 text-center">
                        <div class="flex items-center justify-center space-x-2">
                            <a href="<?php echo BASE_URL; ?>/modules/purchases/debit_note_view.php?id=<?php echo $note['id']; ?>" 
                                class="text-blue-500 hover:text-blue-700" title="View">
                                <i class="fas fa-eye"></i>
                            </a>
                            <?php if ($note['status'] === 'draft'): ?>
                            <a href="<?php echo BASE_URL; ?>/modules/purchases/debit_note_edit.php?id=<?php echo $note['id']; ?>" 
                                class="text-yellow-500 hover:text-yellow-700" title="Edit">
                                <i class="fas fa-edit"></i>
                            </a>
                            <?php endif; ?>
                            <a href="<?php echo BASE_URL; ?>/modules/purchases/debit_note_print.php?id=<?php echo $note['id']; ?>" 
                                class="text-gray-500 hover:text-gray-700" title="Print" target="_blank">
                                <i class="fas fa-print"></i>
                            </a>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($debitNotes)): ?>
                <tr>
                    <td colspan="8" class="px-6 py-8 text-center text-gray-500">
                        <i class="fas fa-file-invoice text-4xl mb-4 text-gray-300"></i>
                        <p>No debit notes found</p>
                    </td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Pagination -->
<?php echo renderPagination($pagination, BASE_URL . '/modules/purchases/debit_notes.php'); ?>

<?php include __DIR__ . '/../../includes/footer.php'; ?>