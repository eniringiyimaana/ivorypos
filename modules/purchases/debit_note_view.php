<?php
/**
 * IvoryPOS - View Debit Note
 */

require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$db = getDB();
$company = getCompanySettings();
$currencySymbol = $company['currency_symbol'] ?? '$';

$noteId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if (!$noteId) {
    $_SESSION['flash_message'] = 'Invalid debit note ID';
    $_SESSION['flash_type'] = 'error';
    header('Location: ' . BASE_URL . '/modules/purchases/debit_notes.php');
    exit;
}

// Get debit note details
$noteStmt = $db->prepare("
    SELECT dn.*, v.name as vendor_name, v.email as vendor_email, v.phone as vendor_phone,
           v.address as vendor_address, v.city as vendor_city, v.state as vendor_state,
           v.vendor_code, v.tax_number, b.bill_number, b.bill_date as original_bill_date,
           u.full_name as created_by_name
    FROM debit_notes dn
    LEFT JOIN vendors v ON dn.vendor_id = v.id
    LEFT JOIN bills b ON dn.bill_id = b.id
    LEFT JOIN users u ON dn.created_by = u.id
    WHERE dn.id = ?
");
$noteStmt->execute([$noteId]);
$note = $noteStmt->fetch();

if (!$note) {
    $_SESSION['flash_message'] = 'Debit note not found';
    $_SESSION['flash_type'] = 'error';
    header('Location: ' . BASE_URL . '/modules/purchases/debit_notes.php');
    exit;
}

// Get debit note items
$itemsStmt = $db->prepare("
    SELECT dni.*, p.sku as product_sku, pv.sku as variant_sku, pv.variant_value
    FROM debit_note_items dni
    LEFT JOIN products p ON dni.product_id = p.id
    LEFT JOIN product_variants pv ON dni.variant_id = pv.id
    WHERE dni.debit_note_id = ?
");
$itemsStmt->execute([$noteId]);
$items = $itemsStmt->fetchAll();

// Handle status updates
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    try {
        $db->beginTransaction();
        
        $action = $_POST['action'];
        
        if ($action === 'approve' && $note['status'] === 'draft') {
            $updateStmt = $db->prepare("UPDATE debit_notes SET status = 'approved', updated_at = NOW() WHERE id = ?");
            $updateStmt->execute([$noteId]);
            
            logActivity('Update', 'Debit Note', "Approved debit note {$note['debit_note_number']}");
            $_SESSION['flash_message'] = 'Debit note approved successfully';
            $_SESSION['flash_type'] = 'success';
        }
        elseif ($action === 'apply' && $note['status'] === 'approved') {
            // Apply debit note to bill - reduce bill balance
            $updateStmt = $db->prepare("UPDATE debit_notes SET status = 'applied', updated_at = NOW() WHERE id = ?");
            $updateStmt->execute([$noteId]);
            
            // Update bill balance
            $billUpdateStmt = $db->prepare("
                UPDATE bills SET 
                    balance_due = balance_due - ?,
                    paid_amount = paid_amount + ?,
                    status = CASE 
                        WHEN balance_due - ? <= 0 THEN 'paid'
                        WHEN paid_amount + ? > 0 THEN 'partial'
                        ELSE status 
                    END,
                    updated_at = NOW()
                WHERE id = ?
            ");
            $billUpdateStmt->execute([
                $note['total_amount'], 
                $note['total_amount'],
                $note['total_amount'],
                $note['total_amount'],
                $note['bill_id']
            ]);
            
            // Update vendor balance
            $vendorUpdateStmt = $db->prepare("
                UPDATE vendors SET balance = balance - ? WHERE id = ?
            ");
            $vendorUpdateStmt->execute([$note['total_amount'], $note['vendor_id']]);
            
            // Reverse stock for returned items
            foreach ($items as $item) {
                if ($item['product_id']) {
                    if ($item['variant_id']) {
                        $stockStmt = $db->prepare("
                            UPDATE product_variants SET quantity = quantity - ? WHERE id = ?
                        ");
                        $stockStmt->execute([$item['quantity'], $item['variant_id']]);
                        
                        $prodStmt = $db->prepare("
                            UPDATE products SET quantity = quantity - ? WHERE id = ?
                        ");
                        $prodStmt->execute([$item['quantity'], $item['product_id']]);
                    } else {
                        $prodStmt = $db->prepare("
                            UPDATE products SET quantity = quantity - ? WHERE id = ?
                        ");
                        $prodStmt->execute([$item['quantity'], $item['product_id']]);
                    }
                    
                    // Record stock movement - FIXED: Use 'return_out' instead of 'return'
                    $movementStmt = $db->prepare("
                        INSERT INTO stock_movements (
                            product_id, variant_id, movement_type, reference_type, reference_id,
                            quantity, unit_cost, notes, created_by
                        ) VALUES (?, ?, 'return_out', 'debit_note', ?, ?, ?, ?, ?)
                    ");
                    $movementStmt->execute([
                        $item['product_id'], 
                        $item['variant_id'], 
                        $noteId, 
                        -$item['quantity'], 
                        $item['unit_price'],
                        "Debit Note Return - {$note['debit_note_number']}", 
                        $_SESSION['user_id']
                    ]);
                }
            }
            
            logActivity('Update', 'Debit Note', "Applied debit note {$note['debit_note_number']} to bill");
            $_SESSION['flash_message'] = 'Debit note applied successfully. Bill balance updated.';
            $_SESSION['flash_type'] = 'success';
        }
        
        $db->commit();
        header('Location: ' . BASE_URL . '/modules/purchases/debit_note_view.php?id=' . $noteId);
        exit;
        
    } catch (Exception $e) {
        $db->rollBack();
        $_SESSION['flash_message'] = 'Error: ' . $e->getMessage();
        $_SESSION['flash_type'] = 'error';
        header('Location: ' . BASE_URL . '/modules/purchases/debit_note_view.php?id=' . $noteId);
        exit;
    }
}

$pageTitle = 'View Debit Note - ' . $note['debit_note_number'];
$activeMenu = 'purchases';
include __DIR__ . '/../../includes/header.php';
?>

<!-- Page Header -->
<div class="mb-6">
    <div class="flex items-center gap-2 text-sm text-gray-500 mb-2">
        <a href="<?php echo BASE_URL; ?>/modules/purchases/debit_notes.php" class="hover:text-blue-500">Debit Notes</a>
        <i class="fas fa-chevron-right text-xs"></i>
        <span>View Debit Note</span>
    </div>
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Debit Note <?php echo $note['debit_note_number']; ?></h1>
            <p class="text-sm text-gray-500 mt-1">Created by <?php echo $note['created_by_name']; ?> on <?php echo formatDate($note['created_at'], true); ?></p>
        </div>
        <div class="flex gap-2">
            <?php if ($note['status'] === 'draft'): ?>
            <form method="POST" class="inline" onsubmit="return confirm('Approve this debit note?');">
                <input type="hidden" name="action" value="approve">
                <button type="submit" class="bg-yellow-500 hover:bg-yellow-600 text-white px-4 py-2 rounded-lg">
                    <i class="fas fa-check mr-2"></i>Approve
                </button>
            </form>
            <?php endif; ?>
            
            <?php if ($note['status'] === 'approved'): ?>
            <form method="POST" class="inline" onsubmit="return confirm('Apply this debit note to the bill? This will reduce the bill balance and update stock.');">
                <input type="hidden" name="action" value="apply">
                <button type="submit" class="bg-green-500 hover:bg-green-600 text-white px-4 py-2 rounded-lg">
                    <i class="fas fa-check-double mr-2"></i>Apply to Bill
                </button>
            </form>
            <?php endif; ?>
            
            <a href="<?php echo BASE_URL; ?>/modules/purchases/debit_note_print.php?id=<?php echo $noteId; ?>" 
                target="_blank" class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg">
                <i class="fas fa-print mr-2"></i>Print
            </a>
        </div>
    </div>
</div>

<?php showFlashMessage(); ?>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <!-- Left Column -->
    <div class="lg:col-span-2 space-y-6">
        <!-- Status Card -->
        <div class="bg-white rounded-xl shadow-md p-6">
            <div class="flex justify-between items-center">
                <div>
                    <p class="text-sm text-gray-500 mb-1">Status</p>
                    <?php
                    $statusColors = [
                        'draft' => 'bg-gray-100 text-gray-700',
                        'approved' => 'bg-yellow-100 text-yellow-700',
                        'applied' => 'bg-green-100 text-green-700'
                    ];
                    $statusClass = $statusColors[$note['status']] ?? 'bg-gray-100 text-gray-700';
                    ?>
                    <span class="px-3 py-1 rounded-full text-sm font-medium <?php echo $statusClass; ?>">
                        <?php echo ucfirst($note['status']); ?>
                    </span>
                </div>
                <div class="text-right">
                    <p class="text-sm text-gray-500 mb-1">Total Amount</p>
                    <p class="text-2xl font-bold text-blue-600">
                        <?php echo formatCurrency($note['total_amount'], $currencySymbol); ?>
                    </p>
                </div>
            </div>
        </div>

        <!-- Items Table -->
        <div class="bg-white rounded-xl shadow-md p-6">
            <h2 class="text-lg font-semibold text-gray-800 mb-4">Returned Items</h2>
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Item</th>
                            <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Qty</th>
                            <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Unit Price</th>
                            <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Tax</th>
                            <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Total</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        <?php foreach ($items as $item): ?>
                        <tr>
                            <td class="px-4 py-3">
                                <div class="font-medium text-gray-800"><?php echo htmlspecialchars($item['item_name']); ?></div>
                                <?php if ($item['description']): ?>
                                    <div class="text-xs text-gray-500"><?php echo htmlspecialchars($item['description']); ?></div>
                                <?php endif; ?>
                                <div class="text-xs text-gray-400">
                                    SKU: <?php echo $item['variant_sku'] ?? $item['product_sku'] ?? 'N/A'; ?>
                                    <?php if ($item['variant_value']): ?>
                                        (<?php echo $item['variant_value']; ?>)
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-right"><?php echo number_format($item['quantity'], 2); ?></td>
                            <td class="px-4 py-3 text-right"><?php echo formatCurrency($item['unit_price'], $currencySymbol); ?></td>
                            <td class="px-4 py-3 text-right"><?php echo formatCurrency($item['tax_amount'], $currencySymbol); ?></td>
                            <td class="px-4 py-3 text-right font-medium"><?php echo formatCurrency($item['total_amount'], $currencySymbol); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot class="bg-gray-50 font-medium">
                        <tr>
                            <td colspan="4" class="px-4 py-3 text-right">Subtotal:</td>
                            <td class="px-4 py-3 text-right"><?php echo formatCurrency($note['subtotal'], $currencySymbol); ?></td>
                        </tr>
                        <tr>
                            <td colspan="4" class="px-4 py-3 text-right">Tax:</td>
                            <td class="px-4 py-3 text-right"><?php echo formatCurrency($note['tax_amount'], $currencySymbol); ?></td>
                        </tr>
                        <tr class="text-lg">
                            <td colspan="4" class="px-4 py-3 text-right">Total:</td>
                            <td class="px-4 py-3 text-right text-blue-600"><?php echo formatCurrency($note['total_amount'], $currencySymbol); ?></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>

    <!-- Right Column -->
    <div class="space-y-6">
        <!-- Vendor Info -->
        <div class="bg-white rounded-xl shadow-md p-6">
            <h2 class="text-lg font-semibold text-gray-800 mb-4">Vendor Information</h2>
            <div class="space-y-3">
                <div>
                    <p class="text-sm text-gray-500">Vendor Name</p>
                    <p class="font-medium text-gray-800"><?php echo htmlspecialchars($note['vendor_name']); ?></p>
                    <p class="text-xs text-gray-400"><?php echo $note['vendor_code']; ?></p>
                </div>
                <?php if ($note['vendor_phone']): ?>
                <div>
                    <p class="text-sm text-gray-500">Phone</p>
                    <p class="text-gray-800"><?php echo $note['vendor_phone']; ?></p>
                </div>
                <?php endif; ?>
                <?php if ($note['vendor_email']): ?>
                <div>
                    <p class="text-sm text-gray-500">Email</p>
                    <p class="text-gray-800"><?php echo $note['vendor_email']; ?></p>
                </div>
                <?php endif; ?>
                <?php if ($note['tax_number']): ?>
                <div>
                    <p class="text-sm text-gray-500">Tax Number</p>
                    <p class="text-gray-800"><?php echo $note['tax_number']; ?></p>
                </div>
                <?php endif; ?>
                <?php if ($note['vendor_address']): ?>
                <div>
                    <p class="text-sm text-gray-500">Address</p>
                    <p class="text-gray-800 text-sm">
                        <?php echo nl2br(htmlspecialchars($note['vendor_address'])); ?><br>
                        <?php echo $note['vendor_city'] ?? ''; ?>, <?php echo $note['vendor_state'] ?? ''; ?>
                    </p>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Bill Reference -->
        <div class="bg-white rounded-xl shadow-md p-6">
            <h2 class="text-lg font-semibold text-gray-800 mb-4">Bill Reference</h2>
            <div class="space-y-3 text-sm">
                <div class="flex justify-between">
                    <span class="text-gray-500">Bill Number</span>
                    <a href="<?php echo BASE_URL; ?>/modules/purchases/bill_view.php?id=<?php echo $note['bill_id']; ?>" 
                        class="text-blue-500 hover:text-blue-700 font-medium">
                        <?php echo $note['bill_number']; ?>
                    </a>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Original Bill Date</span>
                    <span class="font-medium"><?php echo formatDate($note['original_bill_date']); ?></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Debit Note Date</span>
                    <span class="font-medium"><?php echo formatDate($note['debit_date']); ?></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Last Updated</span>
                    <span class="font-medium"><?php echo formatDate($note['updated_at'], true); ?></span>
                </div>
            </div>
        </div>

        <!-- Reason -->
        <?php if ($note['reason']): ?>
        <div class="bg-white rounded-xl shadow-md p-6">
            <h2 class="text-lg font-semibold text-gray-800 mb-4">Reason</h2>
            <p class="text-gray-600 text-sm whitespace-pre-wrap"><?php echo nl2br(htmlspecialchars($note['reason'])); ?></p>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>