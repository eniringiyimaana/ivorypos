<?php
/**
 * IvoryPOS - View Vendor
 */

require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$db = getDB();
$company = getCompanySettings();
$currencySymbol = $company['currency_symbol'] ?? '$';

$id = $_GET['id'] ?? null;

if (!$id) {
    setFlashMessage('error', 'Vendor ID is required.');
    redirect(BASE_URL . '/modules/vendors/index.php');
}

// Get vendor details
$stmt = $db->prepare("SELECT v.*, u.username as created_by_name
    FROM vendors v 
    LEFT JOIN users u ON v.created_by = u.id 
    WHERE v.id = ? AND v.is_deleted = 0");
$stmt->execute([$id]);
$vendor = $stmt->fetch();

if (!$vendor) {
    setFlashMessage('error', 'Vendor not found.');
    redirect(BASE_URL . '/modules/vendors/index.php');
}

// Get vendor's purchase orders
$stmt = $db->prepare("SELECT po.*, 
    (SELECT COALESCE(SUM(total_amount), 0) FROM bills WHERE po_id = po.id) as billed_amount
    FROM purchase_orders po 
    WHERE po.vendor_id = ? 
    ORDER BY po.po_date DESC 
    LIMIT 10");
$stmt->execute([$id]);
$purchaseOrders = $stmt->fetchAll();

// Get vendor's bills
$stmt = $db->prepare("SELECT b.*, 
    (SELECT COALESCE(SUM(amount), 0) FROM vendor_payments WHERE bill_id = b.id) as paid_amount
    FROM bills b 
    WHERE b.vendor_id = ? 
    ORDER BY b.bill_date DESC 
    LIMIT 10");
$stmt->execute([$id]);
$bills = $stmt->fetchAll();

// Get vendor's payments
$stmt = $db->prepare("SELECT vp.*, pm.name as payment_method_name
    FROM vendor_payments vp
    LEFT JOIN payment_methods pm ON vp.payment_method_id = pm.id
    WHERE vp.vendor_id = ? 
    ORDER BY vp.payment_date DESC 
    LIMIT 10");
$stmt->execute([$id]);
$payments = $stmt->fetchAll();

// Calculate statistics
$stmt = $db->prepare("SELECT 
    COUNT(*) as total_pos,
    COALESCE(SUM(total_amount), 0) as total_pos_amount,
    (SELECT COUNT(*) FROM bills WHERE vendor_id = ?) as total_bills,
    (SELECT COALESCE(SUM(total_amount), 0) FROM bills WHERE vendor_id = ?) as total_billed,
    (SELECT COALESCE(SUM(balance_due), 0) FROM bills WHERE vendor_id = ? AND status IN ('received', 'partial', 'overdue')) as total_due
    FROM purchase_orders 
    WHERE vendor_id = ?");
$stmt->execute([$id, $id, $id, $id]);
$stats = $stmt->fetch();

$pageTitle = 'View Vendor - ' . $vendor['name'];
$activeMenu = 'contacts';
include __DIR__ . '/../../includes/header.php';
?>

<!-- Page Header -->
<div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-6 gap-4">
    <div class="flex items-center gap-4">
        <div class="w-16 h-16 bg-green-100 rounded-full flex items-center justify-center">
            <span class="text-green-600 font-bold text-2xl">
                <?php echo strtoupper(substr($vendor['name'], 0, 1)); ?>
            </span>
        </div>
        <div>
            <h1 class="text-2xl font-bold text-gray-800"><?php echo $vendor['name']; ?></h1>
            <p class="text-gray-500"><?php echo $vendor['vendor_code']; ?></p>
        </div>
    </div>
    <div class="flex space-x-2">
        <a href="<?php echo BASE_URL; ?>/modules/vendors/index.php" 
            class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-arrow-left mr-2"></i>Back
        </a>
        <a href="<?php echo BASE_URL; ?>/modules/vendors/edit.php?id=<?php echo $vendor['id']; ?>" 
            class="bg-yellow-500 hover:bg-yellow-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-edit mr-2"></i>Edit
        </a>
        <a href="<?php echo BASE_URL; ?>/modules/purchases/po_add.php?vendor=<?php echo $vendor['id']; ?>" 
            class="bg-blue-500 hover:bg-blue-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-file-invoice mr-2"></i>New PO
        </a>
    </div>
</div>

<?php showFlashMessage(); ?>

<!-- Statistics Cards -->
<div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
    <div class="bg-white rounded-xl shadow-md p-4 border-l-4 border-blue-500">
        <p class="text-sm text-gray-500">Purchase Orders</p>
        <p class="text-2xl font-bold text-gray-800"><?php echo number_format($stats['total_pos']); ?></p>
    </div>
    <div class="bg-white rounded-xl shadow-md p-4 border-l-4 border-green-500">
        <p class="text-sm text-gray-500">Total Ordered</p>
        <p class="text-2xl font-bold text-green-600"><?php echo formatCurrency($stats['total_pos_amount'], $currencySymbol); ?></p>
    </div>
    <div class="bg-white rounded-xl shadow-md p-4 border-l-4 border-red-500">
        <p class="text-sm text-gray-500">Balance Due</p>
        <p class="text-2xl font-bold text-red-600"><?php echo formatCurrency($stats['total_due'], $currencySymbol); ?></p>
    </div>
    <div class="bg-white rounded-xl shadow-md p-4 border-l-4 border-purple-500">
        <p class="text-sm text-gray-500">Total Billed</p>
        <p class="text-2xl font-bold text-purple-600"><?php echo formatCurrency($stats['total_billed'], $currencySymbol); ?></p>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <!-- Vendor Info -->
    <div class="space-y-6">
        <div class="bg-white rounded-xl shadow-md p-6">
            <h3 class="text-lg font-bold text-gray-800 border-b pb-2 mb-4">Contact Information</h3>
            
            <div class="space-y-3">
                <div class="flex justify-between">
                    <span class="text-gray-500">Email</span>
                    <span class="text-gray-800"><?php echo $vendor['email'] ?: '-'; ?></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Phone</span>
                    <span class="text-gray-800"><?php echo $vendor['phone'] ?: '-'; ?></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Tax Number</span>
                    <span class="text-gray-800"><?php echo $vendor['tax_number'] ?: '-'; ?></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Status</span>
                    <span class="<?php echo $vendor['is_active'] ? 'text-green-600' : 'text-gray-600'; ?>">
                        <?php echo $vendor['is_active'] ? 'Active' : 'Inactive'; ?>
                    </span>
                </div>
            </div>
        </div>
        
        <div class="bg-white rounded-xl shadow-md p-6">
            <h3 class="text-lg font-bold text-gray-800 border-b pb-2 mb-4">Address</h3>
            
            <?php if ($vendor['address'] || $vendor['city'] || $vendor['state']): ?>
            <p class="text-gray-800"><?php echo nl2br($vendor['address']); ?></p>
            <p class="text-gray-800 mt-2">
                <?php 
                $location = [];
                if ($vendor['city']) $location[] = $vendor['city'];
                if ($vendor['state']) $location[] = $vendor['state'];
                if ($vendor['zip_code']) $location[] = $vendor['zip_code'];
                echo implode(', ', $location);
                ?>
            </p>
            <p class="text-gray-800 mt-2"><?php echo $vendor['country']; ?></p>
            <?php else: ?>
            <p class="text-gray-500">No address on file</p>
            <?php endif; ?>
        </div>
        
        <div class="bg-white rounded-xl shadow-md p-6">
            <h3 class="text-lg font-bold text-gray-800 border-b pb-2 mb-4">Metadata</h3>
            
            <div class="space-y-3 text-sm">
                <div class="flex justify-between">
                    <span class="text-gray-500">Created By</span>
                    <span class="text-gray-800"><?php echo $vendor['created_by_name'] ?: 'System'; ?></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Created</span>
                    <span class="text-gray-800"><?php echo date('Y-m-d H:i', strtotime($vendor['created_at'])); ?></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Last Updated</span>
                    <span class="text-gray-800"><?php echo $vendor['updated_at'] ? date('Y-m-d H:i', strtotime($vendor['updated_at'])) : 'Never'; ?></span>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Purchase Orders & Bills -->
    <div class="lg:col-span-2 space-y-6">
        <!-- Recent Purchase Orders -->
        <div class="bg-white rounded-xl shadow-md p-6">
            <div class="flex justify-between items-center border-b pb-2 mb-4">
                <h3 class="text-lg font-bold text-gray-800">Recent Purchase Orders</h3>
                <a href="<?php echo BASE_URL; ?>/modules/purchases/purchase_orders.php?vendor=<?php echo $vendor['id']; ?>" 
                    class="text-blue-500 hover:text-blue-700 text-sm">
                    View All <i class="fas fa-arrow-right ml-1"></i>
                </a>
            </div>
            
            <?php if (!empty($purchaseOrders)): ?>
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">PO Number</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Date</th>
                            <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase">Amount</th>
                            <th class="px-4 py-2 text-center text-xs font-medium text-gray-500 uppercase">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        <?php foreach ($purchaseOrders as $po): 
                            $statusClass = [
                                'draft' => 'bg-gray-100 text-gray-700',
                                'sent' => 'bg-blue-100 text-blue-700',
                                'partial' => 'bg-yellow-100 text-yellow-700',
                                'received' => 'bg-green-100 text-green-700',
                                'cancelled' => 'bg-red-100 text-red-700'
                            ][$po['status']] ?? 'bg-gray-100 text-gray-700';
                        ?>
                        <tr>
                            <td class="px-4 py-3 font-medium text-gray-800">
                                <a href="<?php echo BASE_URL; ?>/modules/purchases/po_view.php?id=<?php echo $po['id']; ?>" class="text-blue-600 hover:underline">
                                    <?php echo $po['po_number']; ?>
                                </a>
                            </td>
                            <td class="px-4 py-3 text-sm text-gray-600"><?php echo $po['po_date']; ?></td>
                            <td class="px-4 py-3 text-right text-gray-800"><?php echo formatCurrency($po['total_amount'], $currencySymbol); ?></td>
                            <td class="px-4 py-3 text-center">
                                <span class="px-2 py-1 text-xs rounded-full <?php echo $statusClass; ?>">
                                    <?php echo ucfirst($po['status']); ?>
                                </span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
            <p class="text-gray-500 text-center py-4">No purchase orders found</p>
            <?php endif; ?>
        </div>
        
        <!-- Recent Bills -->
        <div class="bg-white rounded-xl shadow-md p-6">
            <div class="flex justify-between items-center border-b pb-2 mb-4">
                <h3 class="text-lg font-bold text-gray-800">Recent Bills</h3>
                <a href="<?php echo BASE_URL; ?>/modules/purchases/bills.php?vendor=<?php echo $vendor['id']; ?>" 
                    class="text-blue-500 hover:text-blue-700 text-sm">
                    View All <i class="fas fa-arrow-right ml-1"></i>
                </a>
            </div>
            
            <?php if (!empty($bills)): ?>
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Bill #</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Date</th>
                            <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase">Amount</th>
                            <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase">Balance</th>
                            <th class="px-4 py-2 text-center text-xs font-medium text-gray-500 uppercase">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        <?php foreach ($bills as $bill): 
                            $statusClass = [
                                'draft' => 'bg-gray-100 text-gray-700',
                                'received' => 'bg-blue-100 text-blue-700',
                                'partial' => 'bg-yellow-100 text-yellow-700',
                                'paid' => 'bg-green-100 text-green-700',
                                'overdue' => 'bg-red-100 text-red-700'
                            ][$bill['status']] ?? 'bg-gray-100 text-gray-700';
                        ?>
                        <tr>
                            <td class="px-4 py-3 font-medium text-gray-800">
                                <a href="<?php echo BASE_URL; ?>/modules/purchases/bill_view.php?id=<?php echo $bill['id']; ?>" class="text-blue-600 hover:underline">
                                    <?php echo $bill['bill_number']; ?>
                                </a>
                            </td>
                            <td class="px-4 py-3 text-sm text-gray-600"><?php echo $bill['bill_date']; ?></td>
                            <td class="px-4 py-3 text-right text-gray-800"><?php echo formatCurrency($bill['total_amount'], $currencySymbol); ?></td>
                            <td class="px-4 py-3 text-right <?php echo $bill['balance_due'] > 0 ? 'text-red-600' : 'text-green-600'; ?>">
                                <?php echo formatCurrency($bill['balance_due'], $currencySymbol); ?>
                            </td>
                            <td class="px-4 py-3 text-center">
                                <span class="px-2 py-1 text-xs rounded-full <?php echo $statusClass; ?>">
                                    <?php echo ucfirst($bill['status']); ?>
                                </span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
            <p class="text-gray-500 text-center py-4">No bills found</p>
            <?php endif; ?>
        </div>
        
        <!-- Recent Payments -->
        <div class="bg-white rounded-xl shadow-md p-6">
            <div class="flex justify-between items-center border-b pb-2 mb-4">
                <h3 class="text-lg font-bold text-gray-800">Recent Payments</h3>
                <a href="<?php echo BASE_URL; ?>/modules/purchases/vendor_payments.php?vendor=<?php echo $vendor['id']; ?>" 
                    class="text-blue-500 hover:text-blue-700 text-sm">
                    View All <i class="fas fa-arrow-right ml-1"></i>
                </a>
            </div>
            
            <?php if (!empty($payments)): ?>
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Payment</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Date</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Method</th>
                            <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase">Amount</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        <?php foreach ($payments as $payment): ?>
                        <tr>
                            <td class="px-4 py-3 font-medium text-gray-800"><?php echo $payment['payment_number']; ?></td>
                            <td class="px-4 py-3 text-sm text-gray-600"><?php echo $payment['payment_date']; ?></td>
                            <td class="px-4 py-3 text-sm text-gray-600"><?php echo $payment['payment_method_name'] ?: '-'; ?></td>
                            <td class="px-4 py-3 text-right text-green-600 font-medium">
                                <?php echo formatCurrency($payment['amount'], $currencySymbol); ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
            <p class="text-gray-500 text-center py-4">No payments found</p>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>