<?php
/**
 * IvoryPOS - Record Bill Payment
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
    SELECT b.*, v.name as vendor_name, v.vendor_code
    FROM bills b
    LEFT JOIN vendors v ON b.vendor_id = v.id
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

// Check if bill is already paid
if ($bill['balance_due'] <= 0) {
    $_SESSION['flash_message'] = 'This bill is already fully paid';
    $_SESSION['flash_type'] = 'warning';
    header('Location: ' . BASE_URL . '/modules/purchases/bill_view.php?id=' . $billId);
    exit;
}

// Get payment methods
$paymentMethodsStmt = $db->query("SELECT * FROM payment_methods WHERE is_active = 1 AND is_deleted = 0");
$paymentMethods = $paymentMethodsStmt->fetchAll();

// Get previous payments
$prevPaymentsStmt = $db->prepare("
    SELECT SUM(amount) as total_paid FROM vendor_payments WHERE bill_id = ?
");
$prevPaymentsStmt->execute([$billId]);
$totalPaid = $prevPaymentsStmt->fetchColumn() ?? 0;

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $db->beginTransaction();

        $paymentDate = $_POST['payment_date'] ?? date('Y-m-d');
        $amount = (float)($_POST['amount'] ?? 0);
        $paymentMethodId = !empty($_POST['payment_method_id']) ? (int)$_POST['payment_method_id'] : null;
        $referenceNumber = sanitize($_POST['reference_number'] ?? '');
        $notes = sanitize($_POST['notes'] ?? '');

        // Validation
        if ($amount <= 0) {
            throw new Exception('Payment amount must be greater than zero');
        }

        if ($amount > $bill['balance_due']) {
            throw new Exception('Payment amount cannot exceed balance due (' . formatCurrency($bill['balance_due'], $currencySymbol) . ')');
        }

        if (!$paymentMethodId) {
            throw new Exception('Please select a payment method');
        }

        // Generate payment number
        $lastPayStmt = $db->query("SELECT payment_number FROM vendor_payments ORDER BY id DESC LIMIT 1");
        $lastPay = $lastPayStmt->fetch();
        $nextNumber = 1;
        if ($lastPay) {
            preg_match('/\d+$/', $lastPay['payment_number'], $matches);
            if ($matches) {
                $nextNumber = (int)$matches[0] + 1;
            }
        }
        $paymentNumber = 'PAY-V-' . str_pad($nextNumber, 4, '0', STR_PAD_LEFT);

        // Insert payment
        $paymentStmt = $db->prepare("
            INSERT INTO vendor_payments (
                payment_number, vendor_id, bill_id, payment_date, amount,
                payment_method_id, reference_number, notes, created_by
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        
        $paymentStmt->execute([
            $paymentNumber, $bill['vendor_id'], $billId, $paymentDate, $amount,
            $paymentMethodId, $referenceNumber, $notes, $_SESSION['user_id']
        ]);

        // Update bill status
        $newPaidAmount = $bill['paid_amount'] + $amount;
        $newBalance = $bill['total_amount'] - $newPaidAmount;
        $newStatus = $newBalance <= 0 ? 'paid' : ($newPaidAmount > 0 ? 'partial' : 'received');

        $updateBillStmt = $db->prepare("
            UPDATE bills SET 
                paid_amount = ?, 
                balance_due = ?, 
                status = ?,
                updated_at = NOW()
            WHERE id = ?
        ");
        
        $updateBillStmt->execute([$newPaidAmount, $newBalance, $newStatus, $billId]);

        // Update vendor balance
        $updateVendorStmt = $db->prepare("
            UPDATE vendors SET balance = balance - ? WHERE id = ?
        ");
        $updateVendorStmt->execute([$amount, $bill['vendor_id']]);

        // Log activity
        logActivity('Payment', 'Bill', "Recorded payment $paymentNumber for bill {$bill['bill_number']}");

        $db->commit();
        
        $_SESSION['flash_message'] = "Payment of " . formatCurrency($amount, $currencySymbol) . " recorded successfully!";
        $_SESSION['flash_type'] = 'success';
        
        header('Location: ' . BASE_URL . '/modules/purchases/bill_view.php?id=' . $billId);
        exit;
        
    } catch (Exception $e) {
        $db->rollBack();
        $error = $e->getMessage();
    }
}

$pageTitle = 'Record Payment - ' . $bill['bill_number'];
$activeMenu = 'purchases';
include __DIR__ . '/../../includes/header.php';
?>

<!-- Page Header -->
<div class="mb-6">
    <div class="flex items-center gap-2 text-sm text-gray-500 mb-2">
        <a href="<?php echo BASE_URL; ?>/modules/purchases/bills.php" class="hover:text-blue-500">Bills</a>
        <i class="fas fa-chevron-right text-xs"></i>
        <a href="<?php echo BASE_URL; ?>/modules/purchases/bill_view.php?id=<?php echo $billId; ?>" class="hover:text-blue-500">View Bill</a>
        <i class="fas fa-chevron-right text-xs"></i>
        <span>Record Payment</span>
    </div>
    <h1 class="text-2xl font-bold text-gray-800">Record Payment</h1>
    <p class="text-gray-500">Bill: <?php echo $bill['bill_number']; ?> | Vendor: <?php echo htmlspecialchars($bill['vendor_name']); ?></p>
</div>

<?php if (isset($error)): ?>
<div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4">
    <?php echo $error; ?>
</div>
<?php endif; ?>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <!-- Payment Form -->
    <div class="lg:col-span-2">
        <div class="bg-white rounded-xl shadow-md p-6">
            <h2 class="text-lg font-semibold text-gray-800 mb-4">Payment Details</h2>
            
            <form method="POST" id="paymentForm">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Payment Date <span class="text-red-500">*</span></label>
                        <input type="date" name="payment_date" required value="<?php echo date('Y-m-d'); ?>" 
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500">
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Payment Method <span class="text-red-500">*</span></label>
                        <select name="payment_method_id" required 
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500">
                            <option value="">Select Method</option>
                            <?php foreach ($paymentMethods as $method): ?>
                            <option value="<?php echo $method['id']; ?>"><?php echo $method['name']; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Amount <span class="text-red-500">*</span></label>
                    <div class="relative">
                        <span class="absolute left-3 top-2 text-gray-500"><?php echo $currencySymbol; ?></span>
                        <input type="number" name="amount" id="paymentAmount" required min="0.01" max="<?php echo $bill['balance_due']; ?>" 
                            step="0.01" value="<?php echo $bill['balance_due']; ?>"
                            class="w-full border border-gray-300 rounded-lg pl-8 pr-3 py-2 focus:ring-2 focus:ring-blue-500">
                    </div>
                    <p class="text-xs text-gray-500 mt-1">Maximum: <?php echo formatCurrency($bill['balance_due'], $currencySymbol); ?></p>
                </div>
                
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Reference Number</label>
                    <input type="text" name="reference_number" placeholder="Check number, transaction ID, etc."
                        class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500">
                </div>
                
                <div class="mb-6">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Notes</label>
                    <textarea name="notes" rows="3" placeholder="Optional payment notes"
                        class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500"></textarea>
                </div>
                
                <div class="flex justify-end gap-4">
                    <a href="<?php echo BASE_URL; ?>/modules/purchases/bill_view.php?id=<?php echo $billId; ?>" 
                        class="px-6 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50">
                        Cancel
                    </a>
                    <button type="submit" class="px-6 py-2 bg-green-500 hover:bg-green-600 text-white rounded-lg">
                        <i class="fas fa-check mr-2"></i>Record Payment
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Bill Summary -->
    <div class="space-y-6">
        <div class="bg-white rounded-xl shadow-md p-6">
            <h2 class="text-lg font-semibold text-gray-800 mb-4">Bill Summary</h2>
            
            <div class="space-y-3">
                <div class="flex justify-between text-sm">
                    <span class="text-gray-500">Bill Number</span>
                    <span class="font-medium"><?php echo $bill['bill_number']; ?></span>
                </div>
                <div class="flex justify-between text-sm">
                    <span class="text-gray-500">Vendor</span>
                    <span class="font-medium"><?php echo htmlspecialchars($bill['vendor_name']); ?></span>
                </div>
                <div class="flex justify-between text-sm">
                    <span class="text-gray-500">Bill Date</span>
                    <span class="font-medium"><?php echo formatDate($bill['bill_date']); ?></span>
                </div>
                <div class="flex justify-between text-sm">
                    <span class="text-gray-500">Due Date</span>
                    <span class="font-medium"><?php echo $bill['due_date'] ? formatDate($bill['due_date']) : '-'; ?></span>
                </div>
                
                <div class="border-t pt-3 mt-3">
                    <div class="flex justify-between text-sm mb-2">
                        <span class="text-gray-500">Total Amount</span>
                        <span class="font-medium"><?php echo formatCurrency($bill['total_amount'], $currencySymbol); ?></span>
                    </div>
                    <div class="flex justify-between text-sm mb-2">
                        <span class="text-gray-500">Previously Paid</span>
                        <span class="font-medium text-green-600"><?php echo formatCurrency($bill['paid_amount'], $currencySymbol); ?></span>
                    </div>
                    <div class="flex justify-between text-lg font-bold">
                        <span>Balance Due</span>
                        <span class="text-red-600"><?php echo formatCurrency($bill['balance_due'], $currencySymbol); ?></span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Quick Amount Buttons -->
        <div class="bg-white rounded-xl shadow-md p-6">
            <h2 class="text-lg font-semibold text-gray-800 mb-4">Quick Amounts</h2>
            <div class="grid grid-cols-2 gap-2">
                <button type="button" onclick="setAmount(<?php echo $bill['balance_due']; ?>)" 
                    class="bg-blue-50 hover:bg-blue-100 text-blue-700 py-2 rounded-lg text-sm font-medium">
                    Full Amount
                </button>
                <button type="button" onclick="setAmount(<?php echo $bill['balance_due'] / 2; ?>)" 
                    class="bg-gray-50 hover:bg-gray-100 text-gray-700 py-2 rounded-lg text-sm font-medium">
                    50%
                </button>
                <button type="button" onclick="setAmount(<?php echo $bill['balance_due'] * 0.25; ?>)" 
                    class="bg-gray-50 hover:bg-gray-100 text-gray-700 py-2 rounded-lg text-sm font-medium">
                    25%
                </button>
                <button type="button" onclick="setAmount(<?php echo $bill['balance_due'] * 0.75; ?>)" 
                    class="bg-gray-50 hover:bg-gray-100 text-gray-700 py-2 rounded-lg text-sm font-medium">
                    75%
                </button>
            </div>
        </div>
    </div>
</div>

<script>
function setAmount(amount) {
    document.getElementById('paymentAmount').value = amount.toFixed(2);
}
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>