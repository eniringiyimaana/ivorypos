<?php
/**
 * IvoryPOS - User Profile
 */

require_once __DIR__ . '/../../includes/functions.php';
requireRole(['owner', 'manager', 'cashier']);

$db = getDB();

$userId = $_SESSION['user_id'];

// Get current user details
$stmt = $db->prepare("SELECT * FROM users WHERE id = ? AND is_deleted = 0");
$stmt->execute([$userId]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    setFlashMessage('error', 'User not found.');
    redirect(BASE_URL . '/modules/dashboard/index.php');
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid request. Please try again.';
    } else {
        $action = $_POST['action'] ?? '';
        
        if ($action === 'update_profile') {
            $fullName = cleanInput($_POST['full_name']);
            $email = cleanInput($_POST['email']);
            $phone = cleanInput($_POST['phone']);
            
            if (empty($fullName)) {
                $error = 'Full name is required.';
            } elseif ($email && !isValidEmail($email)) {
                $error = 'Please enter a valid email address.';
            } else {
                try {
                    // Check if email exists for other users
                    if ($email) {
                        $checkStmt = $db->prepare("SELECT id FROM users WHERE email = ? AND id != ? AND is_deleted = 0");
                        $checkStmt->execute([$email, $userId]);
                        if ($checkStmt->fetch()) {
                            $error = 'Email address already in use by another user.';
                        }
                    }
                    
                    if (empty($error)) {
                        $stmt = $db->prepare("UPDATE users SET full_name = ?, email = ?, phone = ? WHERE id = ?");
                        $stmt->execute([$fullName, $email, $phone, $userId]);
                        
                        // Update session
                        $_SESSION['full_name'] = $fullName;
                        
                        logActivity('Update', 'Profile', 'Updated profile information');
                        setFlashMessage('success', 'Profile updated successfully!');
                        redirect(BASE_URL . '/modules/settings/profile.php');
                    }
                } catch (Exception $e) {
                    $error = 'Error updating profile: ' . $e->getMessage();
                }
            }
        } elseif ($action === 'change_password') {
            $currentPassword = $_POST['current_password'] ?? '';
            $newPassword = $_POST['new_password'] ?? '';
            $confirmPassword = $_POST['confirm_password'] ?? '';
            
            if (empty($currentPassword) || empty($newPassword) || empty($confirmPassword)) {
                $error = 'All password fields are required.';
            } elseif ($newPassword !== $confirmPassword) {
                $error = 'New password and confirmation do not match.';
            } elseif (strlen($newPassword) < 6) {
                $error = 'New password must be at least 6 characters long.';
            } elseif (!password_verify($currentPassword, $user['password'])) {
                $error = 'Current password is incorrect.';
            } else {
                try {
                    $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
                    $stmt = $db->prepare("UPDATE users SET password = ? WHERE id = ?");
                    $stmt->execute([$hashedPassword, $userId]);
                    
                    logActivity('Update', 'Profile', 'Changed password');
                    setFlashMessage('success', 'Password changed successfully!');
                    redirect(BASE_URL . '/modules/settings/profile.php');
                } catch (Exception $e) {
                    $error = 'Error changing password: ' . $e->getMessage();
                }
            }
        }
    }
}

$pageTitle = 'My Profile';
$activeMenu = 'settings';
include __DIR__ . '/../../includes/header.php';
?>

<!-- Page Header -->
<div class="flex justify-between items-center mb-6">
    <h1 class="text-2xl font-bold text-gray-800">My Profile</h1>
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

