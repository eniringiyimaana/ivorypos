<?php
/**
 * IvoryPOS - Add Product
 */

require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$db = getDB();

// Get categories
$stmt = $db->query("SELECT id, name FROM categories WHERE is_deleted = 0 ORDER BY name");
$categories = $stmt->fetchAll();

$error = '';

// ============================================
// DOWNLOAD PRODUCT TEMPLATE
// ============================================
if (isset($_GET['action']) && $_GET['action'] === 'download_template') {
    header('Content-Type: application/vnd.ms-excel');
    header('Content-Disposition: attachment; filename="products_import_template.xls"');
    
    echo '<html>';
    echo '<head><meta charset="UTF-8"></head>';
    echo '<body>';
    echo '<table border="1">';
    echo '<tr style="background-color: #4472C4; color: #ffffff;">';
    echo '<th>SKU</th>';
    echo '<th>Name</th>';
    echo '<th>Barcode</th>';
    echo '<th>Description</th>';
    echo '<th>Category</th>';
    echo '<th>Type</th>';
    echo '<th>Cost Price</th>';
    echo '<th>Selling Price</th>';
    echo '<th>Tax Rate %</th>';
    echo '<th>Quantity</th>';
    echo '<th>Min Stock Level</th>';
    echo '<th>Unit</th>';
    echo '<th>Has Variants</th>';
    echo '</tr>';
    echo '<tr>';
    echo '<td>PROD-001</td>';
    echo '<td>iPhone 15 Pro</td>';
    echo '<td>1234567890123</td>';
    echo '<td>Latest Apple iPhone</td>';
    echo '<td>Electronics</td>';
    echo '<td>product</td>';
    echo '<td>899.00</td>';
    echo '<td>1099.00</td>';
    echo '<td>10.00</td>';
    echo '<td>50</td>';
    echo '<td>5</td>';
    echo '<td>pcs</td>';
    echo '<td>Yes</td>';
    echo '</tr>';
    echo '<tr>';
    echo '<td>PROD-002</td>';
    echo "<td>Men's T-Shirt</td>";
    echo '<td>1234567890124</td>';
    echo '<td>Cotton t-shirt</td>';
    echo '<td>Clothing</td>';
    echo '<td>product</td>';
    echo '<td>12.00</td>';
    echo '<td>24.99</td>';
    echo '<td>10.00</td>';
    echo '<td>100</td>';
    echo '<td>20</td>';
    echo '<td>pcs</td>';
    echo '<td>Yes</td>';
    echo '</tr>';
    echo '</table>';
    echo '</body>';
    echo '</html>';
    exit;
}

