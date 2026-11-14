<?php
/**
 * IvoryPOS - Print Credit Note
 */

require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$db = getDB();
$company = getCompanySettings();
$currencySymbol = $company['currency_symbol'] ?? '$';

$id = $_GET['id'] ?? 0;
$format = $_GET['format'] ?? 'a4';

if (!$id) {
    die('Credit note not found.');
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
    die('Credit note not found.');
}

// Get credit note items
$stmt = $db->prepare("SELECT cni.*, p.sku 
    FROM credit_note_items cni 
    LEFT JOIN products p ON cni.product_id = p.id 
    WHERE cni.credit_note_id = ?");
$stmt->execute([$id]);
$items = $stmt->fetchAll();

if ($format === 'receipt'):
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Credit Note - <?php echo $creditNote['credit_note_number']; ?></title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Courier New', monospace;
            font-size: 12px;
            line-height: 1.4;
            width: 80mm;
            padding: 5mm;
        }
        .center { text-align: center; }
        .bold { font-weight: bold; }
        .line { border-top: 1px dashed #000; margin: 5px 0; }
        .double-line { border-top: 2px solid #000; margin: 5px 0; }
        .item { display: flex; justify-content: space-between; }
        .right { text-align: right; }
        .header { margin-bottom: 10px; }
        .header h1 { font-size: 16px; margin-bottom: 5px; }
        @media print {
            body { width: 80mm; }
            @page { size: 80mm auto; margin: 0; }
        }
    </style>
</head>
<body onload="window.print(); setTimeout(function(){ window.close(); }, 500);">
    <div class="header center">
        <h1 class="bold"><?php echo $company['company_name']; ?></h1>
        <p><?php echo $company['address']; ?></p>
        <p><?php echo $company['city']; ?>, <?php echo $company['state']; ?></p>
        <p>Tel: <?php echo $company['phone']; ?></p>
    </div>
    
    <div class="line"></div>
    
    <div class="center">
        <p class="bold">CREDIT NOTE</p>
        <p><?php echo $creditNote['credit_note_number']; ?></p>
    </div>
    
    <div class="line"></div>
    
    <p>Date: <?php echo date('m/d/Y', strtotime($creditNote['credit_date'])); ?></p>
    <p>Ref: <?php echo $creditNote['invoice_number'] ?: 'N/A'; ?></p>
    <?php if ($creditNote['customer_name']): ?>
    <p>Customer: <?php echo $creditNote['customer_name']; ?></p>
    <?php endif; ?>
    
    <div class="line"></div>
    
    <?php foreach ($items as $item): ?>
    <div class="item">
        <span><?php echo $item['item_name']; ?></span>
    </div>
    <div class="item">
        <span><?php echo $item['quantity']; ?> x <?php echo formatCurrency($item['unit_price'], $currencySymbol); ?></span>
        <span class="right"><?php echo formatCurrency($item['total_amount'], $currencySymbol); ?></span>
    </div>
    <?php endforeach; ?>
    
    <div class="line"></div>
    
    <div class="item">
        <span>Subtotal:</span>
        <span class="right"><?php echo formatCurrency($creditNote['subtotal'], $currencySymbol); ?></span>
    </div>
    <div class="item">
        <span>Tax:</span>
        <span class="right"><?php echo formatCurrency($creditNote['tax_amount'], $currencySymbol); ?></span>
    </div>
    
    <div class="double-line"></div>
    
    <div class="item bold">
        <span>TOTAL CREDIT:</span>
        <span class="right"><?php echo formatCurrency($creditNote['total_amount'], $currencySymbol); ?></span>
    </div>
    
    <div class="double-line"></div>
    
    <div class="footer center" style="margin-top: 10px;">
        <p class="bold">Thank You!</p>
        <?php if ($creditNote['reason']): ?>
        <p>Reason: <?php echo $creditNote['reason']; ?></p>
        <?php endif; ?>
    </div>
</body>
</html>
<?php else: ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Credit Note - <?php echo $creditNote['credit_note_number']; ?></title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: Arial, sans-serif;
            font-size: 14px;
            line-height: 1.6;
            color: #333;
            padding: 40px;
            max-width: 210mm;
            margin: 0 auto;
        }
        .header { display: flex; justify-content: space-between; margin-bottom: 40px; }
        .company-info h1 { font-size: 24px; margin-bottom: 10px; }
        .credit-note-info { text-align: right; }
        .credit-note-info h2 { font-size: 36px; color: #ccc; text-transform: uppercase; }
        .info-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 40px; margin-bottom: 40px; }
        .info-box { background: #f5f5f5; padding: 20px; border-radius: 5px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 30px; }
        th, td { padding: 12px; text-align: left; border-bottom: 1px solid #ddd; }
        th { background: #f5f5f5; font-weight: bold; }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .totals { width: 300px; margin-left: auto; }
        .totals .row { display: flex; justify-content: space-between; padding: 8px 0; }
        .totals .total { font-size: 18px; font-weight: bold; border-top: 2px solid #333; padding-top: 10px; margin-top: 10px; }
        .status { display: inline-block; padding: 8px 16px; border-radius: 4px; font-weight: bold; margin-top: 10px; }
        .status-draft { background: #f5f5f5; color: #666; }
        .status-approved { background: #d4edda; color: #155724; }
        .status-applied { background: #d1ecf1; color: #0c5460; }
        @media print {
            body { padding: 20px; }
            .no-print { display: none; }
        }
    </style>
</head>
<body onload="window.print();">
    <div class="header">
        <div class="company-info">
            <?php if ($company['company_logo']): ?>
            <img src="<?php echo UPLOAD_URL . 'company/' . $company['company_logo']; ?>" 
                alt="Logo" style="max-height: 60px; margin-bottom: 10px;">
            <?php endif; ?>
            <h1><?php echo $company['company_name']; ?></h1>
            <p><?php echo nl2br($company['address']); ?></p>
            <p><?php echo $company['city']; ?>, <?php echo $company['state']; ?> <?php echo $company['zip_code']; ?></p>
            <p>Phone: <?php echo $company['phone']; ?></p>
        </div>
        <div class="credit-note-info">
            <h2>Credit Note</h2>
            <p style="font-size: 18px; font-weight: bold;"><?php echo $creditNote['credit_note_number']; ?></p>
            <?php
            $statusClass = 'status-' . $creditNote['status'];
            ?>
            <span class="status <?php echo $statusClass; ?>">
                <?php echo ucfirst($creditNote['status']); ?>
            </span>
        </div>
    </div>
    
    <div class="info-grid">
        <div class="info-box">
            <h3 style="font-size: 12px; text-transform: uppercase; color: #666; margin-bottom: 10px;">Customer:</h3>
            <?php if ($creditNote['customer_name']): ?>
            <p><strong><?php echo $creditNote['customer_name']; ?></strong></p>
            <p><?php echo $creditNote['customer_email']; ?></p>
            <p><?php echo $creditNote['customer_phone']; ?></p>
            <p><?php echo $creditNote['customer_address']; ?></p>
            <?php else: ?>
            <p>Walk-in Customer</p>
            <?php endif; ?>
        </div>
        <div class="info-box">
            <h3 style="font-size: 12px; text-transform: uppercase; color: #666; margin-bottom: 10px;">Details:</h3>
            <p><strong>Credit Date:</strong> <?php echo formatDate($creditNote['credit_date']); ?></p>
            <?php if ($creditNote['invoice_number']): ?>
            <p><strong>Original Invoice:</strong> <?php echo $creditNote['invoice_number']; ?></p>
            <?php endif; ?>
            <?php if ($creditNote['reason']): ?>
            <p><strong>Reason:</strong> <?php echo $creditNote['reason']; ?></p>
            <?php endif; ?>
            <p><strong>Created By:</strong> <?php echo $creditNote['created_by_name']; ?></p>
        </div>
    </div>
    
    <table>
        <thead>
            <tr>
                <th>Item</th>
                <th class="text-center">Return Qty</th>
                <th class="text-right">Unit Price</th>
                <th class="text-right">Tax</th>
                <th class="text-right">Total</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($items as $item): ?>
            <tr>
                <td>
                    <strong><?php echo $item['item_name']; ?></strong>
                    <?php if ($item['sku']): ?>
                    <br><small>SKU: <?php echo $item['sku']; ?></small>
                    <?php endif; ?>
                </td>
                <td class="text-center"><?php echo $item['quantity']; ?></td>
                <td class="text-right"><?php echo formatCurrency($item['unit_price'], $currencySymbol); ?></td>
                <td class="text-right"><?php echo formatCurrency($item['tax_amount'], $currencySymbol); ?></td>
                <td class="text-right"><?php echo formatCurrency($item['total_amount'], $currencySymbol); ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    
    <div class="totals">
        <div class="row">
            <span>Subtotal:</span>
            <span><?php echo formatCurrency($creditNote['subtotal'], $currencySymbol); ?></span>
        </div>
        <div class="row">
            <span>Tax:</span>
            <span><?php echo formatCurrency($creditNote['tax_amount'], $currencySymbol); ?></span>
        </div>
        <div class="row total">
            <span>Total Credit:</span>
            <span><?php echo formatCurrency($creditNote['total_amount'], $currencySymbol); ?></span>
        </div>
    </div>
    
    <?php if ($creditNote['notes']): ?>
    <div style="margin-top: 30px; padding: 20px; background: #f5f5f5; border-radius: 5px;">
        <h3 style="font-size: 12px; text-transform: uppercase; color: #666; margin-bottom: 10px;">Notes:</h3>
        <p><?php echo nl2br($creditNote['notes']); ?></p>
    </div>
    <?php endif; ?>
    
    <div style="margin-top: 40px; padding-top: 20px; border-top: 1px solid #ddd; text-align: center; color: #666;">
        <p><strong>Thank you for your business!</strong></p>
    </div>
</body>
</html>
<?php endif; ?>