<?php
/**
 * IvoryPOS - Purchase Orders
 */

require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$db = getDB();
$company = getCompanySettings();
$currencySymbol = $company['currency_symbol'] ?? '$';

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;

// Get total count
$countStmt = $db->query("SELECT COUNT(*) FROM purchase_orders WHERE is_deleted = 0");
$totalItems = $countStmt->fetchColumn();

$pagination = getPagination($totalItems, $page);

// Get purchase orders
$sql = "SELECT po.*, v.name as vendor_name 
    FROM purchase_orders po 
    LEFT JOIN vendors v ON po.vendor_id = v.id 
    WHERE po.is_deleted = 0 
    ORDER BY po.created_at DESC 
    LIMIT {$pagination['offset']}, {$pagination['items_per_page']}";

$stmt = $db->query($sql);
$orders = $stmt->fetchAll();

$pageTitle = 'Purchase Orders';
$activeMenu = 'purchases';
include __DIR__ . '/../../includes/header.php';
?>

<!-- Page Header -->
<div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-6 gap-4">
    <h1 class="text-2xl font-bold text-gray-800">Purchase Orders</h1>
    <a href="<?php echo BASE_URL; ?>/modules/purchases/po_create.php" 
        class="bg-blue-500 hover:bg-blue-600 text-white px-4 py-2 rounded-lg">
        <i class="fas fa-plus mr-2"></i>Create PO
    </a>
</div>

<?php showFlashMessage(); ?>

<!-- Purchase Orders Table -->
<div class="bg-white rounded-xl shadow-md overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">PO #</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Vendor</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Date</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Expected</th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">Total</th>
                    <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase">Status</th>
                    <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
                <?php foreach ($orders as $order): ?>
                <tr class="hover:bg-gray-50">
                    <td class="px-6 py-4 font-medium text-gray-800">
                        <?php echo $order['po_number']; ?>
                    </td>
                    <td class="px-6 py-4">
                        <?php echo $order['vendor_name']; ?>
                    </td>
                    <td class="px-6 py-4 text-gray-600">
                        <?php echo formatDate($order['po_date']); ?>
                    </td>
                    <td class="px-6 py-4 text-gray-600">
                        <?php echo formatDate($order['expected_date']); ?>
                    </td>
                    <td class="px-6 py-4 text-right font-medium">
                        <?php echo formatCurrency($order['total_amount'], $currencySymbol); ?>
                    </td>
                    <td class="px-6 py-4 text-center">
                        <?php
                        $statusColors = [
                            'draft' => 'bg-gray-100 text-gray-700',
                            'sent' => 'bg-blue-100 text-blue-700',
                            'partial' => 'bg-yellow-100 text-yellow-700',
                            'received' => 'bg-green-100 text-green-700',
                            'cancelled' => 'bg-red-100 text-red-700'
                        ];
                        $statusClass = $statusColors[$order['status']] ?? 'bg-gray-100 text-gray-700';
                        ?>
                        <span class="px-2 py-1 text-xs rounded-full <?php echo $statusClass; ?>">
                            <?php echo ucfirst($order['status']); ?>
                        </span>
                    </td>
                    <td class="px-6 py-4 text-center">
                        <div class="flex items-center justify-center space-x-2">
                            <a href="<?php echo BASE_URL; ?>/modules/purchases/po_view.php?id=<?php echo $order['id']; ?>" 
                                class="text-blue-500 hover:text-blue-700" title="View">
                                <i class="fas fa-eye"></i>
                            </a>
                            <?php if ($order['status'] !== 'received'): ?>
                            <a href="<?php echo BASE_URL; ?>/modules/purchases/po_receive.php?id=<?php echo $order['id']; ?>" 
                                class="text-green-500 hover:text-green-700" title="Receive">
                                <i class="fas fa-check"></i>
                            </a>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($orders)): ?>
                <tr>
                    <td colspan="7" class="px-6 py-8 text-center text-gray-500">
                        <i class="fas fa-clipboard-list text-4xl mb-4"></i>
                        <p>No purchase orders found</p>
                    </td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Pagination -->
<?php echo renderPagination($pagination, BASE_URL . '/modules/purchases/purchase_orders.php'); ?>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
