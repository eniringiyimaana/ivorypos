<?php
/**
 * IvoryPOS - Edit User
 */

require_once __DIR__ . '/../../includes/functions.php';
requireRole(['owner']);

$db = getDB();

$id = $_GET['id'] ?? null;

if (!$id) {
    setFlashMessage('error', 'User ID is required.');
    redirect(BASE_URL . '/modules/settings/users.php');
}

// Get user details - use FETCH_ASSOC to ensure associative array
$stmt = $db->prepare("SELECT * FROM users WHERE id = ? AND is_deleted = 0");
$stmt->execute([$id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    setFlashMessage('error', 'User not found.');
    redirect(BASE_URL . '/modules/settings/users.php');
}

// Prevent editing own role (optional safety measure)
$isOwnAccount = ($id == $_SESSION['user_id']);

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid request. Please try again.';
    } else {
        $fullName = cleanInput($_POST['full_name']);
        $email = cleanInput($_POST['email']);
        $phone = cleanInput($_POST['phone']);
        $role = $_POST['role'];
        $isActive = isset($_POST['is_active']) ? 1 : 0;
        $newPassword = $_POST['new_password'] ?? '';

        // Validate
        if (empty($fullName)) {
            $error = 'Full name is required.';
        } elseif ($email && !isValidEmail($email)) {
            $error = 'Please enter a valid email address.';
        } elseif ($newPassword && strlen($newPassword) < 6) {
            $error = 'Password must be at least 6 characters long.';
        } else {
            try {
                // Check if email exists for other users
                if ($email) {
                    $checkStmt = $db->prepare("SELECT id FROM users WHERE email = ? AND id != ? AND is_deleted = 0");
                    $checkStmt->execute([$email, $id]);
                    if ($checkStmt->fetch()) {
                        $error = 'Email address already in use by another user.';
                    }
                }

                if (empty($error)) {
                    // Build update query
                    $updateFields = ["full_name = ?", "email = ?", "phone = ?", "role = ?", "is_active = ?"];
                    $params = [$fullName, $email, $phone, $role, $isActive];

                    // Update password if provided
                    if (!empty($newPassword)) {
                        $updateFields[] = "password = ?";
                        $params[] = password_hash($newPassword, PASSWORD_DEFAULT);
                    }

                    $params[] = $id; // for WHERE clause

                    $sql = "UPDATE users SET " . implode(", ", $updateFields) . " WHERE id = ?";
                    $stmt = $db->prepare($sql);
                    $stmt->execute($params);

                    logActivity('Update', 'User', "Updated user: {$user['username']} ($role)");

                    setFlashMessage('success', 'User updated successfully!');
                    redirect(BASE_URL . '/modules/settings/users.php');
                }
            } catch (Exception $e) {
                $error = 'Error updating user: ' . $e->getMessage();
            }
        }
    }
}

$pageTitle = 'Edit User - ' . ($user['full_name'] ?? 'Unknown');
$activeMenu = 'settings';
include __DIR__ . '/../../includes/header.php';
?>

