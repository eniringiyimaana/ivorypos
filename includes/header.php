<?php
/**
 * IvoryPOS - Header Include
 */

// Ensure session is started and validated
startSession();

// If user is not logged in, redirect to login
if (!isLoggedIn() && basename($_SERVER['PHP_SELF']) !== 'login.php') {
    redirect(BASE_URL . '/modules/auth/login.php');
}

// Validate session on every page load (except login page)
if (isLoggedIn() && basename($_SERVER['PHP_SELF']) !== 'login.php') {
    if (!validateSession()) {
        redirect(BASE_URL . '/modules/auth/login.php');
    }
}

// Get company settings
$company = getCompanySettings();
$currencySymbol = $company['currency_symbol'] ?? '$';

// Define base URL for assets
$assetsUrl = BASE_URL . '/assets';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $pageTitle ?? APP_NAME; ?> - <?php echo APP_NAME; ?></title>
    <meta name="theme-color" content="#2563eb">
    <link rel="manifest" href="<?php echo BASE_URL; ?>/manifest.json">
    <link rel="icon" type="image/svg+xml" href="<?php echo $assetsUrl; ?>/img/icon.svg">
    
    <!-- Local CSS Files -->
    <link rel="stylesheet" href="<?php echo $assetsUrl; ?>/css/tailwind.min.css">
    <link rel="stylesheet" href="<?php echo $assetsUrl; ?>/css/all.min.css">
    
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: #f3f4f6; }
        .sidebar { transition: all 0.3s; }
        .sidebar-item { transition: all 0.2s; }
        .sidebar-item:hover { background: rgba(255,255,255,0.1); }
        .sidebar-item.active { background: rgba(255,255,255,0.2); border-right: 3px solid #fff; }
        /* Loading spinner */
        .spinner { border: 3px solid #f3f3f3; border-top: 3px solid #3b82f6; border-radius: 50%; width: 40px; height: 40px; animation: spin 1s linear infinite; }
        @keyframes spin { 0% { transform: rotate(0deg); } 100% { transform: rotate(360deg); } }
        /* Print styles */
        @media print { .no-print { display: none !important; } }
        /* Dropdown transition */
        .dropdown-menu { transition: all 0.2s ease; }
        .dropdown-arrow { transition: transform 0.2s ease; }
    </style>
</head>
<body class="bg-gray-100">

<?php if (isLoggedIn() && basename($_SERVER['PHP_SELF']) !== 'login.php'): ?>
<!-- Top Navigation -->
<nav class="bg-white shadow-lg fixed top-0 left-0 right-0 z-50">
    <div class="px-4">
        <div class="flex justify-between items-center h-16">
            <div class="flex items-center">
                <button onclick="toggleSidebar()" class="text-gray-500 hover:text-gray-700 mr-4" aria-label="Toggle Sidebar">
                    <i class="fas fa-bars text-xl"></i>
                </button>
                <a href="<?php echo BASE_URL; ?>/modules/dashboard/index.php" class="flex items-center">
                    <div class="w-8 h-8 bg-gradient-to-br from-blue-500 to-purple-600 rounded-lg flex items-center justify-center mr-2">
                        <i class="fas fa-cash-register text-white text-sm"></i>
                    </div>
                    <span class="text-xl font-bold text-gray-800"><?php echo APP_NAME; ?></span>
                </a>
            </div>
            
            <div class="flex items-center space-x-4">
                <span class="text-sm text-gray-600 hidden md:inline">
                    <i class="far fa-calendar-alt mr-1"></i><?php echo date('l, M d, Y'); ?>
                </span>
                
                <!-- User Dropdown - Click to Toggle -->
                <div class="relative" id="userDropdown">
                    <button onclick="toggleDropdown()" 
                            class="flex items-center space-x-2 text-gray-700 hover:text-gray-900 focus:outline-none focus:ring-2 focus:ring-blue-500 rounded-lg px-2 py-1 transition-colors duration-200">
                        <div class="w-8 h-8 bg-blue-100 rounded-full flex items-center justify-center">
                            <span class="text-blue-600 font-bold text-sm">
                                <?php echo strtoupper(substr($_SESSION['full_name'] ?? 'U', 0, 1)); ?>
                            </span>
                        </div>
                        <span class="hidden md:inline text-sm font-medium">
                            <?php echo htmlspecialchars($_SESSION['full_name'] ?? 'User'); ?>
                        </span>
                        <i class="fas fa-chevron-down text-xs text-gray-400 dropdown-arrow" id="dropdownArrow"></i>
                    </button>
                    
                    <!-- Dropdown Menu -->
                    <div id="dropdownMenu" class="dropdown-menu absolute right-0 mt-2 w-56 bg-white rounded-lg shadow-xl py-2 hidden z-50 border border-gray-100">
                        <div class="px-4 py-3 border-b border-gray-100">
                            <p class="font-medium text-gray-800"><?php echo htmlspecialchars($_SESSION['full_name'] ?? 'User'); ?></p>
                            <p class="text-xs text-gray-500">@<?php echo htmlspecialchars($_SESSION['username'] ?? ''); ?></p>
                            <p class="text-xs text-gray-400 mt-1 capitalize">
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium 
                                    <?php 
                                    $role = $_SESSION['role'] ?? 'cashier';
                                    if ($role === 'owner') echo 'bg-purple-100 text-purple-700';
                                    elseif ($role === 'manager') echo 'bg-blue-100 text-blue-700';
                                    else echo 'bg-green-100 text-green-700';
                                    ?>
                                ">
                                    <?php echo ucfirst($role); ?>
                                </span>
                            </p>
                        </div>
                        
                        <a href="<?php echo BASE_URL; ?>/modules/settings/profile.php" 
                           class="flex items-center px-4 py-2.5 text-sm text-gray-700 hover:bg-gray-50 transition-colors duration-150">
                            <i class="fas fa-user w-5 text-gray-400 text-center"></i>
                            <span class="ml-3">My Profile</span>
                        </a>
                        
                        <a href="<?php echo BASE_URL; ?>/modules/settings/index.php" 
                           class="flex items-center px-4 py-2.5 text-sm text-gray-700 hover:bg-gray-50 transition-colors duration-150">
                            <i class="fas fa-cog w-5 text-gray-400 text-center"></i>
                            <span class="ml-3">Settings</span>
                        </a>
                        
                        <hr class="my-1 border-gray-100">
                        
                        <a href="<?php echo BASE_URL; ?>/modules/auth/logout.php" 
                           class="flex items-center px-4 py-2.5 text-sm text-red-600 hover:bg-red-50 transition-colors duration-150">
                            <i class="fas fa-sign-out-alt w-5 text-red-400 text-center"></i>
                            <span class="ml-3">Logout</span>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</nav>

<!-- Sidebar -->
<aside id="sidebar" class="sidebar fixed top-16 left-0 bottom-0 w-64 bg-gradient-to-b from-gray-800 to-gray-900 text-white overflow-y-auto z-40 transform -translate-x-full md:translate-x-0 transition-transform duration-300">
    <nav class="p-4">
        <div class="mb-4">
            <p class="text-xs text-gray-400 uppercase tracking-wider">Main</p>
        </div>
        
        <a href="<?php echo BASE_URL; ?>/modules/dashboard/index.php" 
            class="sidebar-item flex items-center px-4 py-3 rounded-lg mb-1 <?php echo ($activeMenu ?? '') === 'dashboard' ? 'active' : ''; ?>">
            <i class="fas fa-home w-5"></i>
            <span class="ml-3">Dashboard</span>
        </a>
        
        <div class="mt-6 mb-4">
            <p class="text-xs text-gray-400 uppercase tracking-wider">Sales</p>
        </div>
        
        <a href="<?php echo BASE_URL; ?>/modules/sales/invoices.php" 
            class="sidebar-item flex items-center px-4 py-3 rounded-lg mb-1 <?php echo ($activeMenu ?? '') === 'sales' ? 'active' : ''; ?>">
            <i class="fas fa-file-invoice w-5"></i>
            <span class="ml-3">Invoices</span>
        </a>
        <a href="<?php echo BASE_URL; ?>/modules/sales/credit_notes.php" 
            class="sidebar-item flex items-center px-4 py-3 rounded-lg mb-1">
            <i class="fas fa-undo w-5"></i>
            <span class="ml-3">Credit Notes</span>
        </a>
        
        <div class="mt-6 mb-4">
            <p class="text-xs text-gray-400 uppercase tracking-wider">Purchases</p>
        </div>
        
        <a href="<?php echo BASE_URL; ?>/modules/purchases/purchase_orders.php" 
            class="sidebar-item flex items-center px-4 py-3 rounded-lg mb-1 <?php echo ($activeMenu ?? '') === 'purchases' ? 'active' : ''; ?>">
            <i class="fas fa-shopping-cart w-5"></i>
            <span class="ml-3">Purchase Orders</span>
        </a>
        <a href="<?php echo BASE_URL; ?>/modules/purchases/bills.php" 
            class="sidebar-item flex items-center px-4 py-3 rounded-lg mb-1">
            <i class="fas fa-file-invoice-dollar w-5"></i>
            <span class="ml-3">Bills</span>
        </a>
        <a href="<?php echo BASE_URL; ?>/modules/purchases/debit_notes.php" 
            class="sidebar-item flex items-center px-4 py-3 rounded-lg mb-1">
            <i class="fas fa-arrow-left w-5"></i>
            <span class="ml-3">Debit Notes</span>
        </a>
        
        <div class="mt-6 mb-4">
            <p class="text-xs text-gray-400 uppercase tracking-wider">Inventory</p>
        </div>
        
        <a href="<?php echo BASE_URL; ?>/modules/inventory/products.php" 
            class="sidebar-item flex items-center px-4 py-3 rounded-lg mb-1 <?php echo ($activeMenu ?? '') === 'inventory' ? 'active' : ''; ?>">
            <i class="fas fa-boxes w-5"></i>
            <span class="ml-3">Products</span>
        </a>
        <a href="<?php echo BASE_URL; ?>/modules/inventory/categories.php" 
            class="sidebar-item flex items-center px-4 py-3 rounded-lg mb-1">
            <i class="fas fa-tags w-5"></i>
            <span class="ml-3">Categories</span>
        </a>
        <a href="<?php echo BASE_URL; ?>/modules/inventory/stock_movements.php" 
            class="sidebar-item flex items-center px-4 py-3 rounded-lg mb-1">
            <i class="fas fa-exchange-alt w-5"></i>
            <span class="ml-3">Stock Movements</span>
        </a>
        <a href="<?php echo BASE_URL; ?>/modules/inventory/stock_adjustments.php" 
            class="sidebar-item flex items-center px-4 py-3 rounded-lg mb-1">
            <i class="fas fa-sliders-h w-5"></i>
            <span class="ml-3">Adjustments</span>
        </a>
        
        <div class="mt-6 mb-4">
            <p class="text-xs text-gray-400 uppercase tracking-wider">Contacts</p>
        </div>
        
        <a href="<?php echo BASE_URL; ?>/modules/customers/index.php" 
            class="sidebar-item flex items-center px-4 py-3 rounded-lg mb-1 <?php echo ($activeMenu ?? '') === 'contacts' ? 'active' : ''; ?>">
            <i class="fas fa-users w-5"></i>
            <span class="ml-3">Customers</span>
        </a>
        <a href="<?php echo BASE_URL; ?>/modules/vendors/index.php" 
            class="sidebar-item flex items-center px-4 py-3 rounded-lg mb-1">
            <i class="fas fa-truck w-5"></i>
            <span class="ml-3">Vendors</span>
        </a>
        
        <div class="mt-6 mb-4">
            <p class="text-xs text-gray-400 uppercase tracking-wider">Payments</p>
        </div>
        
        <a href="<?php echo BASE_URL; ?>/modules/payments/customer_payments.php" 
            class="sidebar-item flex items-center px-4 py-3 rounded-lg mb-1 <?php echo ($activeMenu ?? '') === 'payments' ? 'active' : ''; ?>">
            <i class="fas fa-money-bill-wave w-5"></i>
            <span class="ml-3">Customer Payments</span>
        </a>
        <a href="<?php echo BASE_URL; ?>/modules/payments/vendor_payments.php" 
            class="sidebar-item flex items-center px-4 py-3 rounded-lg mb-1">
            <i class="fas fa-hand-holding-usd w-5"></i>
            <span class="ml-3">Vendor Payments</span>
        </a>
        
        <div class="mt-6 mb-4">
            <p class="text-xs text-gray-400 uppercase tracking-wider">Expenses</p>
        </div>
        
        <a href="<?php echo BASE_URL; ?>/modules/expenses/index.php" 
            class="sidebar-item flex items-center px-4 py-3 rounded-lg mb-1 <?php echo ($activeMenu ?? '') === 'expenses' ? 'active' : ''; ?>">
            <i class="fas fa-wallet w-5"></i>
            <span class="ml-3">Expenses</span>
        </a>
        
        <div class="mt-6 mb-4">
    <p class="text-xs text-gray-400 uppercase tracking-wider">Reports</p>
</div>

<a href="<?php echo BASE_URL; ?>/modules/reports/index.php" 
    class="sidebar-item flex items-center px-4 py-3 rounded-lg mb-1 <?php echo ($activeMenu ?? '') === 'reports' ? 'active' : ''; ?>">
    <i class="fas fa-chart-bar w-5"></i>
    <span class="ml-3">Reports</span>
</a>

<a href="<?php echo BASE_URL; ?>/modules/reports/profit.php" 
    class="sidebar-item flex items-center px-4 py-3 rounded-lg mb-1 <?php echo ($activeMenu ?? '') === 'profit' ? 'active' : ''; ?>">
    <i class="fas fa-coins w-5"></i>
    <span class="ml-3">Profit Reports</span>
</a>

<!-- Add Debtors Link -->
<a href="<?php echo BASE_URL; ?>/modules/reports/debtors.php" 
    class="sidebar-item flex items-center px-4 py-3 rounded-lg mb-1 <?php echo ($activeMenu ?? '') === 'debtors' ? 'active' : ''; ?>">
    <i class="fas fa-hand-holding-usd w-5"></i>
    <span class="ml-3">Debtors</span>
</a>
        
        <div class="mt-6 mb-4">
            <p class="text-xs text-gray-400 uppercase tracking-wider">Settings</p>
        </div>
        
        <a href="<?php echo BASE_URL; ?>/modules/settings/index.php" 
            class="sidebar-item flex items-center px-4 py-3 rounded-lg mb-1 <?php echo ($activeMenu ?? '') === 'settings' ? 'active' : ''; ?>">
            <i class="fas fa-cog w-5"></i>
            <span class="ml-3">Settings</span>
        </a>
    </nav>
</aside>

<!-- Main Content -->
<div class="md:ml-64 mt-16 p-6">
<?php else: ?>
<!-- No sidebar for login page -->
<div class="min-h-screen">
<?php endif; ?>

<script>
// ============================================
// DROPDOWN TOGGLE - Click to show/hide
// ============================================
function toggleDropdown() {
    const menu = document.getElementById('dropdownMenu');
    const arrow = document.getElementById('dropdownArrow');
    
    if (!menu) return;
    
    if (menu.classList.contains('hidden')) {
        menu.classList.remove('hidden');
        if (arrow) {
            arrow.style.transform = 'rotate(180deg)';
        }
        // Close sidebar on mobile when dropdown opens
        if (window.innerWidth < 768) {
            const sidebar = document.getElementById('sidebar');
            if (sidebar) {
                sidebar.classList.add('-translate-x-full');
            }
        }
    } else {
        menu.classList.add('hidden');
        if (arrow) {
            arrow.style.transform = 'rotate(0deg)';
        }
    }
}

// ============================================
// CLOSE DROPDOWN WHEN CLICKING OUTSIDE
// ============================================
document.addEventListener('click', function(event) {
    const dropdown = document.getElementById('userDropdown');
    const menu = document.getElementById('dropdownMenu');
    const arrow = document.getElementById('dropdownArrow');
    
    if (dropdown && menu && !dropdown.contains(event.target)) {
        menu.classList.add('hidden');
        if (arrow) {
            arrow.style.transform = 'rotate(0deg)';
        }
    }
});

// ============================================
// CLOSE DROPDOWN ON ESCAPE KEY
// ============================================
document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
        const menu = document.getElementById('dropdownMenu');
        const arrow = document.getElementById('dropdownArrow');
        if (menu) {
            menu.classList.add('hidden');
            if (arrow) {
                arrow.style.transform = 'rotate(0deg)';
            }
        }
    }
});

