<?php
/**
 * IvoryPOS - Company Settings
 */

require_once __DIR__ . '/../../includes/functions.php';
requireRole(['owner', 'manager']);

$db = getDB();

// Get current settings
$stmt = $db->query("SELECT * FROM company_settings LIMIT 1");
$settings = $stmt->fetch();

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid request. Please try again.';
    } else {
        $companyName = cleanInput($_POST['company_name']);
        $address = cleanInput($_POST['address']);
        $city = cleanInput($_POST['city']);
        $state = cleanInput($_POST['state']);
        $zipCode = cleanInput($_POST['zip_code']);
        $country = cleanInput($_POST['country']);
        $phone = cleanInput($_POST['phone']);
        $email = cleanInput($_POST['email']);
        $website = cleanInput($_POST['website']);
        $taxNumber = cleanInput($_POST['tax_number']);
        $defaultTaxRate = floatval($_POST['default_tax_rate']);
        $currencySymbol = cleanInput($_POST['currency_symbol']);
        $currencyCode = cleanInput($_POST['currency_code']);
        $invoicePrefix = cleanInput($_POST['invoice_prefix']);
        $receiptHeader = cleanInput($_POST['receipt_header']);
        $receiptFooter = cleanInput($_POST['receipt_footer']);
        
        try {
            // Handle logo upload
            $logoPath = $settings['company_logo'];
            if (isset($_FILES['company_logo']) && $_FILES['company_logo']['tmp_name']) {
                $upload = uploadFile($_FILES['company_logo'], 'company/', ['jpg', 'jpeg', 'png']);
                if ($upload['success']) {
                    $logoPath = $upload['file_name'];
                }
            }
            
            $stmt = $db->prepare("UPDATE company_settings SET 
                company_name = ?, company_logo = ?, address = ?, city = ?, state = ?, 
                zip_code = ?, country = ?, phone = ?, email = ?, website = ?, 
                tax_number = ?, default_tax_rate = ?, currency_symbol = ?, currency_code = ?, 
                invoice_prefix = ?, receipt_header = ?, receipt_footer = ?
                WHERE id = 1");
            
            $stmt->execute([
                $companyName, $logoPath, $address, $city, $state, $zipCode, $country,
                $phone, $email, $website, $taxNumber, $defaultTaxRate, $currencySymbol,
                $currencyCode, $invoicePrefix, $receiptHeader, $receiptFooter
            ]);
            
            logActivity('Update', 'Settings', 'Updated company settings');
            
            setFlashMessage('success', 'Company settings updated successfully!');
            redirect(BASE_URL . '/modules/settings/company.php');
            
        } catch (Exception $e) {
            $error = 'Error updating settings: ' . $e->getMessage();
        }
    }
}

$pageTitle = 'Company Settings';
$activeMenu = 'settings';
include __DIR__ . '/../../includes/header.php';
?>

<!-- Page Header -->
<div class="flex justify-between items-center mb-6">
    <h1 class="text-2xl font-bold text-gray-800">Company Settings</h1>
    <a href="<?php echo BASE_URL; ?>/modules/dashboard/index.php" 
        class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg">
        <i class="fas fa-arrow-left mr-2"></i>Back
    </a>
</div>

<?php if ($error): ?>
<div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4">
    <i class="fas fa-exclamation-circle mr-2"></i><?php echo $error; ?>
</div>
<?php endif; ?>

<form method="POST" action="" enctype="multipart/form-data" class="bg-white rounded-xl shadow-md p-6">
    <?php echo csrfField(); ?>
    
    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
        <!-- Company Information -->
        <div class="space-y-4">
            <h3 class="text-lg font-bold text-gray-800 border-b pb-2">Company Information</h3>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Company Name *</label>
                <input type="text" name="company_name" required 
                    value="<?php echo htmlspecialchars($settings['company_name']); ?>"
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
            </div>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Company Logo</label>
                <?php if ($settings['company_logo']): ?>
                <div class="mb-2">
                    <img src="<?php echo UPLOAD_URL . 'company/' . $settings['company_logo']; ?>" 
                        alt="Logo" class="h-16">
                </div>
                <?php endif; ?>
                <input type="file" name="company_logo" accept="image/*"
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
            </div>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Address</label>
                <textarea name="address" rows="3" 
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"><?php echo htmlspecialchars($settings['address']); ?></textarea>
            </div>
            
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-gray-700 font-medium mb-2">City</label>
                    <input type="text" name="city" 
                        value="<?php echo htmlspecialchars($settings['city']); ?>"
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-gray-700 font-medium mb-2">State</label>
                    <input type="text" name="state" 
                        value="<?php echo htmlspecialchars($settings['state']); ?>"
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                </div>
            </div>
            
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-gray-700 font-medium mb-2">ZIP Code</label>
                    <input type="text" name="zip_code" 
                        value="<?php echo htmlspecialchars($settings['zip_code']); ?>"
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-gray-700 font-medium mb-2">Country</label>
                    <input type="text" name="country" 
                        value="<?php echo htmlspecialchars($settings['country']); ?>"
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                </div>
            </div>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Phone</label>
                <input type="text" name="phone" 
                    value="<?php echo htmlspecialchars($settings['phone']); ?>"
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
            </div>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Email</label>
                <input type="email" name="email" 
                    value="<?php echo htmlspecialchars($settings['email']); ?>"
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
            </div>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Website</label>
                <input type="text" name="website" 
                    value="<?php echo htmlspecialchars($settings['website']); ?>"
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
            </div>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Tax Number</label>
                <input type="text" name="tax_number" 
                    value="<?php echo htmlspecialchars($settings['tax_number']); ?>"
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
            </div>
        </div>
        
        <!-- System Settings -->
        <div class="space-y-4">
            <h3 class="text-lg font-bold text-gray-800 border-b pb-2">System Settings</h3>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Default Tax Rate (%)</label>
                <input type="number" name="default_tax_rate" step="0.01" min="0" 
                    value="<?php echo $settings['default_tax_rate']; ?>"
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
            </div>
            
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-gray-700 font-medium mb-2">Currency Symbol</label>
                    <input type="text" name="currency_symbol" 
                        value="<?php echo htmlspecialchars($settings['currency_symbol']); ?>"
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-gray-700 font-medium mb-2">Currency Code</label>
                    <input type="text" name="currency_code" 
                        value="<?php echo htmlspecialchars($settings['currency_code']); ?>"
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                </div>
            </div>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Invoice Prefix</label>
                <input type="text" name="invoice_prefix" 
                    value="<?php echo htmlspecialchars($settings['invoice_prefix']); ?>"
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
            </div>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Receipt Header</label>
                <textarea name="receipt_header" rows="3" 
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                    placeholder="Text to appear at the top of receipts"><?php echo htmlspecialchars($settings['receipt_header']); ?></textarea>
            </div>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Receipt Footer</label>
                <textarea name="receipt_footer" rows="3" 
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                    placeholder="Text to appear at the bottom of receipts"><?php echo htmlspecialchars($settings['receipt_footer']); ?></textarea>
            </div>
        </div>
    </div>
    
    <div class="flex justify-end space-x-4 mt-6 pt-6 border-t">
        <a href="<?php echo BASE_URL; ?>/modules/dashboard/index.php" 
            class="bg-gray-500 hover:bg-gray-600 text-white px-6 py-3 rounded-lg">
            Cancel
        </a>
        <button type="submit" 
            class="bg-blue-500 hover:bg-blue-600 text-white px-6 py-3 rounded-lg font-medium">
            <i class="fas fa-save mr-2"></i>Save Settings
        </button>
    </div>
</form>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
