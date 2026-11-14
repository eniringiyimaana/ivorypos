<?php
/**
 * IvoryPOS - Export Invoice to PDF
 * 
 * This is a simple HTML-to-PDF approach using output buffering
 * For production, consider using a library like TCPDF or mPDF
 */

require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$db = getDB();
$company = getCompanySettings();
$currencySymbol = $company['currency_symbol'] ?? '$';

$id = $_GET['id'] ?? 0;

if (!$id) {
    setFlashMessage('error', 'Invoice not found.');
    redirect(BASE_URL . '/modules/sales/invoices.php');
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
    setFlashMessage('error', 'Invoice not found.');
    redirect(BASE_URL . '/modules/sales/invoices.php');
}

// Get invoice items
$stmt = $db->prepare("SELECT ii.*, p.sku, pv.variant_value 
    FROM invoice_items ii 
    LEFT JOIN products p ON ii.product_id = p.id 
    LEFT JOIN product_variants pv ON ii.variant_id = pv.id 
    WHERE ii.invoice_id = ?");
$stmt->execute([$id]);
$items = $stmt->fetchAll();

// Set headers for PDF download
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $invoice['invoice_number'] . '.pdf"');

// Generate PDF content using a simple approach
// Note: This uses a basic method. For better PDF generation, install TCPDF or similar library
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title><?php echo $invoice['invoice_number']; ?></title>
    <style>
        body { font-family: Arial, sans-serif; font-size: 12px; }
        .header { display: flex; justify-content: space-between; margin-bottom: 30px; }
        table { width: 100%; border-collapse: collapse; margin: 20px 0; }
        th, td { padding: 8px; border-bottom: 1px solid #ddd; text-align: left; }
        th { background: #f5f5f5; }
        .text-right { text-align: right; }
        .totals { width: 250px; margin-left: auto; }
        .totals div { display: flex; justify-content: space-between; padding: 5px 0; }
        .total { font-weight: bold; border-top: 2px solid #333; margin-top: 10px; padding-top: 10px; }
    </style>
</head>
<body>
    <div class="header">
        <div>
            <h1><?php echo $company['company_name']; ?></h1>
            <p><?php echo nl2br($company['address']); ?></p>
            <p><?php echo $company['city']; ?>, <?php echo $company['state']; ?> <?php echo $company['zip_code']; ?></p>
            <p>Phone: <?php echo $company['phone']; ?></p>
        </div>
        <div style="text-align: right;">
            <h2 style="color: #999;">INVOICE</h2>
            <p style="font-size: 16px; font-weight: bold;"><?php echo $invoice['invoice_number']; ?></p>
            <p>Status: <?php echo ucfirst($invoice['status']); ?></p>
        </div>
    </div>
    
    <div style="display: flex; justify-content: space-between; margin-bottom: 30px;">
        <div>
            <h3>Bill To:</h3>
            <p><strong><?php echo $invoice['customer_name'] ?: 'Walk-in Customer'; ?></strong></p>
            <p><?php echo $invoice['customer_email']; ?></p>
            <p><?php echo $invoice['customer_phone']; ?></p>
        </div>
        <div>
            <p><strong>Invoice Date:</strong> <?php echo formatDate($invoice['invoice_date']); ?></p>
            <p><strong>Due Date:</strong> <?php echo formatDate($invoice['due_date']); ?></p>
        </div>
    </div>
    
    <table>
        <thead>
            <tr>
                <th>Item</th>
                <th>Qty</th>
                <th class="text-right">Price</th>
                <th class="text-right">Total</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($items as $item): ?>
            <tr>
                <td><?php echo $item['item_name']; ?></td>
                <td><?php echo $item['quantity']; ?></td>
                <td class="text-right"><?php echo formatCurrency($item['unit_price'], $currencySymbol); ?></td>
                <td class="text-right"><?php echo formatCurrency($item['total_amount'], $currencySymbol); ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    
    <div class="totals">
        <div><span>Subtotal:</span><span><?php echo formatCurrency($invoice['subtotal'], $currencySymbol); ?></span></div>
        <div><span>Tax:</span><span><?php echo formatCurrency($invoice['tax_amount'], $currencySymbol); ?></span></div>
        <?php if ($invoice['discount_amount'] > 0): ?>
        <div><span>Discount:</span><span>-<?php echo formatCurrency($invoice['discount_amount'], $currencySymbol); ?></span></div>
        <?php endif; ?>
        <div class="total"><span>Total:</span><span><?php echo formatCurrency($invoice['total_amount'], $currencySymbol); ?></span></div>
    </div>
</body>
</html>
