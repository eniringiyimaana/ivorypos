<?php
/**
 * IvoryPOS - Vendors Management
 */

require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$db = getDB();
$company = getCompanySettings();
$currencySymbol = $company['currency_symbol'] ?? '$';

// Handle delete action
if (isset($_GET['action']) && $_GET['action'] === 'delete' && isset($_GET['id'])) {
    $id = $_GET['id'];
    
    try {
        $stmt = $db->prepare("UPDATE vendors SET is_deleted = 1 WHERE id = ?");
        $stmt->execute([$id]);
        
        logActivity('Delete', 'Vendor', "Deleted vendor ID: $id");
        setFlashMessage('success', 'Vendor deleted successfully.');
    } catch (Exception $e) {
        setFlashMessage('error', 'Error deleting vendor: ' . $e->getMessage());
    }
    
    redirect(BASE_URL . '/modules/vendors/index.php');
}

// Pagination and filters
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$search = $_GET['search'] ?? '';

// Build query
$where = ["is_deleted = 0"];
$params = [];

if ($search) {
    $where[] = "(name LIKE ? OR email LIKE ? OR phone LIKE ? OR vendor_code LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

$whereClause = implode(' AND ', $where);

// Get total count
$countStmt = $db->prepare("SELECT COUNT(*) FROM vendors WHERE $whereClause");
$countStmt->execute($params);
$totalItems = $countStmt->fetchColumn();

$pagination = getPagination($totalItems, $page);

// Get vendors
$sql = "SELECT v.*, 
    (SELECT COALESCE(SUM(balance_due), 0) FROM bills WHERE vendor_id = v.id AND status IN ('received', 'partial', 'overdue')) as total_due
    FROM vendors v 
    WHERE $whereClause 
    ORDER BY v.name 
    LIMIT {$pagination['offset']}, {$pagination['items_per_page']}";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$vendors = $stmt->fetchAll();

$pageTitle = 'Vendors';
$activeMenu = 'contacts';
include __DIR__ . '/../../includes/header.php';
?>

<!-- Page Header -->
<div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-6 gap-4">
    <h1 class="text-2xl font-bold text-gray-800">Vendors</h1>
    <a href="<?php echo BASE_URL; ?>/modules/vendors/add.php" 
        class="bg-blue-500 hover:bg-blue-600 text-white px-4 py-2 rounded-lg">
        <i class="fas fa-plus mr-2"></i>Add Vendor
    </a>
</div>

<?php showFlashMessage(); ?>

<!-- Filters -->
<div class="bg-white rounded-xl shadow-md p-4 mb-6">
    <form method="GET" class="flex flex-col md:flex-row gap-4">
        <div class="flex-1">
            <input type="text" name="search" value="<?php echo htmlspecialchars($search); ?>" 
                placeholder="Search by name, email, phone..."
                class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
        </div>
        <button type="submit" class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-search mr-2"></i>Search
        </button>
        <?php if ($search): ?>
        <a href="<?php echo BASE_URL; ?>/modules/vendors/index.php" 
            class="bg-red-500 hover:bg-red-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-times mr-2"></i>Clear
        </a>
        <?php endif; ?>
    </form>
</div>

<!-- Vendors Table -->
<div class="bg-white rounded-xl shadow-md overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Vendor</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Contact</th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">Balance</th>
                    <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase">Status</th>
                    <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
                <?php foreach ($vendors as $vendor): ?>
                <tr class="hover:bg-gray-50">
                    <td class="px-6 py-4">
                        <div class="flex items-center">
                            <div class="w-10 h-10 bg-green-100 rounded-full flex items-center justify-center mr-3">
                                <span class="text-green-600 font-bold">
                                    <?php echo strtoupper(substr($vendor['name'], 0, 1)); ?>
                                </span>
                            </div>
                            <div>
                                <div class="font-medium text-gray-800"><?php echo $vendor['name']; ?></div>
                                <div class="text-sm text-gray-500"><?php echo $vendor['vendor_code']; ?></div>
                            </div>
                        </div>
                    </td>
                    <td class="px-6 py-4">
                        <div class="text-gray-700"><?php echo $vendor['email'] ?: '-'; ?></div>
                        <div class="text-sm text-gray-500"><?php echo $vendor['phone'] ?: '-'; ?></div>
                    </td>
                    <td class="px-6 py-4 text-right">
                        <div class="font-medium <?php echo $vendor['total_due'] > 0 ? 'text-red-600' : 'text-gray-800'; ?>">
                            <?php echo formatCurrency($vendor['total_due'], $currencySymbol); ?>
                        </div>
                    </td>
                    <td class="px-6 py-4 text-center">
                        <?php if ($vendor['is_active']): ?>
                        <span class="px-2 py-1 text-xs rounded-full bg-green-100 text-green-700">Active</span>
                        <?php else: ?>
                        <span class="px-2 py-1 text-xs rounded-full bg-gray-100 text-gray-700">Inactive</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-6 py-4 text-center">
                        <div class="flex items-center justify-center space-x-2">
                            <a href="<?php echo BASE_URL; ?>/modules/vendors/view.php?id=<?php echo $vendor['id']; ?>" 
                                class="text-blue-500 hover:text-blue-700" title="View">
                                <i class="fas fa-eye"></i>
                            </a>
                            <a href="<?php echo BASE_URL; ?>/modules/vendors/edit.php?id=<?php echo $vendor['id']; ?>" 
                                class="text-yellow-500 hover:text-yellow-700" title="Edit">
                                <i class="fas fa-edit"></i>
                            </a>
                            <a href="<?php echo BASE_URL; ?>/modules/vendors/index.php?action=delete&id=<?php echo $vendor['id']; ?>" 
                                onclick="return confirmDelete()"
                                class="text-red-500 hover:text-red-700" title="Delete">
                                <i class="fas fa-trash"></i>
                            </a>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($vendors)): ?>
                <tr>
                    <td colspan="5" class="px-6 py-8 text-center text-gray-500">
                        <i class="fas fa-truck text-4xl mb-4"></i>
                        <p>No vendors found</p>
                    </td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Pagination -->
<?php echo renderPagination($pagination, BASE_URL . '/modules/vendors/index.php' . ($search ? '?search=' . urlencode($search) : '')); ?>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
