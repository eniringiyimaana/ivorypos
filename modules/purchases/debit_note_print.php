<?php
/**
 * IvoryPOS - Print Debit Note
 */

require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$db = getDB();
$company = getCompanySettings();
$currencySymbol = $company['currency_symbol'] ?? '$';

$noteId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if (!$noteId) {
    die('Invalid debit note ID');
}

// Get debit note details
$noteStmt = $db->prepare("
    SELECT dn.*, v.name as vendor_name, v.email as vendor_email, v.phone as vendor_phone,
           v.address as vendor_address, v.city as vendor_city, v.state as vendor_state, v.zip_code as vendor_zip,
           v.tax_number, b.bill_number, u.full_name as created_by_name
    FROM debit_notes dn
    LEFT JOIN vendors v ON dn.vendor_id = v.id
    LEFT JOIN bills b ON dn.bill_id = b.id
    LEFT JOIN users u ON dn.created_by = u.id
    WHERE dn.id = ?
");
$noteStmt->execute([$noteId]);
$note = $noteStmt->fetch();

if (!$note) {
    die('Debit note not found');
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

$pageTitle = 'Print Debit Note - ' . $note['debit_note_number'];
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
        
        .note-info {
            text-align: right;
        }
        
        .note-info h2 {
            font-size: 20px;
            color: #333;
            margin-bottom: 10px;
        }
        
        .note-info table {
            width: 100%;
            text-align: right;
        }
        
        .note-info td {
            padding: 2px 0;
        }
        
        .note-info td:first-child {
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
        
        .reason-box {
            margin-top: 30px;
            padding: 15px;
            background: #f9f9f9;
            border-left: 4px solid #333;
        }
        
        .reason-box h4 {
            font-size: 12px;
            margin-bottom: 5px;
            text-transform: uppercase;
        }
        
        .reference-box {
            margin-top: 20px;
            padding: 15px;
            background: #f0f8ff;
            border: 1px solid #ddd;
        }
        
        .reference-box h4 {
            font-size: 12px;
            margin-bottom: 10px;
            text-transform: uppercase;
            color: #666;
        }
        
        .status-badge {
            display: inline-block;
            padding: 5px 15px;
            border-radius: 3px;
            font-size: 12px;
            font-weight: bold;
            text-transform: uppercase;
        }
        
        .status-draft {
            background: #f5f5f5;
            color: #666;
        }
        
        .status-approved {
            background: #fff3cd;
            color: #856404;
        }
        
        .status-applied {
            background: #d4edda;
            color: #155724;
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
        <i class="fas fa-print"></i> Print Debit Note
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
            
            <div class="note-info">
                <h2>DEBIT NOTE</h2>
                <table>
                    <tr>
                        <td>DN Number:</td>
                        <td><?php echo $note['debit_note_number']; ?></td>
                    </tr>
                    <tr>
                        <td>Date:</td>
                        <td><?php echo formatDate($note['debit_date']); ?></td>
                    </tr>
                    <tr>
                        <td>Status:</td>
                        <td>
                            <span class="status-badge status-<?php echo $note['status']; ?>">
                                <?php echo strtoupper($note['status']); ?>
                            </span>
                        </td>
                    </tr>
                </table>
            </div>
        </div>

        <!-- Parties -->
        <div class="parties">
            <div class="party-box">
                <h3>Vendor</h3>
                <p class="name"><?php echo htmlspecialchars($note['vendor_name']); ?></p>
                <?php if ($note['vendor_address']): ?>
                <p><?php echo nl2br(htmlspecialchars($note['vendor_address'])); ?></p>
                <?php endif; ?>
                <?php if ($note['vendor_city'] || $note['vendor_state']): ?>
                <p><?php echo $note['vendor_city']; ?><?php echo ($note['vendor_city'] && $note['vendor_state']) ? ', ' : ''; ?><?php echo $note['vendor_state']; ?> <?php echo $note['vendor_zip']; ?></p>
                <?php endif; ?>
                <?php if ($note['vendor_phone']): ?>
                <p>Phone: <?php echo $note['vendor_phone']; ?></p>
                <?php endif; ?>
                <?php if ($note['vendor_email']): ?>
                <p>Email: <?php echo $note['vendor_email']; ?></p>
                <?php endif; ?>
                <?php if ($note['tax_number']): ?>
                <p>Tax ID: <?php echo $note['tax_number']; ?></p>
                <?php endif; ?>
            </div>
            
            <div class="party-box">
                <h3>Reference</h3>
                <p><strong>Bill Number:</strong> <?php echo $note['bill_number']; ?></p>
                <p><strong>Created By:</strong> <?php echo $note['created_by_name']; ?></p>
                <p><strong>Created:</strong> <?php echo formatDate($note['created_at'], true); ?></p>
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
                <td class="value"><?php echo formatCurrency($note['subtotal'], $currencySymbol); ?></td>
            </tr>
            <tr>
                <td class="label">Tax:</td>
                <td class="value"><?php echo formatCurrency($note['tax_amount'], $currencySymbol); ?></td>
            </tr>
            <tr class="grand-total">
                <td class="label">TOTAL:</td>
                <td class="value"><?php echo formatCurrency($note['total_amount'], $currencySymbol); ?></td>
            </tr>
        </table>

        <!-- Reason -->
        <?php if ($note['reason']): ?>
        <div class="reason-box">
            <h4>Reason for Debit Note</h4>
            <p><?php echo nl2br(htmlspecialchars($note['reason'])); ?></p>
        </div>
        <?php endif; ?>

        <!-- Reference Box -->
        <div class="reference-box">
            <h4>Important Notice</h4>
            <p>This debit note <?php echo $note['status'] === 'applied' ? 'has been applied' : 'is pending'; ?> 
            against Bill #<?php echo $note['bill_number']; ?>.</p>
            <?php if ($note['status'] === 'applied'): ?>
            <p>The bill balance has been reduced by <?php echo formatCurrency($note['total_amount'], $currencySymbol); ?>.</p>
            <?php endif; ?>
        </div>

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