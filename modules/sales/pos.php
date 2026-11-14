<?php
/**
 * IvoryPOS - Point of Sale (POS) Interface
 */

require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

// Generate CSRF token for the page
generateCSRFToken();

$db = getDB();
$company = getCompanySettings();
$currencySymbol = $company['currency_symbol'] ?? '$';

// Get products for POS with variant information
$stmt = $db->query("
    SELECT p.*, c.name as category_name,
           (SELECT COALESCE(SUM(quantity), 0) FROM product_variants WHERE product_id = p.id AND is_deleted = 0) as variant_total
    FROM products p 
    LEFT JOIN categories c ON p.category_id = c.id 
    WHERE p.is_deleted = 0 AND p.is_active = 1 AND p.type = 'product'
    ORDER BY p.name
");
$products = $stmt->fetchAll();

// Get all variants for products that have them
$stmt = $db->query("
    SELECT pv.*, p.name as product_name, p.sku as product_sku
    FROM product_variants pv
    JOIN products p ON pv.product_id = p.id
    WHERE pv.is_deleted = 0 AND pv.is_active = 1 AND p.is_active = 1
    ORDER BY pv.product_id, pv.variant_name, pv.variant_value
");
$allVariants = $stmt->fetchAll();

// Group variants by product
$productVariants = [];
foreach ($allVariants as $variant) {
    $productVariants[$variant['product_id']][] = $variant;
}

// Get customers for dropdown
$stmt = $db->query("SELECT id, name, email FROM customers WHERE is_deleted = 0 AND is_active = 1 ORDER BY name");
$customers = $stmt->fetchAll();

// Get payment methods
$paymentMethods = getPaymentMethods();

// Pre-select product if provided
$preSelectedProduct = isset($_GET['product']) ? (int)$_GET['product'] : 0;

$pageTitle = 'Point of Sale';
$activeMenu = 'sales';
include __DIR__ . '/../../includes/header.php';
?>

<style>
    /* ... existing styles ... */
    .pos-container {
        height: calc(100vh - 140px);
    }
    .product-grid {
        max-height: calc(100vh - 280px);
        overflow-y: auto;
    }
    .cart-items {
        max-height: calc(100vh - 380px);
        overflow-y: auto;
    }
    .product-card {
        transition: all 0.2s;
        cursor: pointer;
    }
    .product-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 25px rgba(0,0,0,0.1);
    }
    .product-card:active {
        transform: scale(0.95);
    }
    .product-card .badge {
        position: absolute;
        top: 8px;
        right: 8px;
    }
    .cart-item-remove {
        transition: all 0.2s;
    }
    .cart-item-remove:hover {
        transform: scale(1.2);
        color: #dc3545 !important;
    }
    .quantity-btn {
        width: 32px;
        height: 32px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 50%;
        border: none;
        cursor: pointer;
        transition: all 0.2s;
    }
    .quantity-btn:hover {
        transform: scale(1.1);
    }
    .pos-search:focus {
        border-color: #3b82f6;
        ring: 2px solid #3b82f6;
    }
    #cartTotal {
        transition: all 0.3s;
    }
    .payment-section {
        transition: all 0.3s;
    }
    .payment-section.show {
        max-height: 500px;
        opacity: 1;
        padding: 16px 0;
    }
    .payment-section.hidden {
        max-height: 0;
        opacity: 0;
        padding: 0;
        overflow: hidden;
    }
    /* Variant modal */
    .variant-modal {
        position: fixed;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background: rgba(0,0,0,0.5);
        display: none;
        align-items: center;
        justify-content: center;
        z-index: 1000;
    }
    .variant-modal.active {
        display: flex;
    }
    .variant-modal-content {
        background: white;
        border-radius: 12px;
        padding: 24px;
        max-width: 500px;
        width: 90%;
        max-height: 80vh;
        overflow-y: auto;
    }
    .variant-option {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 10px 16px;
        border: 1px solid #e5e7eb;
        border-radius: 8px;
        margin-bottom: 8px;
        cursor: pointer;
        transition: all 0.2s;
    }
    .variant-option:hover {
        background: #f3f4f6;
        border-color: #3b82f6;
    }
    .variant-option .price {
        font-weight: bold;
        color: #2563eb;
    }
    .variant-option .stock {
        font-size: 12px;
        color: #6b7280;
    }
    .variant-option.out-of-stock {
        opacity: 0.5;
        cursor: not-allowed;
    }
</style>

