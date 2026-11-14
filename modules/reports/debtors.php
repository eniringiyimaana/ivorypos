<?php
/**
 * IvoryPOS - Debtors Management with Transaction History
 * Track existing debtors with detailed transaction line items
 */

require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$db = getDB();
$company = getCompanySettings();
$currencySymbol = $company['currency_symbol'] ?? '$';

// ============================================
// DOWNLOAD IMPORT TEMPLATE
// ============================================
if (isset($_GET['action']) && $_GET['action'] === 'download_template') {
    header('Content-Type: application/vnd.ms-excel');
    header('Content-Disposition: attachment; filename="debtor_transactions_template.csv"');
    
    echo "Debtor Name,Date,Item Code,Item Name,Quantity,Unit Price,Notes\n";
    echo "John Doe,2026-02-26,2654403,Filter,1,20000,\n";
    echo "John Doe,2026-02-26,A/C337,AC Filter,1,50000,\n";
    echo "Jane Smith,2026-02-27,2654407,Fuel Filter,1,40000,\n";
    exit;
}

// ============================================
// ADD TRANSACTION (Single Entry)
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_transaction'])) {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlashMessage('error', 'Invalid request.');
        redirect(BASE_URL . '/modules/reports/debtors.php');
    }
    
    $debtorId = (int)$_POST['debtor_id'];
    $transactionDate = $_POST['transaction_date'];
    $notes = cleanInput($_POST['transaction_notes'] ?? '');
    $items = $_POST['items'] ?? [];
    
    if (empty($debtorId)) {
        setFlashMessage('error', 'Please select a debtor.');
        redirect(BASE_URL . '/modules/reports/debtors.php');
    }
    
    if (empty($transactionDate)) {
        setFlashMessage('error', 'Please select a transaction date.');
        redirect(BASE_URL . '/modules/reports/debtors.php');
    }
    
    if (empty($items) || count($items) < 1) {
        setFlashMessage('error', 'Please add at least one item to the transaction.');
        redirect(BASE_URL . '/modules/reports/debtors.php');
    }
    
    try {
        $db->beginTransaction();
        
        $subTotal = 0;
        $validItems = [];
        
        foreach ($items as $item) {
            $itemCode = cleanInput($item['item_code'] ?? '');
            $itemName = cleanInput($item['item_name'] ?? '');
            $quantity = intval($item['quantity'] ?? 1);
            $unitPrice = floatval($item['unit_price'] ?? 0);
            $itemNotes = cleanInput($item['item_notes'] ?? '');
            
            if (empty($itemName) || $unitPrice <= 0) {
                continue;
            }
            
            $total = $quantity * $unitPrice;
            $subTotal += $total;
            
            $validItems[] = [
                'item_code' => $itemCode,
                'item_name' => $itemName,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'total' => $total,
                'notes' => $itemNotes
            ];
        }
        
        if (empty($validItems)) {
            throw new Exception('No valid items to save.');
        }
        
        $transStmt = $db->query("SELECT MAX(CAST(SUBSTRING(transaction_number, 4) AS UNSIGNED)) as max_num 
            FROM debtor_transactions WHERE transaction_number LIKE 'TR-%'");
        $maxTransNum = $transStmt->fetchColumn() ?: 0;
        $transNumber = 'TR-' . str_pad($maxTransNum + 1, 4, '0', STR_PAD_LEFT);
        
        $stmt = $db->prepare("INSERT INTO debtor_transactions 
            (transaction_number, debtor_id, transaction_date, sub_total, total_amount, balance_due, status, notes, created_by) 
            VALUES (?, ?, ?, ?, ?, ?, 'pending', ?, ?)");
        $stmt->execute([
            $transNumber, $debtorId, $transactionDate, 
            $subTotal, $subTotal, $subTotal, $notes, $_SESSION['user_id']
        ]);
        $transId = $db->lastInsertId();
        
        foreach ($validItems as $item) {
            $stmt = $db->prepare("INSERT INTO debtor_transaction_items 
                (transaction_id, item_code, item_name, quantity, unit_price, total_price, notes) 
                VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([
                $transId, $item['item_code'], $item['item_name'], 
                $item['quantity'], $item['unit_price'], $item['total'], $item['notes']
            ]);
        }
        
        $stmt = $db->prepare("UPDATE debtors 
            SET total_debt = total_debt + ?, balance_due = balance_due + ? 
            WHERE id = ?");
        $stmt->execute([$subTotal, $subTotal, $debtorId]);
        
        $db->commit();
        setFlashMessage('success', "Transaction <strong>$transNumber</strong> added successfully with " . count($validItems) . " items.");
    } catch (Exception $e) {
        if (isset($db) && $db->inTransaction()) {
            $db->rollBack();
        }
        setFlashMessage('error', 'Error adding transaction: ' . $e->getMessage());
    }
    redirect(BASE_URL . '/modules/reports/debtors.php');
}

// ============================================
// CONVERT DATE FUNCTION
// ============================================
function convertDateToMySQL($date) {
    $date = trim($date);
    if (empty($date)) return null;
    
    // If already in YYYY-MM-DD format
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return $date;
    }
    
    // Handle MM/DD/YYYY or M/D/YYYY
    if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', $date, $matches)) {
        $month = str_pad($matches[1], 2, '0', STR_PAD_LEFT);
        $day = str_pad($matches[2], 2, '0', STR_PAD_LEFT);
        $year = $matches[3];
        return $year . '-' . $month . '-' . $day;
    }
    
    // Handle DD/MM/YYYY (swap month and day)
    if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', $date, $matches)) {
        // If day > 12, it's DD/MM/YYYY, swap them
        if ($matches[1] > 12) {
            $day = str_pad($matches[1], 2, '0', STR_PAD_LEFT);
            $month = str_pad($matches[2], 2, '0', STR_PAD_LEFT);
            $year = $matches[3];
            return $year . '-' . $month . '-' . $day;
        }
    }
    
    return $date;
}

// ============================================
// DETECT CSV DELIMITER
// ============================================
function detectDelimiter($content) {
    $firstLine = strtok($content, "\n");
    if ($firstLine === false) return ',';
    
    $delimiters = [',', ';', "\t", '|'];
    $counts = [];
    
    foreach ($delimiters as $delimiter) {
        $counts[$delimiter] = substr_count($firstLine, $delimiter);
    }
    
    $maxCount = max($counts);
    if ($maxCount > 0) {
        return array_search($maxCount, $counts);
    }
    
    return ',';
}

// ============================================
// READ CSV FILE
// ============================================
// ============================================
// READ CSV FILE
// ============================================
function readCSVFile($filePath) {
    $data = [];
    $content = file_get_contents($filePath);
    
    if ($content === false) {
        throw new Exception('Could not read file.');
    }
    
    // Remove BOM if present
    if (substr($content, 0, 3) === "\xEF\xBB\xBF") {
        $content = substr($content, 3);
    }
    
    // Remove any carriage returns
    $content = str_replace("\r\n", "\n", $content);
    $content = str_replace("\r", "\n", $content);
    
    $delimiter = detectDelimiter($content);
    $lines = explode("\n", trim($content));
    
    foreach ($lines as $line) {
        $line = trim($line);
        if (empty($line)) continue;
        
        // Skip lines that are all commas (empty rows)
        if (preg_match('/^[,]+$/', $line)) continue;
        
        // Use @ to suppress deprecation warnings
        $row = @str_getcsv($line, $delimiter);
        if ($row === false) continue;
        
        // Skip empty rows
        $filtered = array_filter($row, function($val) {
            return trim($val) !== '';
        });
        if (empty($filtered)) continue;
        
        $data[] = $row;
    }
    
    if (empty($data)) {
        throw new Exception('No data found in the file.');
    }
    
    return $data;
}

