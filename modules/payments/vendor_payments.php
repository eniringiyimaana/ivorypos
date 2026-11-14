<?php
/**
 * IvoryPOS - Vendor Payments
 */

require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$db = getDB();
$company = getCompanySettings();
$currencySymbol = $company['currency_symbol'] ?? '$';

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;

// Get total count
$countStmt = $db->query("SELECT COUNT(*) FROM vendor_payments");
$totalItems = $countStmt->fetchColumn();

$pagination = getPagination($totalItems, $page);

// Get payments
$sql = "SELECT vp.*, v.name as vendor_name, pm.name as payment_method_name, b.bill_number
    FROM vendor_payments vp 
    LEFT JOIN vendors v ON vp.vendor_id = v.id 
    LEFT JOIN payment_methods pm ON vp.payment_method_id = pm.id 
    LEFT JOIN bills b ON vp.bill_id = b.id
    ORDER BY vp.payment_date DESC 
    LIMIT {$pagination['offset']}, {$pagination['items_per_page']}";

$stmt = $db->query($sql);
$payments = $stmt->fetchAll();

$pageTitle = 'Vendor Payments';
$activeMenu = 'payments';
include __DIR__ . '/../../includes/header.php';
?>

<!-- Page Header -->
<div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-6 gap-4">
    <h1 class="text-2xl font-bold text-gray-800">Vendor Payments</h1>
    <a href="<?php echo BASE_URL; ?>/modules/payments/vendor_payment_add.php" 
        class="bg-green-500 hover:bg-green-600 text-white px-4 py-2 rounded-lg">
        <i class="fas fa-plus mr-2"></i>Record Payment
    </a>
</div>

<?php showFlashMessage(); ?>

<!-- Payments Table -->
<div class="bg-white rounded-xl shadow-md overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Payment #</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Date</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Vendor</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Bill</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Method</th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">Amount</th>
                    <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
                <?php foreach ($payments as $payment): ?>
                <tr class="hover:bg-gray-50">
                    <td class="px-6 py-4 font-medium text-gray-800">
                        <?php echo $payment['payment_number']; ?>
                    </td>
                    <td class="px-6 py-4 text-gray-600">
                        <?php echo formatDate($payment['payment_date']); ?>
                    </td>
                    <td class="px-6 py-4">
                        <?php if ($payment['vendor_name']): ?>
                        <a href="<?php echo BASE_URL; ?>/modules/vendors/view.php?id=<?php echo $payment['vendor_id']; ?>" 
                            class="text-blue-500 hover:text-blue-700">
                            <?php echo $payment['vendor_name']; ?>
                        </a>
                        <?php else: ?>
                        <span class="text-gray-500">-</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-6 py-4">
                        <?php if ($payment['bill_number']): ?>
                        <a href="<?php echo BASE_URL; ?>/modules/purchases/bill_view.php?id=<?php echo $payment['bill_id']; ?>" 
                            class="text-blue-500 hover:text-blue-700">
                            <?php echo $payment['bill_number']; ?>
                        </a>
                        <?php else: ?>
                        <span class="text-gray-500">-</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-6 py-4">
                        <?php echo $payment['payment_method_name'] ?: '-'; ?>
                    </td>
                    <td class="px-6 py-4 text-right font-medium text-red-600">
                        <?php echo formatCurrency($payment['amount'], $currencySymbol); ?>
                    </td>
                    <td class="px-6 py-4 text-center">
                        <div class="flex items-center justify-center space-x-2">
                            <a href="<?php echo BASE_URL; ?>/modules/payments/vendor_payment_view.php?id=<?php echo $payment['id']; ?>" 
                                class="text-blue-500 hover:text-blue-700" title="View">
                                <i class="fas fa-eye"></i>
                            </a>
                            <a href="<?php echo BASE_URL; ?>/modules/payments/vendor_payment_edit.php?id=<?php echo $payment['id']; ?>" 
                                class="text-yellow-500 hover:text-yellow-700" title="Edit">
                                <i class="fas fa-edit"></i>
                            </a>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($payments)): ?>
                <tr>
                    <td colspan="7" class="px-6 py-8 text-center text-gray-500">
                        <i class="fas fa-money-bill-wave text-4xl mb-4"></i>
                        <p>No vendor payments recorded</p>
                    </td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Pagination -->
<?php echo renderPagination($pagination, BASE_URL . '/modules/payments/vendor_payments.php'); ?>

<?php include __DIR__ . '/../../includes/footer.php'; ?>