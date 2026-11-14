<?php
/**
 * IvoryPOS - View Purchase Order
 */

require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$db = getDB();
$company = getCompanySettings();
$currencySymbol = $company['currency_symbol'] ?? '$';

$poId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if (!$poId) {
    $_SESSION['flash_message'] = 'Invalid purchase order ID';
    $_SESSION['flash_type'] = 'error';
    header('Location: ' . BASE_URL . '/modules/purchases/purchase_orders.php');
    exit;
}

// Get PO details
$poStmt = $db->prepare("
    SELECT po.*, v.name as vendor_name, v.email as vendor_email, v.phone as vendor_phone,
           v.address as vendor_address, v.city as vendor_city, v.state as vendor_state,
           v.vendor_code, u.full_name as created_by_name
    FROM purchase_orders po
    LEFT JOIN vendors v ON po.vendor_id = v.id
    LEFT JOIN users u ON po.created_by = u.id
    WHERE po.id = ?
");
$poStmt->execute([$poId]);
$po = $poStmt->fetch();

if (!$po) {
    $_SESSION['flash_message'] = 'Purchase order not found';
    $_SESSION['flash_type'] = 'error';
    header('Location: ' . BASE_URL . '/modules/purchases/purchase_orders.php');
    exit;
}

// Get PO items
$itemsStmt = $db->prepare("
    SELECT poi.*, p.sku as product_sku, pv.sku as variant_sku
    FROM purchase_order_items poi
    LEFT JOIN products p ON poi.product_id = p.id
    LEFT JOIN product_variants pv ON poi.variant_id = pv.id
    WHERE poi.po_id = ?
");
$itemsStmt->execute([$poId]);
$items = $itemsStmt->fetchAll();

// Get related bills with payment summary
$billsStmt = $db->prepare("
    SELECT b.*, 
           COALESCE(SUM(vp.amount), 0) as total_paid
    FROM bills b
    LEFT JOIN vendor_payments vp ON b.id = vp.bill_id
    WHERE b.po_id = ?
    GROUP BY b.id
");
$billsStmt->execute([$poId]);
$bills = $billsStmt->fetchAll();

// Check if bill exists for this PO
$hasBill = !empty($bills);

// Calculate total bill balances
$totalBillAmount = 0;
$totalPaid = 0;
$totalBalance = 0;
$billCount = 0;

foreach ($bills as $bill) {
    $totalBillAmount += $bill['total_amount'];
    $totalPaid += $bill['paid_amount'];
    $totalBalance += $bill['balance_due'];
    $billCount++;
}

// Get stock movements related to this PO
$stockStmt = $db->prepare("
    SELECT sm.*, p.name as product_name, pv.variant_value
    FROM stock_movements sm
    LEFT JOIN products p ON sm.product_id = p.id
    LEFT JOIN product_variants pv ON sm.variant_id = pv.id
    WHERE sm.reference_type = 'purchase' AND sm.reference_id = ?
    ORDER BY sm.created_at DESC
");
$stockStmt->execute([$poId]);
$stockMovements = $stockStmt->fetchAll();

$pageTitle = 'View Purchase Order - ' . $po['po_number'];
$activeMenu = 'purchases';
include __DIR__ . '/../../includes/header.php';
?>

<!-- Page Header -->
<div class="mb-6">
    <div class="flex items-center gap-2 text-sm text-gray-500 mb-2">
        <a href="<?php echo BASE_URL; ?>/modules/purchases/purchase_orders.php" class="hover:text-blue-500">Purchase Orders</a>
        <i class="fas fa-chevron-right text-xs"></i>
        <span>View PO</span>
    </div>
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Purchase Order <?php echo $po['po_number']; ?></h1>
            <p class="text-gray-500 text-sm mt-1">Created by <?php echo $po['created_by_name']; ?> on <?php echo formatDate($po['created_at'], true); ?></p>
        </div>
        <div class="flex gap-2 flex-wrap">
            <?php if ($po['status'] === 'draft'): ?>
            <a href="<?php echo BASE_URL; ?>/modules/purchases/po_edit.php?id=<?php echo $poId; ?>" 
                class="bg-blue-500 hover:bg-blue-600 text-white px-4 py-2 rounded-lg">
                <i class="fas fa-edit mr-2"></i>Edit
            </a>
            <?php endif; ?>
            
            <?php if ($po['status'] !== 'received' && $po['status'] !== 'cancelled'): ?>
            <a href="<?php echo BASE_URL; ?>/modules/purchases/po_receive.php?id=<?php echo $poId; ?>" 
                class="bg-green-500 hover:bg-green-600 text-white px-4 py-2 rounded-lg">
                <i class="fas fa-check mr-2"></i>Receive
            </a>
            <?php endif; ?>
            
            <?php if (($po['status'] === 'received' || $po['status'] === 'partial') && !$hasBill): ?>
            <a href="<?php echo BASE_URL; ?>/modules/purchases/bill_create.php?po_id=<?php echo $poId; ?>" 
                class="bg-purple-500 hover:bg-purple-600 text-white px-4 py-2 rounded-lg">
                <i class="fas fa-file-invoice mr-2"></i>Create Bill
            </a>
            <?php endif; ?>
            
            <button onclick="window.print()" class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg">
                <i class="fas fa-print mr-2"></i>Print
            </button>
        </div>
    </div>
</div>

<?php showFlashMessage(); ?>

<!-- Draft PO Notice -->
<?php if ($po['status'] === 'draft'): ?>
<div class="bg-yellow-50 border border-yellow-200 rounded-lg p-4 mb-6">
    <div class="flex items-start">
        <i class="fas fa-info-circle text-yellow-500 text-xl mr-3 mt-0.5"></i>
        <div>
            <p class="text-yellow-800 font-medium">This purchase order is still in draft status.</p>
            <p class="text-yellow-700 text-sm">
                You need to <a href="<?php echo BASE_URL; ?>/modules/purchases/po_receive.php?id=<?php echo $poId; ?>" class="text-blue-500 hover:text-blue-700 underline">receive the items</a> before a bill can be created and payments can be recorded.
            </p>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- PO Status & Balance Summary -->
<div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
    <!-- Status Card -->
    <div class="bg-white rounded-xl shadow-md p-4 border-l-4 
        <?php 
        echo $po['status'] === 'received' ? 'border-green-500' : 
             ($po['status'] === 'draft' ? 'border-gray-500' : 
             ($po['status'] === 'partial' ? 'border-yellow-500' : 
             ($po['status'] === 'cancelled' ? 'border-red-500' : 'border-blue-500')));
        ?>">
        <p class="text-sm text-gray-500">PO Status</p>
        <p class="text-xl font-bold text-gray-800 capitalize"><?php echo $po['status']; ?></p>
        <?php if ($po['status'] === 'draft'): ?>
        <p class="text-xs text-gray-400 mt-1">Not yet received</p>
        <?php elseif ($po['status'] === 'received'): ?>
        <p class="text-xs text-green-500 mt-1">Fully received</p>
        <?php elseif ($po['status'] === 'partial'): ?>
        <p class="text-xs text-yellow-500 mt-1">Partially received</p>
        <?php endif; ?>
    </div>
    
    <!-- Expected Delivery -->
    <div class="bg-white rounded-xl shadow-md p-4 border-l-4 border-purple-500">
        <p class="text-sm text-gray-500">Expected Delivery</p>
        <p class="text-xl font-bold <?php echo $po['expected_date'] && strtotime($po['expected_date']) < time() && $po['status'] !== 'received' ? 'text-red-600' : 'text-gray-800'; ?>">
            <?php echo $po['expected_date'] ? formatDate($po['expected_date']) : 'Not set'; ?>
        </p>
    </div>
    
    <!-- Bill Count -->
    <div class="bg-white rounded-xl shadow-md p-4 border-l-4 border-blue-500">
        <p class="text-sm text-gray-500">Related Bills</p>
        <p class="text-xl font-bold text-gray-800"><?php echo $billCount; ?></p>
        <?php if ($po['status'] === 'draft'): ?>
        <p class="text-xs text-gray-400 mt-1">Receive items to create bill</p>
        <?php elseif (!$hasBill && ($po['status'] === 'received' || $po['status'] === 'partial')): ?>
        <p class="text-xs text-orange-500 mt-1">
            <a href="<?php echo BASE_URL; ?>/modules/purchases/bill_create.php?po_id=<?php echo $poId; ?>" class="text-blue-500 hover:text-blue-700 underline">Create bill now</a>
        </p>
        <?php endif; ?>
    </div>
    
    <!-- Balance Due -->
    <div class="bg-white rounded-xl shadow-md p-4 border-l-4 
        <?php 
        if ($po['status'] === 'draft') {
            echo 'border-gray-500';
        } elseif ($hasBill && $totalBalance > 0) {
            echo 'border-red-500';
        } elseif ($hasBill && $totalBalance <= 0) {
            echo 'border-green-500';
        } else {
            echo 'border-orange-500';
        }
        ?>">
        <p class="text-sm text-gray-500">Total Balance Due</p>
        <p class="text-xl font-bold 
            <?php 
            if ($po['status'] === 'draft') {
                echo 'text-gray-500';
            } elseif ($hasBill && $totalBalance > 0) {
                echo 'text-red-600';
            } elseif ($hasBill && $totalBalance <= 0) {
                echo 'text-green-600';
            } else {
                echo 'text-orange-600';
            }
            ?>">
            <?php 
            if ($po['status'] === 'draft') {
                echo formatCurrency($po['total_amount'], $currencySymbol);
            } elseif ($hasBill) {
                echo formatCurrency($totalBalance, $currencySymbol);
            } else {
                echo formatCurrency($po['total_amount'], $currencySymbol);
            }
            ?>
        </p>
        <?php if ($po['status'] === 'draft'): ?>
        <p class="text-xs text-gray-500 mt-1">Not yet received</p>
        <?php elseif (!$hasBill): ?>
        <p class="text-xs text-orange-500 mt-1">Awaiting bill creation</p>
        <?php elseif ($totalBalance > 0): ?>
        <p class="text-xs text-red-500 mt-1">Payment required</p>
        <?php else: ?>
        <p class="text-xs text-green-500 mt-1">Fully paid</p>
        <?php endif; ?>
    </div>
</div>

<!-- If there are bills, show a summary -->
<?php if ($billCount > 0): ?>
<div class="bg-white rounded-xl shadow-md p-4 mb-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <p class="text-sm text-gray-500">Total PO Amount</p>
            <p class="text-xl font-bold text-gray-800"><?php echo formatCurrency($po['total_amount'], $currencySymbol); ?></p>
        </div>
        <div class="text-center">
            <p class="text-sm text-gray-500">Total Billed</p>
            <p class="text-xl font-bold text-blue-600"><?php echo formatCurrency($totalBillAmount, $currencySymbol); ?></p>
        </div>
        <div class="text-center">
            <p class="text-sm text-gray-500">Total Paid</p>
            <p class="text-xl font-bold text-green-600"><?php echo formatCurrency($totalPaid, $currencySymbol); ?></p>
        </div>
        <div class="text-center">
            <p class="text-sm text-gray-500">Remaining Balance</p>
            <p class="text-xl font-bold <?php echo $totalBalance > 0 ? 'text-red-600' : 'text-green-600'; ?>">
                <?php echo formatCurrency($totalBalance, $currencySymbol); ?>
            </p>
        </div>
        <?php if ($totalBalance > 0): ?>
        <div>
            <a href="<?php echo BASE_URL; ?>/modules/payments/vendor_payment_add.php?vendor=<?php echo $po['vendor_id']; ?>" 
                class="bg-green-500 hover:bg-green-600 text-white px-4 py-2 rounded-lg text-sm">
                <i class="fas fa-plus mr-2"></i>Record Payment
            </a>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <!-- Left Column -->
    <div class="lg:col-span-2 space-y-6">
        <!-- Items Table -->
        <div class="bg-white rounded-xl shadow-md p-6">
            <h2 class="text-lg font-semibold text-gray-800 mb-4">Order Items</h2>
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Item</th>
                            <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Qty</th>
                            <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Received</th>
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
                                <div class="text-xs text-gray-500">
                                    SKU: <?php echo $item['variant_sku'] ?? $item['product_sku'] ?? 'N/A'; ?>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-right"><?php echo number_format($item['quantity'], 2); ?></td>
                            <td class="px-4 py-3 text-right">
                                <?php echo number_format($item['received_quantity'] ?? 0, 2); ?>
                                <?php if ($item['received_quantity'] >= $item['quantity']): ?>
                                    <i class="fas fa-check-circle text-green-500 ml-1"></i>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3 text-right"><?php echo formatCurrency($item['unit_price'], $currencySymbol); ?></td>
                            <td class="px-4 py-3 text-right"><?php echo formatCurrency($item['tax_amount'], $currencySymbol); ?></td>
                            <td class="px-4 py-3 text-right font-medium"><?php echo formatCurrency($item['total_amount'], $currencySymbol); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot class="bg-gray-50 font-medium">
                        <tr>
                            <td colspan="5" class="px-4 py-3 text-right">Subtotal:</td>
                            <td class="px-4 py-3 text-right"><?php echo formatCurrency($po['subtotal'], $currencySymbol); ?></td>
                        </tr>
                        <tr>
                            <td colspan="5" class="px-4 py-3 text-right">Tax:</td>
                            <td class="px-4 py-3 text-right"><?php echo formatCurrency($po['tax_amount'], $currencySymbol); ?></td>
                        </tr>
                        <?php if ($po['discount_amount'] > 0): ?>
                        <tr>
                            <td colspan="5" class="px-4 py-3 text-right">Discount:</td>
                            <td class="px-4 py-3 text-right text-red-600">-<?php echo formatCurrency($po['discount_amount'], $currencySymbol); ?></td>
                        </tr>
                        <?php endif; ?>
                        <tr class="text-lg">
                            <td colspan="5" class="px-4 py-3 text-right">Total:</td>
                            <td class="px-4 py-3 text-right text-blue-600"><?php echo formatCurrency($po['total_amount'], $currencySymbol); ?></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <!-- Bills Section -->
        <?php if (!empty($bills)): ?>
        <div class="bg-white rounded-xl shadow-md p-6">
            <h2 class="text-lg font-semibold text-gray-800 mb-4">Related Bills & Payments</h2>
            <div class="space-y-4">
                <?php foreach ($bills as $bill): ?>
                <div class="border rounded-lg p-4 hover:bg-gray-50">
                    <div class="flex flex-wrap justify-between items-center gap-4">
                        <div>
                            <div class="flex items-center gap-3 flex-wrap">
                                <a href="<?php echo BASE_URL; ?>/modules/purchases/bill_view.php?id=<?php echo $bill['id']; ?>" 
                                    class="font-bold text-blue-600 hover:text-blue-800">
                                    <?php echo $bill['bill_number']; ?>
                                </a>
                                <?php
                                $statusColors = [
                                    'paid' => 'bg-green-100 text-green-700',
                                    'partial' => 'bg-yellow-100 text-yellow-700',
                                    'received' => 'bg-blue-100 text-blue-700',
                                    'overdue' => 'bg-red-100 text-red-700',
                                    'draft' => 'bg-gray-100 text-gray-700'
                                ];
                                $statusClass = $statusColors[$bill['status']] ?? 'bg-gray-100 text-gray-700';
                                ?>
                                <span class="px-2 py-1 text-xs rounded-full <?php echo $statusClass; ?>">
                                    <?php echo ucfirst($bill['status']); ?>
                                </span>
                            </div>
                            <div class="text-sm text-gray-500 mt-1">
                                Date: <?php echo formatDate($bill['bill_date']); ?>
                                <?php if ($bill['due_date']): ?>
                                | Due: <?php echo formatDate($bill['due_date']); ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="text-right">
                            <div class="font-medium"><?php echo formatCurrency($bill['total_amount'], $currencySymbol); ?></div>
                            <div class="text-sm">
                                <span class="text-green-600">Paid: <?php echo formatCurrency($bill['paid_amount'], $currencySymbol); ?></span>
                                <?php if ($bill['balance_due'] > 0): ?>
                                <span class="text-red-600 ml-2">Balance: <?php echo formatCurrency($bill['balance_due'], $currencySymbol); ?></span>
                                <?php endif; ?>
                            </div>
                            <?php if ($bill['balance_due'] > 0): ?>
                            <a href="<?php echo BASE_URL; ?>/modules/purchases/bill_payment.php?id=<?php echo $bill['id']; ?>" 
                                class="text-xs text-green-500 hover:text-green-700">
                                <i class="fas fa-dollar-sign mr-1"></i>Pay Now
                            </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Stock Movements -->
        <?php if (!empty($stockMovements)): ?>
        <div class="bg-white rounded-xl shadow-md p-6">
            <h2 class="text-lg font-semibold text-gray-800 mb-4">Stock Receipts</h2>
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
                    <p class="font-medium text-gray-800"><?php echo htmlspecialchars($po['vendor_name']); ?></p>
                    <p class="text-xs text-gray-400"><?php echo $po['vendor_code']; ?></p>
                </div>
                <?php if ($po['vendor_phone']): ?>
                <div>
                    <p class="text-sm text-gray-500">Phone</p>
                    <p class="text-gray-800"><?php echo $po['vendor_phone']; ?></p>
                </div>
                <?php endif; ?>
                <?php if ($po['vendor_email']): ?>
                <div>
                    <p class="text-sm text-gray-500">Email</p>
                    <p class="text-gray-800"><?php echo $po['vendor_email']; ?></p>
                </div>
                <?php endif; ?>
                <?php if ($po['vendor_address']): ?>
                <div>
                    <p class="text-sm text-gray-500">Address</p>
                    <p class="text-gray-800 text-sm">
                        <?php echo nl2br(htmlspecialchars($po['vendor_address'])); ?><br>
                        <?php echo $po['vendor_city'] ?? ''; ?>, <?php echo $po['vendor_state'] ?? ''; ?>
                    </p>
                </div>
                <?php endif; ?>
            </div>
            
            <?php if ($hasBill && $totalBalance > 0): ?>
            <div class="mt-4 pt-4 border-t">
                <a href="<?php echo BASE_URL; ?>/modules/payments/vendor_payment_add.php?vendor=<?php echo $po['vendor_id']; ?>&bill_id=<?php echo isset($bills[0]['id']) ? $bills[0]['id'] : ''; ?>" 
                    class="block w-full bg-green-500 hover:bg-green-600 text-white text-center px-4 py-2 rounded-lg">
                    <i class="fas fa-dollar-sign mr-2"></i>Record Payment
                </a>
            </div>
            <?php endif; ?>
        </div>

        <!-- PO Info -->
        <div class="bg-white rounded-xl shadow-md p-6">
            <h2 class="text-lg font-semibold text-gray-800 mb-4">Order Information</h2>
            <div class="space-y-3 text-sm">
                <div class="flex justify-between">
                    <span class="text-gray-500">PO Date</span>
                    <span class="font-medium"><?php echo formatDate($po['po_date']); ?></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Expected Date</span>
                    <span class="font-medium"><?php echo $po['expected_date'] ? formatDate($po['expected_date']) : '-'; ?></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Last Updated</span>
                    <span class="font-medium"><?php echo formatDate($po['updated_at'], true); ?></span>
                </div>
                <?php if ($hasBill && $totalBalance > 0): ?>
                <div class="flex justify-between border-t pt-3 mt-3">
                    <span class="text-gray-700 font-medium">Outstanding Balance</span>
                    <span class="font-bold text-red-600"><?php echo formatCurrency($totalBalance, $currencySymbol); ?></span>
                </div>
                <?php elseif ($hasBill && $totalBalance <= 0): ?>
                <div class="flex justify-between border-t pt-3 mt-3">
                    <span class="text-gray-700 font-medium">Payment Status</span>
                    <span class="font-bold text-green-600">Fully Paid</span>
                </div>
                <?php elseif ($po['status'] === 'draft'): ?>
                <div class="flex justify-between border-t pt-3 mt-3">
                    <span class="text-gray-700 font-medium">PO Status</span>
                    <span class="font-bold text-gray-500">Draft (Not Received)</span>
                </div>
                <?php else: ?>
                <div class="flex justify-between border-t pt-3 mt-3">
                    <span class="text-gray-700 font-medium">Bill Status</span>
                    <span class="font-bold text-orange-500">No Bill Created Yet</span>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Notes -->
        <?php if ($po['notes']): ?>
        <div class="bg-white rounded-xl shadow-md p-6">
            <h2 class="text-lg font-semibold text-gray-800 mb-4">Notes</h2>
            <p class="text-gray-600 text-sm whitespace-pre-wrap"><?php echo nl2br(htmlspecialchars($po['notes'])); ?></p>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>