// ============================================
// SIDEBAR TOGGLE
// ============================================
function toggleSidebar() {
    const sidebar = document.getElementById('sidebar');
    if (sidebar) {
        sidebar.classList.toggle('-translate-x-full');
    }
}

// ============================================
// CLOSE SIDEBAR ON OUTSIDE CLICK (MOBILE)
// ============================================
document.addEventListener('click', function(event) {
    const sidebar = document.getElementById('sidebar');
    const toggleBtn = document.querySelector('button[onclick="toggleSidebar()"]');
    
    if (window.innerWidth < 768 && 
        sidebar && 
        toggleBtn && 
        !sidebar.contains(event.target) && 
        !toggleBtn.contains(event.target)) {
        sidebar.classList.add('-translate-x-full');
    }
});

// ============================================
// CLOSE SIDEBAR ON ESCAPE KEY
// ============================================
document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
        const sidebar = document.getElementById('sidebar');
        if (sidebar && !sidebar.classList.contains('-translate-x-full')) {
            sidebar.classList.add('-translate-x-full');
        }
    }
});

// ============================================
// CLOSE SIDEBAR ON PAGE LOAD (MOBILE)
// ============================================
document.addEventListener('DOMContentLoaded', function() {
    if (window.innerWidth < 768) {
        const sidebar = document.getElementById('sidebar');
        if (sidebar) {
            sidebar.classList.add('-translate-x-full');
        }
    }
});
</script>
</body>
</html>