<?php
/**
 * IvoryPOS - Customer Payments
 */

require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$db = getDB();
$company = getCompanySettings();
$currencySymbol = $company['currency_symbol'] ?? '$';

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;

// Get total count
$countStmt = $db->query("SELECT COUNT(*) FROM customer_payments");
$totalItems = $countStmt->fetchColumn();

$pagination = getPagination($totalItems, $page);

// Get payments
$sql = "SELECT cp.*, c.name as customer_name, pm.name as payment_method_name, i.invoice_number
    FROM customer_payments cp 
    LEFT JOIN customers c ON cp.customer_id = c.id 
    LEFT JOIN payment_methods pm ON cp.payment_method_id = pm.id 
    LEFT JOIN invoices i ON cp.invoice_id = i.id
    ORDER BY cp.payment_date DESC 
    LIMIT {$pagination['offset']}, {$pagination['items_per_page']}";

$stmt = $db->query($sql);
$payments = $stmt->fetchAll();

$pageTitle = 'Customer Payments';
$activeMenu = 'payments';
include __DIR__ . '/../../includes/header.php';
?>

<!-- Page Header -->
<div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-6 gap-4">
    <h1 class="text-2xl font-bold text-gray-800">Customer Payments</h1>
    <a href="<?php echo BASE_URL; ?>/modules/payments/payment_add.php" 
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
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Customer</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Invoice</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Method</th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">Amount</th>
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
                        <?php echo $payment['customer_name'] ?: 'Walk-in'; ?>
                    </td>
                    <td class="px-6 py-4">
                        <?php if ($payment['invoice_number']): ?>
                        <a href="<?php echo BASE_URL; ?>/modules/sales/invoice_view.php?id=<?php echo $payment['invoice_id']; ?>" 
                            class="text-blue-500 hover:text-blue-700">
                            <?php echo $payment['invoice_number']; ?>
                        </a>
                        <?php else: ?>
                        <span class="text-gray-500">-</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-6 py-4">
                        <?php echo $payment['payment_method_name'] ?: '-'; ?>
                    </td>
                    <td class="px-6 py-4 text-right font-medium text-green-600">
                        <?php echo formatCurrency($payment['amount'], $currencySymbol); ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($payments)): ?>
                <tr>
                    <td colspan="6" class="px-6 py-8 text-center text-gray-500">
                        <i class="fas fa-money-bill-wave text-4xl mb-4"></i>
                        <p>No payments recorded</p>
                    </td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Pagination -->
<?php echo renderPagination($pagination, BASE_URL . '/modules/payments/customer_payments.php'); ?>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
