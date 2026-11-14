<?php
/**
 * IvoryPOS - Invoices List
 */

require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$db = getDB();
$company = getCompanySettings();
$currencySymbol = $company['currency_symbol'] ?? '$';

// Handle cancel action (replaces delete - keeps the record for audit trail)
if (isset($_GET['action']) && $_GET['action'] === 'cancel' && isset($_GET['id'])) {
    $id = (int)$_GET['id'];

    if (!hasRole(['owner', 'manager'])) {
        setFlashMessage('error', 'You do not have permission to cancel invoices.');
        redirect(BASE_URL . '/modules/sales/invoices.php');
    }

    try {
        $db->beginTransaction();

        // Load invoice
        $stmt = $db->prepare("SELECT * FROM invoices WHERE id = ? AND is_deleted = 0");
        $stmt->execute([$id]);
        $invoice = $stmt->fetch();

        if (!$invoice) {
            throw new Exception('Invoice not found.');
        }

        if ($invoice['status'] === 'cancelled') {
            throw new Exception('Invoice is already cancelled.');
        }

        // Block if payments or credit notes exist
        $stmt = $db->prepare("SELECT COUNT(*) FROM customer_payments WHERE invoice_id = ?");
        $stmt->execute([$id]);
        $hasPayments = (int)$stmt->fetchColumn();

        $stmt = $db->prepare("SELECT COUNT(*) FROM credit_notes WHERE invoice_id = ? AND is_deleted = 0");
        $stmt->execute([$id]);
        $hasCreditNotes = (int)$stmt->fetchColumn();

        if ($hasPayments > 0 || $hasCreditNotes > 0) {
            throw new Exception('Cannot cancel an invoice that has payments or credit notes.');
        }

        // Restore stock for each item (skip services)
        $stmt = $db->prepare("SELECT ii.*, p.type AS product_type 
            FROM invoice_items ii 
            LEFT JOIN products p ON ii.product_id = p.id 
            WHERE ii.invoice_id = ?");
        $stmt->execute([$id]);
        $items = $stmt->fetchAll();

        foreach ($items as $item) {
            if (!$item['product_id'] || $item['product_type'] === 'service') {
                continue;
            }

            if ($item['variant_id']) {
                $upd = $db->prepare("UPDATE product_variants SET quantity = quantity + ? WHERE id = ?");
                $upd->execute([$item['quantity'], $item['variant_id']]);

                // Recompute main product quantity from variants
                $upd = $db->prepare("UPDATE products SET quantity = (SELECT COALESCE(SUM(quantity), 0) FROM product_variants WHERE product_id = ? AND is_deleted = 0) WHERE id = ?");
                $upd->execute([$item['product_id'], $item['product_id']]);
            } else {
                $upd = $db->prepare("UPDATE products SET quantity = quantity + ? WHERE id = ?");
                $upd->execute([$item['quantity'], $item['product_id']]);
            }

            // Record reversing stock movement
            $upd = $db->prepare("INSERT INTO stock_movements 
                (product_id, variant_id, movement_type, reference_type, reference_id, quantity, unit_cost, notes, created_by) 
                VALUES (?, ?, 'return_in', 'invoice', ?, ?, ?, 'Invoice cancelled', ?)");
            $upd->execute([
                $item['product_id'],
                $item['variant_id'],
                $id,
                $item['quantity'],
                $item['unit_price'],
                $_SESSION['user_id']
            ]);
        }

        // Mark invoice as cancelled
        $stmt = $db->prepare("UPDATE invoices SET status = 'cancelled', balance_due = 0, payment_status = 'pending', updated_at = NOW() WHERE id = ?");
        $stmt->execute([$id]);

        $db->commit();

        logActivity('Cancel', 'Invoice', "Cancelled invoice " . $invoice['invoice_number']);
        setFlashMessage('success', 'Invoice ' . $invoice['invoice_number'] . ' cancelled successfully.');
    } catch (Exception $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        setFlashMessage('error', 'Error cancelling invoice: ' . $e->getMessage());
    }

    redirect(BASE_URL . '/modules/sales/invoices.php');
}

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$search = $_GET['search'] ?? '';
$status = $_GET['status'] ?? '';

// Build query
$where = ["i.is_deleted = 0"];
$params = [];

if ($search) {
    $where[] = "(i.invoice_number LIKE ? OR c.name LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if ($status) {
    $where[] = "i.status = ?";
    $params[] = $status;
}

$whereClause = implode(' AND ', $where);

// Get total count
$countStmt = $db->prepare("SELECT COUNT(*) FROM invoices i LEFT JOIN customers c ON i.customer_id = c.id WHERE $whereClause");
$countStmt->execute($params);
$totalItems = $countStmt->fetchColumn();

$pagination = getPagination($totalItems, $page);

// Get invoices
$sql = "SELECT i.*, c.name as customer_name, c.email as customer_email,
    (SELECT COUNT(*) FROM customer_payments cp WHERE cp.invoice_id = i.id) as payment_count,
    (SELECT COUNT(*) FROM credit_notes cn WHERE cn.invoice_id = i.id AND cn.is_deleted = 0) as credit_note_count
    FROM invoices i 
    LEFT JOIN customers c ON i.customer_id = c.id 
    WHERE $whereClause 
    ORDER BY i.created_at DESC 
    LIMIT {$pagination['offset']}, {$pagination['items_per_page']}";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$invoices = $stmt->fetchAll();

$pageTitle = 'Invoices';
$activeMenu = 'sales';
include __DIR__ . '/../../includes/header.php';
?>

<!-- Page Header -->
<div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-6 gap-4">
    <h1 class="text-2xl font-bold text-gray-800">Invoices</h1>
    <a href="<?php echo BASE_URL; ?>/modules/sales/invoice_create.php" 
        class="bg-blue-500 hover:bg-blue-600 text-white px-4 py-2 rounded-lg">
        <i class="fas fa-plus mr-2"></i>Create Invoice
    </a>
</div>

<?php showFlashMessage(); ?>

<!-- Filters -->
<div class="bg-white rounded-xl shadow-md p-4 mb-6">
    <form method="GET" class="flex flex-col md:flex-row gap-4">
        <div class="flex-1">
            <input type="text" name="search" value="<?php echo htmlspecialchars($search); ?>" 
                placeholder="Search invoice number or customer..."
                class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
        </div>
        <div class="w-full md:w-48">
            <select name="status" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                <option value="">All Status</option>
                <option value="draft" <?php echo $status === 'draft' ? 'selected' : ''; ?>>Draft</option>
                <option value="sent" <?php echo $status === 'sent' ? 'selected' : ''; ?>>Sent</option>
                <option value="paid" <?php echo $status === 'paid' ? 'selected' : ''; ?>>Paid</option>
                <option value="partial" <?php echo $status === 'partial' ? 'selected' : ''; ?>>Partial</option>
                <option value="unpaid" <?php echo $status === 'unpaid' ? 'selected' : ''; ?>>Unpaid</option>
                <option value="overdue" <?php echo $status === 'overdue' ? 'selected' : ''; ?>>Overdue</option>
                <option value="cancelled" <?php echo $status === 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
            </select>
        </div>
        <button type="submit" class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-search mr-2"></i>Search
        </button>
        <?php if ($search || $status): ?>
        <a href="<?php echo BASE_URL; ?>/modules/sales/invoices.php" 
            class="bg-red-500 hover:bg-red-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-times mr-2"></i>Clear
        </a>
        <?php endif; ?>
    </form>
</div>

<!-- Invoices Table -->
<div class="bg-white rounded-xl shadow-md overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Invoice #</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Customer</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Date</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Due Date</th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">Total</th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">Balance</th>
                    <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase">Status</th>
                    <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
                <?php foreach ($invoices as $invoice): ?>
                <tr class="hover:bg-gray-50">
                    <td class="px-6 py-4">
                        <a href="<?php echo BASE_URL; ?>/modules/sales/invoice_view.php?id=<?php echo $invoice['id']; ?>" 
                            class="text-blue-500 hover:text-blue-700 font-medium">
                            <?php echo $invoice['invoice_number']; ?>
                        </a>
                    </td>
                    <td class="px-6 py-4">
                        <?php if ($invoice['customer_name']): ?>
                            <div class="font-medium text-gray-800"><?php echo $invoice['customer_name']; ?></div>
                            <div class="text-sm text-gray-500"><?php echo $invoice['customer_email']; ?></div>
                        <?php else: ?>
                            <span class="text-gray-500">Walk-in Customer</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-6 py-4 text-gray-600">
                        <?php echo formatDate($invoice['invoice_date']); ?>
                    </td>
                    <td class="px-6 py-4 text-gray-600">
                        <?php echo formatDate($invoice['due_date']); ?>
                    </td>
                    <td class="px-6 py-4 text-right font-medium">
                        <?php echo formatCurrency($invoice['total_amount'], $currencySymbol); ?>
                    </td>
                    <td class="px-6 py-4 text-right">
                        <?php echo formatCurrency($invoice['balance_due'], $currencySymbol); ?>
                    </td>
                    <td class="px-6 py-4 text-center">
                        <?php
                        $statusColors = [
                            'paid' => 'bg-green-100 text-green-700',
                            'partial' => 'bg-yellow-100 text-yellow-700',
                            'unpaid' => 'bg-red-100 text-red-700',
                            'draft' => 'bg-gray-100 text-gray-700',
                            'sent' => 'bg-blue-100 text-blue-700',
                            'overdue' => 'bg-orange-100 text-orange-700',
                            'cancelled' => 'bg-red-200 text-red-800'
                        ];
                        $statusClass = $statusColors[$invoice['status']] ?? 'bg-gray-100 text-gray-700';
                        ?>
                        <span class="px-2 py-1 text-xs rounded-full <?php echo $statusClass; ?>">
                            <?php echo ucfirst($invoice['status']); ?>
                        </span>
                    </td>
                    <td class="px-6 py-4 text-center">
                        <div class="flex items-center justify-center space-x-2">
                            <a href="<?php echo BASE_URL; ?>/modules/sales/invoice_view.php?id=<?php echo $invoice['id']; ?>" 
                                class="text-blue-500 hover:text-blue-700" title="View">
                                <i class="fas fa-eye"></i>
                            </a>
                            <a href="<?php echo BASE_URL; ?>/modules/sales/invoice_print.php?id=<?php echo $invoice['id']; ?>" 
                                target="_blank" class="text-gray-500 hover:text-gray-700" title="Print">
                                <i class="fas fa-print"></i>
                            </a>
                            <?php if ($invoice['balance_due'] > 0 && $invoice['status'] !== 'cancelled'): ?>
                            <a href="<?php echo BASE_URL; ?>/modules/payments/payment_add.php?invoice_id=<?php echo $invoice['id']; ?>" 
                                class="text-green-500 hover:text-green-700" title="Add Payment">
                                <i class="fas fa-dollar-sign"></i>
                            </a>
                            <?php endif; ?>
                            <?php if (hasRole(['owner', 'manager']) && $invoice['status'] !== 'cancelled'): ?>
                            <a href="<?php echo BASE_URL; ?>/modules/sales/credit_note_create.php?invoice_id=<?php echo $invoice['id']; ?>" 
                                class="text-orange-500 hover:text-orange-700" title="Create Credit Note">
                                <i class="fas fa-undo"></i>
                            </a>
                            <?php endif; ?>
                            <?php
                            $canModify = hasRole(['owner', 'manager'])
                                && $invoice['payment_count'] == 0
                                && $invoice['credit_note_count'] == 0
                                && !in_array($invoice['status'], ['paid', 'cancelled'], true);
                            ?>
                            <?php if ($canModify): ?>
                            <a href="<?php echo BASE_URL; ?>/modules/sales/invoice_edit.php?id=<?php echo $invoice['id']; ?>" 
                                class="text-yellow-500 hover:text-yellow-700" title="Edit">
                                <i class="fas fa-edit"></i>
                            </a>
                            <a href="<?php echo BASE_URL; ?>/modules/sales/invoices.php?action=cancel&id=<?php echo $invoice['id']; ?>" 
                                onclick="return confirm('Cancel this invoice? It will be marked Cancelled and the stock will be restored.')"
                                class="text-red-500 hover:text-red-700" title="Cancel">
                                <i class="fas fa-ban"></i>
                            </a>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($invoices)): ?>
                <tr>
                    <td colspan="8" class="px-6 py-8 text-center text-gray-500">
                        <i class="fas fa-inbox text-4xl mb-4"></i>
                        <p>No invoices found</p>
                    </td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Pagination -->
<?php echo renderPagination($pagination, BASE_URL . '/modules/sales/invoices.php' . ($search || $status ? '?search=' . urlencode($search) . '&status=' . $status : '')); ?>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
