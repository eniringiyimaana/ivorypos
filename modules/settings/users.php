<?php
/**
 * IvoryPOS - User Management
 */

require_once __DIR__ . '/../../includes/functions.php';
requireRole(['owner']);

$db = getDB();

// Handle delete action
if (isset($_GET['action']) && $_GET['action'] === 'delete' && isset($_GET['id'])) {
    $id = $_GET['id'];
    
    // Prevent deleting own account
    if ($id == $_SESSION['user_id']) {
        setFlashMessage('error', 'You cannot delete your own account.');
    } else {
        try {
            $stmt = $db->prepare("UPDATE users SET is_deleted = 1 WHERE id = ?");
            $stmt->execute([$id]);
            
            logActivity('Delete', 'User', "Deleted user ID: $id");
            setFlashMessage('success', 'User deleted successfully.');
        } catch (Exception $e) {
            setFlashMessage('error', 'Error deleting user: ' . $e->getMessage());
        }
    }
    
    redirect(BASE_URL . '/modules/settings/users.php');
}

// Get users
$stmt = $db->query("SELECT * FROM users WHERE is_deleted = 0 ORDER BY full_name");
$users = $stmt->fetchAll();

$pageTitle = 'User Management';
$activeMenu = 'settings';
include __DIR__ . '/../../includes/header.php';
?>

<!-- Page Header -->
<div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-6 gap-4">
    <h1 class="text-2xl font-bold text-gray-800">User Management</h1>
    <a href="<?php echo BASE_URL; ?>/modules/settings/user_add.php" 
        class="bg-blue-500 hover:bg-blue-600 text-white px-4 py-2 rounded-lg">
        <i class="fas fa-plus mr-2"></i>Add User
    </a>
</div>

<?php showFlashMessage(); ?>

<!-- Users Table -->
<div class="bg-white rounded-xl shadow-md overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">User</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Username</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Role</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Last Login</th>
                    <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase">Status</th>
                    <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
                <?php foreach ($users as $user): ?>
                <tr class="hover:bg-gray-50">
                    <td class="px-6 py-4">
                        <div class="flex items-center">
                            <div class="w-10 h-10 bg-blue-100 rounded-full flex items-center justify-center mr-3">
                                <span class="text-blue-600 font-bold">
                                    <?php echo strtoupper(substr($user['full_name'], 0, 1)); ?>
                                </span>
                            </div>
                            <div>
                                <div class="font-medium text-gray-800"><?php echo $user['full_name']; ?></div>
                                <div class="text-sm text-gray-500"><?php echo $user['email']; ?></div>
                            </div>
                        </div>
                    </td>
                    <td class="px-6 py-4 text-gray-700">
                        <?php echo $user['username']; ?>
                    </td>
                    <td class="px-6 py-4">
                        <span class="px-2 py-1 text-xs rounded-full 
                            <?php 
                            echo $user['role'] === 'owner' ? 'bg-purple-100 text-purple-700' : 
                                ($user['role'] === 'manager' ? 'bg-blue-100 text-blue-700' : 'bg-green-100 text-green-700'); 
                            ?>">
                            <?php echo ucfirst($user['role']); ?>
                        </span>
                    </td>
                    <td class="px-6 py-4 text-gray-600">
                        <?php echo $user['last_login'] ? formatDateTime($user['last_login']) : 'Never'; ?>
                    </td>
                    <td class="px-6 py-4 text-center">
                        <?php if ($user['is_active']): ?>
                        <span class="px-2 py-1 text-xs rounded-full bg-green-100 text-green-700">Active</span>
                        <?php else: ?>
                        <span class="px-2 py-1 text-xs rounded-full bg-gray-100 text-gray-700">Inactive</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-6 py-4 text-center">
                        <div class="flex items-center justify-center space-x-2">
                            <a href="<?php echo BASE_URL; ?>/modules/settings/user_edit.php?id=<?php echo $user['id']; ?>" 
                                class="text-yellow-500 hover:text-yellow-700" title="Edit">
                                <i class="fas fa-edit"></i>
                            </a>
                            <?php if ($user['id'] != $_SESSION['user_id']): ?>
                            <a href="<?php echo BASE_URL; ?>/modules/settings/users.php?action=delete&id=<?php echo $user['id']; ?>" 
                                onclick="return confirmDelete()"
                                class="text-red-500 hover:text-red-700" title="Delete">
                                <i class="fas fa-trash"></i>
                            </a>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
