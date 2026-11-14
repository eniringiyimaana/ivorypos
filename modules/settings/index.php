<?php
/**
 * IvoryPOS - Settings Index
 */

require_once __DIR__ . '/../../includes/functions.php';
requireRole(['owner', 'manager']);

$pageTitle = 'Settings';
$activeMenu = 'settings';
include __DIR__ . '/../../includes/header.php';

// Get current user role for permission checking
$isOwner = ($_SESSION['role'] ?? '') === 'owner';
?>

<!-- Page Header -->
<div class="flex justify-between items-center mb-6">
    <h1 class="text-2xl font-bold text-gray-800">Settings</h1>
    <a href="<?php echo BASE_URL; ?>/modules/dashboard/index.php" 
        class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg">
        <i class="fas fa-arrow-left mr-2"></i>Back
    </a>
</div>

<?php showFlashMessage(); ?>

<!-- Settings Grid -->
<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">

    <!-- Company Settings -->
    <a href="<?php echo BASE_URL; ?>/modules/settings/company.php" 
        class="bg-white rounded-xl shadow-md p-6 hover:shadow-lg transition-shadow group">
        <div class="flex items-start justify-between">
            <div class="w-12 h-12 bg-blue-100 rounded-lg flex items-center justify-center group-hover:bg-blue-200 transition-colors">
                <i class="fas fa-building text-blue-600 text-xl"></i>
            </div>
            <i class="fas fa-chevron-right text-gray-400 group-hover:text-blue-500"></i>
        </div>
        <h3 class="font-bold text-gray-800 mt-4 mb-2">Company Settings</h3>
        <p class="text-gray-500 text-sm">Manage company information, logo, contact details, and tax settings.</p>
    </a>

    <!-- User Management (Owner Only) -->
    <?php if ($isOwner): ?>
    <a href="<?php echo BASE_URL; ?>/modules/settings/users.php" 
        class="bg-white rounded-xl shadow-md p-6 hover:shadow-lg transition-shadow group">
        <div class="flex items-start justify-between">
            <div class="w-12 h-12 bg-purple-100 rounded-lg flex items-center justify-center group-hover:bg-purple-200 transition-colors">
                <i class="fas fa-users-cog text-purple-600 text-xl"></i>
            </div>
            <i class="fas fa-chevron-right text-gray-400 group-hover:text-purple-500"></i>
        </div>
        <h3 class="font-bold text-gray-800 mt-4 mb-2">User Management</h3>
        <p class="text-gray-500 text-sm">Add, edit, and manage system users and their permissions.</p>
    </a>
    <?php endif; ?>

    <!-- My Profile -->
    <a href="<?php echo BASE_URL; ?>/modules/settings/profile.php" 
        class="bg-white rounded-xl shadow-md p-6 hover:shadow-lg transition-shadow group">
        <div class="flex items-start justify-between">
            <div class="w-12 h-12 bg-green-100 rounded-lg flex items-center justify-center group-hover:bg-green-200 transition-colors">
                <i class="fas fa-user-circle text-green-600 text-xl"></i>
            </div>
            <i class="fas fa-chevron-right text-gray-400 group-hover:text-green-500"></i>
        </div>
        <h3 class="font-bold text-gray-800 mt-4 mb-2">My Profile</h3>
        <p class="text-gray-500 text-sm">Update your personal information and change your password.</p>
    </a>

    <!-- Database Backup (Owner Only) -->
    <?php if ($isOwner): ?>
    <a href="<?php echo BASE_URL; ?>/modules/settings/backup.php" 
        class="bg-white rounded-xl shadow-md p-6 hover:shadow-lg transition-shadow group">
        <div class="flex items-start justify-between">
            <div class="w-12 h-12 bg-red-100 rounded-lg flex items-center justify-center group-hover:bg-red-200 transition-colors">
                <i class="fas fa-database text-red-600 text-xl"></i>
            </div>
            <i class="fas fa-chevron-right text-gray-400 group-hover:text-red-500"></i>
        </div>
        <h3 class="font-bold text-gray-800 mt-4 mb-2">Database Backup</h3>
        <p class="text-gray-500 text-sm">Download complete database backups for data protection.</p>
    </a>
    <?php endif; ?>

</div>

<!-- Quick Info -->
<div class="mt-8 bg-blue-50 rounded-xl p-6 border border-blue-200">
    <h4 class="font-bold text-blue-800 mb-2">
        <i class="fas fa-info-circle mr-2"></i>Settings Overview
    </h4>
    <p class="text-blue-700 text-sm">
        Manage your system configuration from this central location. 
        <?php if ($isOwner): ?>
        As an <strong>Owner</strong>, you have full access to all settings including user management and database backups.
        <?php else: ?>
        As a <strong>Manager</strong>, you can update company settings and your profile. Contact an owner for user management.
        <?php endif; ?>
    </p>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>