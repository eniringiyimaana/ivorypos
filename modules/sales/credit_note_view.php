<?php
/**
 * IvoryPOS - View Credit Note
 */

require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$db = getDB();
$company = getCompanySettings();
$currencySymbol = $company['currency_symbol'] ?? '$';

$id = $_GET['id'] ?? 0;

if (!$id) {
    setFlashMessage('error', 'Credit note not found.');
    redirect(BASE_URL . '/modules/sales/credit_notes.php');
}

// Get credit note
$stmt = $db->prepare("SELECT cn.*, c.name as customer_name, c.email as customer_email, 
    c.phone as customer_phone, c.address as customer_address,
    i.invoice_number, u.full_name as created_by_name
    FROM credit_notes cn 
    LEFT JOIN customers c ON cn.customer_id = c.id 
    LEFT JOIN invoices i ON cn.invoice_id = i.id 
    LEFT JOIN users u ON cn.created_by = u.id
    WHERE cn.id = ?");
$stmt->execute([$id]);
$creditNote = $stmt->fetch();

if (!$creditNote) {
    setFlashMessage('error', 'Credit note not found.');
    redirect(BASE_URL . '/modules/sales/credit_notes.php');
}

// Get credit note items - JOIN with invoice_items to get item_name
$stmt = $db->prepare("SELECT cni.*, p.sku, ii.item_name, ii.quantity as original_quantity
    FROM credit_note_items cni 
    LEFT JOIN products p ON cni.product_id = p.id 
    LEFT JOIN invoice_items ii ON cni.invoice_item_id = ii.id
    WHERE cni.credit_note_id = ?");
$stmt->execute([$id]);
$items = $stmt->fetchAll();

$pageTitle = 'Credit Note ' . $creditNote['credit_note_number'];
$activeMenu = 'sales';
include __DIR__ . '/../../includes/header.php';
?>

<!-- Page Header -->
<div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-6 gap-4 no-print">
    <h1 class="text-2xl font-bold text-gray-800">Credit Note <?php echo $creditNote['credit_note_number']; ?></h1>
    <div class="flex space-x-2">
        <a href="<?php echo BASE_URL; ?>/modules/sales/credit_note_print.php?id=<?php echo $creditNote['id']; ?>" 
            target="_blank" class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-print mr-2"></i>Print
        </a>
        <?php if ($creditNote['status'] === 'draft'): ?>
        <a href="<?php echo BASE_URL; ?>/modules/sales/credit_note_edit.php?id=<?php echo $creditNote['id']; ?>" 
            class="bg-orange-500 hover:bg-orange-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-edit mr-2"></i>Edit
        </a>
        <?php endif; ?>
        <?php if ($creditNote['status'] === 'draft'): ?>
        <a href="<?php echo BASE_URL; ?>/modules/sales/credit_note_approve.php?id=<?php echo $creditNote['id']; ?>" 
            class="bg-green-500 hover:bg-green-600 text-white px-4 py-2 rounded-lg"
            onclick="return confirm('Approve this credit note?');">
            <i class="fas fa-check mr-2"></i>Approve
        </a>
        <?php endif; ?>
        <?php if ($creditNote['status'] === 'approved' && $creditNote['total_amount'] > 0): ?>
        <a href="<?php echo BASE_URL; ?>/modules/sales/credit_note_apply.php?id=<?php echo $creditNote['id']; ?>" 
            class="bg-blue-500 hover:bg-blue-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-check-circle mr-2"></i>Apply to Invoice
        </a>
        <?php endif; ?>
        <a href="<?php echo BASE_URL; ?>/modules/sales/credit_notes.php" 
            class="bg-blue-500 hover:bg-blue-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-arrow-left mr-2"></i>Back
        </a>
    </div>
</div>

<?php showFlashMessage(); ?>

<!-- Credit Note -->
<div class="bg-white rounded-xl shadow-lg p-8" id="creditNote">
    <!-- Header -->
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
        </div>
        <div class="text-right">
            <h1 class="text-4xl font-bold text-gray-300 uppercase">Credit Note</h1>
            <p class="text-xl font-semibold text-gray-700 mt-2"><?php echo $creditNote['credit_note_number']; ?></p>
            <div class="mt-4">
                <?php
                $statusColors = [
                    'draft' => 'bg-gray-100 text-gray-700 border-gray-300',
                    'approved' => 'bg-blue-100 text-blue-700 border-blue-300',
                    'applied' => 'bg-green-100 text-green-700 border-green-300'
                ];
                $statusClass = $statusColors[$creditNote['status']] ?? 'bg-gray-100 text-gray-700 border-gray-300';
                ?>
                <span class="px-4 py-2 text-sm font-medium rounded border <?php echo $statusClass; ?>">
                    <?php echo ucfirst($creditNote['status']); ?>
                </span>
            </div>
        </div>
    </div>
    
    <!-- Customer & Reference Info -->
    <div class="grid grid-cols-2 gap-8 mb-8">
        <div class="bg-gray-50 p-4 rounded-lg">
            <h3 class="text-sm font-bold text-gray-500 uppercase mb-2">Customer:</h3>
            <?php if ($creditNote['customer_name']): ?>
            <p class="font-bold text-gray-800"><?php echo $creditNote['customer_name']; ?></p>
            <p class="text-gray-600"><?php echo $creditNote['customer_email']; ?></p>
            <p class="text-gray-600"><?php echo $creditNote['customer_phone']; ?></p>
            <p class="text-gray-600"><?php echo $creditNote['customer_address']; ?></p>
            <?php else: ?>
            <p class="text-gray-600">Walk-in Customer</p>
            <?php endif; ?>
        </div>
        <div class="bg-gray-50 p-4 rounded-lg">
            <h3 class="text-sm font-bold text-gray-500 uppercase mb-2">Credit Note Details:</h3>
            <div class="grid grid-cols-2 gap-2 text-sm">
                <span class="text-gray-600">Credit Date:</span>
                <span class="font-medium"><?php echo formatDate($creditNote['credit_date']); ?></span>
                
                <?php if ($creditNote['invoice_number']): ?>
                <span class="text-gray-600">Original Invoice:</span>
                <span class="font-medium">
                    <a href="<?php echo BASE_URL; ?>/modules/sales/invoice_view.php?id=<?php echo $creditNote['invoice_id']; ?>" 
                        class="text-blue-500 hover:text-blue-700">
                        <?php echo $creditNote['invoice_number']; ?>
                    </a>
                </span>
                <?php endif; ?>
                
                <span class="text-gray-600">Reason:</span>
                <span class                <span class="font-medium"><?php echo $creditNote['reason'] ?: '-'; ?></span>
                
                <span class="text-gray-600">Created By:</span>
                <span class="font-medium"><?php echo $creditNote['created_by_name']; ?></span>
            </div>
        </div>
    </div>
    
    <!-- Items Table -->
    <div class="mb-8">
        <table class="w-full">
            <thead class="bg-gray-100">
                <tr>
                    <th class="px-4 py-3 text-left text-sm font-medium text-gray-600">Item</th>
                    <th class="px-4 py-3 text-center text-sm font-medium text-gray-600">Original Qty</th>
                    <th class="px-4 py-3 text-center text-sm font-medium text-gray-600">Return Qty</th>
                    <th class="px-4 py-3 text-right text-sm font-medium text-gray-600">Unit Price</th>
                    <th class="px-4 py-3 text-right text-sm font-medium text-gray-600">Tax</th>
                    <th class="px-4 py-3 text-right text-sm font-medium text-gray-600">Total</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
                <?php foreach ($items as $item): ?>
                <tr>
                    <td class="px-4 py-3">
                        <div class="font-medium text-gray-800"><?php echo $item['item_name'] ?: 'Unknown Item'; ?></div>
                        <?php if ($item['sku']): ?>
                        <div class="text-sm text-gray-500">SKU: <?php echo $item['sku']; ?></div>
                        <?php endif; ?>
                    </td>
                    <td class="px-4 py-3 text-center"><?php echo $item['original_quantity']; ?></td>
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
                    <span><?php echo formatCurrency($creditNote['subtotal'], $currencySymbol); ?></span>
                </div>
                <div class="flex justify-between text-gray-600">
                    <span>Tax:</span>
                    <span><?php echo formatCurrency($creditNote['tax_amount'], $currencySymbol); ?></span>
                </div>
                <div class="flex justify-between text-xl font-bold border-t pt-2">
                    <span>Total Credit:</span>
                    <span><?php echo formatCurrency($creditNote['total_amount'], $currencySymbol); ?></span>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Reason/Notes Section (using 'reason' instead of 'notes') -->
    <?php if ($creditNote['reason']): ?>
    <div class="bg-gray-50 p-4 rounded-lg mb-8">
        <h3 class="text-sm font-bold text-gray-500 uppercase mb-2">Reason:</h3>
        <p class="text-gray-600"><?php echo nl2br($creditNote['reason']); ?></p>
    </div>
    <?php endif; ?>
    
    <!-- Footer -->
    <div class="text-center text-gray-500 text-sm border-t pt-4">
        <p>Thank you for your business!</p>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>