<?php showFlashMessage(); ?>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <!-- Profile Info Card -->
    <div class="lg:col-span-1">
        <div class="bg-white rounded-xl shadow-md p-6 text-center">
            <div class="w-24 h-24 bg-blue-100 rounded-full flex items-center justify-center mx-auto mb-4">
                <span class="text-blue-600 font-bold text-3xl">
                    <?php echo strtoupper(substr($user['full_name'] ?? 'U', 0, 1)); ?>
                </span>
            </div>
            <h3 class="font-bold text-xl text-gray-800"><?php echo htmlspecialchars($user['full_name'] ?? 'Unknown'); ?></h3>
            <p class="text-gray-500 mb-2"><?php echo htmlspecialchars($user['username'] ?? ''); ?></p>
            <span class="px-3 py-1 text-sm rounded-full 
                <?php 
                $userRole = $user['role'] ?? 'cashier';
                echo $userRole === 'owner' ? 'bg-purple-100 text-purple-700' : 
                    ($userRole === 'manager' ? 'bg-blue-100 text-blue-700' : 'bg-green-100 text-green-700'); 
                ?>">
                <?php echo ucfirst($userRole); ?>
            </span>
            
            <div class="mt-6 pt-6 border-t text-left space-y-3">
                <div class="flex justify-between text-sm">
                    <span class="text-gray-500">Email</span>
                    <span class="text-gray-700"><?php echo htmlspecialchars($user['email'] ?? 'Not set'); ?></span>
                </div>
                <div class="flex justify-between text-sm">
                    <span class="text-gray-500">Phone</span>
                    <span class="text-gray-700"><?php echo htmlspecialchars($user['phone'] ?? 'Not set'); ?></span>
                </div>
                <div class="flex justify-between text-sm">
                    <span class="text-gray-500">Last Login</span>
                    <span class="text-gray-700">
                        <?php echo !empty($user['last_login']) ? formatDateTime($user['last_login']) : 'Never'; ?>
                    </span>
                </div>
                <div class="flex justify-between text-sm">
                    <span class="text-gray-500">Member Since</span>
                    <span class="text-gray-700">
                        <?php echo !empty($user['created_at']) ? formatDateTime($user['created_at']) : 'N/A'; ?>
                    </span>
                </div>
            </div>
        </div>
    </div>

    <!-- Edit Forms -->
    <div class="lg:col-span-2 space-y-6">
        <!-- Update Profile Form -->
        <div class="bg-white rounded-xl shadow-md p-6">
            <h3 class="text-lg font-bold text-gray-800 mb-4 border-b pb-2">
                <i class="fas fa-user-edit mr-2 text-blue-500"></i>Update Profile
            </h3>
            
            <form method="POST" action="">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="update_profile">
                
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-gray-700 font-medium mb-2">Full Name *</label>
                        <input type="text" name="full_name" required 
                            value="<?php echo htmlspecialchars($user['full_name'] ?? ''); ?>"
                            class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                    </div>
                    
                    <div>
                        <label class="block text-gray-700 font-medium mb-2">Username</label>
                        <input type="text" disabled 
                            value="<?php echo htmlspecialchars($user['username'] ?? ''); ?>"
                            class="w-full px-4 py-2 border border-gray-300 rounded-lg bg-gray-100 text-gray-600">
                        <p class="text-sm text-gray-500 mt-1">Username cannot be changed</p>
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
                
                <div class="flex justify-end mt-4">
                    <button type="submit" 
                        class="bg-blue-500 hover:bg-blue-600 text-white px-6 py-2 rounded-lg font-medium">
                        <i class="fas fa-save mr-2"></i>Update Profile
                    </button>
                </div>
            </form>
        </div>

        <!-- Change Password Form -->
        <div class="bg-white rounded-xl shadow-md p-6">
            <h3 class="text-lg font-bold text-gray-800 mb-4 border-b pb-2">
                <i class="fas fa-lock mr-2 text-green-500"></i>Change Password
            </h3>
            
            <form method="POST" action="">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="change_password">
                
                <div class="space-y-4 max-w-md">
                    <div>
                        <label class="block text-gray-700 font-medium mb-2">Current Password *</label>
                        <input type="password" name="current_password" required 
                            class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                            placeholder="Enter current password">
                    </div>
                    
                    <div>
                        <label class="block text-gray-700 font-medium mb-2">New Password *</label>
                        <input type="password" name="new_password" required minlength="6"
                            class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                            placeholder="Minimum 6 characters">
                    </div>
                    
                    <div>
                        <label class="block text-gray-700 font-medium mb-2">Confirm New Password *</label>
                        <input type="password" name="confirm_password" required minlength="6"
                            class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                            placeholder="Re-enter new password">
                    </div>
                </div>
                
                <div class="flex justify-end mt-4">
                    <button type="submit" 
                        class="bg-green-500 hover:bg-green-600 text-white px-6 py-2 rounded-lg font-medium">
                        <i class="fas fa-key mr-2"></i>Change Password
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>