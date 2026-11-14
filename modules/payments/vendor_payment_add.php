<?php
/**
 * IvoryPOS - Add Vendor Payment
 */

require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$db = getDB();
$company = getCompanySettings();
$currencySymbol = $company['currency_symbol'] ?? '$';

// Get vendors
$stmt = $db->query("SELECT id, name FROM vendors WHERE is_deleted = 0 AND is_active = 1 ORDER BY name");
$vendors = $stmt->fetchAll();

// Get payment methods
$paymentMethods = getPaymentMethods();

// Pre-select bill if provided
$preSelectedBill = isset($_GET['bill_id']) ? (int)$_GET['bill_id'] : 0;
$preSelectedVendor = isset($_GET['vendor']) ? (int)$_GET['vendor'] : 0;

if ($preSelectedBill) {
    $stmt = $db->prepare("SELECT vendor_id FROM bills WHERE id = ?");
    $stmt->execute([$preSelectedBill]);
    $bill = $stmt->fetch();
    if ($bill) {
        $preSelectedVendor = $bill['vendor_id'];
    }
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid request. Please try again.';
    } else {
        $vendorId = (int)$_POST['vendor_id'];
        $billId = !empty($_POST['bill_id']) ? (int)$_POST['bill_id'] : null;
        $paymentDate = $_POST['payment_date'];
        $amount = floatval($_POST['amount']);
        $paymentMethodId = !empty($_POST['payment_method_id']) ? (int)$_POST['payment_method_id'] : null;
        $referenceNumber = cleanInput($_POST['reference_number'] ?? '');
        $notes = cleanInput($_POST['notes'] ?? '');
        
        if ($vendorId <= 0 || $amount <= 0) {
            $error = 'Please select a vendor and enter a valid amount.';
        } else {
            try {
                $db->beginTransaction();
                
                // Generate unique payment number
                $paymentNumber = generatePaymentNumber('V');
                
                $stmt = $db->prepare("INSERT INTO vendor_payments 
                    (payment_number, vendor_id, bill_id, payment_date, amount, payment_method_id, reference_number, notes, created_by) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                
                $stmt->execute([
                    $paymentNumber, $vendorId, $billId, $paymentDate, $amount,
                    $paymentMethodId, $referenceNumber, $notes, $_SESSION['user_id']
                ]);
                
                // Update bill if payment is for a specific bill
                if ($billId) {
                    $stmt = $db->prepare("SELECT * FROM bills WHERE id = ?");
                    $stmt->execute([$billId]);
                    $bill = $stmt->fetch();
                    
                    if ($bill) {
                        $newPaid = $bill['paid_amount'] + $amount;
                        $newBalance = $bill['total_amount'] - $newPaid;
                        $newStatus = $newBalance <= 0 ? 'paid' : 'partial';
                        
                        $stmt = $db->prepare("UPDATE bills SET 
                            paid_amount = ?, balance_due = ?, status = ? 
                            WHERE id = ?");
                        $stmt->execute([
                            $newPaid, max(0, $newBalance), $newStatus, $billId
                        ]);
                        
                        // Update vendor balance
                        $stmt = $db->prepare("UPDATE vendors SET balance = balance - ? WHERE id = ?");
                        $stmt->execute([$amount, $vendorId]);
                    }
                }
                
                $db->commit();
                
                logActivity('Create', 'Vendor Payment', "Recorded payment: $paymentNumber");
                
                setFlashMessage('success', 'Vendor payment recorded successfully!');
                redirect(BASE_URL . '/modules/payments/vendor_payments.php');
                
            } catch (PDOException $e) {
                $db->rollBack();
                if ($e->getCode() == 23000) {
                    // Duplicate entry - try one more time with a different number
                    try {
                        // Generate a new unique number with timestamp fallback
                        $paymentNumber = 'PAY-V-' . time() . rand(10, 99);
                        
                        $stmt = $db->prepare("INSERT INTO vendor_payments 
                            (payment_number, vendor_id, bill_id, payment_date, amount, payment_method_id, reference_number, notes, created_by) 
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                        
                        $stmt->execute([
                            $paymentNumber, $vendorId, $billId, $paymentDate, $amount,
                            $paymentMethodId, $referenceNumber, $notes, $_SESSION['user_id']
                        ]);
                        
                        // Update bill if payment is for a specific bill
                        if ($billId) {
                            $stmt = $db->prepare("SELECT * FROM bills WHERE id = ?");
                            $stmt->execute([$billId]);
                            $bill = $stmt->fetch();
                            
                            if ($bill) {
                                $newPaid = $bill['paid_amount'] + $amount;
                                $newBalance = $bill['total_amount'] - $newPaid;
                                $newStatus = $newBalance <= 0 ? 'paid' : 'partial';
                                
                                $stmt = $db->prepare("UPDATE bills SET 
                                    paid_amount = ?, balance_due = ?, status = ? 
                                    WHERE id = ?");
                                $stmt->execute([
                                    $newPaid, max(0, $newBalance), $newStatus, $billId
                                ]);
                                
                                // Update vendor balance
                                $stmt = $db->prepare("UPDATE vendors SET balance = balance - ? WHERE id = ?");
                                $stmt->execute([$amount, $vendorId]);
                            }
                        }
                        
                        $db->commit();
                        
                        logActivity('Create', 'Vendor Payment', "Recorded payment: $paymentNumber");
                        
                        setFlashMessage('success', 'Vendor payment recorded successfully!');
                        redirect(BASE_URL . '/modules/payments/vendor_payments.php');
                        
                    } catch (Exception $e2) {
                        $db->rollBack();
                        $error = 'Error recording payment: ' . $e2->getMessage();
                    }
                } else {
                    $error = 'Error recording payment: ' . $e->getMessage();
                }
            } catch (Exception $e) {
                $db->rollBack();
                $error = 'Error recording payment: ' . $e->getMessage();
            }
        }
    }
}

$pageTitle = 'Record Vendor Payment';
$activeMenu = 'payments';
include __DIR__ . '/../../includes/header.php';
?>

<!-- Page Header -->
<div class="flex justify-between items-center mb-6">
    <h1 class="text-2xl font-bold text-gray-800">Record Vendor Payment</h1>
    <a href="<?php echo BASE_URL; ?>/modules/payments/vendor_payments.php" 
        class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg">
        <i class="fas fa-arrow-left mr-2"></i>Back
    </a>
</div>

<?php if ($error): ?>
<div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4">
    <i class="fas fa-exclamation-circle mr-2"></i><?php echo $error; ?>
</div>
<?php endif; ?>

<form method="POST" action="" class="bg-white rounded-xl shadow-md p-6">
    <?php echo csrfField(); ?>
    
    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
        <div class="space-y-4">
            <div>
                <label class="block text-gray-700 font-medium mb-2">Vendor *</label>
                <select name="vendor_id" id="vendorSelect" required onchange="loadBills()"
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                    <option value="">Select Vendor</option>
                    <?php foreach ($vendors as $v): ?>
                    <option value="<?php echo $v['id']; ?>" <?php echo $preSelectedVendor == $v['id'] ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($v['name']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Bill (Optional)</label>
                <select name="bill_id" id="billSelect" onchange="updateAmount()"
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                    <option value="">Select Bill</option>
                </select>
            </div>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Payment Date *</label>
                <input type="date" name="payment_date" required 
                    value="<?php echo date('Y-m-d'); ?>"
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
            </div>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Amount *</label>
                <input type="number" name="amount" id="paymentAmount" step="0.01" min="0.01" required
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                    placeholder="0.00">
            </div>
        </div>
        
        <div class="space-y-4">
            <div>
                <label class="block text-gray-700 font-medium mb-2">Payment Method</label>
                <select name="payment_method_id"
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                    <option value="">Select Method</option>
                    <?php foreach ($paymentMethods as $pm): ?>
                    <option value="<?php echo $pm['id']; ?>" <?php echo $pm['id'] == 1 ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($pm['name']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Reference Number</label>
                <input type="text" name="reference_number" 
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                    placeholder="Check/Transaction number">
            </div>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Notes</label>
                <textarea name="notes" rows="3" 
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                    placeholder="Additional notes..."></textarea>
            </div>
        </div>
    </div>
    
    <div class="flex justify-end space-x-4 mt-6 pt-6 border-t">
        <a href="<?php echo BASE_URL; ?>/modules/payments/vendor_payments.php" 
            class="bg-gray-500 hover:bg-gray-600 text-white px-6 py-3 rounded-lg">
            Cancel
        </a>
        <button type="submit" 
            class="bg-green-500 hover:bg-green-600 text-white px-6 py-3 rounded-lg font-medium">
            <i class="fas fa-save mr-2"></i>Record Payment
        </button>
    </div>
</form>

<script>
function loadBills() {
    const vendorId = document.getElementById('vendorSelect').value;
    const billSelect = document.getElementById('billSelect');
    
    if (!vendorId) {
        billSelect.innerHTML = '<option value="">Select Bill</option>';
        return;
    }
    
    fetch(`<?php echo BASE_URL; ?>/ajax/get_vendor_bills.php?vendor_id=${vendorId}`)
        .then(response => response.json())
        .then(data => {
            billSelect.innerHTML = '<option value="">Select Bill</option>';
            data.forEach(bill => {
                const balance = parseFloat(bill.balance_due).toFixed(2);
                billSelect.innerHTML += `<option value="${bill.id}" data-balance="${balance}">${bill.bill_number} - Balance: <?php echo $currencySymbol; ?>${balance}</option>`;
            });
            
            <?php if ($preSelectedBill): ?>
            setTimeout(() => {
                billSelect.value = '<?php echo $preSelectedBill; ?>';
                updateAmount();
            }, 100);
            <?php endif; ?>
        })
        .catch(error => {
            console.error('Error loading bills:', error);
        });
}

function updateAmount() {
    const billSelect = document.getElementById('billSelect');
    const amountInput = document.getElementById('paymentAmount');
    const selectedOption = billSelect.options[billSelect.selectedIndex];
    
    if (selectedOption && selectedOption.dataset.balance) {
        amountInput.value = selectedOption.dataset.balance;
    }
}

// Load bills on page load if vendor is pre-selected
<?php if ($preSelectedVendor): ?>
document.addEventListener('DOMContentLoaded', function() {
    loadBills();
});
<?php endif; ?>
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>