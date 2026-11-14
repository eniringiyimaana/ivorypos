<?php
/**
 * IvoryPOS - View Bill
 */

require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$db = getDB();
$company = getCompanySettings();
$currencySymbol = $company['currency_symbol'] ?? '$';

$billId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if (!$billId) {
    $_SESSION['flash_message'] = 'Invalid bill ID';
    $_SESSION['flash_type'] = 'error';
    header('Location: ' . BASE_URL . '/modules/purchases/bills.php');
    exit;
}

// Get bill details
$billStmt = $db->prepare("
    SELECT b.*, v.name as vendor_name, v.email as vendor_email, v.phone as vendor_phone,
           v.address as vendor_address, v.city as vendor_city, v.state as vendor_state,
           v.vendor_code, v.tax_number, po.po_number, u.full_name as created_by_name
    FROM bills b
    LEFT JOIN vendors v ON b.vendor_id = v.id
    LEFT JOIN purchase_orders po ON b.po_id = po.id
    LEFT JOIN users u ON b.created_by = u.id
    WHERE b.id = ?
");
$billStmt->execute([$billId]);
$bill = $billStmt->fetch();

if (!$bill) {
    $_SESSION['flash_message'] = 'Bill not found';
    $_SESSION['flash_type'] = 'error';
    header('Location: ' . BASE_URL . '/modules/purchases/bills.php');
    exit;
}

// Get bill items
$itemsStmt = $db->prepare("
    SELECT bi.*, p.sku as product_sku, pv.sku as variant_sku, pv.variant_value
    FROM bill_items bi
    LEFT JOIN products p ON bi.product_id = p.id
    LEFT JOIN product_variants pv ON bi.variant_id = pv.id
    WHERE bi.bill_id = ?
");
$itemsStmt->execute([$billId]);
$items = $itemsStmt->fetchAll();

// Get payments
$paymentsStmt = $db->prepare("
    SELECT vp.*, pm.name as payment_method_name, u.full_name as created_by_name
    FROM vendor_payments vp
    LEFT JOIN payment_methods pm ON vp.payment_method_id = pm.id
    LEFT JOIN users u ON vp.created_by = u.id
    WHERE vp.bill_id = ?
    ORDER BY vp.payment_date DESC
");
$paymentsStmt->execute([$billId]);
$payments = $paymentsStmt->fetchAll();

// Get related stock movements
$stockStmt = $db->prepare("
    SELECT sm.*, p.name as product_name, pv.variant_value
    FROM stock_movements sm
    LEFT JOIN products p ON sm.product_id = p.id
    LEFT JOIN product_variants pv ON sm.variant_id = pv.id
    WHERE sm.reference_type = 'purchase' AND sm.reference_id = ?
    ORDER BY sm.created_at DESC
");
$stockStmt->execute([$billId]);
$stockMovements = $stockStmt->fetchAll();

$pageTitle = 'View Bill - ' . $bill['bill_number'];
$activeMenu = 'purchases';
include __DIR__ . '/../../includes/header.php';
?>

<!-- Page Header -->
<div class="mb-6">
    <div class="flex items-center gap-2 text-sm text-gray-500 mb-2">
        <a href="<?php echo BASE_URL; ?>/modules/purchases/bills.php" class="hover:text-blue-500">Bills</a>
        <i class="fas fa-chevron-right text-xs"></i>
        <span>View Bill</span>
    </div>
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Bill <?php echo $bill['bill_number']; ?></h1>
            <p class="text-gray-500 text-sm mt-1">Created by <?php echo $bill['created_by_name']; ?> on <?php echo formatDate($bill['created_at'], true); ?></p>
        </div>
        <div class="flex gap-2">
            <?php if ($bill['balance_due'] > 0): ?>
            <a href="<?php echo BASE_URL; ?>/modules/purchases/bill_payment.php?id=<?php echo $billId; ?>" 
                class="bg-green-500 hover:bg-green-600 text-white px-4 py-2 rounded-lg">
                <i class="fas fa-dollar-sign mr-2"></i>Record Payment
            </a>
            <?php endif; ?>
            
            <a href="<?php echo BASE_URL; ?>/modules/purchases/bill_print.php?id=<?php echo $billId; ?>" 
                target="_blank" class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg">
                <i class="fas fa-print mr-2"></i>Print
            </a>
        </div>
    </div>
</div>

<?php showFlashMessage(); ?>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <!-- Left Column -->
    <div class="lg:col-span-2 space-y-6">
        <!-- Status Card -->
        <div class="bg-white rounded-xl shadow-md p-6">
            <div class="flex justify-between items-center">
                <div>
                    <p class="text-sm text-gray-500 mb-1">Status</p>
                    <?php
                    $isOverdue = $bill['status'] !== 'paid' && $bill['due_date'] && strtotime($bill['due_date']) < strtotime('today');
                    $displayStatus = $isOverdue ? 'overdue' : $bill['status'];
                    
                    $statusColors = [
                        'draft' => 'bg-gray-100 text-gray-700',
                        'received' => 'bg-blue-100 text-blue-700',
                        'partial' => 'bg-yellow-100 text-yellow-700',
                        'paid' => 'bg-green-100 text-green-700',
                        'overdue' => 'bg-red-100 text-red-700',
                        'cancelled' => 'bg-red-100 text-red-700'
                    ];
                    $statusClass = $statusColors[$displayStatus] ?? 'bg-gray-100 text-gray-700';
                    ?>
                    <span class="px-3 py-1 rounded-full text-sm font-medium <?php echo $statusClass; ?>">
                        <?php echo ucfirst($displayStatus); ?>
                    </span>
                </div>
                <div class="text-right">
                    <p class="text-sm text-gray-500 mb-1">Balance Due</p>
                    <p class="text-2xl font-bold <?php echo $bill['balance_due'] > 0 ? 'text-red-600' : 'text-green-600'; ?>">
                        <?php echo formatCurrency($bill['balance_due'], $currencySymbol); ?>
                    </p>
                </div>
            </div>
        </div>

        <!-- Items Table -->
        <div class="bg-white rounded-xl shadow-md p-6">
            <h2 class="text-lg font-semibold text-gray-800 mb-4">Bill Items</h2>
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Item</th>
                            <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Qty</th>
                            <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Unit Price</th>
                            <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Tax</th>
                            <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Total</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        <?php foreach ($items as $item): ?>
                        <tr>
                            <td class="px-4 py-3">
                                <div class="font-medium text-gray-800"><?php echo htmlspecialchars($item['item_name']); ?></div>
                                <?php if ($item['description']): ?>
                                    <div class="text-xs text-gray-500"><?php echo htmlspecialchars($item['description']); ?></div>
                                <?php endif; ?>
                                <div class="text-xs text-gray-400">
                                    SKU: <?php echo $item['variant_sku'] ?? $item['product_sku'] ?? 'N/A'; ?>
                                    <?php if ($item['variant_value']): ?>
                                        (<?php echo $item['variant_value']; ?>)
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-right"><?php echo number_format($item['quantity'], 2); ?></td>
                            <td class="px-4 py-3 text-right"><?php echo formatCurrency($item['unit_price'], $currencySymbol); ?></td>
                            <td class="px-4 py-3 text-right"><?php echo formatCurrency($item['tax_amount'], $currencySymbol); ?></td>
                            <td class="px-4 py-3 text-right font-medium"><?php echo formatCurrency($item['total_amount'], $currencySymbol); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot class="bg-gray-50 font-medium">
                        <tr>
                            <td colspan="4" class="px-4 py-3 text-right">Subtotal:</td>
                            <td class="px-4 py-3 text-right"><?php echo formatCurrency($bill['subtotal'], $currencySymbol); ?></td>
                        </tr>
                        <tr>
                            <td colspan="4" class="px-4 py-3 text-right">Tax:</td>
                            <td class="px-4 py-3 text-right"><?php echo formatCurrency($bill['tax_amount'], $currencySymbol); ?></td>
                        </tr>
                        <?php if ($bill['discount_amount'] > 0): ?>
                        <tr>
                            <td colspan="4" class="px-4 py-3 text-right">Discount:</td>
                            <td class="px-4 py-3 text-right text-red-600">-<?php echo formatCurrency($bill['discount_amount'], $currencySymbol); ?></td>
                        </tr>
                        <?php endif; ?>
                        <tr class="text-lg">
                            <td colspan="4" class="px-4 py-3 text-right">Total:</td>
                            <td class="px-4 py-3 text-right text-blue-600"><?php echo formatCurrency($bill['total_amount'], $currencySymbol); ?></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <!-- Payments History -->
        <?php if (!empty($payments)): ?>
        <div class="bg-white rounded-xl shadow-md p-6">
            <h2 class="text-lg font-semibold text-gray-800 mb-4">Payment History</h2>
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Date</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Reference</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Method</th>
                            <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Amount</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">By</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        <?php foreach ($payments as $payment): ?>
                        <tr>
                            <td class="px-4 py-3"><?php echo formatDate($payment['payment_date']); ?></td>
                            <td class="px-4 py-3">
                                <div class="font-medium text-gray-800"><?php echo $payment['payment_number']; ?></div>
                                <?php if ($payment['reference_number']): ?>
                                    <div class="text-xs text-gray-500">Ref: <?php echo $payment['reference_number']; ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3"><?php echo $payment['payment_method_name'] ?? 'N/A'; ?></td>
                            <td class="px-4 py-3 text-right font-medium text-green-600">
                                <?php echo formatCurrency($payment['amount'], $currencySymbol); ?>
                            </td>
                            <td class="px-4 py-3 text-sm"><?php echo $payment['created_by_name']; ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>

        <!-- Stock Movements -->
        <?php if (!empty($stockMovements)): ?>
        <div class="bg-white rounded-xl shadow-md p-6">
            <h2 class="text-lg font-semibold text-gray-800 mb-4">Stock Updates</h2>
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Date</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Product</th>
                            <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Quantity</th>
                            <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Unit Cost</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        <?php foreach ($stockMovements as $movement): ?>
                        <tr>
                            <td class="px-4 py-3 text-sm"><?php echo formatDate($movement['created_at'], true); ?></td>
                            <td class="px-4 py-3">
                                <?php echo htmlspecialchars($movement['product_name']); ?>
                                <?php if ($movement['variant_value']): ?>
                                    <span class="text-gray-500">(<?php echo $movement['variant_value']; ?>)</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3 text-right text-green-600 font-medium">+<?php echo $movement['quantity']; ?></td>
                            <td class="px-4 py-3 text-right"><?php echo formatCurrency($movement['unit_cost'], $currencySymbol); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- Right Column -->
    <div class="space-y-6">
        <!-- Vendor Info -->
        <div class="bg-white rounded-xl shadow-md p-6">
            <h2 class="text-lg font-semibold text-gray-800 mb-4">Vendor Information</h2>
            <div class="space-y-3">
                <div>
                    <p class="text-sm text-gray-500">Vendor Name</p>
                    <p class="font-medium text-gray-800"><?php echo htmlspecialchars($bill['vendor_name']); ?></p>
                    <p class="text-xs text-gray-400"><?php echo $bill['vendor_code']; ?></p>
                </div>
                <?php if ($bill['vendor_phone']): ?>
                <div>
                    <p class="text-sm text-gray-500">Phone</p>
                    <p class="text-gray-800"><?php echo $bill['vendor_phone']; ?></p>
                </div>
                <?php endif; ?>
                <?php if ($bill['vendor_email']): ?>
                <div>
                    <p class="text-sm text-gray-500">Email</p>
                    <p class="text-gray-800"><?php echo $bill['vendor_email']; ?></p>
                </div>
                <?php endif; ?>
                <?php if ($bill['tax_number']): ?>
                <div>
                    <p class="text-sm text-gray-500">Tax Number</p>
                    <p class="text-gray-800"><?php echo $bill['tax_number']; ?></p>
                </div>
                <?php endif; ?>
                <?php if ($bill['vendor_address']): ?>
                <div>
                    <p class="text-sm text-gray-500">Address</p>
                    <p class="text-gray-800 text-sm">
                        <?php echo nl2br(htmlspecialchars($bill['vendor_address'])); ?><br>
                        <?php echo $bill['vendor_city'] ?? ''; ?>, <?php echo $bill['vendor_state'] ?? ''; ?>
                    </p>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Bill Info -->
        <div class="bg-white rounded-xl shadow-md p-6">
            <h2 class="text-lg font-semibold text-gray-800 mb-4">Bill Information</h2>
            <div class="space-y-3 text-sm">
                <div class="flex justify-between">
                    <span class="text-gray-500">Bill Date</span>
                    <span class="font-medium"><?php echo formatDate($bill['bill_date']); ?></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Due Date</span>
                    <span class="font-medium <?php echo $isOverdue ? 'text-red-600' : ''; ?>">
                        <?php echo $bill['due_date'] ? formatDate($bill['due_date']) : '-'; ?>
                        <?php if ($isOverdue): ?>
                            <i class="fas fa-exclamation-circle ml-1"></i>
                        <?php endif; ?>
                    </span>
                </div>
                <?php if ($bill['po_number']): ?>
                <div class="flex justify-between">
                    <span class="text-gray-500">PO Reference</span>
                    <a href="<?php echo BASE_URL; ?>/modules/purchases/po_view.php?id=<?php echo $bill['po_id']; ?>" 
                        class="text-blue-500 hover:text-blue-700 font-medium">
                        <?php echo $bill['po_number']; ?>
                    </a>
                </div>
                <?php endif; ?>
                <div class="flex justify-between">
                    <span class="text-gray-500">Last Updated</span>
                    <span class="font-medium"><?php echo formatDate($bill['updated_at'], true); ?></span>
                </div>
            </div>
        </div>

        <!-- Payment Summary -->
        <div class="bg-white rounded-xl shadow-md p-6">
            <h2 class="text-lg font-semibold text-gray-800 mb-4">Payment Summary</h2>
            <div class="space-y-3">
                <div class="flex justify-between text-sm">
                    <span class="text-gray-500">Total Amount</span>
                    <span class="font-medium"><?php echo formatCurrency($bill['total_amount'], $currencySymbol); ?></span>
                </div>
                <div class="flex justify-between text-sm">
                    <span class="text-gray-500">Total Paid</span>
                    <span class="font-medium text-green-600"><?php echo formatCurrency($bill['paid_amount'], $currencySymbol); ?></span>
                </div>
                <div class="flex justify-between text-lg font-bold border-t pt-3">
                    <span>Balance</span>
                    <span class="<?php echo $bill['balance_due'] > 0 ? 'text-red-600' : 'text-green-600'; ?>">
                        <?php echo formatCurrency($bill['balance_due'], $currencySymbol); ?>
                    </span>
                </div>
            </div>
        </div>

        <!-- Notes -->
        <?php if ($bill['notes']): ?>
        <div class="bg-white rounded-xl shadow-md p-6">
            <h2 class="text-lg font-semibold text-gray-800 mb-4">Notes</h2>
            <p class="text-gray-600 text-sm whitespace-pre-wrap"><?php echo nl2br(htmlspecialchars($bill['notes'])); ?></p>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>