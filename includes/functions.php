<?php
/**
 * IvoryPOS - Core Functions
 */

// Single source of truth for constants and the PDO connection.
// config.php auto-detects BASE_URL; database.php provides getDB().
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/database.php';

// Start session if not already started
function startSession() {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
}

// Call this at the very beginning
startSession();

// NOTE: getDB() is provided by includes/database.php (single implementation),
// which is required at the top of this file.

// Session validation function
function validateSession() {
    startSession();
    
    // Check if user is logged in
    if (!isset($_SESSION['user_id']) || !isset($_SESSION['username'])) {
        return false;
    }
    
    // Optional: Check session timeout (8 hours)
    $maxLifetime = 28800; // 8 hours in seconds
    if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > $maxLifetime)) {
        // Session expired
        session_unset();
        session_destroy();
        return false;
    }
    
    // Verify IP address and user agent (optional security)
    if (isset($_SESSION['ip_address']) && $_SESSION['ip_address'] !== ($_SERVER['REMOTE_ADDR'] ?? '')) {
        session_unset();
        session_destroy();
        return false;
    }
    
    // Update last activity time
    $_SESSION['last_activity'] = time();
    
    return true;
}

// Check if user is logged in
function isLoggedIn() {
    startSession();
    return isset($_SESSION['user_id']) && isset($_SESSION['username']);
}

// Require login with optional role check
function requireLogin($roles = null) {
    startSession();
    
    if (!isLoggedIn()) {
        $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'];
        redirect(BASE_URL . '/modules/auth/login.php');
    }
    
    // Check if session is valid
    if (!validateSession()) {
        redirect(BASE_URL . '/modules/auth/login.php');
    }
    
    // Check role if specified
    if ($roles !== null) {
        if (!hasRole($roles)) {
            setFlashMessage('error', 'You do not have permission to access this page.');
            redirect(BASE_URL . '/modules/dashboard/index.php');
        }
    }
}

// Require specific role
function requireRole($roles) {
    startSession();
    requireLogin($roles);
}

// Check if user has required role
function hasRole($roles) {
    startSession();
    if (!isLoggedIn()) {
        return false;
    }
    
    if (!is_array($roles)) {
        $roles = [$roles];
    }
    
    return in_array($_SESSION['role'] ?? '', $roles, true);
}

// Check session for AJAX requests
function checkAjaxSession() {
    startSession();
    if (!isLoggedIn() || !validateSession()) {
        http_response_code(401);
        echo json_encode(['error' => 'Unauthorized', 'redirect' => BASE_URL . '/modules/auth/login.php']);
        exit;
    }
    return true;
}

// Redirect function
function redirect($url) {
    header('Location: ' . $url);
    exit;
}

// Clean input
// Clean input - handle null values properly
function cleanInput($data) {
    if ($data === null) {
        return '';
    }
    if (is_array($data)) {
        return array_map('cleanInput', $data);
    }
    return htmlspecialchars(trim($data), ENT_QUOTES, 'UTF-8');
}

// Sanitize input (alias)
function sanitize($data) {
    return cleanInput($data);
}

// Validate email
function isValidEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

