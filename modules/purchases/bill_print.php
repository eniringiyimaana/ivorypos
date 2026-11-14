<?php
/**
 * IvoryPOS - Print Bill
 */

require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$db = getDB();
$company = getCompanySettings();
$currencySymbol = $company['currency_symbol'] ?? '$';

$billId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if (!$billId) {
    die('Invalid bill ID');
}

// Get bill details
$billStmt = $db->prepare("
    SELECT b.*, v.name as vendor_name, v.email as vendor_email, v.phone as vendor_phone,
           v.address as vendor_address, v.city as vendor_city, v.state as vendor_state, v.zip_code as vendor_zip,
           v.tax_number, po.po_number, u.full_name as created_by_name
    FROM bills b
    LEFT JOIN vendors v ON b.vendor_id = v.id
    LEFT JOIN purchase_orders po ON b.po_id = po.id
    LEFT JOIN users u ON b.created_by = u.id
    WHERE b.id = ?
");
$billStmt->execute([$billId]);
$bill = $billStmt->fetch();

if (!$bill) {
    die('Bill not found');
}

// Get bill items
$itemsStmt = $db->prepare("
    SELECT bi.*, p.sku as product_sku, pv.sku as variant_sku, pv.variant_value
    FROM bill_items bi
    LEFT JOIN products p ON bi.product_id = p.id
    LEFT JOIN product_variants pv ON bi.variant_id = pv.id
    WHERE bi.bill_id = ?
");
$itemsStmt->execute([$billId]);
$items = $itemsStmt->fetchAll();

// Get payments
$paymentsStmt = $db->prepare("
    SELECT vp.*, pm.name as payment_method_name
    FROM vendor_payments vp
    LEFT JOIN payment_methods pm ON vp.payment_method_id = pm.id
    WHERE vp.bill_id = ?
    ORDER BY vp.payment_date DESC
");
$paymentsStmt->execute([$billId]);
$payments = $paymentsStmt->fetchAll();

$pageTitle = 'Print Bill - ' . $bill['bill_number'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $pageTitle; ?></title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            font-size: 12px;
            line-height: 1.5;
            color: #333;
            background: #fff;
            padding: 20px;
        }
        
        .container {
            max-width: 800px;
            margin: 0 auto;
            background: #fff;
            padding: 30px;
        }
        
        .header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 2px solid #333;
        }
        
        .company-info h1 {
            font-size: 24px;
            font-weight: bold;
            margin-bottom: 5px;
        }
        
        .company-info p {
            color: #666;
            margin: 2px 0;
        }
        
        .bill-info {
            text-align: right;
        }
        
        .bill-info h2 {
            font-size: 20px;
            color: #333;
            margin-bottom: 10px;
        }
        
        .bill-info table {
            width: 100%;
            text-align: right;
        }
        
        .bill-info td {
            padding: 2px 0;
        }
        
        .bill-info td:first-child {
            color: #666;
            padding-right: 10px;
        }
        
        .parties {
            display: flex;
            justify-content: space-between;
            margin-bottom: 30px;
        }
        
        .party-box {
            width: 48%;
        }
        
        .party-box h3 {
            font-size: 14px;
            text-transform: uppercase;
            color: #666;
            margin-bottom: 10px;
            padding-bottom: 5px;
            border-bottom: 1px solid #ddd;
        }
        
        .party-box p {
            margin: 3px 0;
        }
        
        .party-box .name {
            font-size: 14px;
            font-weight: bold;
            margin-bottom: 5px;
        }
        
        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 20px;
        }
        
        .items-table th {
            background: #f5f5f5;
            padding: 10px;
            text-align: left;
            font-size: 11px;
            text-transform: uppercase;
            color: #666;
            border-bottom: 2px solid #333;
        }
        
        .items-table td {
            padding: 10px;
            border-bottom: 1px solid #ddd;
        }
        
        .items-table .text-right {
            text-align: right;
        }
        
        .items-table .text-center {
            text-align: center;
        }
        
        .totals {
            width: 100%;
            margin-top: 20px;
        }
        
        .totals td {
            padding: 5px 10px;
        }
        
        .totals .label {
            text-align: right;
            width: 70%;
        }
        
        .totals .value {
            text-align: right;
            width: 30%;
            font-weight: bold;
        }
        
        .totals .grand-total {
            font-size: 16px;
            border-top: 2px solid #333;
            padding-top: 10px;
        }
        
        .totals .grand-total .value {
            color: #333;
        }
        
        .payment-info {
            margin-top: 30px;
            padding-top: 20px;
            border-top: 1px solid #ddd;
        }
        
        .payment-info h3 {
            font-size: 14px;
            margin-bottom: 15px;
        }
        
        .payment-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 11px;
        }
        
        .payment-table th {
            background: #f5f5f5;
            padding: 8px;
            text-align: left;
            border-bottom: 1px solid #ddd;
        }
        
        .payment-table td {
            padding: 8px;
            border-bottom: 1px solid #eee;
        }
        
        .status-badge {
            display: inline-block;
            padding: 5px 15px;
            border-radius: 3px;
            font-size: 12px;
            font-weight: bold;
            text-transform: uppercase;
        }
        
        .status-paid {
            background: #d4edda;
            color: #155724;
        }
        
        .status-partial {
            background: #fff3cd;
            color: #856404;
        }
        
        .status-unpaid {
            background: #f8d7da;
            color: #721c24;
        }
        
        .notes {
            margin-top: 30px;
            padding: 15px;
            background: #f9f9f9;
            border-left: 4px solid #333;
        }
        
        .notes h4 {
            font-size: 12px;
            margin-bottom: 5px;
            text-transform: uppercase;
        }
        
        .footer {
            margin-top: 40px;
            padding-top: 20px;
            border-top: 1px solid #ddd;
            text-align: center;
            color: #666;
            font-size: 11px;
        }
        
        .print-button {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 10px 20px;
            background: #333;
            color: #fff;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 14px;
        }
        
        .print-button:hover {
            background: #555;
        }
        
        @media print {
            body {
                padding: 0;
            }
            
            .container {
                padding: 0;
                max-width: 100%;
            }
            
            .print-button {
                display: none;
            }
        }
    </style>