<!-- Page Header -->
<div class="flex justify-between items-center mb-6">
    <h1 class="text-2xl font-bold text-gray-800">Edit User</h1>
    <div class="flex space-x-2">
        <a href="<?php echo BASE_URL; ?>/modules/settings/users.php" 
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

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <!-- Edit Form -->
    <div class="lg:col-span-2">
        <form method="POST" action="" class="bg-white rounded-xl shadow-md p-6">
            <?php echo csrfField(); ?>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div class="space-y-4">
                    <div>
                        <label class="block text-gray-700 font-medium mb-2">Username</label>
                        <input type="text" disabled 
                            value="<?php echo htmlspecialchars($user['username'] ?? ''); ?>"
                            class="w-full px-4 py-2 border border-gray-300 rounded-lg bg-gray-100 text-gray-600">
                        <p class="text-sm text-gray-500 mt-1">Username cannot be changed</p>
                    </div>

                    <div>
                        <label class="block text-gray-700 font-medium mb-2">Full Name *</label>
                        <input type="text" name="full_name" required 
                            value="<?php echo htmlspecialchars($user['full_name'] ?? ''); ?>"
                            class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                    </div>

                    <div>
                        <label class="block text-gray-700 font-medium mb-2">Email</label>
                        <input type="email" name="email" 
                            value="<?php echo htmlspecialchars($user['email'] ?? ''); ?>"
                            class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                    </div>

                    <div>
                        <label class="block text-gray-700 font-medium mb-2">Phone</label>
                        <input type="text" name="phone" 
                            value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>"
                            class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                    </div>
                </div>

                <div class="space-y-4">
                    <div>
                        <label class="block text-gray-700 font-medium mb-2">Role *</label>
                        <select name="role" required <?php echo $isOwnAccount ? 'disabled' : ''; ?>
                            class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 <?php echo $isOwnAccount ? 'bg-gray-100 text-gray-600' : ''; ?>">
                            <option value="cashier" <?php echo ($user['role'] ?? '') === 'cashier' ? 'selected' : ''; ?>>Cashier</option>
                            <option value="manager" <?php echo ($user['role'] ?? '') === 'manager' ? 'selected' : ''; ?>>Manager</option>
                            <option value="owner" <?php echo ($user['role'] ?? '') === 'owner' ? 'selected' : ''; ?>>Owner</option>
                        </select>
                        <?php if ($isOwnAccount): ?>
                        <p class="text-sm text-gray-500 mt-1">You cannot change your own role</p>
                        <?php else: ?>
                        <p class="text-sm text-gray-500 mt-1">
                            <strong>Owner:</strong> Full access | 
                            <strong>Manager:</strong> Most features | 
                            <strong>Cashier:</strong> Sales only
                        </p>
                        <?php endif; ?>
                    </div>

                    <div>
                        <label class="block text-gray-700 font-medium mb-2">New Password</label>
                        <input type="password" name="new_password" minlength="6"
                            class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                            placeholder="Leave blank to keep current password">
                        <p class="text-sm text-gray-500 mt-1">Minimum 6 characters if changing</p>
                    </div>

                    <div class="flex items-center bg-gray-50 p-3 rounded-lg">
                        <input type="checkbox" name="is_active" id="is_active" value="1" <?php echo $isOwnAccount ? 'disabled' : ''; ?>
                            <?php echo ($user['is_active'] ?? 0) ? 'checked' : ''; ?>
                            class="w-4 h-4 text-blue-600 rounded focus:ring-blue-500">
                        <label for="is_active" class="ml-2 text-gray-700">
                            User is active
                        </label>
                    </div>
                    <?php if ($isOwnAccount): ?>
                    <p class="text-sm text-gray-500">You cannot deactivate your own account</p>
                    <?php endif; ?>
                </div>
            </div>

            <div class="flex justify-end space-x-4 mt-6 pt-6 border-t">
                <a href="<?php echo BASE_URL; ?>/modules/settings/users.php" 
                    class="bg-gray-500 hover:bg-gray-600 text-white px-6 py-3 rounded-lg">
                    Cancel
                </a>
                <button type="submit" 
                    class="bg-blue-500 hover:bg-blue-600 text-white px-6 py-3 rounded-lg font-medium">
                    <i class="fas fa-save mr-2"></i>Update User
                </button>
            </div>
        </form>
    </div>

    <!-- Sidebar Info -->
    <div class="space-y-6">
        <!-- User Info Card -->
        <div class="bg-white rounded-xl shadow-md p-6">
            <div class="text-center mb-4">
                <div class="w-20 h-20 bg-blue-100 rounded-full flex items-center justify-center mx-auto mb-3">
                    <span class="text-blue-600 font-bold text-2xl">
                        <?php echo strtoupper(substr($user['full_name'] ?? 'U', 0, 1)); ?>
                    </span>
                </div>
                <h3 class="font-bold text-gray-800"><?php echo htmlspecialchars($user['full_name'] ?? 'Unknown'); ?></h3>
                <p class="text-gray-500"><?php echo htmlspecialchars($user['username'] ?? ''); ?></p>
            </div>

            <div class="border-t pt-4 space-y-2 text-sm">
                <div class="flex justify-between">
                    <span class="text-gray-500">Role</span>
                    <span class="px-2 py-1 text-xs rounded-full 
                        <?php 
                        $userRole = $user['role'] ?? 'cashier';
                        echo $userRole === 'owner' ? 'bg-purple-100 text-purple-700' : 
                            ($userRole === 'manager' ? 'bg-blue-100 text-blue-700' : 'bg-green-100 text-green-700'); 
                        ?>">
                        <?php echo ucfirst($userRole); ?>
                    </span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Status</span>
                    <span class="<?php echo ($user['is_active'] ?? 0) ? 'text-green-600' : 'text-gray-600'; ?>">
                        <?php echo ($user['is_active'] ?? 0) ? 'Active' : 'Inactive'; ?>
                    </span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Last Login</span>
                    <span class="text-gray-700">
                        <?php echo !empty($user['last_login']) ? formatDateTime($user['last_login']) : 'Never'; ?>
                    </span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Created</span>
                    <span class="text-gray-700">
                        <?php echo !empty($user['created_at']) ? formatDateTime($user['created_at']) : 'N/A'; ?>
                    </span>
                </div>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="bg-white rounded-xl shadow-md p-6">
            <h3 class="font-bold text-gray-800 mb-4">Quick Actions</h3>
            <div class="space-y-2">
                <?php if (!$isOwnAccount): ?>
                <a href="<?php echo BASE_URL; ?>/modules/settings/users.php?action=delete&id=<?php echo $user['id']; ?>" 
                    onclick="return confirm('Are you sure you want to delete this user? This action cannot be undone.')"
                    class="block w-full text-center bg-red-500 hover:bg-red-600 text-white px-4 py-2 rounded-lg">
                    <i class="fas fa-trash mr-2"></i>Delete User
                </a>
                <?php else: ?>
                <button disabled class="block w-full text-center bg-gray-300 text-gray-500 px-4 py-2 rounded-lg cursor-not-allowed">
                    <i class="fas fa-trash mr-2"></i>Cannot Delete Self
                </button>
                <?php endif; ?>
            </div>
        </div>

        <!-- Role Permissions Info -->
        <div class="bg-white rounded-xl shadow-md p-6">
            <h3 class="font-bold text-gray-800 mb-4">Role Permissions</h3>
            <div class="space-y-3 text-sm">
                <div class="flex items-start">
                    <i class="fas fa-crown text-purple-500 mt-1 mr-2"></i>
                    <div>
                        <span class="font-medium">Owner</span>
                        <p class="text-gray-500">Full system access, user management, settings</p>
                    </div>
                </div>
                <div class="flex items-start">
                    <i class="fas fa-user-tie text-blue-500 mt-1 mr-2"></i>
                    <div>
                        <span class="font-medium">Manager</span>
                        <p class="text-gray-500">Sales, inventory, reports, no user management</p>
                    </div>
                </div>
                <div class="flex items-start">
                    <i class="fas fa-cash-register text-green-500 mt-1 mr-2"></i>
                    <div>
                        <span class="font-medium">Cashier</span>
                        <p class="text-gray-500">Sales only, limited access</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>