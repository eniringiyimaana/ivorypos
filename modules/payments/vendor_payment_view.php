<?php
/**
 * IvoryPOS - View Vendor Payment
 */

require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$db = getDB();
$company = getCompanySettings();
$currencySymbol = $company['currency_symbol'] ?? '$';

$id = $_GET['id'] ?? null;

if (!$id) {
    setFlashMessage('error', 'Payment ID is required.');
    redirect(BASE_URL . '/modules/payments/vendor_payments.php');
}

// Get payment details
$stmt = $db->prepare("SELECT vp.*, v.name as vendor_name, v.vendor_code, v.email as vendor_email, 
    v.phone as vendor_phone, v.address as vendor_address, pm.name as payment_method_name,
    b.bill_number, b.total_amount as bill_total, b.balance_due as bill_balance,
    u.username as created_by_name
    FROM vendor_payments vp 
    LEFT JOIN vendors v ON vp.vendor_id = v.id 
    LEFT JOIN payment_methods pm ON vp.payment_method_id = pm.id 
    LEFT JOIN bills b ON vp.bill_id = b.id
    LEFT JOIN users u ON vp.created_by = u.id
    WHERE vp.id = ?");
$stmt->execute([$id]);
$payment = $stmt->fetch();

if (!$payment) {
    setFlashMessage('error', 'Payment not found.');
    redirect(BASE_URL . '/modules/payments/vendor_payments.php');
}

$pageTitle = 'View Vendor Payment - ' . $payment['payment_number'];
$activeMenu = 'payments';
include __DIR__ . '/../../includes/header.php';
?>

<!-- Page Header -->
<div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-6 gap-4">
    <div>
        <h1 class="text-2xl font-bold text-gray-800"><?php echo $payment['payment_number']; ?></h1>
        <p class="text-gray-500">Vendor Payment</p>
    </div>
    <div class="flex space-x-2">
        <a href="<?php echo BASE_URL; ?>/modules/payments/vendor_payments.php" 
            class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-arrow-left mr-2"></i>Back
        </a>
        <a href="<?php echo BASE_URL; ?>/modules/payments/vendor_payment_edit.php?id=<?php echo $payment['id']; ?>" 
            class="bg-yellow-500 hover:bg-yellow-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-edit mr-2"></i>Edit
        </a>
    </div>
</div>

<?php showFlashMessage(); ?>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <!-- Payment Info -->
    <div class="lg:col-span-2 space-y-6">
        <!-- Payment Details Card -->
        <div class="bg-white rounded-xl shadow-md p-6">
            <h3 class="text-lg font-bold text-gray-800 border-b pb-2 mb-4">Payment Details</h3>
            
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <label class="block text-sm text-gray-500 mb-1">Payment Number</label>
                    <p class="font-medium text-gray-800 text-lg"><?php echo $payment['payment_number']; ?></p>
                </div>
                
                <div>
                    <label class="block text-sm text-gray-500 mb-1">Payment Date</label>
                    <p class="font-medium text-gray-800"><?php echo formatDate($payment['payment_date']); ?></p>
                </div>
                
                <div>
                    <label class="block text-sm text-gray-500 mb-1">Payment Method</label>
                    <p class="font-medium text-gray-800"><?php echo $payment['payment_method_name'] ?: '-'; ?></p>
                </div>
                
                <div>
                    <label class="block text-sm text-gray-500 mb-1">Reference Number</label>
                    <p class="font-medium text-gray-800"><?php echo $payment['reference_number'] ?: '-'; ?></p>
                </div>
            </div>
            
            <div class="mt-4">
                <label class="block text-sm text-gray-500 mb-1">Amount</label>
                <p class="text-3xl font-bold text-red-600"><?php echo formatCurrency($payment['amount'], $currencySymbol); ?></p>
            </div>
            
            <?php if ($payment['notes']): ?>
            <div class="mt-4">
                <label class="block text-sm text-gray-500 mb-1">Notes</label>
                <p class="text-gray-700 bg-gray-50 p-3 rounded-lg"><?php echo nl2br($payment['notes']); ?></p>
            </div>
            <?php endif; ?>
        </div>
        
        <!-- Bill Information -->
        <?php if ($payment['bill_id']): ?>
        <div class="bg-white rounded-xl shadow-md p-6">
            <h3 class="text-lg font-bold text-gray-800 border-b pb-2 mb-4">Bill Information</h3>
            
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="block text-sm text-gray-500 mb-1">Bill Number</label>
                    <p class="font-medium text-gray-800">
                        <a href="<?php echo BASE_URL; ?>/modules/purchases/bill_view.php?id=<?php echo $payment['bill_id']; ?>" 
                            class="text-blue-600 hover:underline">
                            <?php echo $payment['bill_number']; ?>
                        </a>
                    </p>
                </div>
                
                <div>
                    <label class="block text-sm text-gray-500 mb-1">Bill Total</label>
                    <p class="font-medium text-gray-800"><?php echo formatCurrency($payment['bill_total'], $currencySymbol); ?></p>
                </div>
                
                <div>
                    <label class="block text-sm text-gray-500 mb-1">Remaining Balance</label>
                    <p class="font-medium <?php echo $payment['bill_balance'] > 0 ? 'text-red-600' : 'text-green-600'; ?>">
                        <?php echo formatCurrency($payment['bill_balance'], $currencySymbol); ?>
                    </p>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
    
    <!-- Sidebar -->
    <div class="space-y-6">
        <!-- Vendor Card -->
        <div class="bg-white rounded-xl shadow-md p-6">
            <h3 class="text-lg font-bold text-gray-800 border-b pb-2 mb-4">Vendor</h3>
            
            <?php if ($payment['vendor_id']): ?>
            <div class="flex items-center mb-4">
                <div class="w-12 h-12 bg-green-100 rounded-full flex items-center justify-center mr-3">
                    <span class="text-green-600 font-bold">
                        <?php echo strtoupper(substr($payment['vendor_name'], 0, 1)); ?>
                    </span>
                </div>
                <div>
                    <p class="font-medium text-gray-800"><?php echo $payment['vendor_name']; ?></p>
                    <p class="text-sm text-gray-500"><?php echo $payment['vendor_code']; ?></p>
                </div>
            </div>
            
            <div class="space-y-2 text-sm">
                <?php if ($payment['vendor_email']): ?>
                <div class="flex items-center text-gray-600">
                    <i class="fas fa-envelope w-5"></i>
                    <span><?php echo $payment['vendor_email']; ?></span>
                </div>
                <?php endif; ?>
                
                <?php if ($payment['vendor_phone']): ?>
                <div class="flex items-center text-gray-600">
                    <i class="fas fa-phone w-5"></i>
                    <span><?php echo $payment['vendor_phone']; ?></span>
                </div>
                <?php endif; ?>
                
                <?php if ($payment['vendor_address']): ?>
                <div class="flex items-start text-gray-600">
                    <i class="fas fa-map-marker-alt w-5 mt-1"></i>
                    <span><?php echo nl2br($payment['vendor_address']); ?></span>
                </div>
                <?php endif; ?>
            </div>
            
            <div class="mt-4 pt-4 border-t">
                <a href="<?php echo BASE_URL; ?>/modules/vendors/view.php?id=<?php echo $payment['vendor_id']; ?>" 
                    class="block w-full bg-blue-500 hover:bg-blue-600 text-white text-center px-4 py-2 rounded-lg">
                    View Vendor Profile
                </a>
            </div>
            <?php else: ?>
            <p class="text-gray-500">No vendor associated</p>
            <?php endif; ?>
        </div>
        
        <!-- Metadata Card -->
        <div class="bg-white rounded-xl shadow-md p-6">
            <h3 class="text-lg font-bold text-gray-800 border-b pb-2 mb-4">Metadata</h3>
            
            <div class="space-y-3 text-sm">
                <div class="flex justify-between">
                    <span class="text-gray-500">Created By</span>
                    <span class="text-gray-800"><?php echo $payment['created_by_name'] ?: 'System'; ?></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Created At</span>
                    <span class="text-gray-800"><?php echo date('Y-m-d H:i', strtotime($payment['created_at'])); ?></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Last Updated</span>
                    <span class="text-gray-800"><?php echo $payment['updated_at'] ? date('Y-m-d H:i', strtotime($payment['updated_at'])) : 'Never'; ?></span>
                </div>
            </div>
        </div>
        
        <!-- Print Receipt -->
        <div class="bg-white rounded-xl shadow-md p-6">
            <a href="<?php echo BASE_URL; ?>/modules/payments/vendor_payment_print.php?id=<?php echo $payment['id']; ?>" 
                target="_blank"
                class="block w-full bg-gray-500 hover:bg-gray-600 text-white text-center px-4 py-3 rounded-lg">
                <i class="fas fa-print mr-2"></i>Print Payment Voucher
            </a>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>