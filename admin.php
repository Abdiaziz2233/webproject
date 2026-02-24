<?php
if (session_status() === PHP_SESSION_NONE) session_start();

require_once 'db.php';
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    header('Location: login.php');
    exit;
}

// Stats
$total_revenue  = $pdo->query("SELECT COALESCE(SUM(total),0) FROM orders WHERE status='paid'")->fetchColumn();
$total_orders   = $pdo->query("SELECT COUNT(*) FROM orders")->fetchColumn();
$total_products = $pdo->query("SELECT COUNT(*) FROM products")->fetchColumn();
$total_users    = $pdo->query("SELECT COUNT(*) FROM users WHERE role='customer'")->fetchColumn();
$low_stock      = $pdo->query("SELECT COUNT(*) FROM products WHERE stock <= 5")->fetchColumn();

// Recent orders
$recent_orders = $pdo->query("
    SELECT o.*, u.name as customer_name
    FROM orders o
    LEFT JOIN users u ON o.user_id = u.id
    ORDER BY o.id DESC
    LIMIT 8
")->fetchAll();

// Top products (by order count)
$top_products = $pdo->query("
    SELECT p.name, p.price, p.stock, SUM(oi.quantity) as sold
    FROM order_items oi
    JOIN products p ON oi.product_id = p.id
    GROUP BY p.id
    ORDER BY sold DESC
    LIMIT 5
")->fetchAll();

require_once 'header.php';
?>

<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:32px;flex-wrap:wrap;gap:16px;">
    <div>
        <h1 class="page-title">Admin <span style="color:var(--accent);">Dashboard</span></h1>
        <p style="color:var(--muted);">Welcome back, <?= htmlspecialchars($_SESSION['user_name']) ?></p>
    </div>
    <div style="display:flex;gap:10px;">
        <a href="inventory.php" class="btn btn-secondary">📦 Inventory</a>
        <a href="pos.php"       class="btn btn-primary">🖥️ POS Terminal</a>
    </div>
</div>

<!-- STATS GRID -->
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:16px;margin-bottom:40px;">
    <?php
    $stats = [
        ['💰','Total Revenue', '$'.number_format($total_revenue,2), 'var(--accent)',  'All paid orders'],
        ['🧾','Total Orders',  $total_orders,                       '#3b82f6',        'All time'],
        ['🛍️','Products',     $total_products,                      'var(--accent2)', 'In catalog'],
        ['👥','Customers',     $total_users,                         '#8b5cf6',        'Registered'],
        ['⚠️','Low Stock',     $low_stock,                           '#f59e0b',        'Need restocking'],
    ];
    foreach ($stats as [$icon,$label,$val,$color,$sub]):
    ?>
    <div class="card" style="padding:22px;">
        <div style="font-size:1.8rem;margin-bottom:10px;"><?= $icon ?></div>
        <div style="font-size:0.72rem;font-weight:700;text-transform:uppercase;letter-spacing:0.1em;color:var(--muted);margin-bottom:4px;"><?= $label ?></div>
        <div style="font-family:'Bebas Neue',sans-serif;font-size:2rem;color:<?= $color ?>;line-height:1;"><?= $val ?></div>
        <div style="font-size:0.72rem;color:var(--muted);margin-top:4px;"><?= $sub ?></div>
    </div>
    <?php endforeach; ?>
</div>

<div style="display:grid;grid-template-columns:1fr 340px;gap:24px;align-items:start;">
    <!-- Recent Orders -->
    <div class="card">
        <div style="padding:20px 24px;border-bottom:1px solid var(--border);display:flex;justify-content:space-between;align-items:center;">
            <h3 style="font-family:'Bebas Neue',sans-serif;font-size:1.3rem;letter-spacing:0.05em;">Recent Orders</h3>
        </div>
        <table>
            <thead>
                <tr>
                    <th>#ID</th>
                    <th>Customer</th>
                    <th>Total</th>
                    <th>Payment</th>
                    <th>Status</th>
                    <th>Date</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($recent_orders)): ?>
                <tr><td colspan="6" style="text-align:center;color:var(--muted);padding:32px;">No orders yet</td></tr>
                <?php else: ?>
                <?php foreach ($recent_orders as $o): ?>
                <tr>
                    <td style="font-weight:700;color:var(--accent);">#<?= $o['id'] ?></td>
                    <td><?= htmlspecialchars($o['customer_name'] ?? 'Guest') ?></td>
                    <td style="font-weight:600;">$<?= number_format($o['total'],2) ?></td>
                    <td style="text-transform:capitalize;"><?= htmlspecialchars($o['payment_method']) ?></td>
                    <td>
                        <?php
                        $badge = match($o['status']) {
                            'paid'      => 'badge-green',
                            'cancelled' => 'badge-red',
                            default     => 'badge-yellow',
                        };
                        ?>
                        <span class="badge <?= $badge ?>"><?= ucfirst($o['status']) ?></span>
                    </td>
                    <td style="font-size:0.8rem;color:var(--muted);"><?= date('M d, Y', strtotime($o['created_at'] ?? 'now')) ?></td>
                </tr>
                <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Top Products -->
    <div class="card">
        <div style="padding:20px 24px;border-bottom:1px solid var(--border);">
            <h3 style="font-family:'Bebas Neue',sans-serif;font-size:1.3rem;letter-spacing:0.05em;">Top Sellers</h3>
        </div>
        <?php if (empty($top_products)): ?>
        <div style="padding:32px;text-align:center;color:var(--muted);">No sales data yet</div>
        <?php else: ?>
        <div style="padding:16px;display:flex;flex-direction:column;gap:12px;">
            <?php foreach ($top_products as $i => $p): ?>
            <div style="display:flex;align-items:center;gap:12px;padding:10px;border-radius:8px;background:#faf8f5;">
                <div style="width:28px;height:28px;background:var(--dark);border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:0.72rem;font-weight:700;color:var(--accent);flex-shrink:0;"><?= $i+1 ?></div>
                <div style="flex:1;">
                    <div style="font-weight:600;font-size:0.88rem;"><?= htmlspecialchars($p['name']) ?></div>
                    <div style="font-size:0.76rem;color:var(--muted);">Stock: <?= $p['stock'] ?></div>
                </div>
                <div style="text-align:right;">
                    <div style="font-size:0.72rem;font-weight:700;color:var(--accent2);"><?= $p['sold'] ?> sold</div>
                    <div style="font-size:0.76rem;color:var(--muted);">$<?= number_format($p['price'],2) ?></div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <div style="padding:16px;border-top:1px solid var(--border);">
            <a href="inventory.php" class="btn btn-outline" style="width:100%;justify-content:center;">Manage Inventory →</a>
        </div>
    </div>
</div>

<?php require_once 'footer.php'; ?>