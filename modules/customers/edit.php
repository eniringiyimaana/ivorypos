<?php
/**
 * IvoryPOS - Edit Customer
 */

require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$db = getDB();

$id = $_GET['id'] ?? null;

if (!$id) {
    setFlashMessage('error', 'Customer ID is required.');
    redirect(BASE_URL . '/modules/customers/index.php');
}

// Get customer details
$stmt = $db->prepare("SELECT * FROM customers WHERE id = ? AND is_deleted = 0");
$stmt->execute([$id]);
$customer = $stmt->fetch();

if (!$customer) {
    setFlashMessage('error', 'Customer not found.');
    redirect(BASE_URL . '/modules/customers/index.php');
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
        $creditLimit = floatval($_POST['credit_limit']);
        $isActive = isset($_POST['is_active']) ? 1 : 0;
        
        // Validate
        if (empty($name)) {
            $error = 'Customer name is required.';
        } elseif ($email && !isValidEmail($email)) {
            $error = 'Please enter a valid email address.';
        } else {
            try {
                // Check if email exists for other customers
                if ($email) {
                    $checkStmt = $db->prepare("SELECT id FROM customers WHERE email = ? AND id != ? AND is_deleted = 0");
                    $checkStmt->execute([$email, $id]);
                    if ($checkStmt->fetch()) {
                        $error = 'Email address already in use by another customer.';
                    }
                }
                
                if (empty($error)) {
                    $stmt = $db->prepare("UPDATE customers SET 
                        name = ?, email = ?, phone = ?, address = ?, city = ?, state = ?, 
                        zip_code = ?, country = ?, tax_number = ?, credit_limit = ?, is_active = ? 
                        WHERE id = ?");
                    
                    $stmt->execute([
                        $name, $email, $phone, $address, $city, $state, 
                        $zipCode, $country, $taxNumber, $creditLimit, $isActive, $id
                    ]);
                    
                    logActivity('Update', 'Customer', "Updated customer: $name ({$customer['customer_code']})");
                    
                    setFlashMessage('success', 'Customer updated successfully!');
                    redirect(BASE_URL . '/modules/customers/view.php?id=' . $id);
                }
            } catch (Exception $e) {
                $error = 'Error updating customer: ' . $e->getMessage();
            }
        }
    }
}

$pageTitle = 'Edit Customer - ' . $customer['name'];
$activeMenu = 'contacts';
include __DIR__ . '/../../includes/header.php';
?>

<!-- Page Header -->
<div class="flex justify-between items-center mb-6">
    <h1 class="text-2xl font-bold text-gray-800">Edit Customer</h1>
    <div class="flex space-x-2">
        <a href="<?php echo BASE_URL; ?>/modules/customers/view.php?id=<?php echo $customer['id']; ?>" 
            class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-eye mr-2"></i>View
        </a>
        <a href="<?php echo BASE_URL; ?>/modules/customers/index.php" 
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
                <label class="block text-gray-700 font-medium mb-2">Customer Name *</label>
                <input type="text" name="name" required 
                    value="<?php echo htmlspecialchars($customer['name']); ?>"
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
            </div>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Email</label>
                <input type="email" name="email" 
                    value="<?php echo htmlspecialchars($customer['email']); ?>"
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
            </div>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Phone</label>
                <input type="text" name="phone" 
                    value="<?php echo htmlspecialchars($customer['phone']); ?>"
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
            </div>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Tax Number</label>
                <input type="text" name="tax_number" 
                    value="<?php echo htmlspecialchars($customer['tax_number']); ?>"
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
            </div>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Credit Limit</label>
                <input type="number" name="credit_limit" step="0.01" min="0" 
                    value="<?php echo $customer['credit_limit']; ?>"
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
            </div>
            
            <div class="flex items-center bg-gray-50 p-3 rounded-lg">
                <input type="checkbox" name="is_active" id="is_active" value="1"
                    <?php echo $customer['is_active'] ? 'checked' : ''; ?>
                    class="w-4 h-4 text-blue-600 rounded focus:ring-blue-500">
                <label for="is_active" class="ml-2 text-gray-700">
                    Customer is active
                </label>
            </div>
        </div>
        
        <!-- Address Information -->
        <div class="space-y-4">
            <h3 class="text-lg font-bold text-gray-800 border-b pb-2">Address Information</h3>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Address</label>
                <textarea name="address" rows="3" 
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"><?php echo htmlspecialchars($customer['address']); ?></textarea>
            </div>
            
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-gray-700 font-medium mb-2">City</label>
                    <input type="text" name="city" 
                        value="<?php echo htmlspecialchars($customer['city']); ?>"
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                </div>
                
                <div>
                    <label class="block text-gray-700 font-medium mb-2">State</label>
                    <input type="text" name="state" 
                        value="<?php echo htmlspecialchars($customer['state']); ?>"
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                </div>
            </div>
            
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-gray-700 font-medium mb-2">ZIP Code</label>
                    <input type="text" name="zip_code" 
                        value="<?php echo htmlspecialchars($customer['zip_code']); ?>"
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                </div>
                
                <div>
                    <label class="block text-gray-700 font-medium mb-2">Country</label>
                    <input type="text" name="country" 
                        value="<?php echo htmlspecialchars($customer['country']); ?>"
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                </div>
            </div>
        </div>
    </div>
    
    <div class="flex justify-end space-x-4 mt-6 pt-6 border-t">
        <a href="<?php echo BASE_URL; ?>/modules/customers/view.php?id=<?php echo $customer['id']; ?>" 
            class="bg-gray-500 hover:bg-gray-600 text-white px-6 py-3 rounded-lg">
            Cancel
        </a>
        <button type="submit" 
            class="bg-blue-500 hover:bg-blue-600 text-white px-6 py-3 rounded-lg font-medium">
            <i class="fas fa-save mr-2"></i>Update Customer
        </button>
    </div>
</form>

<?php include __DIR__ . '/../../includes/footer.php'; ?>