<?php
/**
 * IvoryPOS - Add Customer
 */

require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$db = getDB();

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
        
        // Validate
        if (empty($name)) {
            $error = 'Customer name is required.';
        } elseif ($email && !isValidEmail($email)) {
            $error = 'Please enter a valid email address.';
        } else {
            try {
                $customerCode = generateCustomerCode();
                
                $stmt = $db->prepare("INSERT INTO customers 
                    (customer_code, name, email, phone, address, city, state, zip_code, country, tax_number, credit_limit, created_by) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                
                $stmt->execute([
                    $customerCode, $name, $email, $phone, $address, $city, $state, 
                    $zipCode, $country, $taxNumber, $creditLimit, $_SESSION['user_id']
                ]);
                
                logActivity('Create', 'Customer', "Added customer: $name ($customerCode)");
                
                setFlashMessage('success', 'Customer added successfully!');
                redirect(BASE_URL . '/modules/customers/index.php');
                
            } catch (Exception $e) {
                $error = 'Error adding customer: ' . $e->getMessage();
            }
        }
    }
}

$pageTitle = 'Add Customer';
$activeMenu = 'contacts';
include __DIR__ . '/../../includes/header.php';
?>

<!-- Page Header -->
<div class="flex justify-between items-center mb-6">
    <h1 class="text-2xl font-bold text-gray-800">Add Customer</h1>
    <a href="<?php echo BASE_URL; ?>/modules/customers/index.php" 
        class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg">
        <i class="fas fa-arrow-left mr-2"></i>Back
    </a>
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
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                    placeholder="Enter customer name">
            </div>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Email</label>
                <input type="email" name="email" 
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                    placeholder="customer@example.com">
            </div>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Phone</label>
                <input type="text" name="phone" 
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                    placeholder="Phone number">
            </div>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Tax Number</label>
                <input type="text" name="tax_number" 
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                    placeholder="VAT/Tax number">
            </div>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Credit Limit</label>
                <input type="number" name="credit_limit" step="0.01" min="0" value="0"
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
            </div>
        </div>
        
        <!-- Address Information -->
        <div class="space-y-4">
            <h3 class="text-lg font-bold text-gray-800 border-b pb-2">Address Information</h3>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Address</label>
                <textarea name="address" rows="3" 
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                    placeholder="Street address"></textarea>
            </div>
            
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-gray-700 font-medium mb-2">City</label>
                    <input type="text" name="city" 
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                </div>
                
                <div>
                    <label class="block text-gray-700 font-medium mb-2">State</label>
                    <input type="text" name="state" 
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                </div>
            </div>
            
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-gray-700 font-medium mb-2">ZIP Code</label>
                    <input type="text" name="zip_code" 
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                </div>
                
                <div>
                    <label class="block text-gray-700 font-medium mb-2">Country</label>
                    <input type="text" name="country" value="USA"
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                </div>
            </div>
        </div>
    </div>
    
    <div class="flex justify-end space-x-4 mt-6 pt-6 border-t">
        <a href="<?php echo BASE_URL; ?>/modules/customers/index.php" 
            class="bg-gray-500 hover:bg-gray-600 text-white px-6 py-3 rounded-lg">
            Cancel
        </a>
        <button type="submit" 
            class="bg-blue-500 hover:bg-blue-600 text-white px-6 py-3 rounded-lg font-medium">
            <i class="fas fa-save mr-2"></i>Save Customer
        </button>
    </div>
</form>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