// ============================================
// IMPORT PRODUCTS
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['import_products'])) {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlashMessage('error', 'Invalid request.');
        redirect(BASE_URL . '/modules/inventory/products.php');
    }
    
    if (!isset($_FILES['import_file']) || $_FILES['import_file']['error'] !== UPLOAD_ERR_OK) {
        setFlashMessage('error', 'Please select a valid file to upload.');
        redirect(BASE_URL . '/modules/inventory/products.php');
    }
    
    $file = $_FILES['import_file'];
    $fileType = pathinfo($file['name'], PATHINFO_EXTENSION);
    $fileType = strtolower($fileType);
    
    try {
        $data = [];
        $content = file_get_contents($file['tmp_name']);
        if ($content === false) {
            throw new Exception('Could not read file.');
        }
        
        // Check if it's HTML (Excel saved as HTML)
        if (strpos($content, '<html') !== false || strpos($content, '<table') !== false) {
            $dom = new DOMDocument();
            @$dom->loadHTML($content);
            $rows = $dom->getElementsByTagName('tr');
            
            foreach ($rows as $row) {
                $cols = $row->getElementsByTagName('td');
                if ($cols->length > 0) {
                    $rowData = [];
                    foreach ($cols as $col) {
                        $rowData[] = trim($col->nodeValue);
                    }
                    if (!empty(array_filter($rowData))) {
                        $data[] = $rowData;
                    }
                } else {
                    $cols = $row->getElementsByTagName('th');
                    if ($cols->length > 0) {
                        $rowData = [];
                        foreach ($cols as $col) {
                            $rowData[] = trim($col->nodeValue);
                        }
                        if (!empty(array_filter($rowData))) {
                            $data[] = $rowData;
                        }
                    }
                }
            }
        } else {
            // Try CSV parsing
            $lines = explode("\n", trim($content));
            foreach ($lines as $line) {
                if (empty(trim($line))) continue;
                
                $delimiter = ',';
                if (strpos($line, "\t") !== false) {
                    $delimiter = "\t";
                } elseif (strpos($line, ';') !== false) {
                    $delimiter = ';';
                }
                
                if (substr($line, 0, 3) === "\xEF\xBB\xBF") {
                    $line = substr($line, 3);
                }
                
                $row = str_getcsv($line, $delimiter);
                if (!empty(array_filter($row))) {
                    $data[] = $row;
                }
            }
        }
        
        if (count($data) < 2) {
            throw new Exception('File must contain at least one data row (header row + data).');
        }
        
        // Get headers from first row
        $headers = array_map('trim', $data[0]);
        
        // Map headers to indices
        $headerMap = [];
        $expectedHeaders = [
            'SKU', 'Name', 'Barcode', 'Description', 'Category', 'Type',
            'Cost Price', 'Selling Price', 'Tax Rate %', 'Quantity',
            'Min Stock Level', 'Unit', 'Has Variants'
        ];
        
        foreach ($headers as $index => $header) {
            $cleanHeader = trim($header);
            if (in_array($cleanHeader, $expectedHeaders)) {
                $headerMap[$cleanHeader] = $index;
            } else {
                foreach ($expectedHeaders as $expected) {
                    if (strcasecmp($cleanHeader, $expected) === 0) {
                        $headerMap[$expected] = $index;
                        break;
                    }
                }
            }
        }
        
        // Check required fields
        $requiredFields = ['SKU', 'Name', 'Selling Price'];
        foreach ($requiredFields as $field) {
            if (!isset($headerMap[$field])) {
                throw new Exception("Required column '$field' not found in the file. Found headers: " . implode(', ', $headers));
            }
        }
        
        $db->beginTransaction();
        
        $imported = 0;
        $errors = [];
        $skipped = 0;
        
        for ($i = 1; $i < count($data); $i++) {
            $row = $data[$i];
            if (empty(array_filter($row))) continue;
            
            $sku = isset($row[$headerMap['SKU']]) ? trim($row[$headerMap['SKU']]) : '';
            $name = isset($row[$headerMap['Name']]) ? trim($row[$headerMap['Name']]) : '';
            $barcode = isset($row[$headerMap['Barcode']]) ? trim($row[$headerMap['Barcode']]) : '';
            $description = isset($row[$headerMap['Description']]) ? trim($row[$headerMap['Description']]) : '';
            $categoryName = isset($row[$headerMap['Category']]) ? trim($row[$headerMap['Category']]) : '';
            $type = isset($row[$headerMap['Type']]) ? strtolower(trim($row[$headerMap['Type']])) : 'product';
            $costPrice = isset($row[$headerMap['Cost Price']]) ? floatval(str_replace(['$', ','], '', trim($row[$headerMap['Cost Price']]))) : 0;
            $sellingPrice = isset($row[$headerMap['Selling Price']]) ? floatval(str_replace(['$', ','], '', trim($row[$headerMap['Selling Price']]))) : 0;
            $taxRate = isset($row[$headerMap['Tax Rate %']]) ? floatval(trim($row[$headerMap['Tax Rate %']])) : 0;
            $quantity = isset($row[$headerMap['Quantity']]) ? intval(trim($row[$headerMap['Quantity']])) : 0;
            $minStockLevel = isset($row[$headerMap['Min Stock Level']]) ? intval(trim($row[$headerMap['Min Stock Level']])) : 5;
            $unit = isset($row[$headerMap['Unit']]) ? trim($row[$headerMap['Unit']]) : 'pcs';
            $hasVariants = isset($row[$headerMap['Has Variants']]) ? (strtolower(trim($row[$headerMap['Has Variants']])) === 'yes' ? 1 : 0) : 0;
            
            // Validation
            if (empty($sku) || empty($name)) {
                $errors[] = "Row " . ($i + 1) . ": SKU and Name are required.";
                continue;
            }
            
            if ($sellingPrice <= 0) {
                $errors[] = "Row " . ($i + 1) . ": Selling price must be greater than 0.";
                continue;
            }
            
            // Check if SKU exists
            $checkStmt = $db->prepare("SELECT id FROM products WHERE sku = ? AND is_deleted = 0");
            $checkStmt->execute([$sku]);
            if ($checkStmt->fetch()) {
                $skipped++;
                continue;
            }
            
            // Find or create category
            $categoryId = null;
            if (!empty($categoryName)) {
                $catStmt = $db->prepare("SELECT id FROM categories WHERE name = ? AND is_deleted = 0");
                $catStmt->execute([$categoryName]);
                $cat = $catStmt->fetch();
                if ($cat) {
                    $categoryId = $cat['id'];
                } else {
                    $catStmt = $db->prepare("INSERT INTO categories (name, is_active) VALUES (?, 1)");
                    $catStmt->execute([$categoryName]);
                    $categoryId = $db->lastInsertId();
                }
            }
            
            // Validate type
            if (!in_array($type, ['product', 'service'])) {
                $type = 'product';
            }
            
            $stmt = $db->prepare("INSERT INTO products 
                (sku, barcode, name, description, category_id, type, cost_price, selling_price, 
                tax_rate, quantity, min_stock_level, unit, has_variants, created_by) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            
            $stmt->execute([
                $sku, $barcode, $name, $description, $categoryId, $type, $costPrice, $sellingPrice,
                $taxRate, $quantity, $minStockLevel, $unit, $hasVariants, $_SESSION['user_id']
            ]);
            
            $productId = $db->lastInsertId();
            
            if ($quantity > 0) {
                $stmt = $db->prepare("INSERT INTO stock_movements 
                    (product_id, movement_type, reference_type, reference_id, quantity, unit_cost, notes, created_by) 
                    VALUES (?, 'adjustment', 'adjustment', ?, ?, ?, 'Initial stock', ?)");
                $stmt->execute([$productId, $productId, $quantity, $costPrice, $_SESSION['user_id']]);
            }
            
            $imported++;
        }
        
        $db->commit();
        
        $message = "Successfully imported $imported products.";
        if ($skipped > 0) {
            $message .= " $skipped products were skipped (SKU already exists).";
        }
        if (!empty($errors)) {
            $message .= " Errors: " . implode("; ", $errors);
        }
        
        setFlashMessage('success', $message);
    } catch (Exception $e) {
        if (isset($db) && $db->inTransaction()) {
            $db->rollBack();
        }
        setFlashMessage('error', 'Import failed: ' . $e->getMessage());
    }
    redirect(BASE_URL . '/modules/inventory/products.php');
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_product'])) {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid request. Please try again.';
    } else {
        $sku = cleanInput($_POST['sku']);
        $barcode = cleanInput($_POST['barcode']);
        $name = cleanInput($_POST['name']);
        $description = cleanInput($_POST['description']);
        $categoryId = isset($_POST['category_id']) && $_POST['category_id'] !== '' ? (int)$_POST['category_id'] : null;
        $type = $_POST['type'] ?? 'product';
        $costPrice = floatval($_POST['cost_price'] ?? 0);
        $sellingPrice = floatval($_POST['selling_price'] ?? 0);
        $taxRate = floatval($_POST['tax_rate'] ?? 0);
        $quantity = intval($_POST['quantity'] ?? 0);
        $minStockLevel = intval($_POST['min_stock_level'] ?? 5);
        $unit = cleanInput($_POST['unit'] ?? 'pcs');
        $hasVariants = isset($_POST['has_variants']) ? 1 : 0;
        
        if (empty($sku) || empty($name)) {
            $error = 'SKU and Name are required.';
        } elseif ($sellingPrice <= 0) {
            $error = 'Selling price must be greater than 0.';
        } else {
            try {
                $checkStmt = $db->prepare("SELECT id FROM products WHERE sku = ? AND is_deleted = 0");
                $checkStmt->execute([$sku]);
                if ($checkStmt->fetch()) {
                    $error = 'SKU already exists. Please use a unique SKU.';
                } else {
                    $stmt = $db->prepare("INSERT INTO products 
                        (sku, barcode, name, description, category_id, type, cost_price, selling_price, 
                        tax_rate, quantity, min_stock_level, unit, has_variants, created_by) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    
                    $stmt->execute([
                        $sku, $barcode, $name, $description, $categoryId, $type, $costPrice, $sellingPrice,
                        $taxRate, $quantity, $minStockLevel, $unit, $hasVariants, $_SESSION['user_id']
                    ]);
                    
                    $productId = $db->lastInsertId();
                    
                    if ($quantity > 0) {
                        $stmt = $db->prepare("INSERT INTO stock_movements 
                            (product_id, movement_type, reference_type, reference_id, quantity, unit_cost, notes, created_by) 
                            VALUES (?, 'adjustment', 'adjustment', ?, ?, ?, 'Initial stock', ?)");
                        $stmt->execute([$productId, $productId, $quantity, $costPrice, $_SESSION['user_id']]);
                    }
                    
                    logActivity('Create', 'Product', "Added product: $name (SKU: $sku)");
                    
                    setFlashMessage('success', 'Product added successfully!');
                    
                    if ($hasVariants) {
                        redirect(BASE_URL . '/modules/inventory/product_variants.php?id=' . $productId);
                    } else {
                        redirect(BASE_URL . '/modules/inventory/products.php');
                    }
                }
                
            } catch (PDOException $e) {
                if ($e->getCode() == 23000) {
                    $error = 'SKU already exists. Please use a unique SKU.';
                } else {
                    $error = 'Error adding product: ' . $e->getMessage();
                }
            }
        }
    }
}

$pageTitle = 'Add Product';
$activeMenu = 'inventory';
include __DIR__ . '/../../includes/header.php';
?>

<!-- Page Header -->
<div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-6 gap-4">
    <h1 class="text-2xl font-bold text-gray-800">Add Product</h1>
    <div class="flex gap-2 flex-wrap">
        <a href="?action=download_template" 
            class="bg-yellow-500 hover:bg-yellow-600 text-white px-4 py-2 rounded-lg text-sm">
            <i class="fas fa-download mr-2"></i>Download Template
        </a>
        <button onclick="document.getElementById('importModal').classList.remove('hidden')" 
            class="bg-green-500 hover:bg-green-600 text-white px-4 py-2 rounded-lg text-sm">
            <i class="fas fa-file-import mr-2"></i>Import
        </button>
        <a href="<?php echo BASE_URL; ?>/modules/inventory/products.php" 
            class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-arrow-left mr-2"></i>Back
        </a>
    </div>
</div>

<?php if ($error): ?>
<div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4">
    <i class="fas fa-exclamation-circle mr-2"></i><?php echo $error; ?>
</div>
<?php endif; ?>

<form method="POST" action="" class="bg-white rounded-xl shadow-md p-6">
    <?php echo csrfField(); ?>
    <input type="hidden" name="save_product" value="1">
    
    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
        <!-- Basic Information -->
        <div class="space-y-4">
            <h3 class="text-lg font-bold text-gray-800 border-b pb-2">Basic Information</h3>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">SKU *</label>
                <input type="text" name="sku" required 
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                    placeholder="Enter unique SKU">
            </div>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Barcode</label>
                <input type="text" name="barcode" 
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                    placeholder="Scan or enter barcode">
            </div>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Product Name *</label>
                <input type="text" name="name" required 
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                    placeholder="Enter product name">
            </div>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Description</label>
                <textarea name="description" rows="3" 
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                    placeholder="Enter product description"></textarea>
            </div>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Category</label>
                <select name="category_id" 
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                    <option value="">Select Category</option>
                    <?php foreach ($categories as $cat): ?>
                    <option value="<?php echo $cat['id']; ?>"><?php echo htmlspecialchars($cat['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Product Type</label>
                <select name="type" 
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                    <option value="product">Physical Product</option>
                    <option value="service">Service</option>
                </select>
            </div>
        </div>
        
        <!-- Pricing & Stock -->
        <div class="space-y-4">
            <h3 class="text-lg font-bold text-gray-800 border-b pb-2">Pricing & Stock</h3>
            
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-gray-700 font-medium mb-2">Cost Price</label>
                    <input type="number" name="cost_price" step="0.01" min="0" value="0"
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                </div>
                
                <div>
                    <label class="block text-gray-700 font-medium mb-2">Selling Price *</label>
                    <input type="number" name="selling_price" step="0.01" min="0" required
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                </div>
            </div>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Tax Rate (%)</label>
                <input type="number" name="tax_rate" step="0.01" min="0" value="0"
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
            </div>
            
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-gray-700 font-medium mb-2">Initial Quantity</label>
                    <input type="number" name="quantity" min="0" value="0"
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                </div>
                
                <div>
                    <label class="block text-gray-700 font-medium mb-2">Min Stock Level</label>
                    <input type="number" name="min_stock_level" min="0" value="5"
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                </div>
            </div>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Unit</label>
                <input type="text" name="unit" value="pcs"
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                    placeholder="pcs, kg, liter, etc.">
            </div>
            
            <div class="flex items-center">
                <input type="checkbox" name="has_variants" id="has_variants" value="1"
                    class="w-4 h-4 text-blue-600 rounded focus:ring-blue-500">
                <label for="has_variants" class="ml-2 text-gray-700">
                    This product has variants (size, color, etc.)
                </label>
            </div>
        </div>
    </div>
    
    <div class="flex justify-end space-x-4 mt-6 pt-6 border-t">
        <a href="<?php echo BASE_URL; ?>/modules/inventory/products.php" 
            class="bg-gray-500 hover:bg-gray-600 text-white px-6 py-3 rounded-lg">
            Cancel
        </a>
        <button type="submit" 
            class="bg-blue-500 hover:bg-blue-600 text-white px-6 py-3 rounded-lg font-medium">
            <i class="fas fa-save mr-2"></i>Save Product
        </button>
    </div>
</form>

<!-- Import Modal -->
<div id="importModal" class="hidden fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
    <div class="bg-white rounded-xl shadow-lg p-6 w-full max-w-lg">
        <div class="flex justify-between items-center mb-4">
            <h3 class="text-xl font-bold text-gray-800">Import Products</h3>
            <button onclick="document.getElementById('importModal').classList.add('hidden')" 
                class="text-gray-400 hover:text-gray-600">
                <i class="fas fa-times text-xl"></i>
            </button>
        </div>
        
        <div class="bg-blue-50 border border-blue-200 rounded-lg p-4 mb-4">
            <p class="text-sm text-blue-700">
                <i class="fas fa-info-circle mr-2"></i>
                Download the template first, fill in your data, then upload the file.
                <br><br>
                <strong>Column headers must match exactly:</strong><br>
                SKU, Name, Barcode, Description, Category, Type, Cost Price, Selling Price, Tax Rate %, Quantity, Min Stock Level, Unit, Has Variants
                <br><br>
                <strong>Required columns:</strong> SKU, Name, Selling Price
            </p>
        </div>
        
        <form method="POST" action="" enctype="multipart/form-data">
            <?php echo csrfField(); ?>
            <input type="hidden" name="import_products" value="1">
            
            <div class="space-y-4">
                <div>
                    <label class="block text-gray-700 font-medium mb-2">Select File *</label>
                    <input type="file" name="import_file" required accept=".csv,.xls,.xlsx"
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                    <p class="text-xs text-gray-500 mt-1">Supported formats: Excel (.xls, .xlsx) or CSV</p>
                </div>
            </div>
            
            <div class="flex justify-end space-x-4 mt-6 pt-6 border-t">
                <button type="button" onclick="document.getElementById('importModal').classList.add('hidden')" 
                    class="bg-gray-500 hover:bg-gray-600 text-white px-6 py-2 rounded-lg">
                    Cancel
                </button>
                <button type="submit" 
                    class="bg-green-500 hover:bg-green-600 text-white px-6 py-2 rounded-lg font-medium">
                    <i class="fas fa-upload mr-2"></i>Upload & Import
                </button>
            </div>
        </form>
    </div>
</div>

<script>
// Close modal on outside click
document.addEventListener('click', function(event) {
    const modal = document.getElementById('importModal');
    if (modal && !modal.classList.contains('hidden')) {
        const content = modal.querySelector('.bg-white');
        if (content && !content.contains(event.target) && event.target === modal) {
            modal.classList.add('hidden');
        }
    }
});
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>