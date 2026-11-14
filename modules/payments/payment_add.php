<?php
/**
 * IvoryPOS - Add Payment
 */

require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$db = getDB();
$company = getCompanySettings();

// Get customers
$stmt = $db->query("SELECT id, name FROM customers WHERE is_deleted = 0 AND is_active = 1 ORDER BY name");
$customers = $stmt->fetchAll();

// Get payment methods
$paymentMethods = getPaymentMethods();

// Pre-select invoice if provided
$preSelectedInvoice = $_GET['invoice_id'] ?? '';
$preSelectedCustomer = '';

if ($preSelectedInvoice) {
    $stmt = $db->prepare("SELECT customer_id FROM invoices WHERE id = ?");
    $stmt->execute([$preSelectedInvoice]);
    $invoice = $stmt->fetch();
    if ($invoice) {
        $preSelectedCustomer = $invoice['customer_id'];
    }
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid request. Please try again.';
    } else {
        $customerId = $_POST['customer_id'];
        $invoiceId = $_POST['invoice_id'] ?: null;
        $paymentDate = $_POST['payment_date'];
        $amount = floatval($_POST['amount']);
        $paymentMethodId = $_POST['payment_method_id'];
        $referenceNumber = cleanInput($_POST['reference_number']);
        $notes = cleanInput($_POST['notes']);
        
        if (empty($customerId) || $amount <= 0) {
            $error = 'Please select a customer and enter a valid amount.';
        } else {
            try {
                $db->beginTransaction();
                
                $paymentNumber = generatePaymentNumber('C');
                
                $stmt = $db->prepare("INSERT INTO customer_payments 
                    (payment_number, customer_id, invoice_id, payment_date, amount, payment_method_id, reference_number, notes, created_by) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                
                $stmt->execute([
                    $paymentNumber, $customerId, $invoiceId, $paymentDate, $amount,
                    $paymentMethodId, $referenceNumber, $notes, $_SESSION['user_id']
                ]);
                
                // Update invoice if payment is for a specific invoice
                if ($invoiceId) {
                    $stmt = $db->prepare("SELECT * FROM invoices WHERE id = ?");
                    $stmt->execute([$invoiceId]);
                    $invoice = $stmt->fetch();
                    
                    if ($invoice) {
                        $newPaid = $invoice['paid_amount'] + $amount;
                        $newBalance = $invoice['total_amount'] - $newPaid;
                        $newStatus = $newBalance <= 0 ? 'paid' : 'partial';
                        
                        $stmt = $db->prepare("UPDATE invoices SET 
                            paid_amount = ?, balance_due = ?, status = ?, payment_status = ? 
                            WHERE id = ?");
                        $stmt->execute([
                            $newPaid, max(0, $newBalance), $newStatus,
                            $newStatus === 'paid' ? 'paid' : 'partial', $invoiceId
                        ]);
                    }
                }
                
                $db->commit();
                
                logActivity('Create', 'Payment', "Recorded payment: $paymentNumber");
                
                setFlashMessage('success', 'Payment recorded successfully!');
                redirect(BASE_URL . '/modules/payments/customer_payments.php');
                
            } catch (Exception $e) {
                $db->rollBack();
                $error = 'Error recording payment: ' . $e->getMessage();
            }
        }
    }
}

$pageTitle = 'Record Payment';
$activeMenu = 'payments';
include __DIR__ . '/../../includes/header.php';
?>

<!-- Page Header -->
<div class="flex justify-between items-center mb-6">
    <h1 class="text-2xl font-bold text-gray-800">Record Payment</h1>
    <a href="<?php echo BASE_URL; ?>/modules/payments/customer_payments.php" 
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
                <label class="block text-gray-700 font-medium mb-2">Customer *</label>
                <select name="customer_id" id="customerSelect" required onchange="loadInvoices()"
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                    <option value="">Select Customer</option>
                    <?php foreach ($customers as $c): ?>
                    <option value="<?php echo $c['id']; ?>" <?php echo $preSelectedCustomer == $c['id'] ? 'selected' : ''; ?>>
                        <?php echo $c['name']; ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Invoice (Optional)</label>
                <select name="invoice_id" id="invoiceSelect"
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                    <option value="">Select Invoice</option>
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
                <input type="number" name="amount" step="0.01" min="0.01" required
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                    placeholder="0.00">
            </div>
        </div>
        
        <div class="space-y-4">
            <div>
                <label class="block text-gray-700 font-medium mb-2">Payment Method</label>
                <select name="payment_method_id"
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                    <?php foreach ($paymentMethods as $pm): ?>
                    <option value="<?php echo $pm['id']; ?>"><?php echo $pm['name']; ?></option>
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
        <a href="<?php echo BASE_URL; ?>/modules/payments/customer_payments.php" 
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
function loadInvoices() {
    const customerId = document.getElementById('customerSelect').value;
    const invoiceSelect = document.getElementById('invoiceSelect');
    
    if (!customerId) {
        invoiceSelect.innerHTML = '<option value="">Select Invoice</option>';
        return;
    }
    
    fetch(`<?php echo BASE_URL; ?>/ajax/get_customer_invoices.php?customer_id=${customerId}`)
        .then(response => response.json())
        .then(data => {
            invoiceSelect.innerHTML = '<option value="">Select Invoice</option>';
            data.forEach(inv => {
                invoiceSelect.innerHTML += `<option value="${inv.id}">${inv.invoice_number} - Balance: $${inv.balance_due}</option>`;
            });
        });
}

// Load invoices on page load if customer is pre-selected
<?php if ($preSelectedCustomer): ?>
document.addEventListener('DOMContentLoaded', function() {
    loadInvoices();
    <?php if ($preSelectedInvoice): ?>
    setTimeout(() => {
        document.getElementById('invoiceSelect').value = '<?php echo $preSelectedInvoice; ?>';
    }, 500);
    <?php endif; ?>
});
<?php endif; ?>
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
