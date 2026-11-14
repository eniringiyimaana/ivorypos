<?php
/**
 * IvoryPOS - Categories Management
 */

require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$db = getDB();

// Handle delete action
if (isset($_GET['action']) && $_GET['action'] === 'delete' && isset($_GET['id'])) {
    $id = $_GET['id'];
    
    try {
        $stmt = $db->prepare("UPDATE categories SET is_deleted = 1 WHERE id = ?");
        $stmt->execute([$id]);
        
        logActivity('Delete', 'Category', "Deleted category ID: $id");
        setFlashMessage('success', 'Category deleted successfully.');
    } catch (Exception $e) {
        setFlashMessage('error', 'Error deleting category: ' . $e->getMessage());
    }
    
    redirect(BASE_URL . '/modules/inventory/categories.php');
}

// Handle add/edit
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $name = cleanInput($_POST['name']);
        $description = cleanInput($_POST['description']);
        $parentId = $_POST['parent_id'] ?: null;
        $id = $_POST['id'] ?? null;
        
        if ($id) {
            // Update
            $stmt = $db->prepare("UPDATE categories SET name = ?, description = ?, parent_id = ? WHERE id = ?");
            $stmt->execute([$name, $description, $parentId, $id]);
            setFlashMessage('success', 'Category updated successfully!');
        } else {
            // Insert
            $stmt = $db->prepare("INSERT INTO categories (name, description, parent_id) VALUES (?, ?, ?)");
            $stmt->execute([$name, $description, $parentId]);
            setFlashMessage('success', 'Category added successfully!');
        }
        
        redirect(BASE_URL . '/modules/inventory/categories.php');
    }
}

// Get categories
$stmt = $db->query("SELECT c.*, p.name as parent_name 
    FROM categories c 
    LEFT JOIN categories p ON c.parent_id = p.id 
    WHERE c.is_deleted = 0 
    ORDER BY c.parent_id, c.name");
$categories = $stmt->fetchAll();

$pageTitle = 'Categories';
$activeMenu = 'inventory';
include __DIR__ . '/../../includes/header.php';
?>

<!-- Page Header -->
<div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-6 gap-4">
    <h1 class="text-2xl font-bold text-gray-800">Categories</h1>
    <button onclick="document.getElementById('categoryModal').classList.remove('hidden')" 
        class="bg-blue-500 hover:bg-blue-600 text-white px-4 py-2 rounded-lg">
        <i class="fas fa-plus mr-2"></i>Add Category
    </button>
</div>

<?php showFlashMessage(); ?>

<!-- Categories Table -->
<div class="bg-white rounded-xl shadow-md overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Name</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Description</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Parent</th>
                    <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
                <?php foreach ($categories as $cat): ?>
                <tr class="hover:bg-gray-50">
                    <td class="px-6 py-4 font-medium text-gray-800">
                        <?php echo $cat['name']; ?>
                    </td>
                    <td class="px-6 py-4 text-gray-600">
                        <?php echo $cat['description'] ?: '-'; ?>
                    </td>
                    <td class="px-6 py-4 text-gray-600">
                        <?php echo $cat['parent_name'] ?: '-'; ?>
                    </td>
                    <td class="px-6 py-4 text-center">
                        <div class="flex items-center justify-center space-x-2">
                            <button onclick="editCategory(<?php echo htmlspecialchars(json_encode($cat)); ?>)" 
                                class="text-yellow-500 hover:text-yellow-700" title="Edit">
                                <i class="fas fa-edit"></i>
                            </button>
                            <a href="<?php echo BASE_URL; ?>/modules/inventory/categories.php?action=delete&id=<?php echo $cat['id']; ?>" 
                                onclick="return confirmDelete()"
                                class="text-red-500 hover:text-red-700" title="Delete">
                                <i class="fas fa-trash"></i>
                            </a>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($categories)): ?>
                <tr>
                    <td colspan="4" class="px-6 py-8 text-center text-gray-500">
                        <i class="fas fa-tags text-4xl mb-4"></i>
                        <p>No categories found</p>
                    </td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Category Modal -->
<div id="categoryModal" class="hidden fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
    <div class="bg-white rounded-xl shadow-lg p-6 w-full max-w-md">
        <h3 class="text-xl font-bold text-gray-800 mb-4" id="modalTitle">Add Category</h3>
        
        <form method="POST" action="">
            <?php echo csrfField(); ?>
            <input type="hidden" name="id" id="catId">
            
            <div class="space-y-4">
                <div>
                    <label class="block text-gray-700 font-medium mb-2">Name *</label>
                    <input type="text" name="name" id="catName" required 
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                </div>
                
                <div>
                    <label class="block text-gray-700 font-medium mb-2">Description</label>
                    <textarea name="description" id="catDesc" rows="2" 
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"></textarea>
                </div>
                
                <div>
                    <label class="block text-gray-700 font-medium mb-2">Parent Category</label>
                    <select name="parent_id" id="catParent"
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                        <option value="">None (Top Level)</option>
                        <?php foreach ($categories as $c): ?>
                        <option value="<?php echo $c['id']; ?>"><?php echo $c['name']; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            
            <div class="flex justify-end space-x-4 mt-6">
                <button type="button" onclick="closeModal()" 
                    class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg">
                    Cancel
                </button>
                <button type="submit" 
                    class="bg-blue-500 hover:bg-blue-600 text-white px-4 py-2 rounded-lg">
                    Save
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function closeModal() {
    document.getElementById('categoryModal').classList.add('hidden');
    document.getElementById('catId').value = '';
    document.getElementById('catName').value = '';
    document.getElementById('catDesc').value = '';
    document.getElementById('catParent').value = '';
    document.getElementById('modalTitle').textContent = 'Add Category';
}

function editCategory(category) {
    document.getElementById('catId').value = category.id;
    document.getElementById('catName').value = category.name;
    document.getElementById('catDesc').value = category.description;
    document.getElementById('catParent').value = category.parent_id || '';
    document.getElementById('modalTitle').textContent = 'Edit Category';
    document.getElementById('categoryModal').classList.remove('hidden');
}
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
