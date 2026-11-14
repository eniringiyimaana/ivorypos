<?php
/**
 * IvoryPOS - View Customer
 */

require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$db = getDB();
$company = getCompanySettings();
$currencySymbol = $company['currency_symbol'] ?? '$';

$id = $_GET['id'] ?? null;

if (!$id) {
    setFlashMessage('error', 'Customer ID is required.');
    redirect(BASE_URL . '/modules/customers/index.php');
}

// Get customer details
$stmt = $db->prepare("SELECT c.*, u.username as created_by_name
    FROM customers c 
    LEFT JOIN users u ON c.created_by = u.id 
    WHERE c.id = ? AND c.is_deleted = 0");
$stmt->execute([$id]);
$customer = $stmt->fetch();

if (!$customer) {
    setFlashMessage('error', 'Customer not found.');
    redirect(BASE_URL . '/modules/customers/index.php');
}

// Get customer's invoices
$stmt = $db->prepare("SELECT i.*, 
    (SELECT SUM(amount) FROM customer_payments WHERE invoice_id = i.id) as paid_amount
    FROM invoices i 
    WHERE i.customer_id = ? AND i.is_deleted = 0 
    ORDER BY i.invoice_date DESC 
    LIMIT 10");
$stmt->execute([$id]);
$invoices = $stmt->fetchAll();

// Get customer's payments
$stmt = $db->prepare("SELECT cp.*, pm.name as payment_method_name
    FROM customer_payments cp
    LEFT JOIN payment_methods pm ON cp.payment_method_id = pm.id
    WHERE cp.customer_id = ? 
    ORDER BY cp.payment_date DESC 
    LIMIT 10");
$stmt->execute([$id]);
$payments = $stmt->fetchAll();

// Calculate statistics
$stmt = $db->prepare("SELECT 
    COUNT(*) as total_invoices,
    COALESCE(SUM(total_amount), 0) as total_sales,
    COALESCE(SUM(balance_due), 0) as total_due
    FROM invoices 
    WHERE customer_id = ? AND is_deleted = 0");
$stmt->execute([$id]);
$stats = $stmt->fetch();

$pageTitle = 'View Customer - ' . $customer['name'];
$activeMenu = 'contacts';
include __DIR__ . '/../../includes/header.php';
?>

<!-- Page Header -->
<div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-6 gap-4">
    <div class="flex items-center gap-4">
        <div class="w-16 h-16 bg-blue-100 rounded-full flex items-center justify-center">
            <span class="text-blue-600 font-bold text-2xl">
                <?php echo strtoupper(substr($customer['name'], 0, 1)); ?>
            </span>
        </div>
        <div>
            <h1 class="text-2xl font-bold text-gray-800"><?php echo $customer['name']; ?></h1>
            <p class="text-gray-500"><?php echo $customer['customer_code']; ?></p>
        </div>
    </div>
    <div class="flex space-x-2">
        <a href="<?php echo BASE_URL; ?>/modules/customers/index.php" 
            class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-arrow-left mr-2"></i>Back
        </a>
        <a href="<?php echo BASE_URL; ?>/modules/customers/edit.php?id=<?php echo $customer['id']; ?>" 
            class="bg-yellow-500 hover:bg-yellow-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-edit mr-2"></i>Edit
        </a>
        <a href="<?php echo BASE_URL; ?>/modules/sales/invoice_add.php?customer=<?php echo $customer['id']; ?>" 
            class="bg-green-500 hover:bg-green-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-file-invoice mr-2"></i>New Invoice
        </a>
    </div>
</div>

<?php showFlashMessage(); ?>

<!-- Statistics Cards -->
<div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
    <div class="bg-white rounded-xl shadow-md p-4 border-l-4 border-blue-500">
        <p class="text-sm text-gray-500">Total Invoices</p>
        <p class="text-2xl font-bold text-gray-800"><?php echo number_format($stats['total_invoices']); ?></p>
    </div>
    <div class="bg-white rounded-xl shadow-md p-4 border-l-4 border-green-500">
        <p class="text-sm text-gray-500">Total Sales</p>
        <p class="text-2xl font-bold text-green-600"><?php echo formatCurrency($stats['total_sales'], $currencySymbol); ?></p>
    </div>
    <div class="bg-white rounded-xl shadow-md p-4 border-l-4 border-red-500">
        <p class="text-sm text-gray-500">Balance Due</p>
        <p class="text-2xl font-bold text-red-600"><?php echo formatCurrency($stats['total_due'], $currencySymbol); ?></p>
    </div>
    <div class="bg-white rounded-xl shadow-md p-4 border-l-4 border-purple-500">
        <p class="text-sm text-gray-500">Credit Limit</p>
        <p class="text-2xl font-bold text-purple-600"><?php echo formatCurrency($customer['credit_limit'], $currencySymbol); ?></p>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <!-- Customer Info -->
    <div class="space-y-6">
        <div class="bg-white rounded-xl shadow-md p-6">
            <h3 class="text-lg font-bold text-gray-800 border-b pb-2 mb-4">Contact Information</h3>
            
            <div class="space-y-3">
                <div class="flex justify-between">
                    <span class="text-gray-500">Email</span>
                    <span class="text-gray-800"><?php echo $customer['email'] ?: '-'; ?></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Phone</span>
                    <span class="text-gray-800"><?php echo $customer['phone'] ?: '-'; ?></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Tax Number</span>
                    <span class="text-gray-800"><?php echo $customer['tax_number'] ?: '-'; ?></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Status</span>
                    <span class="<?php echo $customer['is_active'] ? 'text-green-600' : 'text-gray-600'; ?>">
                        <?php echo $customer['is_active'] ? 'Active' : 'Inactive'; ?>
                    </span>
                </div>
            </div>
        </div>
        
        <div class="bg-white rounded-xl shadow-md p-6">
            <h3 class="text-lg font-bold text-gray-800 border-b pb-2 mb-4">Address</h3>
            
            <?php if ($customer['address'] || $customer['city'] || $customer['state']): ?>
            <p class="text-gray-800"><?php echo nl2br($customer['address']); ?></p>
            <p class="text-gray-800 mt-2">
                <?php 
                $location = [];
                if ($customer['city']) $location[] = $customer['city'];
                if ($customer['state']) $location[] = $customer['state'];
                if ($customer['zip_code']) $location[] = $customer['zip_code'];
                echo implode(', ', $location);
                ?>
            </p>
            <p class="text-gray-800 mt-2"><?php echo $customer['country']; ?></p>
            <?php else: ?>
            <p class="text-gray-500">No address on file</p>
            <?php endif; ?>
        </div>
        
        <div class="bg-white rounded-xl shadow-md p-6">
            <h3 class="text-lg font-bold text-gray-800 border-b pb-2 mb-4">Metadata</h3>
            
            <div class="space-y-3 text-sm">
                <div class="flex justify-between">
                    <span class="text-gray-500">Created By</span>
                    <span class="text-gray-800"><?php echo $customer['created_by_name'] ?: 'System'; ?></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Created</span>
                    <span class="text-gray-800"><?php echo date('Y-m-d H:i', strtotime($customer['created_at'])); ?></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Last Updated</span>
                    <span class="text-gray-800"><?php echo $customer['updated_at'] ? date('Y-m-d H:i', strtotime($customer['updated_at'])) : 'Never'; ?></span>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Invoices & Activity -->
    <div class="lg:col-span-2 space-y-6">
        <!-- Recent Invoices -->
        <div class="bg-white rounded-xl shadow-md p-6">
            <div class="flex justify-between items-center border-b pb-2 mb-4">
                <h3 class="text-lg font-bold text-gray-800">Recent Invoices</h3>
                <a href="<?php echo BASE_URL; ?>/modules/sales/invoices.php?customer=<?php echo $customer['id']; ?>" 
                    class="text-blue-500 hover:text-blue-700 text-sm">
                    View All <i class="fas fa-arrow-right ml-1"></i>
                </a>
            </div>
            
            <?php if (!empty($invoices)): ?>
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Invoice</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Date</th>
                            <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase">Amount</th>
                            <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase">Balance</th>
                            <th class="px-4 py-2 text-center text-xs font-medium text-gray-500 uppercase">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        <?php foreach ($invoices as $invoice): 
                            $statusClass = [
                                'paid' => 'bg-green-100 text-green-700',
                                'partial' => 'bg-yellow-100 text-yellow-700',
                                'unpaid' => 'bg-red-100 text-red-700',
                                'draft' => 'bg-gray-100 text-gray-700'
                            ][$invoice['status']] ?? 'bg-gray-100 text-gray-700';
                        ?>
                        <tr>
                            <td class="px-4 py-3 font-medium text-gray-800">
                                <a href="<?php echo BASE_URL; ?>/modules/sales/invoice_view.php?id=<?php echo $invoice['id']; ?>" class="text-blue-600 hover:underline">
                                    <?php echo $invoice['invoice_number']; ?>
                                </a>
                            </td>
                            <td class="px-4 py-3 text-sm text-gray-600"><?php echo $invoice['invoice_date']; ?></td>
                            <td class="px-4 py-3 text-right text-gray-800"><?php echo formatCurrency($invoice['total_amount'], $currencySymbol); ?></td>
                            <td class="px-4 py-3 text-right <?php echo $invoice['balance_due'] > 0 ? 'text-red-600' : 'text-green-600'; ?>">
                                <?php echo formatCurrency($invoice['balance_due'], $currencySymbol); ?>
                            </td>
                            <td class="px-4 py-3 text-center">
                                <span class="px-2 py-1 text-xs rounded-full <?php echo $statusClass; ?>">
                                    <?php echo ucfirst($invoice['status']); ?>
                                </span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
            <p class="text-gray-500 text-center py-4">No invoices found</p>
            <?php endif; ?>
        </div>
        
        <!-- Recent Payments -->
        <div class="bg-white rounded-xl shadow-md p-6">
            <div class="flex justify-between items-center border-b pb-2 mb-4">
                <h3 class="text-lg font-bold text-gray-800">Recent Payments</h3>
                <a href="<?php echo BASE_URL; ?>/modules/sales/customer_payments.php?customer=<?php echo $customer['id']; ?>" 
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