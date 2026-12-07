<?php
session_start();
include 'db_connect.php';

// Prevent page caching
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

// Check if user is logged in
if (!isset($_SESSION['id']) || !isset($_SESSION['username'])) {
    header("Location: index.php");
    exit();
}

// 1. ADD product
if (isset($_POST['add_product'])) {
    $product_name = trim($_POST['product_name']);
    $category = trim($_POST['category']);
    $description = trim($_POST['description']);
    $price = floatval($_POST['price']);
    $quantity = intval($_POST['quantity']);

    if (!empty($product_name) && !empty($category) && $price >= 0 && $quantity >= 0) {
        $stmt = $conn->prepare("INSERT INTO products (product_name, category, description, price, quantity, status) VALUES (?, ?, ?, ?, ?, 'active')");
        $stmt->bind_param("sssdi", $product_name, $category, $description, $price, $quantity);
        $stmt->execute();
        $stmt->close();
        header("Location: dashboard.php?msg=added");
        exit();
    } else {
        $error_msg = "Please fill in all required fields correctly.";
    }
}

// 2. UPDATE product
if (isset($_POST['edit_product'])) {
    $id = intval($_POST['id']);
    $product_name = trim($_POST['product_name']);
    $category = trim($_POST['category']);
    $description = trim($_POST['description']);
    $price = floatval($_POST['price']);
    $quantity = intval($_POST['quantity']);

    if (!empty($product_name) && !empty($category) && $price >= 0 && $quantity >= 0) {
        $stmt = $conn->prepare("UPDATE products SET product_name=?, category=?, description=?, price=?, quantity=? WHERE id=?");
        $stmt->bind_param("sssdii", $product_name, $category, $description, $price, $quantity, $id);
        $stmt->execute();
        $stmt->close();
        header("Location: dashboard.php?msg=updated");
        exit();
    } else {
        $error_msg = "Invalid input. Try again.";
    }
}

