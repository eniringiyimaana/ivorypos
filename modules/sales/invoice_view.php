<?php
/**
 * IvoryPOS - View Invoice
 */

require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$db = getDB();
$company = getCompanySettings();
$currencySymbol = $company['currency_symbol'] ?? '$';

$id = $_GET['id'] ?? 0;

if (!$id) {
    setFlashMessage('error', 'Invoice not found.');
    redirect(BASE_URL . '/modules/sales/invoices.php');
}

// Get invoice
$stmt = $db->prepare("SELECT i.*, c.name as customer_name, c.email as customer_email, 
    c.phone as customer_phone, c.address as customer_address, c.city as customer_city,
    u.full_name as created_by_name
    FROM invoices i 
    LEFT JOIN customers c ON i.customer_id = c.id 
    LEFT JOIN users u ON i.created_by = u.id
    WHERE i.id = ?");
$stmt->execute([$id]);
$invoice = $stmt->fetch();

if (!$invoice) {
    setFlashMessage('error', 'Invoice not found.');
    redirect(BASE_URL . '/modules/sales/invoices.php');
}

// Get invoice items
$stmt = $db->prepare("SELECT ii.*, p.sku, pv.variant_value 
    FROM invoice_items ii 
    LEFT JOIN products p ON ii.product_id = p.id 
    LEFT JOIN product_variants pv ON ii.variant_id = pv.id 
    WHERE ii.invoice_id = ?");
$stmt->execute([$id]);
$items = $stmt->fetchAll();

// Get payments
$stmt = $db->prepare("SELECT cp.*, pm.name as payment_method_name 
    FROM customer_payments cp 
    LEFT JOIN payment_methods pm ON cp.payment_method_id = pm.id 
    WHERE cp.invoice_id = ? ORDER BY cp.payment_date DESC");
$stmt->execute([$id]);
$payments = $stmt->fetchAll();

$pageTitle = 'Invoice ' . $invoice['invoice_number'];
$activeMenu = 'sales';
include __DIR__ . '/../../includes/header.php';
?>

<!-- Page Header -->
<div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-6 gap-4 no-print">
    <h1 class="text-2xl font-bold text-gray-800">Invoice <?php echo $invoice['invoice_number']; ?></h1>
    <div class="flex space-x-2">
        <a href="<?php echo BASE_URL; ?>/modules/sales/invoice_print.php?id=<?php echo $invoice['id']; ?>" 
            target="_blank" class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-print mr-2"></i>Print
        </a>
        <a href="<?php echo BASE_URL; ?>/modules/sales/invoice_pdf.php?id=<?php echo $invoice['id']; ?>" 
            class="bg-red-500 hover:bg-red-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-file-pdf mr-2"></i>PDF
        </a>
        <?php if ($invoice['balance_due'] > 0 && $invoice['status'] !== 'cancelled'): ?>
        <a href="<?php echo BASE_URL; ?>/modules/payments/payment_add.php?invoice_id=<?php echo $invoice['id']; ?>" 
            class="bg-green-500 hover:bg-green-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-dollar-sign mr-2"></i>Add Payment
        </a>
        <?php endif; ?>
        <a href="<?php echo BASE_URL; ?>/modules/sales/invoices.php" 
            class="bg-blue-500 hover:bg-blue-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-arrow-left mr-2"></i>Back
        </a>
    </div>
</div>

<?php showFlashMessage(); ?>

<!-- Invoice -->
<div class="bg-white rounded-xl shadow-lg p-8" id="invoice">
    <!-- Invoice Header -->
    <div class="flex justify-between items-start mb-8">
        <div>
            <?php if ($company['company_logo']): ?>
            <img src="<?php echo UPLOAD_URL . 'company/' . $company['company_logo']; ?>" 
                alt="Logo" class="h-16 mb-4">
            <?php endif; ?>
            <h2 class="text-2xl font-bold text-gray-800"><?php echo $company['company_name']; ?></h2>
            <p class="text-gray-600"><?php echo nl2br($company['address']); ?></p>
            <p class="text-gray-600"><?php echo $company['city']; ?>, <?php echo $company['state']; ?> <?php echo $company['zip_code']; ?></p>
            <p class="text-gray-600">Phone: <?php echo $company['phone']; ?></p>
            <p class="text-gray-600">Email: <?php echo $company['email']; ?></p>
        </div>
        <div class="text-right">
            <h1 class="text-4xl font-bold text-gray-300 uppercase">Invoice</h1>
            <p class="text-xl font-semibold text-gray-700 mt-2"><?php echo $invoice['invoice_number']; ?></p>
            <div class="mt-4">
                <?php
                $statusColors = [
                    'paid' => 'bg-green-100 text-green-700 border-green-300',
                    'partial' => 'bg-yellow-100 text-yellow-700 border-yellow-300',
                    'unpaid' => 'bg-red-100 text-red-700 border-red-300',
                    'draft' => 'bg-gray-100 text-gray-700 border-gray-300',
                    'sent' => 'bg-blue-100 text-blue-700 border-blue-300',
                    'overdue' => 'bg-orange-100 text-orange-700 border-orange-300',
                    'cancelled' => 'bg-red-200 text-red-800 border-red-400'
                ];
                $statusClass = $statusColors[$invoice['status']] ?? 'bg-gray-100 text-gray-700 border-gray-300';
                ?>
                <span class="px-4 py-2 text-sm font-medium rounded border <?php echo $statusClass; ?>">
                    <?php echo ucfirst($invoice['status']); ?>
                </span>
            </div>
        </div>
    </div>
    
    <!-- Bill To -->
    <div class="grid grid-cols-2 gap-8 mb-8">
        <div class="bg-gray-50 p-4 rounded-lg">
            <h3 class="text-sm font-bold text-gray-500 uppercase mb-2">Bill To:</h3>
            <?php if ($invoice['customer_name']): ?>
            <p class="font-bold text-gray-800"><?php echo $invoice['customer_name']; ?></p>
            <p class="text-gray-600"><?php echo $invoice['customer_email']; ?></p>
            <p class="text-gray-600"><?php echo $invoice['customer_phone']; ?></p>
            <p class="text-gray-600"><?php echo $invoice['customer_address']; ?></p>
            <p class="text-gray-600"><?php echo $invoice['customer_city']; ?></p>
            <?php else: ?>
            <p class="text-gray-600">Walk-in Customer</p>
            <?php endif; ?>
        </div>
        <div class="bg-gray-50 p-4 rounded-lg">
            <h3 class="text-sm font-bold text-gray-500 uppercase mb-2">Invoice Details:</h3>
            <div class="grid grid-cols-2 gap-2 text-sm">
                <span class="text-gray-600">Invoice Date:</span>
                <span class="font-medium"><?php echo formatDate($invoice['invoice_date']); ?></span>
                
                <span class="text-gray-600">Due Date:</span>
                <span class="font-medium"><?php echo formatDate($invoice['due_date']); ?></span>
                
                <span class="text-gray-600">Created By:</span>
                <span class="font-medium"><?php echo $invoice['created_by_name']; ?></span>
            </div>
        </div>
    </div>
    
    <!-- Items Table -->
    <div class="mb-8">
        <table class="w-full">
            <thead class="bg-gray-100">
                <tr>
                    <th class="px-4 py-3 text-left text-sm font-medium text-gray-600">Item</th>
                    <th class="px-4 py-3 text-center text-sm font-medium text-gray-600">Qty</th>
                    <th class="px-4 py-3 text-right text-sm font-medium text-gray-600">Price</th>
                    <th class="px-4 py-3 text-right text-sm font-medium text-gray-600">Tax</th>
                    <th class="px-4 py-3 text-right text-sm font-medium text-gray-600">Total</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
                <?php foreach ($items as $item): ?>
                <tr>
                    <td class="px-4 py-3">
                        <div class="font-medium text-gray-800"><?php echo $item['item_name']; ?></div>
                        <?php if ($item['description']): ?>
                        <div class="text-sm text-gray-500"><?php echo $item['description']; ?></div>
                        <?php endif; ?>
                        <?php if ($item['variant_value']): ?>
                        <div class="text-sm text-gray-500">Variant: <?php echo $item['variant_value']; ?></div>
                        <?php endif; ?>
                    </td>
                    <td class="px-4 py-3 text-center"><?php echo $item['quantity']; ?></td>
                    <td class="px-4 py-3 text-right"><?php echo formatCurrency($item['unit_price'], $currencySymbol); ?></td>
                    <td class="px-4 py-3 text-right"><?php echo formatCurrency($item['tax_amount'], $currencySymbol); ?></td>
                    <td class="px-4 py-3 text-right font-medium"><?php echo formatCurrency($item['total_amount'], $currencySymbol); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    
    <!-- Totals -->
    <div class="flex justify-end mb-8">
        <div class="w-full md:w-1/3">
            <div class="space-y-2">
                <div class="flex justify-between text-gray-600">
                    <span>Subtotal:</span>
                    <span><?php echo formatCurrency($invoice['subtotal'], $currencySymbol); ?></span>
                </div>
                <div class="flex justify-between text-gray-600">
                    <span>Tax:</span>
                    <span><?php echo formatCurrency($invoice['tax_amount'], $currencySymbol); ?></span>
                </div>
                <?php if ($invoice['discount_amount'] > 0): ?>
                <div class="flex justify-between text-gray-600">
                    <span>Discount:</span>
                    <span>-<?php echo formatCurrency($invoice['discount_amount'], $currencySymbol); ?></span>
                </div>
                <?php endif; ?>
                <div class="flex justify-between text-xl font-bold border-t pt-2">
                    <span>Total:</span>
                    <span><?php echo formatCurrency($invoice['total_amount'], $currencySymbol); ?></span>
                </div>
                <div class="flex justify-between text-gray-600">
                    <span>Paid:</span>
                    <span><?php echo formatCurrency($invoice['paid_amount'], $currencySymbol); ?></span>
                </div>
                <div class="flex justify-between text-lg font-bold text-red-600">
                    <span>Balance Due:</span>
                    <span><?php echo formatCurrency($invoice['balance_due'], $currencySymbol); ?></span>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Notes -->
    <?php if ($invoice['notes']): ?>
    <div class="bg-gray-50 p-4 rounded-lg mb-8">
        <h3 class="text-sm font-bold text-gray-500 uppercase mb-2">Notes:</h3>
        <p class="text-gray-600"><?php echo nl2br($invoice['notes']); ?></p>
    </div>
    <?php endif; ?>
    
    <!-- Payment History -->
    <?php if (!empty($payments)): ?>
    <div class="mb-8">
        <h3 class="text-lg font-bold text-gray-800 mb-4">Payment History</h3>
        <table class="w-full">
            <thead class="bg-gray-100">
                <tr>
                    <th class="px-4 py-2 text-left text-sm font-medium text-gray-600">Date</th>
                    <th class="px-4 py-2 text-left text-sm font-medium text-gray-600">Method</th>
                    <th class="px-4 py-2 text-left text-sm font-medium text-gray-600">Reference</th>
                    <th class="px-4 py-2 text-right text-sm font-medium text-gray-600">Amount</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
                <?php foreach ($payments as $payment): ?>
                <tr>
                    <td class="px-4 py-2"><?php echo formatDate($payment['payment_date']); ?></td>
                    <td class="px-4 py-2"><?php echo $payment['payment_method_name']; ?></td>
                    <td class="px-4 py-2"><?php echo $payment['reference_number'] ?: '-'; ?></td>
                    <td class="px-4 py-2 text-right font-medium text-green-600">
                        <?php echo formatCurrency($payment['amount'], $currencySymbol); ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
    
    <!-- Footer -->
    <div class="text-center text-gray-500 text-sm border-t pt-4">
        <?php if ($company['receipt_footer']): ?>
        <p><?php echo $company['receipt_footer']; ?></p>
        <?php endif; ?>
        <p class="mt-2">Thank you for your business!</p>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
