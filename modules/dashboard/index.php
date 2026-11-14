<?php
/**
 * IvoryPOS - Dashboard
 */

require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$db = getDB();
$company = getCompanySettings();
$currencySymbol = $company['currency_symbol'] ?? '$';

// Get today's date
$today = date('Y-m-d');
$firstDayOfMonth = date('Y-m-01');

// Today's Sales
$stmt = $db->prepare("SELECT COALESCE(SUM(total_amount), 0) as total, COUNT(*) as count 
    FROM invoices 
    WHERE DATE(invoice_date) = ? AND status != 'cancelled'");
$stmt->execute([$today]);
$todaySales = $stmt->fetch();

// Monthly Sales
$stmt = $db->prepare("SELECT COALESCE(SUM(total_amount), 0) as total, COUNT(*) as count 
    FROM invoices 
    WHERE invoice_date >= ? AND status != 'cancelled'");
$stmt->execute([$firstDayOfMonth]);
$monthlySales = $stmt->fetch();

// Total Expenses (This Month)
$stmt = $db->prepare("SELECT COALESCE(SUM(amount), 0) as total 
    FROM expenses 
    WHERE expense_date >= ?");
$stmt->execute([$firstDayOfMonth]);
$monthlyExpenses = $stmt->fetch();

// Profit Calculation
$monthlyProfit = $monthlySales['total'] - $monthlyExpenses['total'];

// Unpaid Invoices
$stmt = $db->query("SELECT COALESCE(SUM(balance_due), 0) as total, COUNT(*) as count 
    FROM invoices 
    WHERE status IN ('unpaid', 'partial', 'overdue')");
$unpaidInvoices = $stmt->fetch();

// Low Stock Products
$lowStockProducts = getLowStockProducts(5);

// Recent Transactions
$stmt = $db->query("SELECT i.*, c.name as customer_name 
    FROM invoices i 
    LEFT JOIN customers c ON i.customer_id = c.id 
    WHERE i.status != 'cancelled' 
    ORDER BY i.created_at DESC 
    LIMIT 10");
$recentInvoices = $stmt->fetchAll();

// Recent Payments
$stmt = $db->query("SELECT cp.*, c.name as customer_name 
    FROM customer_payments cp 
    LEFT JOIN customers c ON cp.customer_id = c.id 
    ORDER BY cp.created_at DESC 
    LIMIT 5");
$recentPayments = $stmt->fetchAll();

// Sales Chart Data (Last 7 days)
$stmt = $db->query("SELECT 
    DATE(invoice_date) as date,
    COALESCE(SUM(total_amount), 0) as total
    FROM invoices 
    WHERE invoice_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
    AND status != 'cancelled'
    GROUP BY DATE(invoice_date)
    ORDER BY date");
$salesChartData = $stmt->fetchAll();

$pageTitle = 'Dashboard';
$activeMenu = 'dashboard';
include __DIR__ . '/../../includes/header.php';
?>

<!-- Page Header -->
<div class="flex justify-between items-center mb-6">
    <h1 class="text-2xl font-bold text-gray-800">Dashboard</h1>
    <div class="text-sm text-gray-500">
        <i class="far fa-calendar-alt mr-2"></i><?php echo date('l, F j, Y'); ?>
    </div>
</div>

<?php showFlashMessage(); ?>

<!-- Stats Cards -->
<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
    <!-- Today's Sales -->
    <div class="bg-white rounded-xl shadow-md p-6 border-l-4 border-blue-500">
        <div class="flex items-center justify-between">
            <div>
                <p class="text-gray-500 text-sm font-medium">Today's Sales</p>
                <p class="text-2xl font-bold text-gray-800 mt-1">
                    <?php echo formatCurrency($todaySales['total'], $currencySymbol); ?>
                </p>
                <p class="text-sm text-gray-400 mt-1">
                    <?php echo $todaySales['count']; ?> invoices
                </p>
            </div>
            <div class="w-14 h-14 bg-blue-100 rounded-full flex items-center justify-center">
                <i class="fas fa-dollar-sign text-2xl text-blue-500"></i>
            </div>
        </div>
    </div>
    
    <!-- Monthly Sales -->
    <div class="bg-white rounded-xl shadow-md p-6 border-l-4 border-green-500">
        <div class="flex items-center justify-between">
            <div>
                <p class="text-gray-500 text-sm font-medium">Monthly Sales</p>
                <p class="text-2xl font-bold text-gray-800 mt-1">
                    <?php echo formatCurrency($monthlySales['total'], $currencySymbol); ?>
                </p>
                <p class="text-sm text-gray-400 mt-1">
                    <?php echo $monthlySales['count']; ?> invoices
                </p>
            </div>
            <div class="w-14 h-14 bg-green-100 rounded-full flex items-center justify-center">
                <i class="fas fa-chart-line text-2xl text-green-500"></i>
            </div>
        </div>
    </div>
    
    <!-- Monthly Expenses -->
    <div class="bg-white rounded-xl shadow-md p-6 border-l-4 border-red-500">
        <div class="flex items-center justify-between">
            <div>
                <p class="text-gray-500 text-sm font-medium">Monthly Expenses</p>
                <p class="text-2xl font-bold text-gray-800 mt-1">
                    <?php echo formatCurrency($monthlyExpenses['total'], $currencySymbol); ?>
                </p>
                <p class="text-sm text-gray-400 mt-1">
                    This month
                </p>
            </div>
            <div class="w-14 h-14 bg-red-100 rounded-full flex items-center justify-center">
                <i class="fas fa-wallet text-2xl text-red-500"></i>
            </div>
        </div>
    </div>
    
    <!-- Profit -->
    <div class="bg-white rounded-xl shadow-md p-6 border-l-4 border-purple-500">
        <div class="flex items-center justify-between">
            <div>
                <p class="text-gray-500 text-sm font-medium">Monthly Profit</p>
                <p class="text-2xl font-bold text-gray-800 mt-1">
                    <?php echo formatCurrency($monthlyProfit, $currencySymbol); ?>
                </p>
                <p class="text-sm <?php echo $monthlyProfit >= 0 ? 'text-green-500' : 'text-red-500'; ?> mt-1">
                    <?php echo $monthlyProfit >= 0 ? '+' : ''; ?>
                    <?php echo $monthlySales['total'] > 0 ? round(($monthlyProfit / $monthlySales['total']) * 100, 1) : 0; ?>% margin
                </p>
            </div>
            <div class="w-14 h-14 bg-purple-100 rounded-full flex items-center justify-center">
                <i class="fas fa-piggy-bank text-2xl text-purple-500"></i>
            </div>
        </div>
    </div>
</div>

<!-- Second Row Stats -->
<div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
    <!-- Unpaid Invoices -->
    <div class="bg-white rounded-xl shadow-md p-6 border-l-4 border-orange-500">
        <div class="flex items-center justify-between">
            <div>
                <p class="text-gray-500 text-sm font-medium">Unpaid Invoices</p>
                <p class="text-2xl font-bold text-gray-800 mt-1">
                    <?php echo formatCurrency($unpaidInvoices['total'], $currencySymbol); ?>
                </p>
                <p class="text-sm text-orange-500 mt-1">
                    <?php echo $unpaidInvoices['count']; ?> pending
                </p>
            </div>
            <div class="w-14 h-14 bg-orange-100 rounded-full flex items-center justify-center">
                <i class="fas fa-file-invoice text-2xl text-orange-500"></i>
            </div>
        </div>
    </div>
    
    <!-- Total Products -->
    <?php
    $stmt = $db->query("SELECT COUNT(*) as count FROM products WHERE is_deleted = 0 AND type = 'product'");
    $totalProducts = $stmt->fetch();
    ?>
    <div class="bg-white rounded-xl shadow-md p-6 border-l-4 border-cyan-500">
        <div class="flex items-center justify-between">
            <div>
                <p class="text-gray-500 text-sm font-medium">Total Products</p>
                <p class="text-2xl font-bold text-gray-800 mt-1">
                    <?php echo number_format($totalProducts['count']); ?>
                </p>
                <p class="text-sm text-gray-400 mt-1">
                    In inventory
                </p>
            </div>
            <div class="w-14 h-14 bg-cyan-100 rounded-full flex items-center justify-center">
                <i class="fas fa-boxes text-2xl text-cyan-500"></i>
            </div>
        </div>
    </div>
    
    <!-- Low Stock Alert -->
    <div class="bg-white rounded-xl shadow-md p-6 border-l-4 border-yellow-500">
        <div class="flex items-center justify-between">
            <div>
                <p class="text-gray-500 text-sm font-medium">Low Stock Alert</p>
                <p class="text-2xl font-bold text-gray-800 mt-1">
                    <?php echo count($lowStockProducts); ?> items
                </p>
                <p class="text-sm text-yellow-600 mt-1">
                    Need attention
                </p>
            </div>
            <div class="w-14 h-14 bg-yellow-100 rounded-full flex items-center justify-center">
                <i class="fas fa-exclamation-triangle text-2xl text-yellow-500"></i>
            </div>
        </div>
    </div>
</div>

<!-- Charts and Tables Row -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-8">
    <!-- Sales Chart -->
    <div class="bg-white rounded-xl shadow-md p-6">
        <h3 class="text-lg font-bold text-gray-800 mb-4">
            <i class="fas fa-chart-bar mr-2 text-blue-500"></i>Sales Trend (Last 7 Days)
        </h3>
        <canvas id="salesChart" height="200"></canvas>
    </div>
    
    <!-- Low Stock Products -->
    <div class="bg-white rounded-xl shadow-md p-6">
        <div class="flex justify-between items-center mb-4">
            <h3 class="text-lg font-bold text-gray-800">
                <i class="fas fa-exclamation-circle mr-2 text-yellow-500"></i>Low Stock Products
            </h3>
            <a href="<?php echo BASE_URL; ?>/modules/inventory/products.php?filter=low_stock" 
                class="text-sm text-blue-500 hover:text-blue-700">
                View All
            </a>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Product</th>
                        <th class="px-4 py-2 text-center text-xs font-medium text-gray-500 uppercase">Stock</th>
                        <th class="px-4 py-2 text-center text-xs font-medium text-gray-500 uppercase">Min</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <?php foreach ($lowStockProducts as $product): ?>
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2">
                            <div class="font-medium text-gray-800"><?php echo $product['name']; ?></div>
                            <div class="text-xs text-gray-500"><?php echo $product['sku']; ?></div>
                        </td>
                        <td class="px-4 py-2 text-center">
                            <span class="px-2 py-1 text-xs rounded-full <?php echo $product['quantity'] == 0 ? 'bg-red-100 text-red-700' : 'bg-yellow-100 text-yellow-700'; ?>">
                                <?php echo $product['quantity']; ?>
                            </span>
                        </td>
                        <td class="px-4 py-2 text-center text-gray-500">
                            <?php echo $product['min_stock_level']; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if (empty($lowStockProducts)): ?>
                    <tr>
                        <td colspan="3" class="px-4 py-4 text-center text-gray-500">
                            <i class="fas fa-check-circle text-green-500 mr-2"></i>All products are well stocked
                        </td>
                    </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Recent Transactions -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
    <!-- Recent Invoices -->
    <div class="bg-white rounded-xl shadow-md p-6">
        <div class="flex justify-between items-center mb-4">
            <h3 class="text-lg font-bold text-gray-800">
                <i class="fas fa-file-invoice mr-2 text-blue-500"></i>Recent Invoices
            </h3>
            <a href="<?php echo BASE_URL; ?>/modules/sales/invoices.php" 
                class="text-sm text-blue-500 hover:text-blue-700">
                View All
            </a>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Invoice</th>
                        <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Customer</th>
                        <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase">Amount</th>
                        <th class="px-4 py-2 text-center text-xs font-medium text-gray-500 uppercase">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <?php foreach ($recentInvoices as $invoice): ?>
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2">
                            <a href="<?php echo BASE_URL; ?>/modules/sales/invoice_view.php?id=<?php echo $invoice['id']; ?>" 
                                class="text-blue-500 hover:text-blue-700 font-medium">
                                <?php echo $invoice['invoice_number']; ?>
                            </a>
                            <div class="text-xs text-gray-500"><?php echo formatDate($invoice['invoice_date']); ?></div>
                        </td>
                        <td class="px-4 py-2 text-gray-700">
                            <?php echo $invoice['customer_name'] ?? 'Walk-in Customer'; ?>
                        </td>
                        <td class="px-4 py-2 text-right font-medium">
                            <?php echo formatCurrency($invoice['total_amount'], $currencySymbol); ?>
                        </td>
                        <td class="px-4 py-2 text-center">
                            <?php
                            $statusColors = [
                                'paid' => 'bg-green-100 text-green-700',
                                'partial' => 'bg-yellow-100 text-yellow-700',
                                'unpaid' => 'bg-red-100 text-red-700',
                                'draft' => 'bg-gray-100 text-gray-700',
                                'overdue' => 'bg-orange-100 text-orange-700'
                            ];
                            $statusClass = $statusColors[$invoice['status']] ?? 'bg-gray-100 text-gray-700';
                            ?>
                            <span class="px-2 py-1 text-xs rounded-full <?php echo $statusClass; ?>">
                                <?php echo ucfirst($invoice['status']); ?>
                            </span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    
    <!-- Recent Payments -->
    <div class="bg-white rounded-xl shadow-md p-6">
        <div class="flex justify-between items-center mb-4">
            <h3 class="text-lg font-bold text-gray-800">
                <i class="fas fa-money-bill-wave mr-2 text-green-500"></i>Recent Payments
            </h3>
            <a href="<?php echo BASE_URL; ?>/modules/payments/customer_payments.php" 
                class="text-sm text-blue-500 hover:text-blue-700">
                View All
            </a>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Payment</th>
                        <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Customer</th>
                        <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase">Amount</th>
                        <th class="px-4 py-2 text-center text-xs font-medium text-gray-500 uppercase">Date</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <?php foreach ($recentPayments as $payment): ?>
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2">
                            <span class="font-medium text-gray-800"><?php echo $payment['payment_number']; ?></span>
                        </td>
                        <td class="px-4 py-2 text-gray-700">
                            <?php echo $payment['customer_name']; ?>
                        </td>
                        <td class="px-4 py-2 text-right font-medium text-green-600">
                            <?php echo formatCurrency($payment['amount'], $currencySymbol); ?>
                        </td>
                        <td class="px-4 py-2 text-center text-sm text-gray-500">
                            <?php echo formatDate($payment['payment_date']); ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Chart.js -->
<script src=""></script>
<script>
// Sales Chart
const salesCtx = document.getElementById('salesChart').getContext('2d');
const salesData = <?php echo json_encode($salesChartData); ?>;

const labels = salesData.map(d => {
    const date = new Date(d.date);
    return date.toLocaleDateString('en-US', { weekday: 'short', month: 'short', day: 'numeric' });
});
const data = salesData.map(d => parseFloat(d.total));

new Chart(salesCtx, {
    type: 'bar',
    data: {
        labels: labels,
        datasets: [{
            label: 'Sales',
            data: data,
            backgroundColor: 'rgba(59, 130, 246, 0.5)',
            borderColor: 'rgba(59, 130, 246, 1)',
            borderWidth: 1,
            borderRadius: 4
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        scales: {
            y: {
                beginAtZero: true,
                ticks: {
                    callback: function(value) {
                        return '$' + value.toLocaleString();
                    }
                }
            }
        },
        plugins: {
            legend: {
                display: false
            }
        }
    }
});
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
