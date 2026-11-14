<?php
/**
 * IvoryPOS - Edit Vendor Payment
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
$stmt = $db->prepare("SELECT vp.*, v.name as vendor_name, b.bill_number, b.balance_due
    FROM vendor_payments vp 
    LEFT JOIN vendors v ON vp.vendor_id = v.id 
    LEFT JOIN bills b ON vp.bill_id = b.id
    WHERE vp.id = ?");
$stmt->execute([$id]);
$payment = $stmt->fetch();

if (!$payment) {
    setFlashMessage('error', 'Payment not found.');
    redirect(BASE_URL . '/modules/payments/vendor_payments.php');
}

// Get vendors
$stmt = $db->query("SELECT id, name FROM vendors WHERE is_deleted = 0 AND is_active = 1 ORDER BY name");
$vendors = $stmt->fetchAll();

// Get payment methods
$paymentMethods = getPaymentMethods();

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid request. Please try again.';
    } else {
        $paymentDate = $_POST['payment_date'];
        $amount = floatval($_POST['amount']);
        $paymentMethodId = $_POST['payment_method_id'];
        $referenceNumber = cleanInput($_POST['reference_number']);
        $notes = cleanInput($_POST['notes']);
        
        if ($amount <= 0) {
            $error = 'Please enter a valid amount.';
        } else {
            try {
                $db->beginTransaction();
                
                // Calculate difference in amount
                $amountDiff = $amount - $payment['amount'];
                
                // Update payment
                $stmt = $db->prepare("UPDATE vendor_payments SET 
                    payment_date = ?, amount = ?, payment_method_id = ?, 
                    reference_number = ?, notes = ? 
                    WHERE id = ?");
                
                $stmt->execute([
                    $paymentDate, $amount, $paymentMethodId,
                    $referenceNumber, $notes, $id
                ]);
                
                // Update bill balance if payment is linked to a bill
                if ($payment['bill_id']) {
                    $newBalance = $payment['balance_due'] - $amountDiff;
                    $newBalance = max(0, $newBalance);
                    
                    $newStatus = $newBalance <= 0 ? 'paid' : ($newBalance < $payment['bill_total'] ? 'partial' : 'received');
                    
                    $stmt = $db->prepare("UPDATE bills SET 
                        paid_amount = paid_amount + ?, balance_due = ?, status = ? 
                        WHERE id = ?");
                    $stmt->execute([$amountDiff, $newBalance, $newStatus, $payment['bill_id']]);
                }
                
                $db->commit();
                
                logActivity('Update', 'Vendor Payment', "Updated payment: {$payment['payment_number']}");
                
                setFlashMessage('success', 'Payment updated successfully!');
                redirect(BASE_URL . '/modules/payments/vendor_payment_view.php?id=' . $id);
                
            } catch (Exception $e) {
                $db->rollBack();
                $error = 'Error updating payment: ' . $e->getMessage();
            }
        }
    }
}

$pageTitle = 'Edit Vendor Payment - ' . $payment['payment_number'];
$activeMenu = 'payments';
include __DIR__ . '/../../includes/header.php';
?>

<!-- Page Header -->
<div class="flex justify-between items-center mb-6">
    <h1 class="text-2xl font-bold text-gray-800">Edit Payment</h1>
    <div class="flex space-x-2">
        <a href="<?php echo BASE_URL; ?>/modules/payments/vendor_payment_view.php?id=<?php echo $payment['id']; ?>" 
            class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-eye mr-2"></i>View
        </a>
        <a href="<?php echo BASE_URL; ?>/modules/payments/vendor_payments.php" 
            class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-arrow-left mr-2"></i>Back
        </a>
    </div>
</div>

<?php if ($error): ?>
<div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4">
    <i class="fas fa-exclamation-circle mr-2"></i><?php echo $error; ?>
</div>
<?php endif; ?>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <!-- Edit Form -->
    <div class="lg:col-span-2">
        <form method="POST" action="" class="bg-white rounded-xl shadow-md p-6">
            <?php echo csrfField(); ?>
            
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div class="space-y-4">
                    <div>
                        <label class="block text-gray-700 font-medium mb-2">Payment Number</label>
                        <input type="text" disabled 
                            value="<?php echo $payment['payment_number']; ?>"
                            class="w-full px-4 py-2 border border-gray-300 rounded-lg bg-gray-100 text-gray-600">
                    </div>
                    
                    <div>
                        <label class="block text-gray-700 font-medium mb-2">Vendor</label>
                        <input type="text" disabled 
                            value="<?php echo $payment['vendor_name'] ?: 'N/A'; ?>"
                            class="w-full px-4 py-2 border border-gray-300 rounded-lg bg-gray-100 text-gray-600">
                    </div>
                    
                    <div>
                        <label class="block text-gray-700 font-medium mb-2">Payment Date *</label>
                        <input type="date" name="payment_date" required 
                            value="<?php echo $payment['payment_date']; ?>"
                            class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                    </div>
                    
                    <div>
                        <label class="block text-gray-700 font-medium mb-2">Amount *</label>
                        <input type="number" name="amount" step="0.01" min="0.01" required
                            value="<?php echo $payment['amount']; ?>"
                            class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                    </div>
                </div>
                
                <div class="space-y-4">
                    <div>
                        <label class="block text-gray-700 font-medium mb-2">Payment Method</label>
                        <select name="payment_method_id"
                            class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                            <?php foreach ($paymentMethods as $pm): ?>
                            <option value="<?php echo $pm['id']; ?>" <?php echo $payment['payment_method_id'] == $pm['id'] ? 'selected' : ''; ?>>
                                <?php echo $pm['name']; ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div>
                        <label class="block text-gray-700 font-medium mb-2">Reference Number</label>
                        <input type="text" name="reference_number" 
                            value="<?php echo htmlspecialchars($payment['reference_number']); ?>"
                            class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                            placeholder="Check/Transaction number">
                    </div>
                    
                    <div>
                        <label class="block text-gray-700 font-medium mb-2">Notes</label>
                        <textarea name="notes" rows="4" 
                            class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                            placeholder="Additional notes..."><?php echo htmlspecialchars($payment['notes']); ?></textarea>
                    </div>
                </div>
            </div>
            
            <div class="flex justify-end space-x-4 mt-6 pt-6 border-t">
                <a href="<?php echo BASE_URL; ?>/modules/payments/vendor_payment_view.php?id=<?php echo $payment['id']; ?>" 
                    class="bg-gray-500 hover:bg-gray-600 text-white px-6 py-3 rounded-lg">
                    Cancel
                </a>
                <button type="submit" 
                    class="bg-blue-500 hover:bg-blue-600 text-white px-6 py-3 rounded-lg font-medium">
                    <i class="fas fa-save mr-2"></i>Update Payment
                </button>
            </div>
        </form>
    </div>
    
    <!-- Sidebar Info -->
    <div class="space-y-6">
        <!-- Current Payment Info -->
        <div class="bg-white rounded-xl shadow-md p-6">
            <h3 class="text-lg font-bold text-gray-800 border-b pb-2 mb-4">Current Payment</h3>
            
            <div class="text-center mb-4">
                <p class="text-sm text-gray-500">Current Amount</p>
                <p class="text-3xl font-bold text-red-600"><?php echo formatCurrency($payment['amount'], $currencySymbol); ?></p>
            </div>
            
            <?php if ($payment['bill_id']): ?>
            <div class="border-t pt-4">
                <p class="text-sm text-gray-500 mb-1">Linked Bill</p>
                <p class="font-medium text-gray-800">
                    <a href="<?php echo BASE_URL; ?>/modules/purchases/bill_view.php?id=<?php echo $payment['bill_id']; ?>" 
                        class="text-blue-600 hover:underline">
                        <?php echo $payment['bill_number']; ?>
                    </a>
                </p>
                <p class="text-sm text-gray-500 mt-2">Current Bill Balance</p>
                <p class="font-medium <?php echo $payment['balance_due'] > 0 ? 'text-red-600' : 'text-green-600'; ?>">
                    <?php echo formatCurrency($payment['balance_due'], $currencySymbol); ?>
                </p>
            </div>
            <?php endif; ?>
        </div>
        
        <!-- Warning -->
        <div class="bg-yellow-50 border border-yellow-200 rounded-xl p-4">
            <div class="flex items-start">
                <i class="fas fa-exclamation-triangle text-yellow-500 mt-1 mr-3"></i>
                <div>
                    <h4 class="font-medium text-yellow-800">Warning</h4>
                    <p class="text-sm text-yellow-700 mt-1">
                        Editing this payment will update the associated bill's balance. Please ensure the amount is correct.
                    </p>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>