// Generate CSRF token
function generateCSRFToken() {
    startSession();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

// Validate CSRF token
function validateCSRFToken($token) {
    startSession();
    if (empty($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

// CSRF field
function csrfField() {
    return '<input type="hidden" name="csrf_token" value="' . generateCSRFToken() . '">';
}

// Flash messages
function setFlashMessage($type, $message) {
    startSession();
    $_SESSION['flash_message'] = $message;
    $_SESSION['flash_type'] = $type;
}

function showFlashMessage() {
    startSession();
    if (isset($_SESSION['flash_message'])) {
        $type = $_SESSION['flash_type'] ?? 'info';
        $message = $_SESSION['flash_message'];
        $classes = [
            'success' => 'bg-green-100 border-green-400 text-green-700',
            'error' => 'bg-red-100 border-red-400 text-red-700',
            'warning' => 'bg-yellow-100 border-yellow-400 text-yellow-700',
            'info' => 'bg-blue-100 border-blue-400 text-blue-700'
        ];
        $class = $classes[$type] ?? $classes['info'];
        echo '<div class="' . $class . ' border px-4 py-3 rounded mb-4">' . $message . '</div>';
        unset($_SESSION['flash_message'], $_SESSION['flash_type']);
    }
}

// Log activity
function logActivity($action, $type, $description) {
    try {
        $db = getDB();
        $stmt = $db->prepare("INSERT INTO activity_logs (user_id, action, type, description, ip_address, created_at) 
            VALUES (?, ?, ?, ?, ?, NOW())");
        $stmt->execute([
            $_SESSION['user_id'] ?? null,
            $action,
            $type,
            $description,
            $_SERVER['REMOTE_ADDR'] ?? null
        ]);
    } catch (Exception $e) {
        // Silent fail for logging
    }
}

// Get company settings
function getCompanySettings() {
    try {
        $db = getDB();
        $stmt = $db->query("SELECT * FROM company_settings LIMIT 1");
        return $stmt->fetch() ?: [];
    } catch (Exception $e) {
        return [];
    }
}

// Format currency
// Format currency - Fixed to handle null values
function formatCurrency($amount, $symbol = '$') {
    // Handle null or empty values
    if ($amount === null || $amount === '') {
        $amount = 0;
    }
    // Remove any non-numeric characters (except decimal point)
    $amount = floatval($amount);
    return $symbol . number_format($amount, 2);
}

// Format date
function formatDate($date, $includeTime = false) {
    if (empty($date) || $date === '0000-00-00') {
        return '-';
    }
    $format = 'M d, Y';
    if ($includeTime) {
        $format .= ' h:i A';
    }
    return date($format, strtotime($date));
}

// Format date time
function formatDateTime($date) {
    return formatDate($date, true);
}

// Get pagination
function getPagination($totalItems, $currentPage, $itemsPerPage = 10) {
    $totalPages = ceil($totalItems / $itemsPerPage);
    $offset = ($currentPage - 1) * $itemsPerPage;
    
    return [
        'total_items' => $totalItems,
        'total_pages' => $totalPages,
        'current_page' => $currentPage,
        'items_per_page' => $itemsPerPage,
        'offset' => $offset,
        'has_prev' => $currentPage > 1,
        'has_next' => $currentPage < $totalPages,
        'prev_page' => $currentPage - 1,
        'next_page' => $currentPage + 1
    ];
}

// Render pagination
function renderPagination($pagination, $baseUrl) {
    if ($pagination['total_pages'] <= 1) {
        return '';
    }
    
    $html = '<div class="flex items-center justify-between px-4 py-3 bg-white border-t border-gray-200 sm:px-6">
        <div class="flex justify-between flex-1 sm:hidden">
            <a href="' . $baseUrl . '&page=' . $pagination['prev_page'] . '" 
                class="relative inline-flex items-center px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-md hover:bg-gray-50' . (!$pagination['has_prev'] ? ' opacity-50 pointer-events-none' : '') . '">
                Previous
            </a>
            <a href="' . $baseUrl . '&page=' . $pagination['next_page'] . '" 
                class="relative inline-flex items-center px-4 py-2 ml-3 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-md hover:bg-gray-50' . (!$pagination['has_next'] ? ' opacity-50 pointer-events-none' : '') . '">
                Next
            </a>
        </div>
        <div class="hidden sm:flex sm:flex-1 sm:items-center sm:justify-between">
            <div>
                <p class="text-sm text-gray-700">
                    Showing <span class="font-medium">' . (($pagination['current_page'] - 1) * $pagination['items_per_page'] + 1) . '</span>
                    to <span class="font-medium">' . min($pagination['current_page'] * $pagination['items_per_page'], $pagination['total_items']) . '</span>
                    of <span class="font-medium">' . $pagination['total_items'] . '</span> results
                </p>
            </div>
            <div>
                <nav class="relative z-0 inline-flex rounded-md shadow-sm -space-x-px">
                    <a href="' . $baseUrl . '&page=' . $pagination['prev_page'] . '" 
                        class="relative inline-flex items-center px-2 py-2 text-sm font-medium text-gray-500 bg-white border border-gray-300 rounded-l-md hover:bg-gray-50' . (!$pagination['has_prev'] ? ' opacity-50 pointer-events-none' : '') . '">
                        <span class="sr-only">Previous</span>
                        <i class="fas fa-chevron-left"></i>
                    </a>';
    
    for ($i = 1; $i <= $pagination['total_pages']; $i++) {
        $active = $i === $pagination['current_page'] ? 'bg-blue-50 border-blue-500 text-blue-600' : 'bg-white text-gray-500 hover:bg-gray-50';
        $html .= '<a href="' . $baseUrl . '&page=' . $i . '" 
            class="relative inline-flex items-center px-4 py-2 text-sm font-medium border border-gray-300 ' . $active . '">
            ' . $i . '
        </a>';
    }
    
    $html .= '<a href="' . $baseUrl . '&page=' . $pagination['next_page'] . '" 
                        class="relative inline-flex items-center px-2 py-2 text-sm font-medium text-gray-500 bg-white border border-gray-300 rounded-r-md hover:bg-gray-50' . (!$pagination['has_next'] ? ' opacity-50 pointer-events-none' : '') . '">
                        <span class="sr-only">Next</span>
                        <i class="fas fa-chevron-right"></i>
                    </a>
                </nav>
            </div>
        </div>
    </div>';
    
    return $html;
}

// Generate customer code
function generateCustomerCode() {
    $db = getDB();
    $stmt = $db->query("SELECT MAX(CAST(SUBSTRING(customer_code, 3) AS UNSIGNED)) as max_num 
        FROM customers WHERE customer_code LIKE 'C-%'");
    $maxNum = $stmt->fetchColumn() ?: 0;
    return 'C-' . str_pad($maxNum + 1, 4, '0', STR_PAD_LEFT);
}

// Generate vendor code
function generateVendorCode() {
    $db = getDB();
    $stmt = $db->query("SELECT MAX(CAST(SUBSTRING(vendor_code, 3) AS UNSIGNED)) as max_num 
        FROM vendors WHERE vendor_code LIKE 'V-%'");
    $maxNum = $stmt->fetchColumn() ?: 0;
    return 'V-' . str_pad($maxNum + 1, 4, '0', STR_PAD_LEFT);
}

// Generate invoice number
function generateInvoiceNumber($prefix = 'INV-') {
    $db = getDB();
    $stmt = $db->query("SELECT MAX(CAST(SUBSTRING(invoice_number, LENGTH('$prefix') + 1) AS UNSIGNED)) as max_num 
        FROM invoices WHERE invoice_number LIKE '$prefix%'");
    $maxNum = $stmt->fetchColumn() ?: 0;
    return $prefix . ($maxNum + 1);
}

// Generate payment number
/**
 * Generate unique payment number
 * @param string $type 'C' for customer, 'V' for vendor
 * @return string Unique payment number
 */
function generatePaymentNumber($type = 'C') {
    $db = getDB();
    
    // Define table and prefix based on type
    if ($type === 'C') {
        $table = 'customer_payments';
        $prefix = 'PAY-C-';
    } else {
        $table = 'vendor_payments';
        $prefix = 'PAY-V-';
    }
    
    // Get the max number from existing records
    $stmt = $db->query("SELECT MAX(CAST(SUBSTRING(payment_number, " . (strlen($prefix) + 1) . ") AS UNSIGNED)) as max_num 
        FROM $table WHERE payment_number LIKE '$prefix%'");
    $maxNum = $stmt->fetchColumn();
    
    // Start from 1001 if no payments exist
    $nextNum = ($maxNum ?: 1000) + 1;
    
    // Try to find a unique number (in case of gaps or duplicates)
    $attempts = 0;
    $maxAttempts = 10;
    
    while ($attempts < $maxAttempts) {
        $paymentNumber = $prefix . $nextNum;
        
        // Check if this number already exists
        $checkStmt = $db->prepare("SELECT id FROM $table WHERE payment_number = ?");
        $checkStmt->execute([$paymentNumber]);
        
        if (!$checkStmt->fetch()) {
            // Found a unique number
            return $paymentNumber;
        }
        
        // Try the next number
        $nextNum++;
        $attempts++;
    }
    
    // Fallback: use timestamp based number (very unlikely to conflict)
    $fallbackNumber = $prefix . time() . rand(10, 99);
    
    // One final check for the fallback
    $checkStmt = $db->prepare("SELECT id FROM $table WHERE payment_number = ?");
    $checkStmt->execute([$fallbackNumber]);
    if (!$checkStmt->fetch()) {
        return $fallbackNumber;
    }
    
    // Ultimate fallback: use microtime
    return $prefix . round(microtime(true) * 1000) . rand(100, 999);
}

// Generate expense number
function generateExpenseNumber() {
    $db = getDB();
    $stmt = $db->query("SELECT MAX(CAST(SUBSTRING(expense_number, 4) AS UNSIGNED)) as max_num 
        FROM expenses WHERE expense_number LIKE 'EXP-%'");
    $maxNum = $stmt->fetchColumn() ?: 1000;
    return 'EXP-' . ($maxNum + 1);
}

// Get payment methods
function getPaymentMethods() {
    try {
        $db = getDB();
        $stmt = $db->query("SELECT * FROM payment_methods WHERE is_active = 1 AND is_deleted = 0 ORDER BY name");
        return $stmt->fetchAll();
    } catch (Exception $e) {
        return [
            ['id' => 1, 'name' => 'Cash'],
            ['id' => 2, 'name' => 'Card'],
            ['id' => 3, 'name' => 'Bank Transfer']
        ];
    }
}

// Get low stock products
function getLowStockProducts($limit = 5) {
    try {
        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM products 
            WHERE is_deleted = 0 AND type = 'product' AND quantity <= min_stock_level 
            ORDER BY quantity ASC LIMIT ?");
        $stmt->execute([$limit]);
        return $stmt->fetchAll();
    } catch (Exception $e) {
        return [];
    }
}

// Upload file
function uploadFile($file, $directory, $allowedTypes = ['jpg', 'jpeg', 'png', 'gif']) {
    $result = ['success' => false, 'file_name' => '', 'error' => ''];
    
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $result['error'] = 'Upload failed with error code: ' . $file['error'];
        return $result;
    }
    
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowedTypes)) {
        $result['error'] = 'File type not allowed. Allowed: ' . implode(', ', $allowedTypes);
        return $result;
    }
    
    $uploadPath = UPLOAD_DIR . $directory;
    if (!is_dir($uploadPath)) {
        mkdir($uploadPath, 0777, true);
    }
    
    $fileName = time() . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
    $targetPath = $uploadPath . $fileName;
    
    if (move_uploaded_file($file['tmp_name'], $targetPath)) {
        $result['success'] = true;
        $result['file_name'] = $fileName;
    } else {
        $result['error'] = 'Failed to move uploaded file';
    }
    
    return $result;
}

// Calculate invoice totals
function calculateInvoiceTotals($items, $discountType = 'fixed', $discountValue = 0) {
    $subtotal = 0;
    $taxAmount = 0;
    $discountAmount = 0;
    
    foreach ($items as $item) {
        $itemTotal = $item['quantity'] * $item['unit_price'];
        $itemTax = $itemTotal * ($item['tax_rate'] / 100);
        $subtotal += $itemTotal;
        $taxAmount += $itemTax;
    }
    
    if ($discountType === 'percentage') {
        $discountAmount = $subtotal * ($discountValue / 100);
    } else {
        $discountAmount = $discountValue;
    }
    
    $discountAmount = min($discountAmount, $subtotal);
    $totalAmount = $subtotal + $taxAmount - $discountAmount;
    
    return [
        'subtotal' => $subtotal,
        'tax_amount' => $taxAmount,
        'discount_amount' => $discountAmount,
        'total_amount' => max(0, $totalAmount)
    ];
}

// Confirm delete JavaScript
function confirmDelete() {
    return 'return confirm("Are you sure you want to delete this item? This action cannot be undone.");';
}