// ============================================
// IMPORT TRANSACTIONS
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['import_transactions'])) {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlashMessage('error', 'Invalid request.');
        redirect(BASE_URL . '/modules/reports/debtors.php');
    }
    
    if (!isset($_FILES['import_file']) || $_FILES['import_file']['error'] !== UPLOAD_ERR_OK) {
        setFlashMessage('error', 'Please select a valid file to upload.');
        redirect(BASE_URL . '/modules/reports/debtors.php');
    }
    
    $file = $_FILES['import_file'];
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    
    if (!in_array($ext, ['csv', 'txt'])) {
        setFlashMessage('error', 'Please use CSV format. Save your Excel file as CSV first.');
        redirect(BASE_URL . '/modules/reports/debtors.php');
    }
    
    try {
        $db->beginTransaction();
        
        $data = readCSVFile($file['tmp_name']);
        
        if (count($data) < 2) {
            throw new Exception('File must contain a header row and at least one data row.');
        }
        
        // Get headers from first row
        $headers = array_map('trim', $data[0]);
        
        // Map headers
        $headerMap = [];
        $expectedHeaders = ['Debtor Name', 'Date', 'Item Code', 'Item Name', 'Quantity', 'Unit Price', 'Notes'];
        
        foreach ($headers as $index => $header) {
            $cleanHeader = trim($header);
            foreach ($expectedHeaders as $expected) {
                if (strcasecmp($cleanHeader, $expected) === 0) {
                    $headerMap[$expected] = $index;
                    break;
                }
            }
        }
        
        // Validate required fields
        if (!isset($headerMap['Debtor Name']) || !isset($headerMap['Date']) || 
            !isset($headerMap['Item Name']) || !isset($headerMap['Unit Price'])) {
            throw new Exception('Required columns missing: Debtor Name, Date, Item Name, Unit Price');
        }
        
        $transactionData = [];
        $errors = [];
        $imported = 0;
        
        // Process each row (skip header)
        for ($i = 1; $i < count($data); $i++) {
            $row = $data[$i];
            
            // Skip if row is empty
            if (empty(array_filter($row))) continue;
            
            // Pad row to match header count
            while (count($row) < count($headers)) {
                $row[] = '';
            }
            
            $debtorName = trim($row[$headerMap['Debtor Name']] ?? '');
            $date = trim($row[$headerMap['Date']] ?? '');
            $itemCode = isset($headerMap['Item Code']) ? trim($row[$headerMap['Item Code']] ?? '') : '';
            $itemName = trim($row[$headerMap['Item Name']] ?? '');
            $quantity = isset($headerMap['Quantity']) ? intval($row[$headerMap['Quantity']] ?? 1) : 1;
            $unitPrice = floatval(str_replace(['$', ','], '', trim($row[$headerMap['Unit Price']] ?? '0')));
            $notes = isset($headerMap['Notes']) ? trim($row[$headerMap['Notes']] ?? '') : '';
            
            // Skip if missing required data
            if (empty($debtorName) || empty($date) || empty($itemName) || $unitPrice <= 0) {
                $errors[] = "Row " . ($i + 1) . ": Missing required data";
                continue;
            }
            
            // Convert date format
            $date = convertDateToMySQL($date);
            if ($date === null) {
                $errors[] = "Row " . ($i + 1) . ": Invalid date format";
                continue;
            }
            
            // Get or create debtor
            $stmt = $db->prepare("SELECT id FROM debtors WHERE name = ? AND is_deleted = 0");
            $stmt->execute([$debtorName]);
            $debtor = $stmt->fetch();
            
            if (!$debtor) {
                $codeStmt = $db->query("SELECT MAX(CAST(SUBSTRING(debtor_code, 4) AS UNSIGNED)) as max_num 
                    FROM debtors WHERE debtor_code LIKE 'DR-%'");
                $maxNum = $codeStmt->fetchColumn() ?: 0;
                $debtorCode = 'DR-' . str_pad($maxNum + 1, 4, '0', STR_PAD_LEFT);
                
                $stmt = $db->prepare("INSERT INTO debtors (debtor_code, name, created_by) VALUES (?, ?, ?)");
                $stmt->execute([$debtorCode, $debtorName, $_SESSION['user_id']]);
                $debtorId = $db->lastInsertId();
            } else {
                $debtorId = $debtor['id'];
            }
            
            // Group by debtor and date
            $key = $debtorId . '_' . $date;
            if (!isset($transactionData[$key])) {
                $transactionData[$key] = [
                    'debtor_id' => $debtorId,
                    'date' => $date,
                    'items' => [],
                    'total' => 0
                ];
            }
            
            $total = $quantity * $unitPrice;
            $transactionData[$key]['items'][] = [
                'item_code' => $itemCode,
                'item_name' => $itemName,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'total' => $total,
                'notes' => $notes
            ];
            $transactionData[$key]['total'] += $total;
            $imported++;
        }
        
        if (empty($transactionData)) {
            throw new Exception('No valid data found to import.');
        }
        
        // Save transactions
        $transactionCount = 0;
        foreach ($transactionData as $data) {
            $transStmt = $db->query("SELECT MAX(CAST(SUBSTRING(transaction_number, 4) AS UNSIGNED)) as max_num 
                FROM debtor_transactions WHERE transaction_number LIKE 'TR-%'");
            $maxTransNum = $transStmt->fetchColumn() ?: 0;
            $transNumber = 'TR-' . str_pad($maxTransNum + 1, 4, '0', STR_PAD_LEFT);
            
            $stmt = $db->prepare("INSERT INTO debtor_transactions 
                (transaction_number, debtor_id, transaction_date, sub_total, total_amount, balance_due, status, created_by) 
                VALUES (?, ?, ?, ?, ?, ?, 'pending', ?)");
            $stmt->execute([
                $transNumber, $data['debtor_id'], $data['date'], 
                $data['total'], $data['total'], $data['total'], $_SESSION['user_id']
            ]);
            $transId = $db->lastInsertId();
            
            foreach ($data['items'] as $item) {
                $stmt = $db->prepare("INSERT INTO debtor_transaction_items 
                    (transaction_id, item_code, item_name, quantity, unit_price, total_price, notes) 
                    VALUES (?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([
                    $transId, $item['item_code'], $item['item_name'], 
                    $item['quantity'], $item['unit_price'], $item['total'], $item['notes']
                ]);
            }
            
            $stmt = $db->prepare("UPDATE debtors 
                SET total_debt = total_debt + ?, balance_due = balance_due + ? 
                WHERE id = ?");
            $stmt->execute([$data['total'], $data['total'], $data['debtor_id']]);
            $transactionCount++;
        }
        
        $db->commit();
        
        $message = "✅ Successfully imported <strong>$transactionCount</strong> transactions with <strong>$imported</strong> items.";
        if (!empty($errors)) {
            $message .= "<br>⚠️ " . count($errors) . " rows had errors and were skipped.";
        }
        setFlashMessage('success', $message);
    } catch (Exception $e) {
        if (isset($db) && $db->inTransaction()) {
            $db->rollBack();
        }
        setFlashMessage('error', '❌ Import failed: ' . $e->getMessage());
    }
    redirect(BASE_URL . '/modules/reports/debtors.php');
}
// ============================================
// DELETE TRANSACTION
// ============================================
if (isset($_GET['action']) && $_GET['action'] === 'delete_transaction' && isset($_GET['id'])) {
    $id = (int)$_GET['id'];
    try {
        $db->beginTransaction();
        
        $stmt = $db->prepare("SELECT debtor_id, total_amount FROM debtor_transactions WHERE id = ?");
        $stmt->execute([$id]);
        $trans = $stmt->fetch();
        
        if ($trans) {
            $stmt = $db->prepare("UPDATE debtors 
                SET total_debt = total_debt - ?, balance_due = balance_due - ? 
                WHERE id = ?");
            $stmt->execute([$trans['total_amount'], $trans['total_amount'], $trans['debtor_id']]);
            
            $stmt = $db->prepare("UPDATE debtor_transactions SET is_deleted = 1 WHERE id = ?");
            $stmt->execute([$id]);
        }
        
        $db->commit();
        setFlashMessage('success', 'Transaction deleted successfully.');
    } catch (Exception $e) {
        if (isset($db) && $db->inTransaction()) {
            $db->rollBack();
        }
        setFlashMessage('error', 'Error deleting transaction: ' . $e->getMessage());
    }
    redirect(BASE_URL . '/modules/reports/debtors.php');
}

// ============================================
// HANDLE PAYMENT
// ============================================
// ============================================
// HANDLE PAYMENT
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['record_payment'])) {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlashMessage('error', 'Invalid request.');
        redirect(BASE_URL . '/modules/reports/debtors.php');
    }
    
    $debtorId = (int)$_POST['debtor_id'];
    $amount = floatval($_POST['amount']);
    $paymentDate = $_POST['payment_date'];
    $paymentMethodId = !empty($_POST['payment_method_id']) ? (int)$_POST['payment_method_id'] : null;
    $referenceNumber = cleanInput($_POST['reference_number'] ?? '');
    $notes = cleanInput($_POST['payment_notes'] ?? '');
    $transactionId = !empty($_POST['transaction_id']) ? (int)$_POST['transaction_id'] : null;
    
    if ($amount <= 0) {
        setFlashMessage('error', 'Payment amount must be greater than zero.');
        redirect(BASE_URL . '/modules/reports/debtors.php');
    }
    
    try {
        $db->beginTransaction();
        
        // Get current debtor balance
        $stmt = $db->prepare("SELECT balance_due FROM debtors WHERE id = ?");
        $stmt->execute([$debtorId]);
        $debtor = $stmt->fetch();
        
        if (!$debtor) {
            throw new Exception('Debtor not found.');
        }
        
        if ($amount > $debtor['balance_due']) {
            throw new Exception('Payment amount exceeds balance due.');
        }
        
        // If transaction_id is provided, verify it exists and belongs to this debtor
        if ($transactionId) {
            $stmt = $db->prepare("SELECT id, balance_due FROM debtor_transactions WHERE id = ? AND debtor_id = ? AND is_deleted = 0");
            $stmt->execute([$transactionId, $debtorId]);
            $transaction = $stmt->fetch();
            
            if (!$transaction) {
                // Transaction doesn't exist or doesn't belong to this debtor
                $transactionId = null;
            } else {
                // Check if payment amount exceeds transaction balance
                if ($amount > $transaction['balance_due']) {
                    throw new Exception('Payment amount exceeds the transaction balance due.');
                }
            }
        }
        
        // Generate payment number
        $prefix = 'DEBT-PAY-';
        $stmt = $db->query("SELECT MAX(CAST(SUBSTRING(payment_number, " . (strlen($prefix) + 1) . ") AS UNSIGNED)) as max_num 
            FROM debtor_payments WHERE payment_number LIKE '$prefix%'");
        $maxNum = $stmt->fetchColumn() ?: 1000;
        $paymentNumber = $prefix . str_pad($maxNum + 1, 4, '0', STR_PAD_LEFT);
        
        // Record payment (transaction_id can be NULL)
        $stmt = $db->prepare("INSERT INTO debtor_payments 
            (payment_number, debtor_id, transaction_id, payment_date, amount, payment_method_id, reference_number, notes, created_by) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([
            $paymentNumber, $debtorId, $transactionId, $paymentDate, $amount,
            $paymentMethodId, $referenceNumber, $notes, $_SESSION['user_id']
        ]);
        
        // Update debtor balance
        $stmt = $db->prepare("UPDATE debtors SET 
            paid_amount = paid_amount + ?, 
            balance_due = balance_due - ?
            WHERE id = ?");
        $stmt->execute([$amount, $amount, $debtorId]);
        
        // Update specific transaction if selected and exists
        if ($transactionId) {
            $stmt = $db->prepare("UPDATE debtor_transactions 
                SET paid_amount = paid_amount + ?,
                    balance_due = total_amount - paid_amount - ?,
                    status = CASE 
                        WHEN total_amount <= paid_amount + ? THEN 'paid'
                        WHEN paid_amount + ? > 0 AND total_amount > paid_amount + ? THEN 'partial'
                        ELSE status
                    END
                WHERE id = ? AND debtor_id = ?");
            $stmt->execute([$amount, $amount, $amount, $amount, $amount, $transactionId, $debtorId]);
        }
        
        logActivity('Payment', 'Debtor', "Recorded payment $paymentNumber for debtor ID: $debtorId");
        
        $db->commit();
        setFlashMessage('success', 'Payment recorded successfully!');
    } catch (Exception $e) {
        if (isset($db) && $db->inTransaction()) {
            $db->rollBack();
        }
        setFlashMessage('error', 'Error recording payment: ' . $e->getMessage());
    }
    redirect(BASE_URL . '/modules/reports/debtors.php');
}

// ============================================
// DELETE DEBTOR
// ============================================
if (isset($_GET['action']) && $_GET['action'] === 'delete' && isset($_GET['id'])) {
    $id = (int)$_GET['id'];
    try {
        $stmt = $db->prepare("UPDATE debtors SET is_deleted = 1 WHERE id = ?");
        $stmt->execute([$id]);
        setFlashMessage('success', 'Debtor deleted successfully.');
    } catch (Exception $e) {
        setFlashMessage('error', 'Error deleting debtor: ' . $e->getMessage());
    }
    redirect(BASE_URL . '/modules/reports/debtors.php');
}

// ============================================
// SAVE DEBTOR (ADD/EDIT)
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_debtor'])) {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlashMessage('error', 'Invalid request.');
        redirect(BASE_URL . '/modules/reports/debtors.php');
    }
    
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $name = cleanInput($_POST['name']);
    $email = cleanInput($_POST['email']);
    $phone = cleanInput($_POST['phone']);
    $address = cleanInput($_POST['address']);
    $city = cleanInput($_POST['city']);
    $state = cleanInput($_POST['state']);
    $zip_code = cleanInput($_POST['zip_code']);
    $country = cleanInput($_POST['country']);
    $notes = cleanInput($_POST['notes']);
    
    if (empty($name)) {
        setFlashMessage('error', 'Debtor name is required.');
        redirect(BASE_URL . '/modules/reports/debtors.php');
    }
    
    try {
        if ($id > 0) {
            $stmt = $db->prepare("UPDATE debtors SET 
                name = ?, email = ?, phone = ?, address = ?, city = ?, 
                state = ?, zip_code = ?, country = ?, notes = ?, updated_at = NOW()
                WHERE id = ?");
            $stmt->execute([$name, $email, $phone, $address, $city,
                $state, $zip_code, $country, $notes, $id]);
            setFlashMessage('success', 'Debtor updated successfully.');
        } else {
            $codeStmt = $db->query("SELECT MAX(CAST(SUBSTRING(debtor_code, 4) AS UNSIGNED)) as max_num 
                FROM debtors WHERE debtor_code LIKE 'DR-%'");
            $maxNum = $codeStmt->fetchColumn() ?: 0;
            $debtorCode = 'DR-' . str_pad($maxNum + 1, 4, '0', STR_PAD_LEFT);
            
            $stmt = $db->prepare("INSERT INTO debtors 
                (debtor_code, name, email, phone, address, city, state, zip_code, country, notes, created_by) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([
                $debtorCode, $name, $email, $phone, $address, $city, 
                $state, $zip_code, $country, $notes, $_SESSION['user_id']
            ]);
            setFlashMessage('success', 'Debtor added successfully.');
        }
    } catch (Exception $e) {
        setFlashMessage('error', 'Error saving debtor: ' . $e->getMessage());
    }
    redirect(BASE_URL . '/modules/reports/debtors.php');
}

// ============================================
// GET DATA
// ============================================

// Get all debtors with transaction count
$stmt = $db->query("SELECT d.*, u.username as created_by_name,
    (SELECT COUNT(*) FROM debtor_transactions WHERE debtor_id = d.id AND is_deleted = 0) as transaction_count
    FROM debtors d
    LEFT JOIN users u ON d.created_by = u.id
    WHERE d.is_deleted = 0 
    ORDER BY d.name");
$debtors = $stmt->fetchAll();

// Get transactions with items
$stmt = $db->query("SELECT t.*, d.name as debtor_name 
    FROM debtor_transactions t
    LEFT JOIN debtors d ON t.debtor_id = d.id
    WHERE t.is_deleted = 0 
    ORDER BY t.transaction_date DESC, t.id DESC");
$transactions = $stmt->fetchAll();

// Get transaction items
$transactionItems = [];
foreach ($transactions as $trans) {
    $stmt = $db->prepare("SELECT * FROM debtor_transaction_items WHERE transaction_id = ?");
    $stmt->execute([$trans['id']]);
    $transactionItems[$trans['id']] = $stmt->fetchAll();
}

// Get payment methods
$paymentMethods = getPaymentMethods();

// Get payment history
$stmt = $db->query("SELECT p.*, d.name as debtor_name, pm.name as payment_method_name, u.username as created_by_name
    FROM debtor_payments p
    LEFT JOIN debtors d ON p.debtor_id = d.id
    LEFT JOIN payment_methods pm ON p.payment_method_id = pm.id
    LEFT JOIN users u ON p.created_by = u.id
    ORDER BY p.created_at DESC
    LIMIT 50");
$payments = $stmt->fetchAll();

// Calculate totals
$totalDebt = 0;
$totalPaid = 0;
$totalBalance = 0;
foreach ($debtors as $debtor) {
    $totalDebt += $debtor['total_debt'];
    $totalPaid += $debtor['paid_amount'];
    $totalBalance += $debtor['balance_due'];
}

$pageTitle = 'Debtors Management';
$activeMenu = 'debtors';
include __DIR__ . '/../../includes/header.php';
?>

<!-- Page Header -->
<div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-6 gap-4">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">Debtors & Transactions</h1>
        <p class="text-sm text-gray-500">Track debtor transactions with detailed line items</p>
    </div>
    <div class="flex gap-2 flex-wrap">
        <a href="?action=download_template" 
            class="bg-yellow-500 hover:bg-yellow-600 text-white px-3 py-2 rounded-lg text-sm">
            <i class="fas fa-download mr-1"></i>Template
        </a>
        <button onclick="document.getElementById('importModal').classList.remove('hidden')" 
            class="bg-green-500 hover:bg-green-600 text-white px-3 py-2 rounded-lg text-sm">
            <i class="fas fa-file-import mr-1"></i>Import
        </button>
        <button onclick="openAddTransaction()" 
            class="bg-purple-500 hover:bg-purple-600 text-white px-3 py-2 rounded-lg text-sm">
            <i class="fas fa-plus-circle mr-1"></i>Add Transaction
        </button>
        <button onclick="openAddDebtor()" 
            class="bg-blue-500 hover:bg-blue-600 text-white px-3 py-2 rounded-lg text-sm">
            <i class="fas fa-user-plus mr-1"></i>Add Debtor
        </button>
    </div>
</div>

<?php showFlashMessage(); ?>

<!-- Summary Cards -->
<div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
    <div class="bg-white rounded-xl shadow-md p-4 border-l-4 border-blue-500">
        <p class="text-sm text-gray-500">Total Debtors</p>
        <p class="text-2xl font-bold text-gray-800"><?php echo count($debtors); ?></p>
    </div>
    <div class="bg-white rounded-xl shadow-md p-4 border-l-4 border-purple-500">
        <p class="text-sm text-gray-500">Transactions</p>
        <p class="text-2xl font-bold text-gray-800"><?php echo count($transactions); ?></p>
    </div>
    <div class="bg-white rounded-xl shadow-md p-4 border-l-4 border-red-500">
        <p class="text-sm text-gray-500">Total Balance Due</p>
        <p class="text-2xl font-bold text-red-600"><?php echo formatCurrency($totalBalance, $currencySymbol); ?></p>
    </div>
    <div class="bg-white rounded-xl shadow-md p-4 border-l-4 border-green-500">
        <p class="text-sm text-gray-500">Total Paid</p>
        <p class="text-2xl font-bold text-green-600"><?php echo formatCurrency($totalPaid, $currencySymbol); ?></p>
    </div>
</div>

<!-- Tab Navigation -->
<div class="bg-white rounded-xl shadow-md overflow-hidden mb-6">
    <div class="border-b border-gray-200">
        <nav class="flex -mb-px" id="tabNav">
            <button onclick="switchTab('transactions')" 
                class="tab-btn active px-4 py-3 text-sm font-medium text-blue-600 border-b-2 border-blue-600">
                <i class="fas fa-list mr-2"></i>Transactions
            </button>
            <button onclick="switchTab('debtors')" 
                class="tab-btn px-4 py-3 text-sm font-medium text-gray-500 hover:text-gray-700 border-b-2 border-transparent hover:border-gray-300">
                <i class="fas fa-users mr-2"></i>Debtors
            </button>
            <button onclick="switchTab('payments')" 
                class="tab-btn px-4 py-3 text-sm font-medium text-gray-500 hover:text-gray-700 border-b-2 border-transparent hover:border-gray-300">
                <i class="fas fa-money-bill-wave mr-2"></i>Payments
            </button>
        </nav>
    </div>
</div>

<!-- ============================================================ -->
<!-- TRANSACTIONS TAB -->
<!-- ============================================================ -->
<div id="tab-transactions" class="tab-content">
    <div class="bg-white rounded-xl shadow-md overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-3 py-3 text-left text-xs font-medium text-gray-500 uppercase">Date</th>
                        <th class="px-3 py-3 text-left text-xs font-medium text-gray-500 uppercase">Debtor</th>
                        <th class="px-3 py-3 text-left text-xs font-medium text-gray-500 uppercase">Items</th>
                        <th class="px-3 py-3 text-right text-xs font-medium text-gray-500 uppercase">Total</th>
                        <th class="px-3 py-3 text-right text-xs font-medium text-gray-500 uppercase">Paid</th>
                        <th class="px-3 py-3 text-right text-xs font-medium text-gray-500 uppercase">Balance</th>
                        <th class="px-3 py-3 text-center text-xs font-medium text-gray-500 uppercase">Status</th>
                        <th class="px-3 py-3 text-center text-xs font-medium text-gray-500 uppercase">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    <?php if (empty($transactions)): ?>
                    <tr>
                        <td colspan="8" class="px-6 py-8 text-center text-gray-500">
                            <i class="fas fa-file-invoice text-4xl mb-4 text-gray-300"></i>
                            <p>No transactions found. Click <strong>"Add Transaction"</strong> to create one or import your data.</p>
                        </td>
                    </tr>
                    <?php else: ?>
                    <?php foreach ($transactions as $trans): ?>
                    <?php $items = $transactionItems[$trans['id']] ?? []; ?>
                    <tr class="hover:bg-gray-50">
                        <td class="px-3 py-3 text-sm">
                            <?php echo date('d/m/Y', strtotime($trans['transaction_date'])); ?>
                        </td>
                        <td class="px-3 py-3">
                            <div class="font-medium text-gray-800"><?php echo htmlspecialchars($trans['debtor_name']); ?></div>
                            <div class="text-xs text-gray-500"><?php echo $trans['transaction_number']; ?></div>
                        </td>
                        <td class="px-3 py-3">
                            <?php foreach ($items as $item): ?>
                            <div class="text-sm py-0.5">
                                <?php if ($item['item_code']): ?>
                                <span class="font-mono text-xs bg-gray-100 px-1 rounded"><?php echo htmlspecialchars($item['item_code']); ?></span>
                                <?php endif; ?>
                                <?php echo htmlspecialchars($item['item_name']); ?>
                                <span class="text-gray-500 text-xs">
                                    (<?php echo $item['quantity']; ?> × <?php echo formatCurrency($item['unit_price'], $currencySymbol); ?>)
                                </span>
                            </div>
                            <?php endforeach; ?>
                        </td>
                        <td class="px-3 py-3 text-right font-medium">
                            <?php echo formatCurrency($trans['total_amount'], $currencySymbol); ?>
                        </td>
                        <td class="px-3 py-3 text-right text-green-600">
                            <?php echo formatCurrency($trans['paid_amount'], $currencySymbol); ?>
                        </td>
                        <td class="px-3 py-3 text-right font-medium <?php echo $trans['balance_due'] > 0 ? 'text-red-600' : 'text-green-600'; ?>">
                            <?php echo formatCurrency($trans['balance_due'], $currencySymbol); ?>
                        </td>
                        <td class="px-3 py-3 text-center">
                            <?php
                            $statusColors = [
                                'paid' => 'bg-green-100 text-green-800',
                                'partial' => 'bg-yellow-100 text-yellow-800',
                                'pending' => 'bg-red-100 text-red-800',
                                'overdue' => 'bg-red-100 text-red-800'
                            ];
                            $statusText = [
                                'paid' => 'Paid',
                                'partial' => 'Partial',
                                'pending' => 'Pending',
                                'overdue' => 'Overdue'
                            ];
                            $status = $trans['status'] ?? 'pending';
                            ?>
                            <span class="px-2 py-1 rounded-full text-xs font-medium <?php echo $statusColors[$status] ?? 'bg-gray-100'; ?>">
                                <?php echo $statusText[$status] ?? ucfirst($status); ?>
                            </span>
                        </td>
                        <td class="px-3 py-3 text-center">
                            <div class="flex items-center justify-center space-x-2">
                                <?php if ($trans['balance_due'] > 0): ?>
                                <button onclick="openPaymentModal(<?php echo htmlspecialchars(json_encode(array_merge($trans, ['debtor_name' => $trans['debtor_name']]))); ?>)" 
                                    class="text-green-500 hover:text-green-700" title="Record Payment">
                                    <i class="fas fa-money-bill-wave"></i>
                                </button>
                                <?php endif; ?>
                                <button onclick="viewTransaction(<?php echo htmlspecialchars(json_encode(['id' => $trans['id'], 'items' => $items, 'trans' => $trans])); ?>)" 
                                    class="text-blue-500 hover:text-blue-700" title="View Details">
                                    <i class="fas fa-eye"></i>
                                </button>
                                <a href="?action=delete_transaction&id=<?php echo $trans['id']; ?>" 
                                    onclick="return confirm('Delete this transaction?')"
                                    class="text-red-500 hover:text-red-700" title="Delete">
                                    <i class="fas fa-trash"></i>
                                </a>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- ============================================================ -->
<!-- DEBTORS TAB -->
<!-- ============================================================ -->
<div id="tab-debtors" class="tab-content hidden">
    <div class="bg-white rounded-xl shadow-md overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-3 py-3 text-left text-xs font-medium text-gray-500 uppercase">Code</th>
                        <th class="px-3 py-3 text-left text-xs font-medium text-gray-500 uppercase">Name</th>
                        <th class="px-3 py-3 text-left text-xs font-medium text-gray-500 uppercase">Contact</th>
                        <th class="px-3 py-3 text-center text-xs font-medium text-gray-500 uppercase">Trans</th>
                        <th class="px-3 py-3 text-right text-xs font-medium text-gray-500 uppercase">Total Debt</th>
                        <th class="px-3 py-3 text-right text-xs font-medium text-gray-500 uppercase">Paid</th>
                        <th class="px-3 py-3 text-right text-xs font-medium text-gray-500 uppercase">Balance</th>
                        <th class="px-3 py-3 text-center text-xs font-medium text-gray-500 uppercase">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    <?php if (empty($debtors)): ?>
                    <tr>
                        <td colspan="8" class="px-6 py-8 text-center text-gray-500">
                            <i class="fas fa-users text-4xl mb-4 text-gray-300"></i>
                            <p>No debtors found. Click "Add Debtor" to get started.</p>
                        </td>
                    </tr>
                    <?php else: ?>
                    <?php foreach ($debtors as $debtor): ?>
                    <tr class="hover:bg-gray-50">
                        <td class="px-3 py-3 font-medium text-gray-800"><?php echo $debtor['debtor_code']; ?></td>
                        <td class="px-3 py-3">
                            <div class="font-medium text-gray-800"><?php echo htmlspecialchars($debtor['name']); ?></div>
                            <?php if ($debtor['notes']): ?>
                            <div class="text-xs text-gray-500"><?php echo htmlspecialchars(substr($debtor['notes'], 0, 30)); ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="px-3 py-3 text-sm">
                            <?php if ($debtor['email']): ?>
                            <div><?php echo htmlspecialchars($debtor['email']); ?></div>
                            <?php endif; ?>
                            <?php if ($debtor['phone']): ?>
                            <div><?php echo htmlspecialchars($debtor['phone']); ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="px-3 py-3 text-center">
                            <span class="bg-blue-100 text-blue-800 px-2 py-1 rounded-full text-xs font-medium">
                                <?php echo $debtor['transaction_count'] ?? 0; ?>
                            </span>
                        </td>
                        <td class="px-3 py-3 text-right font-medium">
                            <?php echo formatCurrency($debtor['total_debt'], $currencySymbol); ?>
                        </td>
                        <td class="px-3 py-3 text-right text-green-600">
                            <?php echo formatCurrency($debtor['paid_amount'], $currencySymbol); ?>
                        </td>
                        <td class="px-3 py-3 text-right font-medium <?php echo $debtor['balance_due'] > 0 ? 'text-red-600' : 'text-green-600'; ?>">
                            <?php echo formatCurrency($debtor['balance_due'], $currencySymbol); ?>
                        </td>
                        <td class="px-3 py-3 text-center">
                            <div class="flex items-center justify-center space-x-2">
                                <?php if ($debtor['balance_due'] > 0): ?>
                                <button onclick="openPaymentModal(<?php echo htmlspecialchars(json_encode($debtor)); ?>)" 
                                    class="text-green-500 hover:text-green-700" title="Record Payment">
                                    <i class="fas fa-money-bill-wave"></i>
                                </button>
                                <?php endif; ?>
                                <button onclick="editDebtor(<?php echo htmlspecialchars(json_encode($debtor)); ?>)" 
                                    class="text-yellow-500 hover:text-yellow-700" title="Edit">
                                    <i class="fas fa-edit"></i>
                                </button>
                                <a href="?action=delete&id=<?php echo $debtor['id']; ?>" 
                                    onclick="return confirm('Delete this debtor?')"
                                    class="text-red-500 hover:text-red-700" title="Delete">
                                    <i class="fas fa-trash"></i>
                                </a>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- ============================================================ -->
<!-- PAYMENTS TAB -->
<!-- ============================================================ -->
<div id="tab-payments" class="tab-content hidden">
    <div class="bg-white rounded-xl shadow-md overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-3 py-3 text-left text-xs font-medium text-gray-500 uppercase">Payment #</th>
                        <th class="px-3 py-3 text-left text-xs font-medium text-gray-500 uppercase">Debtor</th>
                        <th class="px-3 py-3 text-left text-xs font-medium text-gray-500 uppercase">Date</th>
                        <th class="px-3 py-3 text-right text-xs font-medium text-gray-500 uppercase">Amount</th>
                        <th class="px-3 py-3 text-left text-xs font-medium text-gray-500 uppercase">Method</th>
                        <th class="px-3 py-3 text-left text-xs font-medium text-gray-500 uppercase">Reference</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    <?php if (empty($payments)): ?>
                    <tr>
                        <td colspan="6" class="px-6 py-8 text-center text-gray-500">
                            No payments recorded yet.
                        </td>
                    </tr>
                    <?php else: ?>
                    <?php foreach ($payments as $payment): ?>
                    <tr class="hover:bg-gray-50">
                        <td class="px-3 py-3 font-medium text-sm"><?php echo $payment['payment_number']; ?></td>
                        <td class="px-3 py-3"><?php echo htmlspecialchars($payment['debtor_name']); ?></td>
                        <td class="px-3 py-3"><?php echo date('d/m/Y', strtotime($payment['payment_date'])); ?></td>
                        <td class="px-3 py-3 text-right font-medium text-green-600">
                            <?php echo formatCurrency($payment['amount'], $currencySymbol); ?>
                        </td>
                        <td class="px-3 py-3"><?php echo htmlspecialchars($payment['payment_method_name'] ?? 'N/A'); ?></td>
                        <td class="px-3 py-3"><?php echo htmlspecialchars($payment['reference_number'] ?? '-'); ?></td>
                    </tr>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- ============================================================ -->
<!-- ADD TRANSACTION MODAL -->
<!-- ============================================================ -->
<div id="transactionModal" class="hidden fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 p-4">
    <div class="bg-white rounded-xl shadow-lg p-6 w-full max-w-3xl max-h-[90vh] overflow-y-auto">
        <div class="flex justify-between items-center mb-4">
            <h3 class="text-xl font-bold text-gray-800">Add New Transaction</h3>
            <button onclick="closeTransactionModal()" class="text-gray-400 hover:text-gray-600 text-xl">
                <i class="fas fa-times"></i>
            </button>
        </div>
        
        <form method="POST" action="" id="transactionForm">
            <?php echo csrfField(); ?>
            <input type="hidden" name="add_transaction" value="1">
            
            <!-- Transaction Header -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                <div>
                    <label class="block text-gray-700 font-medium mb-1 text-sm">Debtor *</label>
                    <select name="debtor_id" required 
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 text-sm">
                        <option value="">Select Debtor</option>
                        <?php foreach ($debtors as $debtor): ?>
                        <option value="<?php echo $debtor['id']; ?>">
                            <?php echo htmlspecialchars($debtor['debtor_code'] . ' - ' . $debtor['name']); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-gray-700 font-medium mb-1 text-sm">Transaction Date *</label>
                    <input type="date" name="transaction_date" required value="<?php echo date('Y-m-d'); ?>"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 text-sm">
                </div>
                <div class="md:col-span-2">
                    <label class="block text-gray-700 font-medium mb-1 text-sm">Notes</label>
                    <textarea name="transaction_notes" rows="2" 
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 text-sm"
                        placeholder="Optional notes for this transaction"></textarea>
                </div>
            </div>
            
            <!-- Items Section -->
            <div class="mb-4">
                <div class="flex justify-between items-center mb-2">
                    <h4 class="font-semibold text-gray-700">Transaction Items</h4>
                    <button type="button" onclick="addItemRow()" 
                        class="bg-blue-500 hover:bg-blue-600 text-white px-3 py-1 rounded-lg text-sm">
                        <i class="fas fa-plus mr-1"></i>Add Item
                    </button>
                </div>
                
                <div id="itemsContainer">
                    <div class="item-row grid grid-cols-12 gap-2 items-end bg-gray-50 p-3 rounded-lg mb-2">
                        <div class="col-span-2">
                            <label class="block text-gray-600 text-xs mb-1">Item Code</label>
                            <input type="text" name="items[0][item_code]" 
                                class="w-full px-2 py-1 border border-gray-300 rounded text-sm"
                                placeholder="Code">
                        </div>
                        <div class="col-span-4">
                            <label class="block text-gray-600 text-xs mb-1">Item Name *</label>
                            <input type="text" name="items[0][item_name]" required
                                class="w-full px-2 py-1 border border-gray-300 rounded text-sm"
                                placeholder="Enter item name">
                        </div>
                        <div class="col-span-2">
                            <label class="block text-gray-600 text-xs mb-1">Qty</label>
                            <input type="number" name="items[0][quantity]" value="1" min="1"
                                class="w-full px-2 py-1 border border-gray-300 rounded text-sm item-qty"
                                placeholder="1" onchange="calculateItemTotal(this)">
                        </div>
                        <div class="col-span-2">
                            <label class="block text-gray-600 text-xs mb-1">Unit Price *</label>
                            <input type="number" name="items[0][unit_price]" required step="0.01" min="0.01"
                                class="w-full px-2 py-1 border border-gray-300 rounded text-sm item-price"
                                placeholder="0.00" onchange="calculateItemTotal(this)" onkeyup="calculateItemTotal(this)">
                        </div>
                        <div class="col-span-1">
                            <label class="block text-gray-600 text-xs mb-1">Total</label>
                            <input type="text" class="w-full px-2 py-1 border border-gray-200 rounded text-sm font-medium item-total" 
                                readonly value="0.00">
                        </div>
                        <div class="col-span-1 text-center">
                            <button type="button" onclick="removeItemRow(this)" 
                                class="text-red-500 hover:text-red-700 mt-2">
                                <i class="fas fa-trash"></i>
                            </button>
                        </div>
                    </div>
                </div>
                
                <div class="text-right text-sm text-gray-600 mt-2">
                    <span class="font-medium">Sub Total:</span> 
                    <span id="subTotalDisplay" class="font-bold text-lg"><?php echo $currencySymbol; ?>0.00</span>
                </div>
            </div>
            
            <div class="flex justify-end space-x-3 mt-4 pt-4 border-t">
                <button type="button" onclick="closeTransactionModal()" 
                    class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg text-sm">
                    Cancel
                </button>
                <button type="submit" 
                    class="bg-purple-500 hover:bg-purple-600 text-white px-4 py-2 rounded-lg text-sm font-medium">
                    <i class="fas fa-save mr-1"></i>Save Transaction
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ============================================================ -->
<!-- ADD/EDIT DEBTOR MODAL -->
<!-- ============================================================ -->
<div id="debtorModal" class="hidden fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 p-4">
    <div class="bg-white rounded-xl shadow-lg p-6 w-full max-w-md max-h-[90vh] overflow-y-auto">
        <div class="flex justify-between items-center mb-4">
            <h3 class="text-xl font-bold text-gray-800" id="debtorModalTitle">Add Debtor</h3>
            <button onclick="closeDebtorModal()" class="text-gray-400 hover:text-gray-600 text-xl">
                <i class="fas fa-times"></i>
            </button>
        </div>
        
        <form method="POST" action="" id="debtorForm">
            <?php echo csrfField(); ?>
            <input type="hidden" name="id" id="debtorId" value="">
            <input type="hidden" name="save_debtor" value="1">
            
            <div class="space-y-3">
                <div>
                    <label class="block text-gray-700 font-medium mb-1 text-sm">Name *</label>
                    <input type="text" name="name" id="debtorName" required 
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 text-sm">
                </div>
                <div>
                    <label class="block text-gray-700 font-medium mb-1 text-sm">Email</label>
                    <input type="email" name="email" id="debtorEmail" 
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 text-sm">
                </div>
                <div>
                    <label class="block text-gray-700 font-medium mb-1 text-sm">Phone</label>
                    <input type="text" name="phone" id="debtorPhone" 
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 text-sm">
                </div>
                <div>
                    <label class="block text-gray-700 font-medium mb-1 text-sm">Address</label>
                    <textarea name="address" id="debtorAddress" rows="2" 
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 text-sm"></textarea>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-gray-700 font-medium mb-1 text-sm">City</label>
                        <input type="text" name="city" id="debtorCity" 
                            class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 text-sm">
                    </div>
                    <div>
                        <label class="block text-gray-700 font-medium mb-1 text-sm">State</label>
                        <input type="text" name="state" id="debtorState" 
                            class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 text-sm">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-gray-700 font-medium mb-1 text-sm">Zip Code</label>
                        <input type="text" name="zip_code" id="debtorZip" 
                            class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 text-sm">
                    </div>
                    <div>
                        <label class="block text-gray-700 font-medium mb-1 text-sm">Country</label>
                        <input type="text" name="country" id="debtorCountry" 
                            class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 text-sm">
                    </div>
                </div>
                <div>
                    <label class="block text-gray-700 font-medium mb-1 text-sm">Notes</label>
                    <textarea name="notes" id="debtorNotes" rows="2" 
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 text-sm"></textarea>
                </div>
            </div>
            
            <div class="flex justify-end space-x-3 mt-6 pt-4 border-t">
                <button type="button" onclick="closeDebtorModal()" 
                    class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg text-sm">
                    Cancel
                </button>
                <button type="submit" 
                    class="bg-blue-500 hover:bg-blue-600 text-white px-4 py-2 rounded-lg text-sm font-medium">
                    <i class="fas fa-save mr-1"></i>Save Debtor
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ============================================================ -->
<!-- IMPORT MODAL -->
<!-- ============================================================ -->
<div id="importModal" class="hidden fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 p-4">
    <div class="bg-white rounded-xl shadow-lg p-6 w-full max-w-md">
        <div class="flex justify-between items-center mb-4">
            <h3 class="text-xl font-bold text-gray-800">Import Transactions</h3>
            <button onclick="document.getElementById('importModal').classList.add('hidden')" 
                class="text-gray-400 hover:text-gray-600 text-xl">
                <i class="fas fa-times"></i>
            </button>
        </div>
        
        <div class="bg-blue-50 border border-blue-200 rounded-lg p-3 mb-4 text-sm">
            <p class="text-blue-700">
                <i class="fas fa-info-circle mr-1"></i>
                <strong>Required columns:</strong> Debtor Name, Date, Item Name, Unit Price
                <br>
                <strong>Optional:</strong> Item Code, Quantity (default: 1)
                <br><br>
                <strong>Date Format:</strong> Use MM/DD/YYYY or YYYY-MM-DD
                <br>
                <strong>Format:</strong> CSV only. Save your Excel file as CSV first.
            </p>
        </div>
        
        <form method="POST" action="" enctype="multipart/form-data">
            <?php echo csrfField(); ?>
            <input type="hidden" name="import_transactions" value="1">
            
            <div class="space-y-4">
                <div>
                    <label class="block text-gray-700 font-medium mb-1 text-sm">Select CSV File *</label>
                    <input type="file" name="import_file" required accept=".csv,.txt"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 text-sm">
                    <p class="text-xs text-gray-500 mt-1">Only CSV files are supported. Save Excel as CSV first.</p>
                </div>
            </div>
            
            <div class="flex justify-end space-x-3 mt-6 pt-4 border-t">
                <button type="button" onclick="document.getElementById('importModal').classList.add('hidden')" 
                    class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg text-sm">
                    Cancel
                </button>
                <button type="submit" 
                    class="bg-green-500 hover:bg-green-600 text-white px-4 py-2 rounded-lg text-sm font-medium">
                    <i class="fas fa-upload mr-1"></i>Import
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ============================================================ -->
<!-- PAYMENT MODAL -->
<!-- ============================================================ -->
<div id="paymentModal" class="hidden fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 p-4">
    <div class="bg-white rounded-xl shadow-lg p-6 w-full max-w-md">
        <div class="flex justify-between items-center mb-4">
            <h3 class="text-xl font-bold text-gray-800">Record Payment</h3>
            <button onclick="closePaymentModal()" class="text-gray-400 hover:text-gray-600 text-xl">
                <i class="fas fa-times"></i>
            </button>
        </div>
        
        <form method="POST" action="">
            <?php echo csrfField(); ?>
            <input type="hidden" name="record_payment" value="1">
            <input type="hidden" name="debtor_id" id="paymentDebtorId" value="">
            <input type="hidden" name="transaction_id" id="paymentTransactionId" value="">
            
            <div class="space-y-3">
                <div>
                    <label class="block text-gray-700 font-medium mb-1 text-sm">Debtor</label>
                    <p class="text-lg font-bold text-gray-800" id="paymentDebtorName">-</p>
                </div>
                <div>
                    <label class="block text-gray-700 font-medium mb-1 text-sm">Balance Due</label>
                    <p class="text-xl font-bold text-red-600" id="paymentBalance">-</p>
                </div>
                <div>
                    <label class="block text-gray-700 font-medium mb-1 text-sm">Payment Date *</label>
                    <input type="date" name="payment_date" required value="<?php echo date('Y-m-d'); ?>"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 text-sm">
                </div>
                <div>
                    <label class="block text-gray-700 font-medium mb-1 text-sm">Amount *</label>
                    <input type="number" name="amount" id="paymentAmount" required step="0.01" min="0.01"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 text-sm"
                        placeholder="0.00">
                </div>
                <div>
                    <label class="block text-gray-700 font-medium mb-1 text-sm">Payment Method</label>
                    <select name="payment_method_id" 
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 text-sm">
                        <option value="">Select Method</option>
                        <?php foreach ($paymentMethods as $pm): ?>
                        <option value="<?php echo $pm['id']; ?>"><?php echo htmlspecialchars($pm['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-gray-700 font-medium mb-1 text-sm">Reference Number</label>
                    <input type="text" name="reference_number" 
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 text-sm"
                        placeholder="Check/Transaction number">
                </div>
                <div>
                    <label class="block text-gray-700 font-medium mb-1 text-sm">Notes</label>
                    <textarea name="payment_notes" rows="2" 
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 text-sm"
                        placeholder="Optional notes"></textarea>
                </div>
            </div>
            
            <div class="flex justify-end space-x-3 mt-6 pt-4 border-t">
                <button type="button" onclick="closePaymentModal()" 
                    class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg text-sm">
                    Cancel
                </button>
                <button type="submit" 
                    class="bg-green-500 hover:bg-green-600 text-white px-4 py-2 rounded-lg text-sm font-medium">
                    <i class="fas fa-check mr-1"></i>Record Payment
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ============================================================ -->
<!-- VIEW TRANSACTION MODAL -->
<!-- ============================================================ -->
<div id="viewTransactionModal" class="hidden fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 p-4">
    <div class="bg-white rounded-xl shadow-lg p-6 w-full max-w-3xl max-h-[90vh] overflow-y-auto">
        <div class="flex justify-between items-center mb-4">
            <h3 class="text-xl font-bold text-gray-800">Transaction Details</h3>
            <button onclick="document.getElementById('viewTransactionModal').classList.add('hidden')" 
                class="text-gray-400 hover:text-gray-600 text-xl">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <div id="transactionDetails">
            <!-- Dynamically populated -->
        </div>
    </div>
</div>

<!-- ============================================================ -->
<!-- JAVASCRIPT -->
<!-- ============================================================ -->
<script>
let itemCounter = 1;

function switchTab(tab) {
    document.querySelectorAll('.tab-content').forEach(el => {
        el.classList.add('hidden');
    });
    document.getElementById('tab-' + tab).classList.remove('hidden');
    
    document.querySelectorAll('.tab-btn').forEach(btn => {
        btn.classList.remove('active', 'text-blue-600', 'border-blue-600');
        btn.classList.add('text-gray-500', 'border-transparent');
    });
    
    document.querySelectorAll('.tab-btn').forEach(btn => {
        if (btn.textContent.toLowerCase().includes(tab) || 
            (tab === 'transactions' && btn.textContent.includes('Transactions')) ||
            (tab === 'debtors' && btn.textContent.includes('Debtors')) ||
            (tab === 'payments' && btn.textContent.includes('Payments'))) {
            btn.classList.remove('text-gray-500', 'border-transparent');
            btn.classList.add('text-blue-600', 'border-blue-600', 'border-b-2');
        }
    });
}

function openAddTransaction() {
    document.getElementById('transactionModal').classList.remove('hidden');
    document.getElementById('itemsContainer').innerHTML = '';
    itemCounter = 0;
    addItemRow();
    updateSubTotal();
}

function closeTransactionModal() {
    document.getElementById('transactionModal').classList.add('hidden');
}

function addItemRow() {
    const container = document.getElementById('itemsContainer');
    const row = document.createElement('div');
    row.className = 'item-row grid grid-cols-12 gap-2 items-end bg-gray-50 p-3 rounded-lg mb-2';
    row.innerHTML = `
        <div class="col-span-2">
            <label class="block text-gray-600 text-xs mb-1">Item Code</label>
            <input type="text" name="items[${itemCounter}][item_code]" 
                class="w-full px-2 py-1 border border-gray-300 rounded text-sm"
                placeholder="Code">
        </div>
        <div class="col-span-4">
            <label class="block text-gray-600 text-xs mb-1">Item Name *</label>
            <input type="text" name="items[${itemCounter}][item_name]" required
                class="w-full px-2 py-1 border border-gray-300 rounded text-sm"
                placeholder="Enter item name">
        </div>
        <div class="col-span-2">
            <label class="block text-gray-600 text-xs mb-1">Qty</label>
            <input type="number" name="items[${itemCounter}][quantity]" value="1" min="1"
                class="w-full px-2 py-1 border border-gray-300 rounded text-sm item-qty"
                placeholder="1" onchange="calculateItemTotal(this)">
        </div>
        <div class="col-span-2">
            <label class="block text-gray-600 text-xs mb-1">Unit Price *</label>
            <input type="number" name="items[${itemCounter}][unit_price]" required step="0.01" min="0.01"
                class="w-full px-2 py-1 border border-gray-300 rounded text-sm item-price"
                placeholder="0.00" onchange="calculateItemTotal(this)" onkeyup="calculateItemTotal(this)">
        </div>
        <div class="col-span-1">
            <label class="block text-gray-600 text-xs mb-1">Total</label>
            <input type="text" class="w-full px-2 py-1 border border-gray-200 rounded text-sm font-medium item-total" 
                readonly value="0.00">
        </div>
        <div class="col-span-1 text-center">
            <button type="button" onclick="removeItemRow(this)" 
                class="text-red-500 hover:text-red-700 mt-2">
                <i class="fas fa-trash"></i>
            </button>
        </div>
    `;
    container.appendChild(row);
    itemCounter++;
}

function removeItemRow(btn) {
    const rows = document.querySelectorAll('.item-row');
    if (rows.length <= 1) {
        alert('You must have at least one item.');
        return;
    }
    btn.closest('.item-row').remove();
    updateSubTotal();
}

function calculateItemTotal(element) {
    const row = element.closest('.item-row');
    const qty = parseFloat(row.querySelector('.item-qty').value) || 0;
    const price = parseFloat(row.querySelector('.item-price').value) || 0;
    const total = qty * price;
    row.querySelector('.item-total').value = total.toFixed(2);
    updateSubTotal();
}

function updateSubTotal() {
    const totals = document.querySelectorAll('.item-total');
    let subTotal = 0;
    totals.forEach(input => {
        subTotal += parseFloat(input.value) || 0;
    });
    document.getElementById('subTotalDisplay').textContent = '<?php echo $currencySymbol; ?>' + subTotal.toFixed(2);
}

function openAddDebtor() {
    document.getElementById('debtorId').value = '';
    document.getElementById('debtorName').value = '';
    document.getElementById('debtorEmail').value = '';
    document.getElementById('debtorPhone').value = '';
    document.getElementById('debtorAddress').value = '';
    document.getElementById('debtorCity').value = '';
    document.getElementById('debtorState').value = '';
    document.getElementById('debtorZip').value = '';
    document.getElementById('debtorCountry').value = '';
    document.getElementById('debtorNotes').value = '';
    document.getElementById('debtorModalTitle').textContent = 'Add Debtor';
    document.getElementById('debtorModal').classList.remove('hidden');
}

function closeDebtorModal() {
    document.getElementById('debtorModal').classList.add('hidden');
}

function editDebtor(debtor) {
    document.getElementById('debtorId').value = debtor.id;
    document.getElementById('debtorName').value = debtor.name;
    document.getElementById('debtorEmail').value = debtor.email || '';
    document.getElementById('debtorPhone').value = debtor.phone || '';
    document.getElementById('debtorAddress').value = debtor.address || '';
    document.getElementById('debtorCity').value = debtor.city || '';
    document.getElementById('debtorState').value = debtor.state || '';
    document.getElementById('debtorZip').value = debtor.zip_code || '';
    document.getElementById('debtorCountry').value = debtor.country || '';
    document.getElementById('debtorNotes').value = debtor.notes || '';
    document.getElementById('debtorModalTitle').textContent = 'Edit Debtor';
    document.getElementById('debtorModal').classList.remove('hidden');
}

function openPaymentModal(data) {
    // data can be either a debtor or a transaction
    const debtorId = data.debtor_id || data.id;
    const transactionId = data.id || '';
    const debtorName = data.debtor_name || data.name;
    const balance = data.balance_due || data.balance_due;
    
    document.getElementById('paymentDebtorId').value = debtorId;
    document.getElementById('paymentTransactionId').value = transactionId || '';
    document.getElementById('paymentDebtorName').textContent = debtorName;
    document.getElementById('paymentBalance').textContent = '<?php echo $currencySymbol; ?>' + parseFloat(balance).toFixed(2);
    document.getElementById('paymentAmount').value = balance;
    document.getElementById('paymentAmount').max = balance;
    document.getElementById('paymentModal').classList.remove('hidden');
}

function closePaymentModal() {
    document.getElementById('paymentModal').classList.add('hidden');
}

function viewTransaction(data) {
    const trans = data.trans;
    const items = data.items;
    const currency = '<?php echo $currencySymbol; ?>';
    
    let html = `
        <div class="mb-4 p-4 bg-gray-50 rounded-lg">
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <p class="text-sm text-gray-500">Transaction #</p>
                    <p class="font-medium">${trans.transaction_number}</p>
                </div>
                <div>
                    <p class="text-sm text-gray-500">Date</p>
                    <p class="font-medium">${new Date(trans.transaction_date).toLocaleDateString()}</p>
                </div>
                <div>
                    <p class="text-sm text-gray-500">Debtor</p>
                    <p class="font-medium">${trans.debtor_name}</p>
                </div>
                <div>
                    <p class="text-sm text-gray-500">Status</p>
                    <p class="font-medium">
                        <span class="px-2 py-1 rounded-full text-xs font-medium bg-${trans.status === 'paid' ? 'green' : trans.status === 'partial' ? 'yellow' : 'red'}-100 text-${trans.status === 'paid' ? 'green' : trans.status === 'partial' ? 'yellow' : 'red'}-800">
                            ${trans.status.charAt(0).toUpperCase() + trans.status.slice(1)}
                        </span>
                    </p>
                </div>
            </div>
        </div>
        
        <div class="mb-4">
            <h4 class="font-semibold text-gray-700 mb-2">Items</h4>
            <table class="w-full border-collapse">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">Code</th>
                        <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">Item</th>
                        <th class="px-3 py-2 text-right text-xs font-medium text-gray-500 uppercase">Qty</th>
                        <th class="px-3 py-2 text-right text-xs font-medium text-gray-500 uppercase">Unit Price</th>
                        <th class="px-3 py-2 text-right text-xs font-medium text-gray-500 uppercase">Total</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
    `;
    
    items.forEach(item => {
        html += `
            <tr>
                <td class="px-3 py-2 text-sm">${item.item_code || '-'}</td>
                <td class="px-3 py-2 text-sm">${item.item_name}</td>
                <td class="px-3 py-2 text-sm text-right">${item.quantity}</td>
                <td class="px-3 py-2 text-sm text-right">${currency}${parseFloat(item.unit_price).toFixed(2)}</td>
                <td class="px-3 py-2 text-sm text-right font-medium">${currency}${parseFloat(item.total_price).toFixed(2)}</td>
            </tr>
        `;
    });
    
    html += `
                </tbody>
                <tfoot class="bg-gray-50 font-medium">
                    <tr>
                        <td colspan="4" class="px-3 py-2 text-right">Total:</td>
                        <td class="px-3 py-2 text-right">${currency}${parseFloat(trans.total_amount).toFixed(2)}</td>
                    </tr>
                    <tr>
                        <td colspan="4" class="px-3 py-2 text-right text-green-600">Paid:</td>
                        <td class="px-3 py-2 text-right text-green-600">${currency}${parseFloat(trans.paid_amount).toFixed(2)}</td>
                    </tr>
                    <tr class="border-t-2 border-gray-300">
                        <td colspan="4" class="px-3 py-2 text-right font-bold">Balance:</td>
                        <td class="px-3 py-2 text-right font-bold text-red-600">${currency}${parseFloat(trans.balance_due).toFixed(2)}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    `;
    
    document.getElementById('transactionDetails').innerHTML = html;
    document.getElementById('viewTransactionModal').classList.remove('hidden');
}

// Close modals on outside click
document.addEventListener('click', function(event) {
    const modals = ['debtorModal', 'importModal', 'paymentModal', 'transactionModal', 'viewTransactionModal'];
    modals.forEach(modalId => {
        const modal = document.getElementById(modalId);
        if (modal && !modal.classList.contains('hidden')) {
            const content = modal.querySelector('.bg-white');
            if (content && !content.contains(event.target) && event.target === modal) {
                modal.classList.add('hidden');
            }
        }
    });
});
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>