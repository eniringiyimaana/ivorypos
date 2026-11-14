<?php
/**
 * IvoryPOS - Profit Reports with Expenses
 * Comprehensive profit analysis including expense tracking
 */

require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$db = getDB();
$company = getCompanySettings();
$currencySymbol = $company['currency_symbol'] ?? '$';

// Get date range filters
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

// ============================================
// 1. OVERALL PROFIT SUMMARY
// ============================================

// Total Revenue (Sales)
$stmt = $db->prepare("
    SELECT COALESCE(SUM(total_amount), 0) as total_revenue,
           COUNT(*) as invoice_count
    FROM invoices 
    WHERE invoice_date BETWEEN ? AND ? 
    AND status != 'cancelled'
");
$stmt->execute([$fromDate, $toDate]);
$revenueData = $stmt->fetch();

// Cost of Goods Sold (COGS)
$stmt = $db->prepare("
    SELECT COALESCE(SUM(ii.quantity * p.cost_price), 0) as total_cogs
    FROM invoice_items ii
    JOIN invoices i ON ii.invoice_id = i.id
    JOIN products p ON ii.product_id = p.id
    WHERE i.invoice_date BETWEEN ? AND ?
    AND i.status != 'cancelled'
    AND p.type = 'product'
");
$stmt->execute([$fromDate, $toDate]);
$cogsData = $stmt->fetch();

// Total Expenses
$stmt = $db->prepare("
    SELECT COALESCE(SUM(amount), 0) as total_expenses,
           COUNT(*) as expense_count
    FROM expenses 
    WHERE expense_date BETWEEN ? AND ?
");
$stmt->execute([$fromDate, $toDate]);
$expensesData = $stmt->fetch();

// ============================================
// 2. EXPENSES BY CATEGORY
// ============================================

$stmt = $db->prepare("
    SELECT 
        ec.id,
        ec.name as category_name,
        COALESCE(SUM(e.amount), 0) as total_amount,
        COUNT(e.id) as expense_count,
        ROUND(COALESCE(SUM(e.amount), 0) / NULLIF((SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE expense_date BETWEEN ? AND ?), 0) * 100, 2) as percentage
    FROM expense_categories ec
    LEFT JOIN expenses e ON ec.id = e.category_id AND e.expense_date BETWEEN ? AND ?
    WHERE ec.is_deleted = 0 AND ec.is_active = 1
    GROUP BY ec.id
    HAVING total_amount > 0
    ORDER BY total_amount DESC
");
$stmt->execute([$fromDate, $toDate, $fromDate, $toDate]);
$expenseCategories = $stmt->fetchAll();

// ============================================
// 3. RECENT EXPENSES
// ============================================

$stmt = $db->prepare("
    SELECT e.*, ec.name as category_name, v.name as vendor_name, pm.name as payment_method_name
    FROM expenses e
    LEFT JOIN expense_categories ec ON e.category_id = ec.id
    LEFT JOIN vendors v ON e.vendor_id = v.id
    LEFT JOIN payment_methods pm ON e.payment_method_id = pm.id
    WHERE e.expense_date BETWEEN ? AND ?
    ORDER BY e.expense_date DESC
    LIMIT 20
");
$stmt->execute([$fromDate, $toDate]);
$recentExpenses = $stmt->fetchAll();

// Calculate profit metrics
$totalRevenue = $revenueData['total_revenue'];
$totalCOGS = $cogsData['total_cogs'];
$totalExpenses = $expensesData['total_expenses'];
$grossProfit = $totalRevenue - $totalCOGS;
$netProfit = $grossProfit - $totalExpenses;
$grossMargin = $totalRevenue > 0 ? ($grossProfit / $totalRevenue) * 100 : 0;
$netMargin = $totalRevenue > 0 ? ($netProfit / $totalRevenue) * 100 : 0;
$expenseRatio = $totalRevenue > 0 ? ($totalExpenses / $totalRevenue) * 100 : 0;

// ============================================
// 4. PROFIT BY PRODUCT
// ============================================

$stmt = $db->prepare("
    SELECT 
        p.id,
        p.name,
        p.sku,
        p.cost_price,
        p.selling_price,
        (p.selling_price - p.cost_price) as profit_per_unit,
        ROUND(((p.selling_price - p.cost_price) / NULLIF(p.selling_price, 0)) * 100, 2) as profit_margin,
        COALESCE(SUM(ii.quantity), 0) as total_sold,
        COALESCE(SUM(ii.quantity * (ii.unit_price - p.cost_price)), 0) as total_profit
    FROM products p
    LEFT JOIN invoice_items ii ON p.id = ii.product_id
    LEFT JOIN invoices i ON ii.invoice_id = i.id AND i.invoice_date BETWEEN ? AND ? AND i.status != 'cancelled'
    WHERE p.is_deleted = 0 AND p.type = 'product'
    GROUP BY p.id
    HAVING total_sold > 0
    ORDER BY total_profit DESC
    LIMIT 20
");
$stmt->execute([$fromDate, $toDate]);
$productProfits = $stmt->fetchAll();

// ============================================
// 5. PROFIT BY CATEGORY
// ============================================

$stmt = $db->prepare("
    SELECT 
        c.id,
        c.name as category_name,
        COALESCE(SUM(ii.quantity), 0) as total_sold,
        COALESCE(SUM(ii.quantity * (ii.unit_price - p.cost_price)), 0) as total_profit,
        COALESCE(SUM(ii.quantity * ii.unit_price), 0) as total_revenue
    FROM categories c
    LEFT JOIN products p ON p.category_id = c.id
    LEFT JOIN invoice_items ii ON p.id = ii.product_id
    LEFT JOIN invoices i ON ii.invoice_id = i.id AND i.invoice_date BETWEEN ? AND ? AND i.status != 'cancelled'
    WHERE c.is_deleted = 0
    GROUP BY c.id
    HAVING total_sold > 0
    ORDER BY total_profit DESC
");
$stmt->execute([$fromDate, $toDate]);
$categoryProfits = $stmt->fetchAll();

// ============================================
// 6. LOW MARGIN PRODUCTS
// ============================================

$stmt = $db->query("
    SELECT 
        p.id,
        p.name,
        p.sku,
        p.cost_price,
        p.selling_price,
        (p.selling_price - p.cost_price) as profit_per_unit,
        ROUND(((p.selling_price - p.cost_price) / NULLIF(p.selling_price, 0)) * 100, 2) as profit_margin,
        COALESCE(SUM(ii.quantity), 0) as total_sold
    FROM products p
    LEFT JOIN invoice_items ii ON p.id = ii.product_id
    LEFT JOIN invoices i ON ii.invoice_id = i.id AND i.status != 'cancelled'
    WHERE p.is_deleted = 0 
    AND p.type = 'product'
    AND p.selling_price > 0
    AND (p.selling_price - p.cost_price) / NULLIF(p.selling_price, 0) < 0.10
    GROUP BY p.id
    HAVING total_sold > 0
    ORDER BY profit_margin ASC
    LIMIT 10
");
$lowMarginProducts = $stmt->fetchAll();

// ============================================
// 7. HIGH MARGIN PRODUCTS
// ============================================

$stmt = $db->query("
    SELECT 
        p.id,
        p.name,
        p.sku,
        p.cost_price,
        p.selling_price,
        (p.selling_price - p.cost_price) as profit_per_unit,
        ROUND(((p.selling_price - p.cost_price) / NULLIF(p.selling_price, 0)) * 100, 2) as profit_margin,
        COALESCE(SUM(ii.quantity), 0) as total_sold
    FROM products p
    LEFT JOIN invoice_items ii ON p.id = ii.product_id
    LEFT JOIN invoices i ON ii.invoice_id = i.id AND i.status != 'cancelled'
    WHERE p.is_deleted = 0 
    AND p.type = 'product'
    AND p.selling_price > 0
    AND (p.selling_price - p.cost_price) / NULLIF(p.selling_price, 0) >= 0.30
    GROUP BY p.id
    HAVING total_sold > 0
    ORDER BY profit_margin DESC
    LIMIT 10
");
$highMarginProducts = $stmt->fetchAll();

// ============================================
// 8. DAILY PROFIT TREND
// ============================================

$stmt = $db->prepare("
    SELECT 
        DATE(i.invoice_date) as date,
        COALESCE(SUM(i.total_amount), 0) as revenue,
        COALESCE(SUM(ii.quantity * p.cost_price), 0) as cogs,
        COALESCE(SUM(ii.quantity * (ii.unit_price - p.cost_price)), 0) as profit
    FROM invoices i
    LEFT JOIN invoice_items ii ON i.id = ii.invoice_id
    LEFT JOIN products p ON ii.product_id = p.id
    WHERE i.invoice_date BETWEEN ? AND ?
    AND i.status != 'cancelled'
    GROUP BY DATE(i.invoice_date)
    ORDER BY date
    LIMIT 30
");
$stmt->execute([$fromDate, $toDate]);
$dailyProfits = $stmt->fetchAll();

$pageTitle = 'Profit Reports';
$activeMenu = 'profit';
include __DIR__ . '/../../includes/header.php';
?>

<!-- Page Header -->
<div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-6 gap-4">
    <h1 class="text-2xl font-bold text-gray-800">Profit Reports</h1>
    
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

<!-- Profit Summary Cards -->
<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-4 mb-8">
    <!-- Total Revenue -->
    <div class="bg-white rounded-xl shadow-md p-4 border-l-4 border-blue-500">
        <p class="text-gray-500 text-xs">Revenue</p>
        <p class="text-xl font-bold text-blue-600"><?php echo formatCurrency($totalRevenue, $currencySymbol); ?></p>
        <p class="text-xs text-gray-400"><?php echo $revenueData['invoice_count']; ?> invoices</p>
    </div>
    
    <!-- Cost of Goods Sold -->
    <div class="bg-white rounded-xl shadow-md p-4 border-l-4 border-orange-500">
        <p class="text-gray-500 text-xs">COGS</p>
        <p class="text-xl font-bold text-orange-600"><?php echo formatCurrency($totalCOGS, $currencySymbol); ?></p>
        <p class="text-xs text-gray-400"><?php echo $totalRevenue > 0 ? round(($totalCOGS / $totalRevenue) * 100, 1) : 0; ?>%</p>
    </div>
    
    <!-- Gross Profit -->
    <div class="bg-white rounded-xl shadow-md p-4 border-l-4 <?php echo $grossProfit >= 0 ? 'border-green-500' : 'border-red-500'; ?>">
        <p class="text-gray-500 text-xs">Gross Profit</p>
        <p class="text-xl font-bold <?php echo $grossProfit >= 0 ? 'text-green-600' : 'text-red-600'; ?>">
            <?php echo formatCurrency($grossProfit, $currencySymbol); ?>
        </p>
        <p class="text-xs text-gray-400"><?php echo number_format($grossMargin, 1); ?>% margin</p>
    </div>
    
    <!-- Total Expenses -->
    <div class="bg-white rounded-xl shadow-md p-4 border-l-4 border-red-500">
        <p class="text-gray-500 text-xs">Total Expenses</p>
        <p class="text-xl font-bold text-red-600"><?php echo formatCurrency($totalExpenses, $currencySymbol); ?></p>
        <p class="text-xs text-gray-400"><?php echo $expensesData['expense_count']; ?> transactions</p>
    </div>
    
    <!-- Net Profit -->
    <div class="bg-white rounded-xl shadow-md p-4 border-l-4 <?php echo $netProfit >= 0 ? 'border-purple-500' : 'border-red-500'; ?>">
        <p class="text-gray-500 text-xs">Net Profit</p>
        <p class="text-xl font-bold <?php echo $netProfit >= 0 ? 'text-purple-600' : 'text-red-600'; ?>">
            <?php echo formatCurrency($netProfit, $currencySymbol); ?>
        </p>
        <p class="text-xs text-gray-400"><?php echo number_format($netMargin, 1); ?>% margin</p>
    </div>
</div>

<!-- Profit Flow Summary -->
<div class="bg-white rounded-xl shadow-md p-6 mb-8">
    <h3 class="text-lg font-bold text-gray-800 mb-4">Profit Flow Summary</h3>
    <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
        <div class="text-center p-3 bg-blue-50 rounded-lg">
            <p class="text-sm text-gray-600">Revenue</p>
            <p class="text-lg font-bold text-blue-600"><?php echo formatCurrency($totalRevenue, $currencySymbol); ?></p>
            <div class="w-full bg-gray-200 rounded-full h-2 mt-1">
                <div class="bg-blue-500 rounded-full h-2" style="width: 100%"></div>
            </div>
        </div>
        <div class="text-center p-3 bg-orange-50 rounded-lg">
            <p class="text-sm text-gray-600">- COGS</p>
            <p class="text-lg font-bold text-orange-600"><?php echo formatCurrency($totalCOGS, $currencySymbol); ?></p>
            <div class="w-full bg-gray-200 rounded-full h-2 mt-1">
                <div class="bg-orange-500 rounded-full h-2" style="width: <?php echo $totalRevenue > 0 ? min(($totalCOGS / $totalRevenue) * 100, 100) : 0; ?>%"></div>
            </div>
        </div>
        <div class="text-center p-3 bg-red-50 rounded-lg">
            <p class="text-sm text-gray-600">- Expenses</p>
            <p class="text-lg font-bold text-red-600"><?php echo formatCurrency($totalExpenses, $currencySymbol); ?></p>
            <div class="w-full bg-gray-200 rounded-full h-2 mt-1">
                <div class="bg-red-500 rounded-full h-2" style="width: <?php echo $totalRevenue > 0 ? min(($totalExpenses / $totalRevenue) * 100, 100) : 0; ?>%"></div>
            </div>
        </div>
        <div class="text-center p-3 <?php echo $netProfit >= 0 ? 'bg-green-50' : 'bg-red-50'; ?> rounded-lg">
            <p class="text-sm text-gray-600">= Net Profit</p>
            <p class="text-lg font-bold <?php echo $netProfit >= 0 ? 'text-green-600' : 'text-red-600'; ?>">
                <?php echo formatCurrency($netProfit, $currencySymbol); ?>
            </p>
            <div class="w-full bg-gray-200 rounded-full h-2 mt-1">
                <div class="<?php echo $netProfit >= 0 ? 'bg-green-500' : 'bg-red-500'; ?> rounded-full h-2" style="width: <?php echo $totalRevenue > 0 ? max(0, min(($netProfit / $totalRevenue) * 100, 100)) : 0; ?>%"></div>
            </div>
        </div>
    </div>
</div>

<!-- Expenses Section -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-8 mb-8">
    <!-- Expenses by Category -->
    <div class="bg-white rounded-xl shadow-md overflow-hidden">
        <div class="px-6 py-4 border-b">
            <h3 class="text-lg font-bold text-gray-800">
                <i class="fas fa-wallet text-red-500 mr-2"></i>Expenses by Category
            </h3>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Category</th>
                        <th class="px-4 py-2 text-center text-xs font-medium text-gray-500 uppercase">Transactions</th>
                        <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase">Amount</th>
                        <th class="px-4 py-2 text-center text-xs font-medium text-gray-500 uppercase">%</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    <?php if (empty($expenseCategories)): ?>
                    <tr>
                        <td colspan="4" class="px-4 py-6 text-center text-gray-500">No expenses recorded for this period.</td>
                    </tr>
                    <?php else: ?>
                    <?php foreach ($expenseCategories as $category): ?>
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3 font-medium text-gray-800"><?php echo htmlspecialchars($category['category_name']); ?></td>
                        <td class="px-4 py-3 text-center"><?php echo number_format($category['expense_count']); ?></td>
                        <td class="px-4 py-3 text-right font-bold text-red-600"><?php echo formatCurrency($category['total_amount'], $currencySymbol); ?></td>
                        <td class="px-4 py-3 text-center">
                            <span class="px-2 py-1 text-xs rounded-full bg-gray-100 text-gray-700">
                                <?php echo number_format($category['percentage'], 1); ?>%
                            </span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
                <?php if (!empty($expenseCategories)): ?>
                <tfoot class="bg-gray-50 font-bold">
                    <tr>
                        <td class="px-4 py-3">Total</td>
                        <td class="px-4 py-3 text-center"><?php echo number_format($expensesData['expense_count']); ?></td>
                        <td class="px-4 py-3 text-right text-red-600"><?php echo formatCurrency($totalExpenses, $currencySymbol); ?></td>
                        <td class="px-4 py-3 text-center">100%</td>
                    </tr>
                </tfoot>
                <?php endif; ?>
            </table>
        </div>
    </div>

    <!-- Recent Expenses -->
    <div class="bg-white rounded-xl shadow-md overflow-hidden">
        <div class="px-6 py-4 border-b flex justify-between items-center">
            <h3 class="text-lg font-bold text-gray-800">
                <i class="fas fa-clock text-gray-500 mr-2"></i>Recent Expenses
            </h3>
            <a href="<?php echo BASE_URL; ?>/modules/expenses/index.php" class="text-sm text-blue-500 hover:text-blue-700">
                View All <i class="fas fa-arrow-right ml-1"></i>
            </a>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Date</th>
                        <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Category</th>
                        <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase">Amount</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    <?php if (empty($recentExpenses)): ?>
                    <tr>
                        <td colspan="3" class="px-4 py-6 text-center text-gray-500">No recent expenses.</td>
                    </tr>
                    <?php else: ?>
                    <?php foreach ($recentExpenses as $expense): ?>
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2 text-sm text-gray-600"><?php echo formatDate($expense['expense_date']); ?></td>
                        <td class="px-4 py-2">
                            <span class="px-2 py-1 text-xs rounded-full bg-gray-100 text-gray-700">
                                <?php echo htmlspecialchars($expense['category_name']); ?>
                            </span>
                            <?php if ($expense['description']): ?>
                            <span class="text-xs text-gray-400 block"><?php echo htmlspecialchars(substr($expense['description'], 0, 30)); ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="px-4 py-2 text-right font-medium text-red-600"><?php echo formatCurrency($expense['amount'], $currencySymbol); ?></td>
                    </tr>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Product Profit Table -->
<div class="bg-white rounded-xl shadow-md overflow-hidden mb-8">
    <div class="px-6 py-4 border-b">
        <h3 class="text-lg font-bold text-gray-800">Top Products by Profit</h3>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Product</th>
                    <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase">Sold</th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">Cost Price</th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">Selling Price</th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">Profit/Unit</th>
                    <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase">Margin</th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">Total Profit</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
                <?php if (empty($productProfits)): ?>
                <tr>
                    <td colspan="7" class="px-6 py-8 text-center text-gray-500">No product profit data available.</td>
                </tr>
                <?php else: ?>
                <?php foreach ($productProfits as $product): ?>
                <tr class="hover:bg-gray-50">
                    <td class="px-6 py-4">
                        <div class="font-medium text-gray-800"><?php echo htmlspecialchars($product['name']); ?></div>
                        <div class="text-sm text-gray-500">SKU: <?php echo htmlspecialchars($product['sku']); ?></div>
                    </td>
                    <td class="px-6 py-4 text-center"><?php echo number_format($product['total_sold']); ?></td>
                    <td class="px-6 py-4 text-right"><?php echo formatCurrency($product['cost_price'], $currencySymbol); ?></td>
                    <td class="px-6 py-4 text-right"><?php echo formatCurrency($product['selling_price'], $currencySymbol); ?></td>
                    <td class="px-6 py-4 text-right"><?php echo formatCurrency($product['profit_per_unit'], $currencySymbol); ?></td>
                    <td class="px-6 py-4 text-center">
                        <span class="px-2 py-1 text-xs rounded-full <?php echo $product['profit_margin'] >= 30 ? 'bg-green-100 text-green-700' : ($product['profit_margin'] >= 15 ? 'bg-yellow-100 text-yellow-700' : 'bg-red-100 text-red-700'); ?>">
                            <?php echo number_format($product['profit_margin'], 1); ?>%
                        </span>
                    </td>
                    <td class="px-6 py-4 text-right font-bold text-green-600">
                        <?php echo formatCurrency($product['total_profit'], $currencySymbol); ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Low and High Margin Products -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-8 mb-8">
    <!-- Low Margin Products -->
    <div class="bg-white rounded-xl shadow-md overflow-hidden">
        <div class="px-6 py-4 border-b bg-red-50">
            <h3 class="text-lg font-bold text-red-700">
                <i class="fas fa-exclamation-triangle mr-2"></i>Low Margin Products
            </h3>
            <p class="text-sm text-red-600">Products with margin less than 10%</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Product</th>
                        <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase">Profit/Unit</th>
                        <th class="px-4 py-2 text-center text-xs font-medium text-gray-500 uppercase">Margin</th>
                        <th class="px-4 py-2 text-center text-xs font-medium text-gray-500 uppercase">Sold</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    <?php if (empty($lowMarginProducts)): ?>
                    <tr>
                        <td colspan="4" class="px-4 py-6 text-center text-green-600">
                            <i class="fas fa-check-circle mr-2"></i>No low margin products found!
                        </td>
                    </tr>
                    <?php else: ?>
                    <?php foreach ($lowMarginProducts as $product): ?>
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3">
                            <div class="font-medium text-gray-800"><?php echo htmlspecialchars($product['name']); ?></div>
                            <div class="text-xs text-gray-500"><?php echo htmlspecialchars($product['sku']); ?></div>
                        </td>
                        <td class="px-4 py-3 text-right text-red-600"><?php echo formatCurrency($product['profit_per_unit'], $currencySymbol); ?></td>
                        <td class="px-4 py-3 text-center">
                            <span class="px-2 py-1 text-xs rounded-full bg-red-100 text-red-700">
                                <?php echo number_format($product['profit_margin'], 1); ?>%
                            </span>
                        </td>
                        <td class="px-4 py-3 text-center"><?php echo number_format($product['total_sold']); ?></td>
                    </tr>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- High Margin Products -->
    <div class="bg-white rounded-xl shadow-md overflow-hidden">
        <div class="px-6 py-4 border-b bg-green-50">
            <h3 class="text-lg font-bold text-green-700">
                <i class="fas fa-star mr-2"></i>High Margin Products
            </h3>
            <p class="text-sm text-green-600">Products with margin above 30%</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Product</th>
                        <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase">Profit/Unit</th>
                        <th class="px-4 py-2 text-center text-xs font-medium text-gray-500 uppercase">Margin</th>
                        <th class="px-4 py-2 text-center text-xs font-medium text-gray-500 uppercase">Sold</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    <?php if (empty($highMarginProducts)): ?>
                    <tr>
                        <td colspan="4" class="px-4 py-6 text-center text-gray-500">No high margin products found.</td>
                    </tr>
                    <?php else: ?>
                    <?php foreach ($highMarginProducts as $product): ?>
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3">
                            <div class="font-medium text-gray-800"><?php echo htmlspecialchars($product['name']); ?></div>
                            <div class="text-xs text-gray-500"><?php echo htmlspecialchars($product['sku']); ?></div>
                        </td>
                        <td class="px-4 py-3 text-right text-green-600"><?php echo formatCurrency($product['profit_per_unit'], $currencySymbol); ?></td>
                        <td class="px-4 py-3 text-center">
                            <span class="px-2 py-1 text-xs rounded-full bg-green-100 text-green-700">
                                <?php echo number_format($product['profit_margin'], 1); ?>%
                            </span>
                        </td>
                        <td class="px-4 py-3 text-center"><?php echo number_format($product['total_sold']); ?></td>
                    </tr>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Profit by Category -->
<div class="bg-white rounded-xl shadow-md overflow-hidden mb-8">
    <div class="px-6 py-4 border-b">
        <h3 class="text-lg font-bold text-gray-800">Profit by Product Category</h3>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Category</th>
                    <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase">Units Sold</th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">Revenue</th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">Profit</th>
                    <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase">Margin</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
                <?php if (empty($categoryProfits)): ?>
                <tr>
                    <td colspan="5" class="px-6 py-8 text-center text-gray-500">No category profit data available.</td>
                </tr>
                <?php else: ?>
                <?php foreach ($categoryProfits as $category): 
                    $catMargin = $category['total_revenue'] > 0 ? ($category['total_profit'] / $category['total_revenue']) * 100 : 0;
                ?>
                <tr class="hover:bg-gray-50">
                    <td class="px-6 py-4 font-medium text-gray-800"><?php echo htmlspecialchars($category['category_name']); ?></td>
                    <td class="px-6 py-4 text-center"><?php echo number_format($category['total_sold']); ?></td>
                    <td class="px-6 py-4 text-right"><?php echo formatCurrency($category['total_revenue'], $currencySymbol); ?></td>
                    <td class="px-6 py-4 text-right font-bold text-green-600"><?php echo formatCurrency($category['total_profit'], $currencySymbol); ?></td>
                    <td class="px-6 py-4 text-center">
                        <span class="px-2 py-1 text-xs rounded-full <?php echo $catMargin >= 30 ? 'bg-green-100 text-green-700' : ($catMargin >= 15 ? 'bg-yellow-100 text-yellow-700' : 'bg-red-100 text-red-700'); ?>">
                            <?php echo number_format($catMargin, 1); ?>%
                        </span>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Daily Profit Trend -->
<div class="bg-white rounded-xl shadow-md overflow-hidden">
    <div class="px-6 py-4 border-b">
        <h3 class="text-lg font-bold text-gray-800">Daily Profit Trend</h3>
    </div>
    <div class="overflow-x-auto">
        <?php if (empty($dailyProfits)): ?>
        <div class="text-center py-8 text-gray-500">
            <i class="fas fa-chart-line text-4xl text-gray-300 mb-3 block"></i>
            <p>No profit data available for the selected period.</p>
        </div>
        <?php else: ?>
        <table class="w-full">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Date</th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">Revenue</th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">Cost</th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">Profit</th>
                    <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase">Margin</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
                <?php 
                $totalDailyRevenue = 0;
                $totalDailyProfit = 0;
                foreach ($dailyProfits as $day): 
                    $dayMargin = $day['revenue'] > 0 ? ($day['profit'] / $day['revenue']) * 100 : 0;
                    $totalDailyRevenue += $day['revenue'];
                    $totalDailyProfit += $day['profit'];
                ?>
                <tr class="hover:bg-gray-50">
                    <td class="px-6 py-3 font-medium text-gray-800"><?php echo formatDate($day['date']); ?></td>
                    <td class="px-6 py-3 text-right text-blue-600"><?php echo formatCurrency($day['revenue'], $currencySymbol); ?></td>
                    <td class="px-6 py-3 text-right text-orange-600"><?php echo formatCurrency($day['cogs'], $currencySymbol); ?></td>
                    <td class="px-6 py-3 text-right font-bold <?php echo $day['profit'] >= 0 ? 'text-green-600' : 'text-red-600'; ?>">
                        <?php echo formatCurrency($day['profit'], $currencySymbol); ?>
                    </td>
                    <td class="px-6 py-3 text-center">
                        <span class="px-2 py-1 text-xs rounded-full <?php echo $dayMargin >= 30 ? 'bg-green-100 text-green-700' : ($dayMargin >= 15 ? 'bg-yellow-100 text-yellow-700' : 'bg-red-100 text-red-700'); ?>">
                            <?php echo number_format($dayMargin, 1); ?>%
                        </span>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot class="bg-gray-50 font-bold">
                <tr>
                    <td class="px-6 py-3">Total / Average</td>
                    <td class="px-6 py-3 text-right text-blue-600"><?php echo formatCurrency($totalDailyRevenue, $currencySymbol); ?></td>
                    <td class="px-6 py-3 text-right text-orange-600">-</td>
                    <td class="px-6 py-3 text-right <?php echo $totalDailyProfit >= 0 ? 'text-green-600' : 'text-red-600'; ?>">
                        <?php echo formatCurrency($totalDailyProfit, $currencySymbol); ?>
                    </td>
                    <td class="px-6 py-3 text-center">
                        <span class="px-2 py-1 text-xs rounded-full <?php echo $totalDailyRevenue > 0 && ($totalDailyProfit / $totalDailyRevenue) * 100 >= 30 ? 'bg-green-100 text-green-700' : ($totalDailyRevenue > 0 && ($totalDailyProfit / $totalDailyRevenue) * 100 >= 15 ? 'bg-yellow-100 text-yellow-700' : 'bg-red-100 text-red-700'); ?>">
                            <?php echo $totalDailyRevenue > 0 ? number_format(($totalDailyProfit / $totalDailyRevenue) * 100, 1) : 0; ?>%
                        </span>
                    </td>
                </tr>
            </tfoot>
        </table>
        <?php endif; ?>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>