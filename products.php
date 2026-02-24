<?php
require_once 'db.php';
require_once 'header.php';

$search   = trim($_GET['search'] ?? '');
$category = trim($_GET['category'] ?? '');

// Build query
$where  = [];
$params = [];

if ($search) {
    $where[]  = "(name LIKE ? OR description LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}
if ($category) {
    $where[]  = "category = ?";
    $params[] = $category;
}

$sql = "SELECT * FROM products";
if ($where) $sql .= " WHERE " . implode(' AND ', $where);
$sql .= " ORDER BY name ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll();

// All categories for filter
$cats = $pdo->query("SELECT DISTINCT category FROM products ORDER BY category")->fetchAll(PDO::FETCH_COLUMN);

$msg = $_GET['msg'] ?? '';
?>

<div style="margin-bottom:32px;">
    <h1 class="page-title">Our <span style="color:var(--accent);">Products</span></h1>
    <p style="color:var(--muted);margin-top:8px;"><?= count($products) ?> products available</p>
</div>

<?php if ($msg === 'added'): ?>
<div class="alert alert-success">✅ Product added to cart!</div>
<?php elseif ($msg === 'outofstock'): ?>
<div class="alert alert-error">❌ Sorry, that product is out of stock.</div>
<?php elseif ($msg === 'login'): ?>
<div class="alert alert-info">ℹ️ Please <a href="login.php">login</a> to add items to your cart.</div>
<?php endif; ?>

<!-- FILTERS -->
<div style="background:var(--surface);border-radius:12px;border:1px solid var(--border);padding:20px;margin-bottom:32px;">
    <form method="GET" style="display:flex;gap:12px;flex-wrap:wrap;align-items:flex-end;">
        <div style="flex:2;min-width:200px;">
            <label class="form-label">Search</label>
            <input type="text" name="search" class="form-control" placeholder="Search products..." value="<?= htmlspecialchars($search) ?>">
        </div>
        <div style="flex:1;min-width:160px;">
            <label class="form-label">Category</label>
            <select name="category" class="form-control">
                <option value="">All Categories</option>
                <?php foreach ($cats as $c): ?>
                <option value="<?= htmlspecialchars($c) ?>" <?= $category === $c ? 'selected' : '' ?>><?= htmlspecialchars($c) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="btn btn-primary">Search</button>
        <?php if ($search || $category): ?>
        <a href="products.php" class="btn btn-outline">Clear</a>
        <?php endif; ?>
    </form>
</div>

<!-- CATEGORY PILLS -->
<?php if (!empty($cats)): ?>
<div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:28px;">
    <a href="products.php" style="padding:6px 16px;border-radius:20px;font-size:0.8rem;font-weight:600;text-decoration:none;background:<?= !$category ? 'var(--dark)' : 'var(--border)' ?>;color:<?= !$category ? '#fff' : 'var(--dark)' ?>;">All</a>
    <?php foreach ($cats as $c): ?>
    <a href="products.php?category=<?= urlencode($c) ?>" style="padding:6px 16px;border-radius:20px;font-size:0.8rem;font-weight:600;text-decoration:none;background:<?= $category===$c ? 'var(--accent)' : 'var(--border)' ?>;color:<?= $category===$c ? '#fff' : 'var(--dark)' ?>;"><?= htmlspecialchars($c) ?></a>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- PRODUCT GRID -->
<?php if (empty($products)): ?>
<div style="text-align:center;padding:60px 20px;color:var(--muted);">
    <div style="font-size:3rem;margin-bottom:16px;">🔍</div>
    <p>No products found. Try a different search.</p>
</div>
<?php else: ?>
<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:20px;">
    <?php foreach ($products as $p): ?>
    <div class="card" style="transition:transform 0.18s,box-shadow 0.18s;" onmouseover="this.style.transform='translateY(-5px)';this.style.boxShadow='0 16px 40px rgba(0,0,0,0.1)'" onmouseout="this.style.transform='';this.style.boxShadow=''">
        <?php
        $hasImg = !empty($p['image']) && $p['image'] !== 'placeholder.png'
                  && file_exists(__DIR__.'/uploads/products/'.$p['image']);
        $icons  = ['🥛','🍞','🥤','🍎','🥩','🧃','🍫','🥚','🧀','🍌','🥦','🍗','🧴','🫙','🍜','🛒'];
        $icon   = $icons[crc32($p['name']) % count($icons)];
        ?>
        <div style="background:#f5f0e8;height:180px;display:flex;align-items:center;justify-content:center;position:relative;overflow:hidden;border-radius:12px 12px 0 0;">
            <?php if($hasImg):?>
            <img src="uploads/products/<?=htmlspecialchars($p['image'])?>" alt="<?=htmlspecialchars($p['name'])?>"
                 style="width:100%;height:100%;object-fit:cover;transition:transform .3s;"
                 onmouseover="this.style.transform='scale(1.06)'"
                 onmouseout="this.style.transform=''">
            <?php else:?>
            <div style="font-size:4rem;"><?=$icon?></div>
            <?php endif;?>
            <?php if ($p['stock'] == 0): ?>
            <div style="position:absolute;top:10px;right:10px;background:#dc2626;color:#fff;font-size:0.65rem;font-weight:700;padding:3px 8px;border-radius:4px;text-transform:uppercase;">Out of Stock</div>
            <?php elseif ($p['stock'] <= 5): ?>
            <div style="position:absolute;top:10px;right:10px;background:#d97706;color:#fff;font-size:0.65rem;font-weight:700;padding:3px 8px;border-radius:4px;text-transform:uppercase;">Low Stock</div>
            <?php endif; ?>
        </div>
        <div style="padding:18px;">
            <div style="font-size:0.68rem;font-weight:700;text-transform:uppercase;letter-spacing:0.08em;color:var(--muted);margin-bottom:4px;"><?= htmlspecialchars($p['category']) ?></div>
            <div style="font-weight:600;margin-bottom:6px;"><?= htmlspecialchars($p['name']) ?></div>
            <div style="font-size:0.82rem;color:var(--muted);margin-bottom:12px;line-height:1.5;"><?= htmlspecialchars(substr($p['description'], 0, 60)) ?>...</div>
            <div style="display:flex;align-items:center;justify-content:space-between;">
                <span style="font-family:'Bebas Neue',sans-serif;font-size:1.5rem;color:var(--accent);">KSh <?= number_format($p['price'],2) ?></span>
                <?php if ($p['stock'] > 0): ?>
                <form method="POST" action="cart.php">
                    <input type="hidden" name="product_id" value="<?= $p['id'] ?>">
                    <input type="hidden" name="quantity" value="1">
                    <input type="hidden" name="redirect" value="products.php">
                    <button type="submit" name="add_to_cart" class="btn btn-primary" style="padding:8px 16px;font-size:0.8rem;">+ Cart</button>
                </form>
                <?php else: ?>
                <button class="btn" style="background:#e5e7eb;color:#9ca3af;cursor:not-allowed;padding:8px 16px;font-size:0.8rem;" disabled>Unavailable</button>
                <?php endif; ?>
            </div>
            <div style="font-size:0.72rem;color:var(--muted);margin-top:8px;">Stock: <?= $p['stock'] ?> units</div>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php require_once 'footer.php'; ?>