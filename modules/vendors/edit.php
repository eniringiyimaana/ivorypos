<?php
/**
 * IvoryPOS - Edit Vendor
 */

require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$db = getDB();

$id = $_GET['id'] ?? null;

if (!$id) {
    setFlashMessage('error', 'Vendor ID is required.');
    redirect(BASE_URL . '/modules/vendors/index.php');
}

// Get vendor details
$stmt = $db->prepare("SELECT * FROM vendors WHERE id = ? AND is_deleted = 0");
$stmt->execute([$id]);
$vendor = $stmt->fetch();

if (!$vendor) {
    setFlashMessage('error', 'Vendor not found.');
    redirect(BASE_URL . '/modules/vendors/index.php');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid request. Please try again.';
    } else {
        $name = cleanInput($_POST['name']);
        $email = cleanInput($_POST['email']);
        $phone = cleanInput($_POST['phone']);
        $address = cleanInput($_POST['address']);
        $city = cleanInput($_POST['city']);
        $state = cleanInput($_POST['state']);
        $zipCode = cleanInput($_POST['zip_code']);
        $country = cleanInput($_POST['country']);
        $taxNumber = cleanInput($_POST['tax_number']);
        $isActive = isset($_POST['is_active']) ? 1 : 0;
        
        // Validate
        if (empty($name)) {
            $error = 'Vendor name is required.';
        } elseif ($email && !isValidEmail($email)) {
            $error = 'Please enter a valid email address.';
        } else {
            try {
                // Check if email exists for other vendors
                if ($email) {
                    $checkStmt = $db->prepare("SELECT id FROM vendors WHERE email = ? AND id != ? AND is_deleted = 0");
                    $checkStmt->execute([$email, $id]);
                    if ($checkStmt->fetch()) {
                        $error = 'Email address already in use by another vendor.';
                    }
                }
                
                if (empty($error)) {
                    $stmt = $db->prepare("UPDATE vendors SET 
                        name = ?, email = ?, phone = ?, address = ?, city = ?, state = ?, 
                        zip_code = ?, country = ?, tax_number = ?, is_active = ? 
                        WHERE id = ?");
                    
                    $stmt->execute([
                        $name, $email, $phone, $address, $city, $state, 
                        $zipCode, $country, $taxNumber, $isActive, $id
                    ]);
                    
                    logActivity('Update', 'Vendor', "Updated vendor: $name ({$vendor['vendor_code']})");
                    
                    setFlashMessage('success', 'Vendor updated successfully!');
                    redirect(BASE_URL . '/modules/vendors/view.php?id=' . $id);
                }
            } catch (Exception $e) {
                $error = 'Error updating vendor: ' . $e->getMessage();
            }
        }
    }
}

$pageTitle = 'Edit Vendor - ' . $vendor['name'];
$activeMenu = 'contacts';
include __DIR__ . '/../../includes/header.php';
?>

<!-- Page Header -->
<div class="flex justify-between items-center mb-6">
    <h1 class="text-2xl font-bold text-gray-800">Edit Vendor</h1>
    <div class="flex space-x-2">
        <a href="<?php echo BASE_URL; ?>/modules/vendors/view.php?id=<?php echo $vendor['id']; ?>" 
            class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-eye mr-2"></i>View
        </a>
        <a href="<?php echo BASE_URL; ?>/modules/vendors/index.php" 
            class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-arrow-left mr-2"></i>Back
        </a>
    </div>
</div>

<?php if ($error): ?>
<div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4">
    <i class="fas fa-exclamation-circle mr-2"></i><?php echo $error; ?>
</div>
<?php endif; ?>

<form method="POST" action="" class="bg-white rounded-xl shadow-md p-6">
    <?php echo csrfField(); ?>
    
    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
        <!-- Basic Information -->
        <div class="space-y-4">
            <h3 class="text-lg font-bold text-gray-800 border-b pb-2">Basic Information</h3>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Vendor Name *</label>
                <input type="text" name="name" required 
                    value="<?php echo htmlspecialchars($vendor['name']); ?>"
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
            </div>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Email</label>
                <input type="email" name="email" 
                    value="<?php echo htmlspecialchars($vendor['email']); ?>"
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
            </div>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Phone</label>
                <input type="text" name="phone" 
                    value="<?php echo htmlspecialchars($vendor['phone']); ?>"
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
            </div>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Tax Number</label>
                <input type="text" name="tax_number" 
                    value="<?php echo htmlspecialchars($vendor['tax_number']); ?>"
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
            </div>
            
            <div class="flex items-center bg-gray-50 p-3 rounded-lg">
                <input type="checkbox" name="is_active" id="is_active" value="1"
                    <?php echo $vendor['is_active'] ? 'checked' : ''; ?>
                    class="w-4 h-4 text-blue-600 rounded focus:ring-blue-500">
                <label for="is_active" class="ml-2 text-gray-700">
                    Vendor is active
                </label>
            </div>
        </div>
        
        <!-- Address Information -->
        <div class="space-y-4">
            <h3 class="text-lg font-bold text-gray-800 border-b pb-2">Address Information</h3>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Address</label>
                <textarea name="address" rows="3" 
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"><?php echo htmlspecialchars($vendor['address']); ?></textarea>
            </div>
            
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-gray-700 font-medium mb-2">City</label>
                    <input type="text" name="city" 
                        value="<?php echo htmlspecialchars($vendor['city']); ?>"
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                </div>
                
                <div>
                    <label class="block text-gray-700 font-medium mb-2">State</label>
                    <input type="text" name="state" 
                        value="<?php echo htmlspecialchars($vendor['state']); ?>"
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                </div>
            </div>
            
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-gray-700 font-medium mb-2">ZIP Code</label>
                    <input type="text" name="zip_code" 
                        value="<?php echo htmlspecialchars($vendor['zip_code']); ?>"
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                </div>
                
                <div>
                    <label class="block text-gray-700 font-medium mb-2">Country</label>
                    <input type="text" name="country" 
                        value="<?php echo htmlspecialchars($vendor['country']); ?>"
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                </div>
            </div>
        </div>
    </div>
    
    <div class="flex justify-end space-x-4 mt-6 pt-6 border-t">
        <a href="<?php echo BASE_URL; ?>/modules/vendors/view.php?id=<?php echo $vendor['id']; ?>" 
            class="bg-gray-500 hover:bg-gray-600 text-white px-6 py-3 rounded-lg">
            Cancel
        </a>
        <button type="submit" 
            class="bg-blue-500 hover:bg-blue-600 text-white px-6 py-3 rounded-lg font-medium">
            <i class="fas fa-save mr-2"></i>Update Vendor
        </button>
    </div>
</form>

<?php include __DIR__ . '/../../includes/footer.php'; ?>