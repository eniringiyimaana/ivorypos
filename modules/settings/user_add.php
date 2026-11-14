<?php
/**
 * IvoryPOS - Add User
 */

require_once __DIR__ . '/../../includes/functions.php';
requireRole(['owner']);

$db = getDB();

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid request. Please try again.';
    } else {
        $username = cleanInput($_POST['username']);
        $password = $_POST['password'];
        $fullName = cleanInput($_POST['full_name']);
        $email = cleanInput($_POST['email']);
        $phone = cleanInput($_POST['phone']);
        $role = $_POST['role'];
        
        // Validate
        if (empty($username) || empty($password) || empty($fullName)) {
            $error = 'Username, password, and full name are required.';
        } elseif (strlen($password) < 6) {
            $error = 'Password must be at least 6 characters long.';
        } elseif ($email && !isValidEmail($email)) {
            $error = 'Please enter a valid email address.';
        } else {
            try {
                $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                
                $stmt = $db->prepare("INSERT INTO users 
                    (username, password, full_name, email, phone, role, created_by) 
                    VALUES (?, ?, ?, ?, ?, ?, ?)");
                
                $stmt->execute([
                    $username, $hashedPassword, $fullName, $email, $phone, $role, $_SESSION['user_id']
                ]);
                
                logActivity('Create', 'User', "Added user: $username ($role)");
                
                setFlashMessage('success', 'User added successfully!');
                redirect(BASE_URL . '/modules/settings/users.php');
                
            } catch (PDOException $e) {
                if ($e->getCode() == 23000) {
                    $error = 'Username already exists. Please choose a different username.';
                } else {
                    $error = 'Error adding user: ' . $e->getMessage();
                }
            }
        }
    }
}

$pageTitle = 'Add User';
$activeMenu = 'settings';
include __DIR__ . '/../../includes/header.php';
?>

<!-- Page Header -->
<div class="flex justify-between items-center mb-6">
    <h1 class="text-2xl font-bold text-gray-800">Add User</h1>
    <a href="<?php echo BASE_URL; ?>/modules/settings/users.php" 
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
        <div class="space-y-4">
            <div>
                <label class="block text-gray-700 font-medium mb-2">Username *</label>
                <input type="text" name="username" required 
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                    placeholder="Enter username">
            </div>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Password *</label>
                <input type="password" name="password" required minlength="6"
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                    placeholder="Minimum 6 characters">
            </div>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Full Name *</label>
                <input type="text" name="full_name" required 
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                    placeholder="Enter full name">
            </div>
        </div>
        
        <div class="space-y-4">
            <div>
                <label class="block text-gray-700 font-medium mb-2">Email</label>
                <input type="email" name="email" 
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                    placeholder="user@example.com">
            </div>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Phone</label>
                <input type="text" name="phone" 
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                    placeholder="Phone number">
            </div>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Role *</label>
                <select name="role" required
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                    <option value="cashier">Cashier</option>
                    <option value="manager">Manager</option>
                    <option value="owner">Owner</option>
                </select>
                <p class="text-sm text-gray-500 mt-1">
                    <strong>Owner:</strong> Full access | 
                    <strong>Manager:</strong> Most features | 
                    <strong>Cashier:</strong> Sales only
                </p>
            </div>
        </div>
    </div>
    
    <div class="flex justify-end space-x-4 mt-6 pt-6 border-t">
        <a href="<?php echo BASE_URL; ?>/modules/settings/users.php" 
            class="bg-gray-500 hover:bg-gray-600 text-white px-6 py-3 rounded-lg">
            Cancel
        </a>
        <button type="submit" 
            class="bg-blue-500 hover:bg-blue-600 text-white px-6 py-3 rounded-lg font-medium">
            <i class="fas fa-save mr-2"></i>Save User
        </button>
    </div>
</form>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