<div class="pos-container flex flex-col lg:flex-row gap-4">
    <!-- Left Column: Product Grid -->
    <div class="flex-1 bg-white rounded-xl shadow-md p-4">
        <div class="flex flex-col md:flex-row gap-3 mb-4">
            <div class="flex-1 relative">
                <i class="fas fa-search absolute left-3 top-3 text-gray-400"></i>
                <input type="text" id="productSearch" placeholder="Search products by name, SKU, or barcode..." 
                    class="pos-search w-full pl-10 pr-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                    oninput="filterProducts()">
            </div>
            <div>
                <select id="categoryFilter" onchange="filterProducts()" 
                    class="w-full md:w-48 px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                    <option value="">All Categories</option>
                    <?php 
                    $categories = array_unique(array_column($products, 'category_name'));
                    foreach ($categories as $cat): 
                        if ($cat):
                    ?>
                    <option value="<?php echo htmlspecialchars($cat); ?>"><?php echo $cat; ?></option>
                    <?php endif; endforeach; ?>
                </select>
            </div>
        </div>

        <div class="product-grid grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-3 xl:grid-cols-4 gap-3">
            <?php foreach ($products as $product): 
                // Calculate actual stock (from variants if available)
                $actualStock = $product['quantity'];
                if ($product['has_variants']) {
                    $actualStock = $product['variant_total'] ?? 0;
                }
                
                $stockClass = $actualStock == 0 ? 'opacity-50 cursor-not-allowed' : '';
                $stockBadge = '';
                if ($actualStock == 0) {
                    $stockBadge = '<span class="badge bg-red-500 text-white text-xs px-2 py-1 rounded">Out of Stock</span>';
                } elseif ($actualStock <= $product['min_stock_level']) {
                    $stockBadge = '<span class="badge bg-yellow-500 text-white text-xs px-2 py-1 rounded">Low Stock</span>';
                }
            ?>
            <div class="product-card bg-gray-50 rounded-lg p-3 relative <?php echo $stockClass; ?>" 
                onclick="<?php echo $actualStock > 0 ? "addToCart({$product['id']})" : ''; ?>"
                data-name="<?php echo strtolower($product['name']); ?>"
                data-sku="<?php echo strtolower($product['sku']); ?>"
                data-barcode="<?php echo strtolower($product['barcode']); ?>"
                data-category="<?php echo strtolower($product['category_name'] ?? ''); ?>"
                data-has-variants="<?php echo $product['has_variants']; ?>">
                <?php echo $stockBadge; ?>
                <div class="text-center">
                    <div class="w-12 h-12 mx-auto bg-blue-100 rounded-full flex items-center justify-center mb-2">
                        <i class="fas fa-box text-blue-500 text-xl"></i>
                    </div>
                    <p class="font-medium text-gray-800 text-sm truncate"><?php echo htmlspecialchars($product['name']); ?></p>
                    <p class="text-xs text-gray-500"><?php echo htmlspecialchars($product['sku']); ?></p>
                    <p class="text-lg font-bold text-blue-600 mt-1">
                        <?php echo formatCurrency($product['selling_price'], $currencySymbol); ?>
                    </p>
                    <p class="text-xs text-gray-400">Stock: <?php echo number_format($actualStock); ?></p>
                    <?php if ($product['has_variants']): ?>
                    <span class="text-xs text-purple-600"><i class="fas fa-layer-group mr-1"></i>Variants</span>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Right Column: Cart -->
    <div class="lg:w-96 bg-white rounded-xl shadow-md p-4 flex flex-col">
        <!-- Customer Selection -->
        <div class="mb-3">
            <label class="block text-sm font-medium text-gray-700 mb-1">Customer</label>
            <select id="customerSelect" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 text-sm">
                <option value="">Walk-in Customer</option>
                <?php foreach ($customers as $customer): ?>
                <option value="<?php echo $customer['id']; ?>"><?php echo htmlspecialchars($customer['name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <!-- Cart Items -->
        <div class="flex-1">
            <div class="flex justify-between items-center mb-2">
                <h3 class="font-bold text-gray-800">Cart Items</h3>
                <span id="itemCount" class="text-sm text-gray-500">0 items</span>
            </div>
            <div id="cartItems" class="cart-items space-y-2">
                <div id="emptyCart" class="text-center text-gray-500 py-8">
                    <i class="fas fa-shopping-cart text-4xl text-gray-300 mb-3"></i>
                    <p>Cart is empty</p>
                    <p class="text-sm">Click products to add</p>
                </div>
            </div>
        </div>

        <!-- Cart Totals -->
        <div class="border-t pt-3 space-y-2">
            <div class="flex justify-between text-sm">
                <span class="text-gray-600">Subtotal:</span>
                <span id="subtotal"><?php echo formatCurrency(0, $currencySymbol); ?></span>
            </div>
            <div class="flex justify-between text-sm">
                <span class="text-gray-600">Tax:</span>
                <span id="taxAmount"><?php echo formatCurrency(0, $currencySymbol); ?></span>
            </div>
            <div class="flex justify-between text-sm">
                <span class="text-gray-600">Discount:</span>
                <span id="discountDisplay"><?php echo formatCurrency(0, $currencySymbol); ?></span>
            </div>
            <div class="flex justify-between text-xl font-bold border-t pt-2">
                <span class="text-gray-800">Total:</span>
                <span id="cartTotal" class="text-blue-600"><?php echo formatCurrency(0, $currencySymbol); ?></span>
            </div>
        </div>

        <!-- Payment Section Toggle -->
        <div class="mt-3">
            <button onclick="togglePayment()" class="w-full bg-gray-100 hover:bg-gray-200 text-gray-700 py-2 rounded-lg text-sm font-medium transition">
                <i class="fas fa-credit-card mr-2"></i>Payment Options
            </button>
        </div>

        <!-- Payment Section -->
        <div id="paymentSection" class="payment-section hidden">
            <div class="space-y-3">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Payment Method</label>
                    <select id="paymentMethod" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 text-sm">
                        <?php foreach ($paymentMethods as $pm): ?>
                        <option value="<?php echo $pm['id']; ?>"><?php echo htmlspecialchars($pm['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Amount Paid</label>
                    <div class="relative">
                        <span class="absolute left-3 top-2 text-gray-500"><?php echo $currencySymbol; ?></span>
                        <input type="number" id="amountPaid" step="0.01" min="0" 
                            class="w-full pl-8 pr-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 text-sm"
                            placeholder="0.00" oninput="calculateChange()">
                    </div>
                </div>
                <div class="flex justify-between text-sm">
                    <span class="text-gray-600">Change:</span>
                    <span id="changeAmount" class="font-bold text-green-600"><?php echo formatCurrency(0, $currencySymbol); ?></span>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Reference #</label>
                    <input type="text" id="referenceNumber" 
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 text-sm"
                        placeholder="Check/Transaction number">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Notes</label>
                    <textarea id="paymentNotes" rows="2" 
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 text-sm"
                        placeholder="Optional notes"></textarea>
                </div>
            </div>
        </div>

        <!-- Action Buttons -->
        <div class="mt-3 flex gap-2">
            <button onclick="clearCart()" class="flex-1 bg-red-500 hover:bg-red-600 text-white py-3 rounded-lg font-medium text-sm transition">
                <i class="fas fa-trash mr-2"></i>Clear
            </button>
            <button onclick="processSale()" id="checkoutBtn" 
                class="flex-1 bg-green-500 hover:bg-green-600 text-white py-3 rounded-lg font-medium text-sm transition disabled:opacity-50 disabled:cursor-not-allowed">
                <i class="fas fa-check mr-2"></i>Checkout
            </button>
        </div>
    </div>
</div>

<!-- Variant Selection Modal -->
<div id="variantModal" class="variant-modal">
    <div class="variant-modal-content">
        <div class="flex justify-between items-center mb-4">
            <h3 class="text-xl font-bold text-gray-800" id="variantModalTitle">Select Variant</h3>
            <button onclick="closeVariantModal()" class="text-gray-400 hover:text-gray-600">
                <i class="fas fa-times text-xl"></i>
            </button>
        </div>
        <div id="variantList" class="space-y-2">
            <!-- Variants will be loaded here -->
        </div>
    </div>
</div>

<!-- Hidden CSRF Token -->
<input type="hidden" name="csrf_token" id="csrf_token" value="<?php echo generateCSRFToken(); ?>">

<script>
// Cart state
let cart = [];
let selectedProductId = <?php echo $preSelectedProduct; ?>;
const currencySymbol = '<?php echo $currencySymbol; ?>';
const baseUrl = '<?php echo BASE_URL; ?>';

// Product data for JavaScript
const products = <?php echo json_encode($products); ?>;
const productVariants = <?php echo json_encode($productVariants); ?>;

// Initialize POS
document.addEventListener('DOMContentLoaded', function() {
    // Pre-select product if provided
    if (selectedProductId) {
        const product = products.find(p => p.id === selectedProductId);
        if (product) {
            if (product.has_variants) {
                showVariantModal(selectedProductId);
            } else {
                addToCart(selectedProductId);
            }
        }
    }
    
    // Focus on search input
    document.getElementById('productSearch').focus();
    
    // Handle keyboard shortcuts
    document.addEventListener('keydown', function(e) {
        // Ctrl+F or / to focus search
        if ((e.ctrlKey && e.key === 'f') || (e.key === '/' && !e.ctrlKey)) {
            e.preventDefault();
            document.getElementById('productSearch').focus();
        }
        // Escape to clear search
        if (e.key === 'Escape') {
            document.getElementById('productSearch').value = '';
            filterProducts();
            document.getElementById('productSearch').blur();
        }
        // Enter to process sale
        if (e.key === 'Enter' && document.activeElement === document.getElementById('productSearch')) {
            const searchVal = document.getElementById('productSearch').value.toLowerCase();
            const found = products.find(p => 
                p.name.toLowerCase().includes(searchVal) || 
                p.sku.toLowerCase().includes(searchVal) || 
                (p.barcode && p.barcode.toLowerCase().includes(searchVal))
            );
            if (found) {
                const actualStock = found.has_variants ? (productVariants[found.id]?.reduce((sum, v) => sum + v.quantity, 0) || 0) : found.quantity;
                if (actualStock > 0) {
                    if (found.has_variants) {
                        showVariantModal(found.id);
                    } else {
                        addToCart(found.id);
                    }
                    document.getElementById('productSearch').value = '';
                    filterProducts();
                } else {
                    alert('This product is out of stock!');
                }
            }
        }
    });
});

function filterProducts() {
    const search = document.getElementById('productSearch').value.toLowerCase();
    const category = document.getElementById('categoryFilter').value.toLowerCase();
    
    document.querySelectorAll('.product-card').forEach(card => {
        const name = card.dataset.name || '';
        const sku = card.dataset.sku || '';
        const barcode = card.dataset.barcode || '';
        const cat = card.dataset.category || '';
        
        const matchSearch = !search || name.includes(search) || sku.includes(search) || barcode.includes(search);
        const matchCategory = !category || cat.includes(category);
        
        card.style.display = (matchSearch && matchCategory) ? '' : 'none';
    });
}

function showVariantModal(productId) {
    const variants = productVariants[productId] || [];
    const product = products.find(p => p.id === productId);
    
    if (!product || variants.length === 0) {
        alert('No variants found for this product.');
        return;
    }
    
    document.getElementById('variantModalTitle').textContent = 'Select Variant - ' + product.name;
    
    let html = '';
    variants.forEach(variant => {
        const isOutOfStock = variant.quantity <= 0;
        html += `
            <div class="variant-option ${isOutOfStock ? 'out-of-stock' : ''}" 
                onclick="${isOutOfStock ? '' : `selectVariant(${variant.id}, ${productId})`}">
                <div>
                    <span class="font-medium">${variant.variant_name}: ${variant.variant_value}</span>
                    <div class="stock">SKU: ${variant.sku || 'N/A'} | Stock: ${variant.quantity}</div>
                </div>
                <div class="price">${currencySymbol}${parseFloat(variant.selling_price).toFixed(2)}</div>
            </div>
        `;
    });
    
    document.getElementById('variantList').innerHTML = html;
    document.getElementById('variantModal').classList.add('active');
}

function closeVariantModal() {
    document.getElementById('variantModal').classList.remove('active');
}

function selectVariant(variantId, productId) {
    const variants = productVariants[productId] || [];
    const variant = variants.find(v => v.id === variantId);
    const product = products.find(p => p.id === productId);
    
    if (!variant || variant.quantity <= 0) {
        alert('This variant is out of stock!');
        return;
    }
    
    closeVariantModal();
    
    // Add variant to cart
    const existing = cart.find(item => item.variant_id === variantId);
    if (existing) {
        if (existing.quantity >= variant.quantity) {
            alert('Not enough stock available!');
            return;
        }
        existing.quantity++;
    } else {
        cart.push({
            id: productId,
            variant_id: variantId,
            name: product.name + ' (' + variant.variant_name + ': ' + variant.variant_value + ')',
            sku: variant.sku || product.sku,
            price: parseFloat(variant.selling_price),
            tax_rate: parseFloat(product.tax_rate),
            quantity: 1,
            max_quantity: variant.quantity
        });
    }
    
    updateCart();
}

function addToCart(productId) {
    const product = products.find(p => p.id === productId);
    if (!product) return;
    
    // Check if product has variants
    if (product.has_variants) {
        showVariantModal(productId);
        return;
    }
    
    if (product.quantity <= 0) {
        alert('This product is out of stock!');
        return;
    }
    
    const existing = cart.find(item => item.id === productId && !item.variant_id);
    if (existing) {
        if (existing.quantity >= product.quantity) {
            alert('Not enough stock available!');
            return;
        }
        existing.quantity++;
    } else {
        cart.push({
            id: product.id,
            variant_id: null,
            name: product.name,
            sku: product.sku,
            price: parseFloat(product.selling_price),
            tax_rate: parseFloat(product.tax_rate),
            quantity: 1,
            max_quantity: product.quantity
        });
    }
    
    updateCart();
}

function removeFromCart(index) {
    cart.splice(index, 1);
    updateCart();
}

function updateQuantity(index, change) {
    const item = cart[index];
    if (!item) return;
    
    const newQty = item.quantity + change;
    if (newQty <= 0) {
        removeFromCart(index);
        return;
    }
    if (newQty > item.max_quantity) {
        alert('Not enough stock available!');
        return;
    }
    
    item.quantity = newQty;
    updateCart();
}

function updateCart() {
    const container = document.getElementById('cartItems');
    const itemCount = document.getElementById('itemCount');
    
    let subtotal = 0;
    let tax = 0;
    let totalItems = 0;
    
    if (cart.length === 0) {
        container.innerHTML = `
            <div id="emptyCart" class="text-center text-gray-500 py-8">
                <i class="fas fa-shopping-cart text-4xl text-gray-300 mb-3"></i>
                <p>Cart is empty</p>
                <p class="text-sm">Click products to add</p>
            </div>
        `;
        itemCount.textContent = '0 items';
        updateTotals(0, 0);
        return;
    }
    
    let html = '';
    cart.forEach((item, index) => {
        const itemTotal = item.price * item.quantity;
        const itemTax = itemTotal * (item.tax_rate / 100);
        subtotal += itemTotal;
        tax += itemTax;
        totalItems += item.quantity;
        
        html += `
            <div class="flex items-center justify-between bg-gray-50 rounded-lg p-2 hover:bg-gray-100 transition">
                <div class="flex-1 min-w-0">
                    <p class="font-medium text-gray-800 text-sm truncate">${item.name}</p>
                    <p class="text-xs text-gray-500">${item.sku}</p>
                    <p class="text-xs text-blue-600">${currencySymbol}${item.price.toFixed(2)}</p>
                </div>
                <div class="flex items-center space-x-2 ml-2">
                    <button onclick="updateQuantity(${index}, -1)" 
                        class="quantity-btn bg-red-100 hover:bg-red-200 text-red-600 text-sm">
                        <i class="fas fa-minus"></i>
                    </button>
                    <span class="font-bold text-gray-800 w-8 text-center">${item.quantity}</span>
                    <button onclick="updateQuantity(${index}, 1)" 
                        class="quantity-btn bg-green-100 hover:bg-green-200 text-green-600 text-sm">
                        <i class="fas fa-plus"></i>
                    </button>
                    <button onclick="removeFromCart(${index})" 
                        class="cart-item-remove text-gray-400 hover:text-red-500 ml-1">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
            </div>
        `;
    });
    
    container.innerHTML = html;
    itemCount.textContent = totalItems + ' items';
    updateTotals(subtotal, tax);
}

function updateTotals(subtotal, tax) {
    const discount = 0;
    const total = subtotal + tax - discount;
    
    document.getElementById('subtotal').textContent = currencySymbol + subtotal.toFixed(2);
    document.getElementById('taxAmount').textContent = currencySymbol + tax.toFixed(2);
    document.getElementById('discountDisplay').textContent = currencySymbol + discount.toFixed(2);
    document.getElementById('cartTotal').textContent = currencySymbol + total.toFixed(2);
    
    const amountPaid = document.getElementById('amountPaid');
    if (amountPaid.value) {
        calculateChange();
    }
}

function togglePayment() {
    const section = document.getElementById('paymentSection');
    section.classList.toggle('hidden');
    section.classList.toggle('show');
    
    if (!section.classList.contains('hidden')) {
        const total = parseFloat(document.getElementById('cartTotal').textContent.replace(currencySymbol, ''));
        document.getElementById('amountPaid').value = total.toFixed(2);
        calculateChange();
    }
}

function calculateChange() {
    const total = parseFloat(document.getElementById('cartTotal').textContent.replace(currencySymbol, ''));
    const paid = parseFloat(document.getElementById('amountPaid').value) || 0;
    const change = paid - total;
    
    document.getElementById('changeAmount').textContent = currencySymbol + Math.max(0, change).toFixed(2);
}

function clearCart() {
    if (cart.length === 0) return;
    if (confirm('Clear all items from cart?')) {
        cart = [];
        updateCart();
        document.getElementById('paymentSection').classList.add('hidden');
        document.getElementById('paymentSection').classList.remove('show');
    }
}

function processSale() {
    if (cart.length === 0) {
        alert('Cart is empty!');
        return;
    }
    
    const customerId = document.getElementById('customerSelect').value;
    const paymentMethodId = document.getElementById('paymentMethod').value;
    const amountPaid = parseFloat(document.getElementById('amountPaid').value) || 0;
    const referenceNumber = document.getElementById('referenceNumber').value;
    const notes = document.getElementById('paymentNotes').value;
    
    const total = parseFloat(document.getElementById('cartTotal').textContent.replace(currencySymbol, ''));
    
    if (amountPaid < total) {
        alert('Amount paid is less than the total!');
        return;
    }
    
    if (!confirm('Process this sale?')) {
        return;
    }
    
    // Disable button and show loading
    const checkoutBtn = document.getElementById('checkoutBtn');
    checkoutBtn.disabled = true;
    checkoutBtn.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i>Processing...';
    
    // Get CSRF token from hidden input
    const csrfInput = document.getElementById('csrf_token');
    if (!csrfInput) {
        alert('Security token not found. Please refresh the page.');
        checkoutBtn.disabled = false;
        checkoutBtn.innerHTML = '<i class="fas fa-check mr-2"></i>Checkout';
        return;
    }
    
    const csrfToken = csrfInput.value;
    
    // Build form data
    const formData = new FormData();
    formData.append('csrf_token', csrfToken);
    formData.append('customer_id', customerId);
    formData.append('payment_method_id', paymentMethodId);
    formData.append('payment_amount', amountPaid);
    formData.append('reference_number', referenceNumber);
    formData.append('notes', notes);
    formData.append('items', JSON.stringify(cart));
    
    // Debug info
    console.log('Sending request to:', baseUrl + '/ajax/process_sale.php');
    console.log('Cart items:', cart);
    console.log('CSRF Token:', csrfToken);
    
    // Submit via AJAX
    fetch(baseUrl + '/ajax/process_sale.php', {
        method: 'POST',
        body: formData
    })
    .then(response => {
        console.log('Response status:', response.status);
        if (!response.ok) {
            throw new Error('HTTP error! Status: ' + response.status);
        }
        return response.json();
    })
    .then(data => {
        console.log('Response data:', data);
        
        // Reset button
        checkoutBtn.disabled = false;
        checkoutBtn.innerHTML = '<i class="fas fa-check mr-2"></i>Checkout';
        
        if (data.success) {
            alert('Sale completed successfully!\nInvoice: ' + data.invoice_number + '\nTotal: ' + currencySymbol + data.total.toFixed(2));
            cart = [];
            updateCart();
            document.getElementById('paymentSection').classList.add('hidden');
            document.getElementById('paymentSection').classList.remove('show');
            document.getElementById('amountPaid').value = '';
            document.getElementById('referenceNumber').value = '';
            document.getElementById('paymentNotes').value = '';
            
            if (data.invoice_id) {
                window.location.href = baseUrl + '/modules/sales/invoice_view.php?id=' + data.invoice_id;
            }
        } else {
            alert('Error: ' + data.message);
        }
    })
    .catch(error => {
        console.error('Fetch error:', error);
        
        // Reset button
        checkoutBtn.disabled = false;
        checkoutBtn.innerHTML = '<i class="fas fa-check mr-2"></i>Checkout';
        
        alert('Error processing sale: ' + error.message + '\n\nPlease check the browser console (F12) for more details.');
    });
}

// Close variant modal on outside click
document.getElementById('variantModal').addEventListener('click', function(e) {
    if (e.target === this) {
        closeVariantModal();
    }
});
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>