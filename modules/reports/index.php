<?php
/**
 * IvoryPOS - Reports Dashboard
 */

require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$db = getDB();
$company = getCompanySettings();
$currencySymbol = $company['currency_symbol'] ?? '$';

// Get date range
$period = $_GET['period'] ?? 'month';
$fromDate = $_GET['from_date'] ?? '';
$toDate = $_GET['to_date'] ?? '';

if (!$fromDate || !$toDate) {
    switch ($period) {
        case 'today':
            $fromDate = date('Y-m-d');
            $toDate = date('Y-m-d');
            break;
        case 'week':
            $fromDate = date('Y-m-d', strtotime('-7 days'));
            $toDate = date('Y-m-d');
            break;
        case 'month':
            $fromDate = date('Y-m-01');
            $toDate = date('Y-m-d');
            break;
        case 'year':
            $fromDate = date('Y-01-01');
            $toDate = date('Y-m-d');
            break;
        default:
            $fromDate = date('Y-m-01');
            $toDate = date('Y-m-d');
    }
}

// Sales Summary
$stmt = $db->prepare("SELECT 
    COALESCE(SUM(total_amount), 0) as total_sales,
    COALESCE(SUM(paid_amount), 0) as total_paid,
    COALESCE(SUM(balance_due), 0) as total_due,
    COUNT(*) as invoice_count
    FROM invoices 
    WHERE invoice_date BETWEEN ? AND ? AND status != 'cancelled'");
$stmt->execute([$fromDate, $toDate]);
$salesSummary = $stmt->fetch();

// Expenses Summary
$stmt = $db->prepare("SELECT COALESCE(SUM(amount), 0) as total_expenses, COUNT(*) as expense_count 
    FROM expenses 
    WHERE expense_date BETWEEN ? AND ?");
$stmt->execute([$fromDate, $toDate]);
$expensesSummary = $stmt->fetch();

// Profit Calculation
$grossProfit = $salesSummary['total_sales'] - $expensesSummary['total_expenses'];

// Top Selling Products
$stmt = $db->prepare("SELECT p.name, p.sku, SUM(ii.quantity) as total_qty, SUM(ii.total_amount) as total_amount
    FROM invoice_items ii
    JOIN invoices i ON ii.invoice_id = i.id
    JOIN products p ON ii.product_id = p.id
    WHERE i.invoice_date BETWEEN ? AND ? AND i.status != 'cancelled'
    GROUP BY ii.product_id
    ORDER BY total_qty DESC
    LIMIT 10");
$stmt->execute([$fromDate, $toDate]);
$topProducts = $stmt->fetchAll();

// Sales by Category
$stmt = $db->prepare("SELECT c.name, COUNT(DISTINCT i.id) as invoice_count, SUM(ii.total_amount) as total_amount
    FROM invoice_items ii
    JOIN invoices i ON ii.invoice_id = i.id
    JOIN products p ON ii.product_id = p.id
    LEFT JOIN categories c ON p.category_id = c.id
    WHERE i.invoice_date BETWEEN ? AND ? AND i.status != 'cancelled'
    GROUP BY p.category_id
    ORDER BY total_amount DESC");
$stmt->execute([$fromDate, $toDate]);
$salesByCategory = $stmt->fetchAll();

// Daily Sales for Chart
$stmt = $db->prepare("SELECT 
    DATE(invoice_date) as date,
    COALESCE(SUM(total_amount), 0) as total
    FROM invoices 
    WHERE invoice_date BETWEEN ? AND ? AND status != 'cancelled'
    GROUP BY DATE(invoice_date)
    ORDER BY date");
$stmt->execute([$fromDate, $toDate]);
$dailySales = $stmt->fetchAll();

// Payment Methods Summary
$stmt = $db->prepare("SELECT pm.name, COUNT(*) as count, SUM(cp.amount) as total
    FROM customer_payments cp
    JOIN payment_methods pm ON cp.payment_method_id = pm.id
    WHERE cp.payment_date BETWEEN ? AND ?
    GROUP BY cp.payment_method_id
    ORDER BY total DESC");
$stmt->execute([$fromDate, $toDate]);
$paymentMethods = $stmt->fetchAll();

$pageTitle = 'Reports';
$activeMenu = 'reports';
include __DIR__ . '/../../includes/header.php';
?>

<!-- Page Header -->
<div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-6 gap-4">
    <h1 class="text-2xl font-bold text-gray-800">Reports</h1>
    
    <!-- Period Filter -->
    <form method="GET" class="flex flex-wrap gap-2">
        <select name="period" onchange="this.form.submit()" 
            class="px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
            <option value="today" <?php echo $period === 'today' ? 'selected' : ''; ?>>Today</option>
            <option value="week" <?php echo $period === 'week' ? 'selected' : ''; ?>>Last 7 Days</option>
            <option value="month" <?php echo $period === 'month' ? 'selected' : ''; ?>>This Month</option>
            <option value="year" <?php echo $period === 'year' ? 'selected' : ''; ?>>This Year</option>
            <option value="custom" <?php echo $period === 'custom' ? 'selected' : ''; ?>>Custom</option>
        </select>
        
        <?php if ($period === 'custom'): ?>
        <input type="date" name="from_date" value="<?php echo $fromDate; ?>" 
            class="px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
        <input type="date" name="to_date" value="<?php echo $toDate; ?>" 
            class="px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
        <button type="submit" class="bg-blue-500 hover:bg-blue-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-filter"></i>
        </button>
        <?php endif; ?>
    </form>
</div>

<!-- Date Range Display -->
<div class="bg-blue-50 border border-blue-200 rounded-lg p-4 mb-6">
    <p class="text-blue-800">
        <i class="far fa-calendar-alt mr-2"></i>
        Showing data from <strong><?php echo formatDate($fromDate); ?></strong> to <strong><?php echo formatDate($toDate); ?></strong>
    </p>
</div>

<!-- Summary Cards -->
<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
    <div class="bg-white rounded-xl shadow-md p-6 border-l-4 border-blue-500">
        <div class="flex items-center justify-between">
            <div>
                <p class="text-gray-500 text-sm">Total Sales</p>
                <p class="text-2xl font-bold"><?php echo formatCurrency($salesSummary['total_sales'], $currencySymbol); ?></p>
                <p class="text-sm text-gray-400"><?php echo $salesSummary['invoice_count']; ?> invoices</p>
            </div>
            <div class="w-14 h-14 bg-blue-100 rounded-full flex items-center justify-center">
                <i class="fas fa-dollar-sign text-2xl text-blue-500"></i>
            </div>
        </div>
    </div>
    
    <div class="bg-white rounded-xl shadow-md p-6 border-l-4 border-green-500">
        <div class="flex items-center justify-between">
            <div>
                <p class="text-gray-500 text-sm">Total Paid</p>
                <p class="text-2xl font-bold"><?php echo formatCurrency($salesSummary['total_paid'], $currencySymbol); ?></p>
            </div>
            <div class="w-14 h-14 bg-green-100 rounded-full flex items-center justify-center">
                <i class="fas fa-check-circle text-2xl text-green-500"></i>
            </div>
        </div>
    </div>
    
    <div class="bg-white rounded-xl shadow-md p-6 border-l-4 border-red-500">
        <div class="flex items-center justify-between">
            <div>
                <p class="text-gray-500 text-sm">Total Expenses</p>
                <p class="text-2xl font-bold"><?php echo formatCurrency($expensesSummary['total_expenses'], $currencySymbol); ?></p>
            </div>
            <div class="w-14 h-14 bg-red-100 rounded-full flex items-center justify-center">
                <i class="fas fa-wallet text-2xl text-red-500"></i>
            </div>
        </div>
    </div>
    
    <div class="bg-white rounded-xl shadow-md p-6 border-l-4 border-purple-500">
        <div class="flex items-center justify-between">
            <div>
                <p class="text-gray-500 text-sm">Net Profit</p>
                <p class="text-2xl font-bold <?php echo $grossProfit >= 0 ? 'text-green-600' : 'text-red-600'; ?>">
                    <?php echo formatCurrency($grossProfit, $currencySymbol); ?>
                </p>
            </div>
            <div class="w-14 h-14 bg-purple-100 rounded-full flex items-center justify-center">
                <i class="fas fa-chart-line text-2xl text-purple-500"></i>
            </div>
        </div>
    </div>
</div>

<!-- Charts Row -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-8">
    <!-- Daily Sales Chart -->
    <div class="bg-white rounded-xl shadow-md p-6">
        <h3 class="text-lg font-bold text-gray-800 mb-4">Daily Sales</h3>
        <canvas id="salesChart" height="200"></canvas>
    </div>
    
    <!-- Payment Methods -->
    <div class="bg-white rounded-xl shadow-md p-6">
        <h3 class="text-lg font-bold text-gray-800 mb-4">Payments by Method</h3>
        <?php if (!empty($paymentMethods)): ?>
        <div class="space-y-3">
            <?php foreach ($paymentMethods as $pm): ?>
            <div class="flex items-center justify-between p-3 bg-gray-50 rounded-lg">
                <div class="flex items-center">
                    <i class="fas fa-money-bill-wave text-green-500 mr-3"></i>
                    <span class="font-medium"><?php echo $pm['name']; ?></span>
                </div>
                <div class="text-right">
                    <p class="font-bold"><?php echo formatCurrency($pm['total'], $currencySymbol); ?></p>
                    <p class="text-sm text-gray-500"><?php echo $pm['count']; ?> payments</p>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php else: ?>
        <p class="text-gray-500 text-center py-8">No payment data available</p>
        <?php endif; ?>
    </div>
</div>

<!-- Top Products -->
<div class="bg-white rounded-xl shadow-md p-6 mb-8">
    <h3 class="text-lg font-bold text-gray-800 mb-4">Top Selling Products</h3>
    <div class="overflow-x-auto">
        <table class="w-full">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Product</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">SKU</th>
                    <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase">Quantity Sold</th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">Total Amount</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
                <?php foreach ($topProducts as $product): ?>
                <tr class="hover:bg-gray-50">
                    <td class="px-6 py-4 font-medium"><?php echo $product['name']; ?></td>
                    <td class="px-6 py-4 text-gray-500"><?php echo $product['sku']; ?></td>
                    <td class="px-6 py-4 text-center"><?php echo number_format($product['total_qty']); ?></td>
                    <td class="px-6 py-4 text-right font-medium">
                        <?php echo formatCurrency($product['total_amount'], $currencySymbol); ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($topProducts)): ?>
                <tr>
                    <td colspan="4" class="px-6 py-8 text-center text-gray-500">
                        No sales data available for this period
                    </td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Sales by Category -->
<div class="bg-white rounded-xl shadow-md p-6">
    <h3 class="text-lg font-bold text-gray-800 mb-4">Sales by Category</h3>
    <div class="overflow-x-auto">
        <table class="w-full">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Category</th>
                    <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase">Invoices</th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">Total Amount</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
                <?php foreach ($salesByCategory as $cat): ?>
                <tr class="hover:bg-gray-50">
                    <td class="px-6 py-4 font-medium"><?php echo $cat['name'] ?: 'Uncategorized'; ?></td>
                    <td class="px-6 py-4 text-center"><?php echo $cat['invoice_count']; ?></td>
                    <td class="px-6 py-4 text-right font-medium">
                        <?php echo formatCurrency($cat['total_amount'], $currencySymbol); ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($salesByCategory)): ?>
                <tr>
                    <td colspan="3" class="px-6 py-8 text-center text-gray-500">
                        No category data available
                    </td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Chart.js -->
<script src=""></script>
<script>
// Sales Chart
const salesCtx = document.getElementById('salesChart').getContext('2d');
const salesData = <?php echo json_encode($dailySales); ?>;

const labels = salesData.map(d => {
    const date = new Date(d.date);
    return date.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
});
const data = salesData.map(d => parseFloat(d.total));

new Chart(salesCtx, {
    type: 'line',
    data: {
        labels: labels,
        datasets: [{
            label: 'Sales',
            data: data,
            backgroundColor: 'rgba(59, 130, 246, 0.1)',
            borderColor: 'rgba(59, 130, 246, 1)',
            borderWidth: 2,
            fill: true,
            tension: 0.4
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