</head>
<body>
    <button class="print-button" onclick="window.print()">
        <i class="fas fa-print"></i> Print Bill
    </button>

    <div class="container">
        <!-- Header -->
        <div class="header">
            <div class="company-info">
                <h1><?php echo htmlspecialchars($company['company_name'] ?? 'IvoryPOS Store'); ?></h1>
                <?php if ($company['address']): ?>
                <p><?php echo nl2br(htmlspecialchars($company['address'])); ?></p>
                <?php endif; ?>
                <?php if ($company['phone']): ?>
                <p>Phone: <?php echo $company['phone']; ?></p>
                <?php endif; ?>
                <?php if ($company['email']): ?>
                <p>Email: <?php echo $company['email']; ?></p>
                <?php endif; ?>
                <?php if ($company['tax_number']): ?>
                <p>Tax ID: <?php echo $company['tax_number']; ?></p>
                <?php endif; ?>
            </div>
            
            <div class="bill-info">
                <h2>BILL</h2>
                <table>
                    <tr>
                        <td>Bill Number:</td>
                        <td><?php echo $bill['bill_number']; ?></td>
                    </tr>
                    <tr>
                        <td>Date:</td>
                        <td><?php echo formatDate($bill['bill_date']); ?></td>
                    </tr>
                    <tr>
                        <td>Due Date:</td>
                        <td><?php echo $bill['due_date'] ? formatDate($bill['due_date']) : '-'; ?></td>
                    </tr>
                    <tr>
                        <td>Status:</td>
                        <td>
                            <span class="status-badge status-<?php echo $bill['status']; ?>">
                                <?php echo strtoupper($bill['status']); ?>
                            </span>
                        </td>
                    </tr>
                </table>
            </div>
        </div>

        <!-- Parties -->
        <div class="parties">
            <div class="party-box">
                <h3>Bill To</h3>
                <p class="name"><?php echo htmlspecialchars($bill['vendor_name']); ?></p>
                <?php if ($bill['vendor_address']): ?>
                <p><?php echo nl2br(htmlspecialchars($bill['vendor_address'])); ?></p>
                <?php endif; ?>
                <?php if ($bill['vendor_city'] || $bill['vendor_state']): ?>
                <p><?php echo $bill['vendor_city']; ?><?php echo ($bill['vendor_city'] && $bill['vendor_state']) ? ', ' : ''; ?><?php echo $bill['vendor_state']; ?> <?php echo $bill['vendor_zip']; ?></p>
                <?php endif; ?>
                <?php if ($bill['vendor_phone']): ?>
                <p>Phone: <?php echo $bill['vendor_phone']; ?></p>
                <?php endif; ?>
                <?php if ($bill['vendor_email']): ?>
                <p>Email: <?php echo $bill['vendor_email']; ?></p>
                <?php endif; ?>
                <?php if ($bill['vendor_tax_number']): ?>
                <p>Tax ID: <?php echo $bill['vendor_tax_number']; ?></p>
                <?php endif; ?>
            </div>
            
            <div class="party-box">
                <h3>Reference</h3>
                <?php if ($bill['po_number']): ?>
                <p><strong>PO Number:</strong> <?php echo $bill['po_number']; ?></p>
                <?php endif; ?>
                <p><strong>Created By:</strong> <?php echo $bill['created_by_name']; ?></p>
                <p><strong>Created:</strong> <?php echo formatDate($bill['created_at'], true); ?></p>
            </div>
        </div>

        <!-- Items -->
        <table class="items-table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Item Description</th>
                    <th class="text-center">Qty</th>
                    <th class="text-right">Unit Price</th>
                    <th class="text-right">Tax</th>
                    <th class="text-right">Total</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $index => $item): ?>
                <tr>
                    <td><?php echo $index + 1; ?></td>
                    <td>
                        <strong><?php echo htmlspecialchars($item['item_name']); ?></strong>
                        <?php if ($item['description']): ?>
                        <br><small><?php echo htmlspecialchars($item['description']); ?></small>
                        <?php endif; ?>
                        <?php if ($item['variant_value']): ?>
                        <br><small>Variant: <?php echo $item['variant_value']; ?></small>
                        <?php endif; ?>
                    </td>
                    <td class="text-center"><?php echo number_format($item['quantity'], 2); ?></td>
                    <td class="text-right"><?php echo formatCurrency($item['unit_price'], $currencySymbol); ?></td>
                    <td class="text-right"><?php echo formatCurrency($item['tax_amount'], $currencySymbol); ?></td>
                    <td class="text-right"><?php echo formatCurrency($item['total_amount'], $currencySymbol); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <!-- Totals -->
        <table class="totals">
            <tr>
                <td class="label">Subtotal:</td>
                <td class="value"><?php echo formatCurrency($bill['subtotal'], $currencySymbol); ?></td>
            </tr>
            <tr>
                <td class="label">Tax:</td>
                <td class="value"><?php echo formatCurrency($bill['tax_amount'], $currencySymbol); ?></td>
            </tr>
            <?php if ($bill['discount_amount'] > 0): ?>
            <tr>
                <td class="label">Discount:</td>
                <td class="value" style="color: #dc3545;">-<?php echo formatCurrency($bill['discount_amount'], $currencySymbol); ?></td>
            </tr>
            <?php endif; ?>
            <tr class="grand-total">
                <td class="label">TOTAL:</td>
                <td class="value"><?php echo formatCurrency($bill['total_amount'], $currencySymbol); ?></td>
            </tr>
            <tr>
                <td class="label">Paid:</td>
                <td class="value" style="color: #28a745;"><?php echo formatCurrency($bill['paid_amount'], $currencySymbol); ?></td>
            </tr>
            <tr>
                <td class="label">Balance Due:</td>
                <td class="value" style="color: #dc3545;"><?php echo formatCurrency($bill['balance_due'], $currencySymbol); ?></td>
            </tr>
        </table>

        <!-- Payment History -->
        <?php if (!empty($payments)): ?>
        <div class="payment-info">
            <h3>Payment History</h3>
            <table class="payment-table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Reference</th>
                        <th>Method</th>
                        <th>Amount</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($payments as $payment): ?>
                    <tr>
                        <td><?php echo formatDate($payment['payment_date']); ?></td>
                        <td><?php echo $payment['payment_number']; ?><?php echo $payment['reference_number'] ? ' / ' . $payment['reference_number'] : ''; ?></td>
                        <td><?php echo $payment['payment_method_name'] ?? 'N/A'; ?></td>
                        <td><?php echo formatCurrency($payment['amount'], $currencySymbol); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>

        <!-- Notes -->
        <?php if ($bill['notes']): ?>
        <div class="notes">
            <h4>Notes</h4>
            <p><?php echo nl2br(htmlspecialchars($bill['notes'])); ?></p>
        </div>
        <?php endif; ?>

        <!-- Footer -->
        <div class="footer">
            <p>Thank you for your business!</p>
            <p><?php echo htmlspecialchars($company['company_name'] ?? 'IvoryPOS Store'); ?> | 
               <?php echo $company['phone'] ?? ''; ?> | 
               <?php echo $company['email'] ?? ''; ?></p>
        </div>
    </div>

    <script>
        // Auto-print on load
        window.onload = function() {
            setTimeout(function() {
                window.print();
            }, 500);
        };
    </script>
</body>
</html>