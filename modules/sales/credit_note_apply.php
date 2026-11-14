<?php
/**
 * IvoryPOS - Apply Credit Note to Invoice
 */

require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$db = getDB();
$company = getCompanySettings();
$currencySymbol = $company['currency_symbol'] ?? '$';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if (!$id) {
    setFlashMessage('error', 'Credit note not found.');
    redirect(BASE_URL . '/modules/sales/credit_notes.php');
}

// Get credit note
$stmt = $db->prepare("SELECT cn.*, c.name as customer_name, c.id as customer_id
    FROM credit_notes cn 
    LEFT JOIN customers c ON cn.customer_id = c.id 
    WHERE cn.id = ? AND cn.status = 'approved' AND cn.is_deleted = 0");
$stmt->execute([$id]);
$creditNote = $stmt->fetch();

if (!$creditNote) {
    setFlashMessage('error', 'Credit note not found or not approved.');
    redirect(BASE_URL . '/modules/sales/credit_notes.php');
}

// Check if credit note is already applied
if ($creditNote['status'] === 'applied') {
    setFlashMessage('warning', 'This credit note has already been applied.');
    redirect(BASE_URL . '/modules/sales/credit_note_view.php?id=' . $id);
}

// Get customer's unpaid/partial invoices
$stmt = $db->prepare("SELECT i.*, 
    (SELECT COALESCE(SUM(amount), 0) FROM customer_payments WHERE invoice_id = i.id) as total_paid
    FROM invoices i 
    WHERE i.customer_id = ? 
    AND i.balance_due > 0.01 
    AND i.status NOT IN ('cancelled', 'draft', 'paid')
    AND i.is_deleted = 0
    ORDER BY i.invoice_date ASC");
$stmt->execute([$creditNote['customer_id']]);
$invoices = $stmt->fetchAll();

// Also try to get invoices where customer_id is NULL (walk-in) if the credit note has no customer
if (empty($invoices) && $creditNote['customer_id'] === null) {
    $stmt = $db->prepare("SELECT i.*, 
        (SELECT COALESCE(SUM(amount), 0) FROM customer_payments WHERE invoice_id = i.id) as total_paid
        FROM invoices i 
        WHERE i.customer_id IS NULL
        AND i.balance_due > 0.01 
        AND i.status NOT IN ('cancelled', 'draft', 'paid')
        AND i.is_deleted = 0
        ORDER BY i.invoice_date ASC");
    $stmt->execute();
    $invoices = $stmt->fetchAll();
}

// Debug - log the customer ID and invoice count
error_log("Credit Note ID: $id, Customer ID: " . ($creditNote['customer_id'] ?? 'NULL') . ", Invoices found: " . count($invoices));

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid request. Please try again.';
    } else {
        $applications = [];
        $totalApplied = 0;
        
        if (isset($_POST['apply_amount']) && is_array($_POST['apply_amount'])) {
            foreach ($_POST['apply_amount'] as $invoiceId => $amount) {
                $amount = floatval($amount);
                if ($amount > 0) {
                    $applications[$invoiceId] = $amount;
                    $totalApplied += $amount;
                }
            }
        }
        
        if (empty($applications)) {
            $error = 'Please enter at least one application amount.';
        } elseif ($totalApplied > $creditNote['total_amount']) {
            $error = 'Total application amount (' . formatCurrency($totalApplied, $currencySymbol) . 
                    ') cannot exceed credit note amount (' . formatCurrency($creditNote['total_amount'], $currencySymbol) . ').';
        } else {
            try {
                $db->beginTransaction();
                
                foreach ($applications as $invoiceId => $amount) {
                    // Get invoice details
                    $stmt = $db->prepare("SELECT * FROM invoices WHERE id = ? AND is_deleted = 0");
                    $stmt->execute([$invoiceId]);
                    $invoice = $stmt->fetch();
                    
                    if (!$invoice) {
                        throw new Exception("Invoice ID $invoiceId not found.");
                    }
                    
                    // Calculate how much can be applied
                    $applyAmount = min($amount, $invoice['balance_due']);
                    
                    if ($applyAmount <= 0) {
                        continue;
                    }
                    
                    // Create payment record
                    $paymentNumber = generatePaymentNumber('C');
                    
                    $stmt = $db->prepare("INSERT INTO customer_payments 
                        (payment_number, customer_id, invoice_id, payment_date, amount, 
                        payment_method_id, reference_number, notes, created_by) 
                        VALUES (?, ?, ?, CURDATE(), ?, NULL, ?, ?, ?)");
                    
                    $stmt->execute([
                        $paymentNumber,
                        $creditNote['customer_id'],
                        $invoiceId,
                        $applyAmount,
                        'Credit Note: ' . $creditNote['credit_note_number'],
                        'Applied from credit note ' . $creditNote['credit_note_number'],
                        $_SESSION['user_id']
                    ]);
                    
                    // Update invoice
                    $newPaid = $invoice['paid_amount'] + $applyAmount;
                    $newBalance = $invoice['total_amount'] - $newPaid;
                    $newStatus = $newBalance <= 0 ? 'paid' : 'partial';
                    
                    $stmt = $db->prepare("UPDATE invoices SET 
                        paid_amount = ?, balance_due = ?, status = ?, payment_status = ? 
                        WHERE id = ?");
                    
                    $stmt->execute([
                        $newPaid,
                        max(0, $newBalance),
                        $newStatus,
                        $newStatus === 'paid' ? 'paid' : 'partial',
                        $invoiceId
                    ]);
                    
                    // Log individual application
                    logActivity('Apply', 'Credit Note', "Applied " . formatCurrency($applyAmount, $currencySymbol) . 
                        " from credit note {$creditNote['credit_note_number']} to invoice {$invoice['invoice_number']}");
                }
                
                // Update credit note status
                $stmt = $db->prepare("UPDATE credit_notes SET status = 'applied', updated_at = NOW() WHERE id = ?");
                $stmt->execute([$id]);
                
                $db->commit();
                
                setFlashMessage('success', "Credit note {$creditNote['credit_note_number']} applied successfully! " .
                    formatCurrency($totalApplied, $currencySymbol) . " applied to invoices.");
                redirect(BASE_URL . '/modules/sales/credit_note_view.php?id=' . $id);
                
            } catch (Exception $e) {
                $db->rollBack();
                $error = 'Error applying credit note: ' . $e->getMessage();
            }
        }
    }
}

$pageTitle = 'Apply Credit Note';
$activeMenu = 'sales';
include __DIR__ . '/../../includes/header.php';
?>

<!-- Page Header -->
<div class="flex justify-between items-center mb-6">
    <h1 class="text-2xl font-bold text-gray-800">Apply Credit Note</h1>
    <a href="<?php echo BASE_URL; ?>/modules/sales/credit_note_view.php?id=<?php echo $id; ?>" 
        class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg">
        <i class="fas fa-arrow-left mr-2"></i>Back
    </a>
</div>

<?php if ($error): ?>
<div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4">
    <i class="fas fa-exclamation-circle mr-2"></i><?php echo $error; ?>
</div>
<?php endif; ?>

<?php showFlashMessage(); ?>

<!-- Credit Note Summary -->
<div class="bg-blue-50 border border-blue-200 rounded-xl shadow-md p-6 mb-6">
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <div>
            <span class="text-gray-600">Credit Note:</span>
            <span class="font-bold text-lg ml-2"><?php echo $creditNote['credit_note_number']; ?></span>
        </div>
        <div>
            <span class="text-gray-600">Customer:</span>
            <span class="font-bold text-lg ml-2"><?php echo $creditNote['customer_name'] ?? 'Walk-in Customer'; ?></span>
        </div>
        <div>
            <span class="text-gray-600">Available Amount:</span>
            <span class="font-bold text-lg ml-2 text-green-600">
                <?php echo formatCurrency($creditNote['total_amount'], $currencySymbol); ?>
            </span>
        </div>
    </div>
</div>

<?php if (empty($invoices)): ?>
<div class="bg-yellow-100 border border-yellow-400 text-yellow-700 px-4 py-6 rounded-lg">
    <div class="flex items-start">
        <i class="fas fa-exclamation-triangle text-xl mr-3 mt-1"></i>
        <div>
            <h4 class="font-bold">No Unpaid Invoices Found</h4>
            <p class="mt-1">This customer has no outstanding invoices with a balance due.</p>
            <p class="text-sm mt-2">Possible reasons:</p>
            <ul class="text-sm list-disc list-inside mt-1">
                <li>All invoices have been fully paid</li>
                <li>The customer has no invoices</li>
                <li>Invoices are in draft or cancelled status</li>
            </ul>
            <div class="mt-4">
                <a href="<?php echo BASE_URL; ?>/modules/sales/invoice_create.php?customer=<?php echo $creditNote['customer_id']; ?>" 
                    class="bg-blue-500 hover:bg-blue-600 text-white px-4 py-2 rounded-lg text-sm inline-block">
                    <i class="fas fa-plus mr-2"></i>Create New Invoice
                </a>
                <a href="<?php echo BASE_URL; ?>/modules/sales/credit_note_view.php?id=<?php echo $id; ?>" 
                    class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg text-sm inline-block ml-2">
                    <i class="fas fa-arrow-left mr-2"></i>Back to Credit Note
                </a>
            </div>
        </div>
    </div>
</div>
<?php else: ?>
<form method="POST" action="" id="applyForm">
    <?php echo csrfField(); ?>
    
    <div class="bg-white rounded-xl shadow-md overflow-hidden mb-6">
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Invoice #</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Date</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">Total</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">Balance Due</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">Apply Amount</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    <?php foreach ($invoices as $invoice): ?>
                    <tr>
                        <td class="px-6 py-4">
                            <a href="<?php echo BASE_URL; ?>/modules/sales/invoice_view.php?id=<?php echo $invoice['id']; ?>" 
                                class="text-blue-500 hover:text-blue-700 font-medium" target="_blank">
                                <?php echo $invoice['invoice_number']; ?>
                            </a>
                        </td>
                        <td class="px-6 py-4 text-gray-600">
                            <?php echo formatDate($invoice['invoice_date']); ?>
                        </td>
                        <td class="px-6 py-4 text-right">
                            <?php echo formatCurrency($invoice['total_amount'], $currencySymbol); ?>
                        </td>
                        <td class="px-6 py-4 text-right font-medium text-red-600">
                            <?php echo formatCurrency($invoice['balance_due'], $currencySymbol); ?>
                        </td>
                        <td class="px-6 py-4 text-right">
                            <input type="number" name="apply_amount[<?php echo $invoice['id']; ?>]" 
                                value="0" min="0" max="<?php echo min($invoice['balance_due'], $creditNote['total_amount']); ?>" 
                                step="0.01"
                                class="w-32 px-2 py-1 border border-gray-300 rounded text-right apply-amount"
                                onchange="calculateTotalApplied()"
                                data-balance="<?php echo $invoice['balance_due']; ?>">
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    
    <!-- Summary -->
    <div class="bg-white rounded-xl shadow-md p-6 mb-6">
        <div class="flex flex-wrap justify-end items-center gap-4">
            <div class="text-right">
                <span class="text-gray-600">Total to Apply:</span>
                <span id="totalApplied" class="font-bold text-xl ml-2 text-blue-600">
                    <?php echo formatCurrency(0, $currencySymbol); ?>
                </span>
            </div>
            <div class="text-right">
                <span class="text-gray-600">Remaining Credit:</span>
                <span id="remainingCredit" class="font-bold text-xl ml-2 text-green-600">
                    <?php echo formatCurrency($creditNote['total_amount'], $currencySymbol); ?>
                </span>
            </div>
        </div>
        <div id="errorMessage" class="text-red-600 text-center mt-2 hidden">
            <i class="fas fa-exclamation-circle mr-1"></i>
            Total application amount exceeds available credit!
        </div>
    </div>
    
    <!-- Submit -->
    <div class="flex justify-end">
        <button type="submit" id="submitBtn"
            class="bg-blue-500 hover:bg-blue-600 text-white px-6 py-3 rounded-lg font-medium">
            <i class="fas fa-check mr-2"></i>Apply Credit Note
        </button>
    </div>
</form>

<script>
const availableCredit = <?php echo $creditNote['total_amount']; ?>;
const currencySymbol = '<?php echo $currencySymbol; ?>';

function calculateTotalApplied() {
    let total = 0;
    document.querySelectorAll('.apply-amount').forEach(input => {
        const val = parseFloat(input.value) || 0;
        const maxVal = parseFloat(input.dataset.balance) || 0;
        
        // Validate individual amount doesn't exceed invoice balance
        if (val > maxVal) {
            input.value = maxVal.toFixed(2);
        }
        if (val < 0) {
            input.value = '0';
        }
        
        total += parseFloat(input.value) || 0;
    });
    
    const remaining = availableCredit - total;
    
    document.getElementById('totalApplied').textContent = currencySymbol + total.toFixed(2);
    document.getElementById('remainingCredit').textContent = currencySymbol + Math.max(0, remaining).toFixed(2);
    
    const errorDiv = document.getElementById('errorMessage');
    const submitBtn = document.getElementById('submitBtn');
    
    if (total > availableCredit) {
        errorDiv.classList.remove('hidden');
        submitBtn.disabled = true;
        submitBtn.classList.add('opacity-50', 'cursor-not-allowed');
    } else {
        errorDiv.classList.add('hidden');
        submitBtn.disabled = false;
        submitBtn.classList.remove('opacity-50', 'cursor-not-allowed');
    }
}

// Form validation
document.getElementById('applyForm').addEventListener('submit', function(e) {
    const inputs = document.querySelectorAll('.apply-amount');
    let hasAmount = false;
    let total = 0;
    
    inputs.forEach(input => {
        const val = parseFloat(input.value) || 0;
        if (val > 0) hasAmount = true;
        total += val;
        
        // Check if amount exceeds invoice balance
        const maxVal = parseFloat(input.dataset.balance) || 0;
        if (val > maxVal) {
            e.preventDefault();
            alert('Amount for invoice ' + input.closest('tr').querySelector('a').textContent + 
                  ' exceeds the balance due (' + currencySymbol + maxVal.toFixed(2) + ')');
            return false;
        }
    });
    
    if (!hasAmount) {
        e.preventDefault();
        alert('Please enter at least one application amount.');
        return false;
    }
    
    if (total > availableCredit) {
        e.preventDefault();
        alert('Total application amount (' + currencySymbol + total.toFixed(2) + 
              ') exceeds available credit (' + currencySymbol + availableCredit.toFixed(2) + ')');
        return false;
    }
});

// Auto-calculate on load
document.addEventListener('DOMContentLoaded', function() {
    calculateTotalApplied();
});
</script>
<?php endif; ?>

<?php include __DIR__ . '/../../includes/footer.php'; ?>