// 3. ARCHIVE product
if (isset($_GET['archive'])) {
    $id = intval($_GET['archive']);
    $stmt = $conn->prepare("UPDATE products SET status='archived' WHERE id=?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $stmt->close();
    header("Location: dashboard.php?msg=archived");
    exit();
}

// 4. DELETE product
if (isset($_GET['delete'])) {
    $id = intval($_GET['delete']);
    $stmt = $conn->prepare("DELETE FROM products WHERE id=?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $stmt->close();
    header("Location: dashboard.php?msg=deleted");
    exit();
}

// --- FILTER & SEARCH HANDLING ---
$where_clauses = ["status='active'"];
$params = [];
$types = "";

// Search Query (Product Name or Description)
$search_query = trim($_GET['search'] ?? '');
if (!empty($search_query)) {
    $where_clauses[] = "(product_name LIKE ? OR description LIKE ?)";
    $searchTerm = "%" . $search_query . "%";
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $types .= "ss";
}

// Category Filter
$filter_category = trim($_GET['category'] ?? '');
if (!empty($filter_category)) {
    $where_clauses[] = "category = ?";
    $params[] = $filter_category;
    $types .= "s";
}

// Price Range Filters
$min_price = $_GET['min_price'] ?? '';
if ($min_price !== '') {
    $where_clauses[] = "price >= ?";
    $params[] = floatval($min_price);
    $types .= "d";
}

$max_price = $_GET['max_price'] ?? '';
if ($max_price !== '') {
    $where_clauses[] = "price <= ?";
    $params[] = floatval($max_price);
    $types .= "d";
}

// Sorting logic
$sort_by = $_GET['sort'] ?? 'newest';
$order_sql = " ORDER BY id DESC"; // default
switch ($sort_by) {
    case 'name_asc':
        $order_sql = " ORDER BY product_name ASC";
        break;
    case 'name_desc':
        $order_sql = " ORDER BY product_name DESC";
        break;
    case 'price_asc':
        $order_sql = " ORDER BY price ASC";
        break;
    case 'price_desc':
        $order_sql = " ORDER BY price DESC";
        break;
    case 'qty_desc':
        $order_sql = " ORDER BY quantity DESC";
        break;
    case 'oldest':
        $order_sql = " ORDER BY id ASC";
        break;
    case 'newest':
    default:
        $order_sql = " ORDER BY id DESC";
        break;
}

// Construct final query
$sql = "SELECT * FROM products WHERE " . implode(" AND ", $where_clauses) . $order_sql;

$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();

$categories = ['Shirt', 'Hoodie', 'Cap', 'Sticker', 'Other'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Product Management Dashboard</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/flowbite/2.1.1/flowbite.min.css" rel="stylesheet" />
</head>
<body class="bg-slate-50 text-slate-900 font-sans antialiased min-h-screen flex flex-col justify-between box-border">

    <!-- Top Navigation Bar -->
    <nav class="bg-white border-b border-slate-200 px-4 sm:px-8 py-4 shadow-sm sticky top-0 z-30">
        <div class="max-w-7xl mx-auto flex justify-between items-center">
            <div class="flex items-center space-x-3 min-w-0">
                <div class="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center font-bold border border-emerald-200 shrink-0">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"></path></svg>
                </div>
                <span class="text-base sm:text-lg font-bold tracking-tight text-slate-800 truncate">Inventory Management</span>
            </div>
            
            <div class="flex items-center space-x-3 shrink-0">
                <div class="hidden sm:flex items-center space-x-2 text-sm text-slate-600 bg-slate-100 px-3 py-1.5 rounded-full">
                    <svg class="w-4 h-4 text-slate-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path></svg>
                    <span class="truncate max-w-[120px]"><?php echo htmlspecialchars($_SESSION['username']); ?></span>
                </div>
                <a href="logout.php" class="inline-flex items-center gap-1.5 bg-rose-50 text-rose-600 border border-rose-200 px-3 py-2 rounded-xl text-xs sm:text-sm font-semibold hover:bg-rose-100 transition whitespace-nowrap">
                    <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path></svg>
                    <span>Logout</span>
                </a>
            </div>
        </div>
    </nav>

    <!-- Main Content Container -->
    <main class="max-w-7xl w-full mx-auto px-4 sm:px-8 py-8 my-auto box-border">
        
        <div class="bg-white border border-slate-200 rounded-2xl shadow-sm p-5 sm:p-8 box-border">
            
            <!-- Header & Add Button Bar -->
            <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center pb-6 mb-6 border-b border-slate-100 gap-4">
                <div>
                    <h1 class="text-xl sm:text-2xl font-bold text-slate-900 tracking-tight">Product Dashboard</h1>
                    <p class="text-xs sm:text-sm text-slate-500 mt-1">Manage store inventory, adjust pricing, and track active merchandise.</p>
                </div>
                <button data-modal-target="addProductModal" data-modal-toggle="addProductModal" class="inline-flex items-center gap-2 font-semibold px-5 py-2.5 rounded-xl text-sm shadow-sm transition whitespace-nowrap shrink-0" style="background-color: #059669; color: #ffffff;">
                    <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                    <span>Add New Product</span>
                </button>
            </div>

            <?php if (!empty($error_msg)): ?>
                <div class="mb-6 p-4 text-sm text-rose-700 bg-rose-50 border border-rose-200 rounded-xl flex items-center gap-3">
                    <svg class="w-5 h-5 text-rose-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                    <span><?php echo htmlspecialchars($error_msg); ?></span>
                </div>
            <?php endif; ?>

            <!-- SEARCH, FILTER & SORT CONTROLS -->
            <form method="GET" class="bg-slate-50 border border-slate-200 rounded-xl p-4 mb-6 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end">
                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1">Search Product</label>
                    <input type="text" name="search" value="<?php echo htmlspecialchars($search_query); ?>" placeholder="Name or description..." class="w-full rounded-xl px-3 py-2 text-sm bg-white focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 outline-none transition" style="border: 1px solid #cbd5e1;">
                </div>

                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1">Category</label>
                    <select name="category" class="w-full rounded-xl px-3 py-2 text-sm bg-white focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 outline-none transition" style="border: 1px solid #cbd5e1;">
                        <option value="">All Categories</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?php echo $cat; ?>" <?php echo ($filter_category === $cat) ? 'selected' : ''; ?>><?php echo $cat; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1">Min Price</label>
                        <input type="number" step="0.01" name="min_price" value="<?php echo htmlspecialchars($min_price); ?>" placeholder="$0" class="w-full rounded-xl px-3 py-2 text-sm bg-white focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 outline-none transition" style="border: 1px solid #cbd5e1;">
                    </div>
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1">Max Price</label>
                        <input type="number" step="0.01" name="max_price" value="<?php echo htmlspecialchars($max_price); ?>" placeholder="$1000" class="w-full rounded-xl px-3 py-2 text-sm bg-white focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 outline-none transition" style="border: 1px solid #cbd5e1;">
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1">Sort By</label>
                    <select name="sort" class="w-full rounded-xl px-3 py-2 text-sm bg-white focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 outline-none transition" style="border: 1px solid #cbd5e1;">
                        <option value="newest" <?php echo ($sort_by === 'newest') ? 'selected' : ''; ?>>Newest First</option>
                        <option value="oldest" <?php echo ($sort_by === 'oldest') ? 'selected' : ''; ?>>Oldest First</option>
                        <option value="name_asc" <?php echo ($sort_by === 'name_asc') ? 'selected' : ''; ?>>Name: A to Z</option>
                        <option value="name_desc" <?php echo ($sort_by === 'name_desc') ? 'selected' : ''; ?>>Name: Z to A</option>
                        <option value="price_asc" <?php echo ($sort_by === 'price_asc') ? 'selected' : ''; ?>>Price: Low to High</option>
                        <option value="price_desc" <?php echo ($sort_by === 'price_desc') ? 'selected' : ''; ?>>Price: High to Low</option>
                        <option value="qty_desc" <?php echo ($sort_by === 'qty_desc') ? 'selected' : ''; ?>>Highest Quantity</option>
                    </select>
                </div>

                <!-- Filter Button (Emerald Background) -->
                <div class="flex items-center gap-2">
                    <button type="submit" class="flex-1 font-semibold py-2.5 px-4 rounded-xl text-sm transition shadow-sm whitespace-nowrap text-center" style="background-color: #059669; color: #ffffff;">Filter</button>
                    <a href="dashboard.php" class="bg-slate-200 hover:bg-slate-300 text-slate-700 font-semibold py-2.5 px-3 rounded-xl text-sm transition whitespace-nowrap text-center">Reset</a>
                </div>
            </form>

            <!-- Product Table Wrapper -->
            <div class="overflow-x-auto rounded-xl border border-slate-200 w-full">
                <table class="min-w-full divide-y divide-slate-200 text-left text-sm whitespace-nowrap">
                    <thead class="bg-slate-100 text-slate-700 uppercase text-xs tracking-wider font-semibold">
                        <tr>
                            <th class="px-5 py-3.5">ID</th>
                            <th class="px-5 py-3.5">Product Name</th>
                            <th class="px-5 py-3.5">Category</th>
                            <th class="px-5 py-3.5">Description</th>
                            <th class="px-5 py-3.5">Price</th>
                            <th class="px-5 py-3.5">Quantity</th>
                            <th class="px-5 py-3.5 text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 bg-white">
                        <?php if ($result->num_rows > 0): ?>
                            <?php while ($row = $result->fetch_assoc()): ?>
                                <tr class="hover:bg-slate-50/85 transition">
                                    <td class="px-5 py-4 font-medium text-slate-900">#<?php echo $row['id']; ?></td>
                                    <td class="px-5 py-4 font-semibold text-slate-900"><?php echo htmlspecialchars($row['product_name']); ?></td>
                                    <td class="px-5 py-4">
                                        <span class="inline-flex items-center px-2.5 py-1 text-xs font-semibold rounded-md bg-emerald-50 text-emerald-700 border border-emerald-200">
                                            <?php echo htmlspecialchars($row['category']); ?>
                                        </span>
                                    </td>
                                    <td class="px-5 py-4 text-slate-500 max-w-xs truncate"><?php echo htmlspecialchars($row['description']); ?></td>
                                    <td class="px-5 py-4 font-medium text-slate-900">$<?php echo number_format($row['price'], 2); ?></td>
                                    <td class="px-5 py-4 text-slate-900 font-medium"><?php echo $row['quantity']; ?></td>
                                    <td class="px-5 py-4 text-center whitespace-nowrap space-x-1">
                                        <button type="button" onclick="openEditModal(<?php echo $row['id']; ?>, '<?php echo addslashes($row['product_name']); ?>', '<?php echo $row['category']; ?>', '<?php echo addslashes($row['description']); ?>', <?php echo $row['price']; ?>, <?php echo $row['quantity']; ?>)" class="inline-flex items-center gap-1.5 bg-blue-50 text-blue-600 border border-blue-200 hover:bg-blue-100 px-3 py-1.5 rounded-lg text-xs font-semibold transition">
                                            <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path></svg>
                                            <span>Edit</span>
                                        </button>
                                        
                                        <button type="button" onclick="openArchiveModal(<?php echo $row['id']; ?>, '<?php echo addslashes($row['product_name']); ?>')" class="inline-flex items-center gap-1.5 bg-amber-50 text-amber-700 border border-amber-200 hover:bg-amber-100 px-3 py-1.5 rounded-lg text-xs font-semibold transition">
                                            <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4"></path></svg>
                                            <span>Archive</span>
                                        </button>

                                        <button type="button" onclick="openDeleteModal(<?php echo $row['id']; ?>, '<?php echo addslashes($row['product_name']); ?>')" class="inline-flex items-center gap-1.5 bg-rose-50 text-rose-600 border border-rose-200 hover:bg-rose-100 px-3 py-1.5 rounded-lg text-xs font-semibold transition">
                                            <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                                            <span>Delete</span>
                                        </button>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" class="px-6 py-12 text-center text-slate-500 whitespace-normal">
                                    <div class="flex flex-col items-center justify-center space-y-2">
                                        <svg class="w-10 h-10 text-slate-300 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0h-2.586a1 1 0 00-.707.293l-2.414 2.414a1 1 0 01-.707.293h-3.172a1 1 0 01-.707-.293l-2.414-2.414A1 1 0 006.586 13H4"/></svg>
                                        <p class="text-sm font-medium">No active products match your search or filter criteria.</p>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>

    <!-- ADD PRODUCT MODAL -->
    <div id="addProductModal" tabindex="-1" aria-hidden="true" class="hidden overflow-y-auto overflow-x-hidden fixed top-0 right-0 left-0 z-50 justify-center items-center w-full md:inset-0 h-[calc(100%-1rem)] max-h-full bg-slate-900/50 backdrop-blur-xs">
        <div class="relative p-4 w-full max-w-lg max-h-full box-border">
            <div class="relative bg-white rounded-2xl shadow-xl border border-slate-200">
                <div class="flex items-center justify-between p-5 border-b border-slate-100 rounded-t-2xl">
                    <h3 class="text-base font-bold text-slate-900">Add New Product</h3>
                    <button type="button" onclick="closeModal('addProductModal')" class="text-slate-400 bg-transparent hover:bg-slate-100 hover:text-slate-900 rounded-xl text-sm w-8 h-8 inline-flex justify-center items-center transition shrink-0">
                        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        <span class="sr-only">Close modal</span>
                    </button>
                </div>
                <form method="POST" class="p-6 space-y-4 box-border">
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Product Name</label>
                        <input type="text" name="product_name" placeholder="Enter product name" class="w-full rounded-xl px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 outline-none transition box-border" style="border: 1px solid #cbd5e1;" required>
                    </div>
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Category</label>
                        <select name="category" class="w-full rounded-xl px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 outline-none transition bg-white box-border" style="border: 1px solid #cbd5e1;" required>
                            <option value="">Select Category</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?php echo $cat; ?>"><?php echo $cat; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Description</label>
                        <textarea name="description" rows="2" placeholder="Brief product description..." class="w-full rounded-xl px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 outline-none transition box-border" style="border: 1px solid #cbd5e1;"></textarea>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Price ($)</label>
                            <input type="number" step="0.01" name="price" placeholder="0.00" class="w-full rounded-xl px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 outline-none transition box-border" style="border: 1px solid #cbd5e1;" required>
                        </div>
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Quantity</label>
                            <input type="number" name="quantity" placeholder="0" class="w-full rounded-xl px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 outline-none transition box-border" style="border: 1px solid #cbd5e1;" required>
                        </div>
                    </div>
                    <div class="flex justify-end space-x-3 pt-3">
                        <button type="button" onclick="closeModal('addProductModal')" class="px-4 py-2.5 bg-slate-100 text-slate-700 font-semibold rounded-xl text-sm hover:bg-slate-200 transition">Cancel</button>
                        <!-- Save Product Button (Emerald Background) -->
                        <button type="submit" name="add_product" class="font-semibold px-5 py-2.5 rounded-xl text-sm shadow-sm transition whitespace-nowrap" style="background-color: #059669; color: #ffffff;">Save Product</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- CENTRALIZED EDIT PRODUCT MODAL -->
    <div id="editProductModal" tabindex="-1" aria-hidden="true" class="hidden overflow-y-auto overflow-x-hidden fixed top-0 right-0 left-0 z-50 justify-center items-center w-full md:inset-0 h-[calc(100%-1rem)] max-h-full bg-slate-900/50 backdrop-blur-xs">
        <div class="relative p-4 w-full max-w-lg max-h-full box-border">
            <div class="relative bg-white rounded-2xl shadow-xl border border-slate-200">
                <div class="flex items-center justify-between p-5 border-b border-slate-100 rounded-t-2xl">
                    <h3 class="text-base font-bold text-slate-900">Edit Product</h3>
                    <button type="button" onclick="closeModal('editProductModal')" class="text-slate-400 bg-transparent hover:bg-slate-100 hover:text-slate-900 rounded-xl text-sm w-8 h-8 inline-flex justify-center items-center transition shrink-0">
                        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        <span class="sr-only">Close modal</span>
                    </button>
                </div>
                <form method="POST" class="p-6 space-y-4 box-border">
                    <input type="hidden" name="id" id="edit_id">
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Product Name</label>
                        <input type="text" name="product_name" id="edit_product_name" class="w-full rounded-xl px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 outline-none transition box-border" style="border: 1px solid #cbd5e1;" required>
                    </div>
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Category</label>
                        <select name="category" id="edit_category" class="w-full rounded-xl px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 outline-none transition bg-white box-border" style="border: 1px solid #cbd5e1;" required>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?php echo $cat; ?>"><?php echo $cat; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Description</label>
                        <textarea name="description" id="edit_description" rows="2" class="w-full rounded-xl px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 outline-none transition box-border" style="border: 1px solid #cbd5e1;"></textarea>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Price ($)</label>
                            <input type="number" step="0.01" name="price" id="edit_price" class="w-full rounded-xl px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 outline-none transition box-border" style="border: 1px solid #cbd5e1;" required>
                        </div>
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Quantity</label>
                            <input type="number" name="quantity" id="edit_quantity" class="w-full rounded-xl px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 outline-none transition box-border" style="border: 1px solid #cbd5e1;" required>
                        </div>
                    </div>
                    <div class="flex justify-end space-x-3 pt-3">
                        <button type="button" onclick="closeModal('editProductModal')" class="px-4 py-2.5 bg-slate-100 text-slate-700 font-semibold rounded-xl text-sm hover:bg-slate-200 transition">Cancel</button>
                        <!-- Save Changes Button (Emerald Background) -->
                        <button type="submit" name="edit_product" class="font-semibold px-5 py-2.5 rounded-xl text-sm shadow-sm transition whitespace-nowrap" style="background-color: #059669; color: #ffffff;">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- ARCHIVE CONFIRMATION MODAL DIALOG -->
    <div id="archiveModal" tabindex="-1" aria-hidden="true" class="hidden overflow-y-auto overflow-x-hidden fixed top-0 right-0 left-0 z-50 justify-center items-center w-full md:inset-0 h-[calc(100%-1rem)] max-h-full bg-slate-900/50 backdrop-blur-xs">
        <div class="relative p-4 w-full max-w-md max-h-full">
            <div class="relative bg-white rounded-2xl shadow-xl border border-slate-200 p-6 text-center">
                <div class="w-12 h-12 rounded-full bg-amber-50 text-amber-600 flex items-center justify-center mx-auto mb-4 border border-amber-200">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4"></path></svg>
                </div>
                <h3 class="text-lg font-bold text-slate-900 mb-2">Archive Product</h3>
                <p class="text-sm text-slate-500 mb-6">Are you sure you want to archive <strong id="archiveProductName" class="text-slate-800"></strong>? It will be hidden from active inventory.</p>
                <div class="flex justify-center space-x-3">
                    <button type="button" onclick="closeModal('archiveModal')" class="px-4 py-2.5 bg-slate-100 text-slate-700 font-semibold rounded-xl text-sm hover:bg-slate-200 transition">Cancel</button>
                    <a id="confirmArchiveBtn" href="#" class="px-5 py-2.5 bg-amber-600 hover:bg-amber-700 text-white font-semibold rounded-xl text-sm transition shadow-sm">Yes, Archive</a>
                </div>
            </div>
        </div>
    </div>

    <!-- DELETE CONFIRMATION MODAL DIALOG -->
    <div id="deleteModal" tabindex="-1" aria-hidden="true" class="hidden overflow-y-auto overflow-x-hidden fixed top-0 right-0 left-0 z-50 justify-center items-center w-full md:inset-0 h-[calc(100%-1rem)] max-h-full bg-slate-900/50 backdrop-blur-xs">
        <div class="relative p-4 w-full max-w-md max-h-full">
            <div class="relative bg-white rounded-2xl shadow-xl border border-slate-200 p-6 text-center">
                <div class="w-12 h-12 rounded-full bg-rose-50 text-rose-600 flex items-center justify-center mx-auto mb-4 border border-rose-200">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                </div>
                <h3 class="text-lg font-bold text-slate-900 mb-2">Permanent Delete</h3>
                <p class="text-sm text-slate-500 mb-6">Are you sure you want to permanently delete <strong id="deleteProductName" class="text-slate-800"></strong>? This action cannot be undone.</p>
                <div class="flex justify-center space-x-3">
                    <button type="button" onclick="closeModal('deleteModal')" class="px-4 py-2.5 bg-slate-100 text-slate-700 font-semibold rounded-xl text-sm hover:bg-slate-200 transition">Cancel</button>
                    <a id="confirmDeleteBtn" href="#" class="px-5 py-2.5 bg-rose-600 hover:bg-rose-700 text-white font-semibold rounded-xl text-sm transition shadow-sm">Yes, Delete</a>
                </div>
            </div>
        </div>
    </div>

    <!-- Footer -->
    <footer class="bg-white border-t border-slate-200 py-4 text-center text-xs text-slate-500">
        <p>&copy; <?php echo date('Y'); ?> Product Inventory Management System. All rights reserved.</p>
    </footer>

    <!-- JavaScript & Modal Management -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/flowbite/2.1.1/flowbite.min.js"></script>
    <script>
        function openEditModal(id, name, category, description, price, quantity) {
            document.getElementById('edit_id').value = id;
            document.getElementById('edit_product_name').value = name;
            document.getElementById('edit_category').value = category;
            document.getElementById('edit_description').value = description;
            document.getElementById('edit_price').value = price;
            document.getElementById('edit_quantity').value = quantity;

            showModal('editProductModal');
        }

        function openArchiveModal(id, name) {
            document.getElementById('archiveProductName').textContent = name;
            document.getElementById('confirmArchiveBtn').href = '?archive=' + id;

            showModal('archiveModal');
        }

        function openDeleteModal(id, name) {
            document.getElementById('deleteProductName').textContent = name;
            document.getElementById('confirmDeleteBtn').href = '?delete=' + id;

            showModal('deleteModal');
        }

        function showModal(modalId) {
            const modalEl = document.getElementById(modalId);
            if (typeof Modal !== 'undefined') {
                const modal = new Modal(modalEl);
                modal.show();
            } else {
                modalEl.classList.remove('hidden');
                modalEl.classList.add('flex');
            }
        }

        function closeModal(modalId) {
            const modalEl = document.getElementById(modalId);
            if (typeof Modal !== 'undefined') {
                const modal = new Modal(modalEl);
                modal.hide();
            } else {
                modalEl.classList.remove('flex');
                modalEl.classList.add('hidden');
            }
        }
    </script>
</body>
</html>