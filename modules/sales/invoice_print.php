<?php
/**
 * IvoryPOS - Print Invoice (A4 and POS Receipt)
 */

require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$db = getDB();
$company = getCompanySettings();
$currencySymbol = $company['currency_symbol'] ?? '$';

$id = $_GET['id'] ?? 0;
$format = $_GET['format'] ?? 'a4'; // a4 or receipt

if (!$id) {
    die('Invoice not found.');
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
    die('Invoice not found.');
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
$stmt = $db->prepare("SELECT COALESCE(SUM(amount), 0) as total_paid FROM customer_payments WHERE invoice_id = ?");
$stmt->execute([$id]);
$payment = $stmt->fetch();

if ($format === 'receipt'):
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Receipt - <?php echo $invoice['invoice_number']; ?></title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            font-family: 'Courier New', monospace;
            font-size: 12px;
            line-height: 1.4;
            width: 80mm;
            padding: 5mm;
        }
        .center {
            text-align: center;
        }
        .bold {
            font-weight: bold;
        }
        .line {
            border-top: 1px dashed #000;
            margin: 5px 0;
        }
        .double-line {
            border-top: 2px solid #000;
            margin: 5px 0;
        }
        .item {
            display: flex;
            justify-content: space-between;
        }
        .item-name {
            flex: 1;
        }
        .item-qty {
            width: 30px;
            text-align: center;
        }
        .item-price {
            width: 60px;
            text-align: right;
        }
        .right {
            text-align: right;
        }
        .header {
            margin-bottom: 10px;
        }
        .header h1 {
            font-size: 16px;
            margin-bottom: 5px;
        }
        .footer {
            margin-top: 10px;
            text-align: center;
        }
        @media print {
            body {
                width: 80mm;
            }
            @page {
                size: 80mm auto;
                margin: 0;
            }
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
        <p class="bold"><?php echo $invoice['status'] === 'paid' ? 'RECEIPT' : 'INVOICE'; ?></p>
        <p><?php echo $invoice['invoice_number']; ?></p>
    </div>
    
    <div class="line"></div>
    
    <p>Date: <?php echo date('m/d/Y h:i A', strtotime($invoice['created_at'])); ?></p>
    <p>Cashier: <?php echo $invoice['created_by_name']; ?></p>
    <?php if ($invoice['customer_name']): ?>
    <p>Customer: <?php echo $invoice['customer_name']; ?></p>
    <?php endif; ?>
    
    <div class="line"></div>
    
    <?php foreach ($items as $item): ?>
    <div class="item">
        <span class="item-name"><?php echo $item['item_name']; ?></span>
    </div>
    <div class="item">
        <span><?php echo $item['quantity']; ?> x <?php echo formatCurrency($item['unit_price'], $currencySymbol); ?></span>
        <span class="right"><?php echo formatCurrency($item['total_amount'], $currencySymbol); ?></span>
    </div>
    <?php endforeach; ?>
    
    <div class="line"></div>
    
    <div class="item">
        <span>Subtotal:</span>
        <span class="right"><?php echo formatCurrency($invoice['subtotal'], $currencySymbol); ?></span>
    </div>
    <div class="item">
        <span>Tax:</span>
        <span class="right"><?php echo formatCurrency($invoice['tax_amount'], $currencySymbol); ?></span>
    </div>
    <?php if ($invoice['discount_amount'] > 0): ?>
    <div class="item">
        <span>Discount:</span>
        <span class="right">-<?php echo formatCurrency($invoice['discount_amount'], $currencySymbol); ?></span>
    </div>
    <?php endif; ?>
    
    <div class="double-line"></div>
    
    <div class="item bold">
        <span>TOTAL:</span>
        <span class="right"><?php echo formatCurrency($invoice['total_amount'], $currencySymbol); ?></span>
    </div>
    
    <?php if ($payment['total_paid'] > 0): ?>
    <div class="item">
        <span>Paid:</span>
        <span class="right"><?php echo formatCurrency($payment['total_paid'], $currencySymbol); ?></span>
    </div>
    <div class="item">
        <span>Change:</span>
        <span class="right"><?php echo formatCurrency(max(0, $payment['total_paid'] - $invoice['total_amount']), $currencySymbol); ?></span>
    </div>
    <?php endif; ?>
    
    <div class="double-line"></div>
    
    <div class="footer">
        <?php if ($company['receipt_footer']): ?>
        <p><?php echo $company['receipt_footer']; ?></p>
        <?php endif; ?>
        <p class="bold" style="margin-top: 10px;">Thank You!</p>
    </div>
</body>
</html>
<?php else: ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Invoice - <?php echo $invoice['invoice_number']; ?></title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            font-family: Arial, sans-serif;
            font-size: 14px;
            line-height: 1.6;
            color: #333;
            padding: 40px;
            max-width: 210mm;
            margin: 0 auto;
        }
        .header {
            display: flex;
            justify-content: space-between;
            margin-bottom: 40px;
        }
        .company-info h1 {
            font-size: 24px;
            margin-bottom: 10px;
        }
        .invoice-info {
            text-align: right;
        }
        .invoice-info h2 {
            font-size: 36px;
            color: #ccc;
            text-transform: uppercase;
        }
        .invoice-info .number {
            font-size: 18px;
            font-weight: bold;
        }
        .info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 40px;
            margin-bottom: 40px;
        }
        .info-box {
            background: #f5f5f5;
            padding: 20px;
            border-radius: 5px;
        }
        .info-box h3 {
            font-size: 12px;
            text-transform: uppercase;
            color: #666;
            margin-bottom: 10px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 30px;
        }
        th, td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #ddd;
        }
        th {
            background: #f5f5f5;
            font-weight: bold;
        }
        .text-right {
            text-align: right;
        }
        .text-center {
            text-align: center;
        }
        .totals {
            width: 300px;
            margin-left: auto;
        }
        .totals .row {
            display: flex;
            justify-content: space-between;
            padding: 8px 0;
        }
        .totals .total {
            font-size: 18px;
            font-weight: bold;
            border-top: 2px solid #333;
            padding-top: 10px;
            margin-top: 10px;
        }
        .status {
            display: inline-block;
            padding: 8px 16px;
            border-radius: 4px;
            font-weight: bold;
            margin-top: 10px;
        }
        .status-paid { background: #d4edda; color: #155724; }
        .status-partial { background: #fff3cd; color: #856404; }
        .status-unpaid { background: #f8d7da; color: #721c24; }
        .footer {
            margin-top: 40px;
            padding-top: 20px;
            border-top: 1px solid #ddd;
            text-align: center;
            color: #666;
        }
        @media print {
            body {
                padding: 20px;
            }
            .no-print {
                display: none;
            }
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
            <p>Email: <?php echo $company['email']; ?></p>
        </div>
        <div class="invoice-info">
            <h2>Invoice</h2>
            <p class="number"><?php echo $invoice['invoice_number']; ?></p>
            <?php
            $statusClass = 'status-' . $invoice['status'];
            ?>
            <span class="status <?php echo $statusClass; ?>">
                <?php echo ucfirst($invoice['status']); ?>
            </span>
        </div>
    </div>
    
    <div class="info-grid">
        <div class="info-box">
            <h3>Bill To:</h3>
            <?php if ($invoice['customer_name']): ?>
            <p><strong><?php echo $invoice['customer_name']; ?></strong></p>
            <p><?php echo $invoice['customer_email']; ?></p>
            <p><?php echo $invoice['customer_phone']; ?></p>
            <p><?php echo $invoice['customer_address']; ?></p>
            <p><?php echo $invoice['customer_city']; ?></p>
            <?php else: ?>
            <p>Walk-in Customer</p>
            <?php endif; ?>
        </div>
        <div class="info-box">
            <h3>Invoice Details:</h3>
            <p><strong>Invoice Date:</strong> <?php echo formatDate($invoice['invoice_date']); ?></p>
            <p><strong>Due Date:</strong> <?php echo formatDate($invoice['due_date']); ?></p>
            <p><strong>Created By:</strong> <?php echo $invoice['created_by_name']; ?></p>
        </div>
    </div>
    
    <table>
        <thead>
            <tr>
                <th>Item</th>
                <th class="text-center">Qty</th>
                <th class="text-right">Price</th>
                <th class="text-right">Tax</th>
                <th class="text-right">Total</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($items as $item): ?>
            <tr>
                <td>
                    <strong><?php echo $item['item_name']; ?></strong>
                    <?php if ($item['variant_value']): ?>
                    <br><small>Variant: <?php echo $item['variant_value']; ?></small>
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
            <span><?php echo formatCurrency($invoice['subtotal'], $currencySymbol); ?></span>
        </div>
        <div class="row">
            <span>Tax:</span>
            <span><?php echo formatCurrency($invoice['tax_amount'], $currencySymbol); ?></span>
        </div>
        <?php if ($invoice['discount_amount'] > 0): ?>
        <div class="row">
            <span>Discount:</span>
            <span>-<?php echo formatCurrency($invoice['discount_amount'], $currencySymbol); ?></span>
        </div>
        <?php endif; ?>
        <div class="row total">
            <span>Total:</span>
            <span><?php echo formatCurrency($invoice['total_amount'], $currencySymbol); ?></span>
        </div>
        <div class="row">
            <span>Paid:</span>
            <span><?php echo formatCurrency($invoice['paid_amount'], $currencySymbol); ?></span>
        </div>
        <div class="row" style="color: #c00; font-weight: bold;">
            <span>Balance Due:</span>
            <span><?php echo formatCurrency($invoice['balance_due'], $currencySymbol); ?></span>
        </div>
    </div>
    
    <?php if ($invoice['notes']): ?>
    <div style="margin-top: 30px; padding: 20px; background: #f5f5f5; border-radius: 5px;">
        <h3 style="font-size: 12px; text-transform: uppercase; color: #666; margin-bottom: 10px;">Notes:</h3>
        <p><?php echo nl2br($invoice['notes']); ?></p>
    </div>
    <?php endif; ?>
    
    <div class="footer">
        <?php if ($company['receipt_footer']): ?>
        <p><?php echo $company['receipt_footer']; ?></p>
        <?php endif; ?>
        <p style="margin-top: 10px;"><strong>Thank you for your business!</strong></p>
    </div>
</body>
</html>
<?php endif; ?>
