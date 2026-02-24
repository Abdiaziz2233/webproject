<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once 'db.php';

// ── AUTO-MIGRATE ──────────────────────────────────────────────────────────────
try {
    $cols = $pdo->query("SHOW COLUMNS FROM products")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('buy_price',   $cols)) $pdo->exec("ALTER TABLE products ADD COLUMN buy_price   DECIMAL(10,2) DEFAULT 0.00 AFTER price");
    if (!in_array('unit',        $cols)) $pdo->exec("ALTER TABLE products ADD COLUMN unit         VARCHAR(30)   DEFAULT 'pcs' AFTER stock");
    if (!in_array('expiry_date', $cols)) $pdo->exec("ALTER TABLE products ADD COLUMN expiry_date  DATE          DEFAULT NULL AFTER unit");
} catch(Exception $e) {}

// ── ENSURE UPLOADS FOLDER EXISTS ─────────────────────────────────────────────
$uploadDir = __DIR__ . '/uploads/products/';
if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

// ── UPLOAD HELPER ─────────────────────────────────────────────────────────────
function handlePhotoUpload(array $file, ?string $oldImage = null): ?string {
    global $uploadDir;
    if (empty($file['name']) || $file['error'] !== UPLOAD_ERR_OK) return null;
    $allowed = ['image/jpeg','image/jpg','image/png','image/gif','image/webp'];
    if (!in_array($file['type'], $allowed)) return null;
    if ($file['size'] > 4 * 1024 * 1024) return null; // 4MB max
    $ext  = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $name = 'prod_' . uniqid() . '.' . $ext;
    if (move_uploaded_file($file['tmp_name'], $uploadDir . $name)) {
        // delete old image if not placeholder
        if ($oldImage && $oldImage !== 'placeholder.png' && file_exists($uploadDir . $oldImage))
            unlink($uploadDir . $oldImage);
        return $name;
    }
    return null;
}

// ── CRUD ──────────────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (isset($_POST['add_product'])) {
        $name=$_POST['name']??''; $cat=$_POST['category']??''; $desc=$_POST['description']??'';
        $buy=(float)($_POST['buy_price']??0); $sell=(float)($_POST['price']??0);
        $stk=(int)($_POST['stock']??0); $unit=$_POST['unit']??'pcs';
        $exp=trim($_POST['expiry_date']??'')?:null;
        $photo = handlePhotoUpload($_FILES['photo'] ?? []) ?? 'placeholder.png';
        if(trim($name))
            $pdo->prepare("INSERT INTO products(name,category,description,buy_price,price,stock,unit,expiry_date,image)VALUES(?,?,?,?,?,?,?,?,?)")
                ->execute([trim($name),trim($cat),trim($desc),$buy,$sell,$stk,trim($unit),$exp,$photo]);
        header("Location: inventory.php?msg=added"); exit;
    }

    if (isset($_POST['edit_product'])) {
        $id=(int)$_POST['id']; $name=$_POST['name']??''; $cat=$_POST['category']??''; $desc=$_POST['description']??'';
        $buy=(float)($_POST['buy_price']??0); $sell=(float)($_POST['price']??0);
        $stk=(int)($_POST['stock']??0); $unit=$_POST['unit']??'pcs';
        $exp=trim($_POST['expiry_date']??'')?:null;
        // get old image
        $old = $pdo->prepare("SELECT image FROM products WHERE id=?"); $old->execute([$id]); $oldImg = $old->fetchColumn();
        $photo = handlePhotoUpload($_FILES['photo'] ?? [], $oldImg ?? null);
        if ($photo) {
            $pdo->prepare("UPDATE products SET name=?,category=?,description=?,buy_price=?,price=?,stock=?,unit=?,expiry_date=?,image=? WHERE id=?")
                ->execute([trim($name),trim($cat),trim($desc),$buy,$sell,$stk,trim($unit),$exp,$photo,$id]);
        } else {
            $pdo->prepare("UPDATE products SET name=?,category=?,description=?,buy_price=?,price=?,stock=?,unit=?,expiry_date=? WHERE id=?")
                ->execute([trim($name),trim($cat),trim($desc),$buy,$sell,$stk,trim($unit),$exp,$id]);
        }
        header("Location: inventory.php?msg=updated"); exit;
    }

    if (isset($_POST['restock'])) {
        $qty=(int)($_POST['add_qty']??0);
        if($qty>0) $pdo->prepare("UPDATE products SET stock=stock+? WHERE id=?")->execute([$qty,(int)$_POST['id']]);
        header("Location: inventory.php?msg=restocked"); exit;
    }
}

if (isset($_GET['delete'])) {
    $pdo->prepare("DELETE FROM products WHERE id=?")->execute([(int)$_GET['delete']]);
    header("Location: inventory.php?msg=deleted"); exit;
}

// ── FILTERS & SORT ────────────────────────────────────────────────────────────
$search    = trim($_GET['search'] ?? '');
$filterCat = trim($_GET['cat']    ?? '');
$filterSt  = trim($_GET['stock']  ?? '');
$sortBy    = trim($_GET['sort']   ?? 'id_desc');

$where=[]; $params=[];
if($search)            { $where[]="(p.name LIKE ? OR p.category LIKE ?)"; $params[]="%$search%"; $params[]="%$search%"; }
if($filterCat)         { $where[]="p.category=?"; $params[]=$filterCat; }
if($filterSt==='low')  { $where[]="p.stock>0 AND p.stock<=10"; }
if($filterSt==='out')  { $where[]="p.stock=0"; }
if($filterSt==='ok')   { $where[]="p.stock>10"; }
if($filterSt==='exp')  { $where[]="p.expiry_date IS NOT NULL AND p.expiry_date<=CURDATE()"; }
if($filterSt==='soon') { $where[]="p.expiry_date IS NOT NULL AND p.expiry_date>CURDATE() AND p.expiry_date<=DATE_ADD(CURDATE(),INTERVAL 30 DAY)"; }

$wsql  = $where ? 'WHERE '.implode(' AND ',$where) : '';
$order = match($sortBy){
    'name_asc'   =>'ORDER BY p.name ASC',
    'price_asc'  =>'ORDER BY p.price ASC',
    'price_desc' =>'ORDER BY p.price DESC',
    'stock_asc'  =>'ORDER BY p.stock ASC',
    'stock_desc' =>'ORDER BY p.stock DESC',
    'sold_desc'  =>'ORDER BY total_sold DESC',
    'margin_desc'=>'ORDER BY margin DESC',
    default      =>'ORDER BY p.id DESC',
};

// main product list
$stmt=$pdo->prepare("
    SELECT p.*,
        COALESCE(SUM(oi.quantity),0)          AS total_sold,
        COALESCE(SUM(oi.quantity*oi.price),0) AS total_revenue,
        (p.price - COALESCE(p.buy_price,0))   AS margin
    FROM products p
    LEFT JOIN order_items oi ON oi.product_id=p.id
    $wsql GROUP BY p.id $order
");
$stmt->execute($params);
$products = $stmt->fetchAll();

// top 10 sellers
$topSelling = $pdo->query("
    SELECT p.id,p.name,p.category,p.price,p.buy_price,p.stock,p.unit,
           COALESCE(SUM(oi.quantity),0)          AS total_sold,
           COALESCE(SUM(oi.quantity*oi.price),0) AS revenue
    FROM products p
    LEFT JOIN order_items oi ON oi.product_id=p.id
    GROUP BY p.id ORDER BY total_sold DESC LIMIT 10
")->fetchAll();

$topIds = array_column($topSelling,'id');

// category stats
$cats = $pdo->query("SELECT DISTINCT category FROM products WHERE category IS NOT NULL AND category!='' ORDER BY category")->fetchAll();
$catStats = $pdo->query("
    SELECT p.category,
        COUNT(*)              AS cnt,
        SUM(p.stock)          AS total_stock,
        SUM(p.price*p.stock)  AS inv_value,
        COALESCE(SUM(oi.quantity),0) AS units_sold
    FROM products p
    LEFT JOIN order_items oi ON oi.product_id=p.id
    WHERE p.category IS NOT NULL AND p.category!=''
    GROUP BY p.category ORDER BY units_sold DESC
")->fetchAll();

// kpi
$kpi = [
    'total'    => $pdo->query("SELECT COUNT(*) FROM products")->fetchColumn(),
    'out'      => $pdo->query("SELECT COUNT(*) FROM products WHERE stock=0")->fetchColumn(),
    'low'      => $pdo->query("SELECT COUNT(*) FROM products WHERE stock>0 AND stock<=10")->fetchColumn(),
    'expired'  => $pdo->query("SELECT COUNT(*) FROM products WHERE expiry_date IS NOT NULL AND expiry_date<=CURDATE()")->fetchColumn(),
    'soon'     => $pdo->query("SELECT COUNT(*) FROM products WHERE expiry_date IS NOT NULL AND expiry_date>CURDATE() AND expiry_date<=DATE_ADD(CURDATE(),INTERVAL 30 DAY)")->fetchColumn(),
    'inv_val'  => $pdo->query("SELECT COALESCE(SUM(price*stock),0) FROM products")->fetchColumn(),
    'revenue'  => $pdo->query("SELECT COALESCE(SUM(oi.quantity*oi.price),0) FROM order_items oi")->fetchColumn(),
    'orders'   => $pdo->query("SELECT COUNT(*) FROM orders WHERE status='paid'")->fetchColumn(),
    'profit'   => $pdo->query("SELECT COALESCE(SUM(oi.quantity*(oi.price-COALESCE(p.buy_price,0))),0) FROM order_items oi LEFT JOIN products p ON p.id=oi.product_id")->fetchColumn(),
];

// monthly sales for chart (last 6 months)
$monthlySales = $pdo->query("
    SELECT DATE_FORMAT(o.created_at,'%b %Y') AS month,
           SUM(oi.quantity*oi.price)          AS revenue,
           SUM(oi.quantity)                   AS units
    FROM orders o
    JOIN order_items oi ON oi.order_id=o.id
    WHERE o.created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
    GROUP BY DATE_FORMAT(o.created_at,'%Y-%m')
    ORDER BY DATE_FORMAT(o.created_at,'%Y-%m')
")->fetchAll();

$edit=null;
if(isset($_GET['edit'])){
    $s=$pdo->prepare("SELECT * FROM products WHERE id=?"); $s->execute([(int)$_GET['edit']]); $edit=$s->fetch();
}

require_once 'header.php';
?>

<style>
/* ═══ INVENTORY ADVANCED STYLES ══════════════════════════════════════════ */
.inv-page { display:flex; flex-direction:column; gap:24px; }

/* KPI Strip */
.kpi-strip { display:grid; grid-template-columns:repeat(9,1fr); gap:10px; }
.kpi-card  {
    background:#fff; border-radius:12px; border:1px solid var(--border);
    padding:14px 10px; text-align:center; transition:transform .18s,box-shadow .18s;
}
.kpi-card:hover { transform:translateY(-2px); box-shadow:0 6px 20px rgba(0,0,0,.08); }
.kpi-icon { font-size:1.3rem; margin-bottom:4px; }
.kpi-val  { font-family:'Bebas Neue',sans-serif; font-size:1.5rem; line-height:1; }
.kpi-lbl  { font-size:0.62rem; color:var(--muted); font-weight:700; text-transform:uppercase; letter-spacing:.05em; margin-top:3px; }

/* Section titles */
.sec-title {
    font-family:'Bebas Neue',sans-serif; font-size:1.5rem;
    letter-spacing:.04em; margin-bottom:14px;
    display:flex; align-items:center; gap:10px;
}
.sec-title span { font-family:'DM Sans',sans-serif; font-size:0.78rem; font-weight:500; color:var(--muted); letter-spacing:0; }

/* Top sellers grid */
.top-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(160px,1fr)); gap:12px; }
.top-card {
    background:#fff; border-radius:12px; border:1px solid var(--border);
    padding:16px 14px; position:relative; overflow:hidden;
    transition:transform .18s,box-shadow .18s; cursor:default;
}
.top-card:hover { transform:translateY(-3px); box-shadow:0 10px 28px rgba(0,0,0,.1); }
.top-card::before {
    content:''; position:absolute; top:0; left:0; right:0; height:3px;
}
.rank1::before { background:linear-gradient(90deg,#f59e0b,#fbbf24); }
.rank2::before { background:linear-gradient(90deg,#9ca3af,#d1d5db); }
.rank3::before { background:linear-gradient(90deg,#b45309,#d97706); }
.rank-other::before { background:var(--border); }

.top-rank   { position:absolute; top:10px; right:12px; font-family:'Bebas Neue',sans-serif; font-size:1.6rem; color:rgba(0,0,0,.06); }
.top-medal  { font-size:1.5rem; margin-bottom:6px; }
.top-name   { font-weight:700; font-size:0.83rem; line-height:1.3; margin-bottom:2px; color:var(--dark); }
.top-cat    { font-size:0.66rem; color:var(--muted); text-transform:uppercase; letter-spacing:.06em; margin-bottom:8px; }
.top-sold   { font-family:'Bebas Neue',sans-serif; font-size:1.6rem; color:var(--accent); line-height:1; }
.top-lbl    { font-size:0.65rem; color:var(--muted); }
.top-rev    { font-size:0.78rem; font-weight:700; color:var(--accent2); margin-top:3px; }
.top-bar-bg { height:4px; background:#f0ebe3; border-radius:2px; margin-top:8px; }
.top-bar    { height:4px; border-radius:2px; background:var(--accent); transition:width .6s; }
.margin-tag { display:inline-block; font-size:0.66rem; font-weight:700; padding:2px 6px; border-radius:20px; margin-top:6px; }

/* Category table */
.cat-table { width:100%; border-collapse:collapse; font-size:0.82rem; }
.cat-table th { background:var(--dark); color:#fff; padding:9px 12px; text-align:left; font-size:0.69rem; font-weight:700; letter-spacing:.07em; text-transform:uppercase; }
.cat-table td { padding:9px 12px; border-bottom:1px solid var(--border); }
.cat-table tr:last-child td { border-bottom:none; }
.cat-table tr:hover td { background:#faf8f5; }
.cat-bar-bg { height:6px; background:#f0ebe3; border-radius:3px; width:120px; display:inline-block; vertical-align:middle; }
.cat-bar    { height:6px; border-radius:3px; background:var(--accent); }

/* Main inventory table */
.inv-layout { display:grid; grid-template-columns:1fr 370px; gap:22px; align-items:start; }
.itbl { width:100%; border-collapse:collapse; font-size:0.8rem; }
.itbl thead th {
    background:var(--dark); color:#fff;
    padding:11px 11px; text-align:left;
    font-size:0.68rem; font-weight:700; letter-spacing:.07em;
    text-transform:uppercase; white-space:nowrap; cursor:pointer;
    user-select:none; transition:background .15s;
}
.itbl thead th:hover { background:#2d2d50; }
.itbl tbody td { padding:10px 11px; border-bottom:1px solid var(--border); vertical-align:middle; }
.itbl tbody tr:last-child td { border-bottom:none; }
.itbl tbody tr:hover td { background:#faf8f5; }
.itbl tbody tr.highlight td { background:#fffaf4; }

/* Form */
.fi { width:100%; padding:8px 11px; border:1.5px solid var(--border); border-radius:8px;
      font-size:0.85rem; font-family:inherit; background:#faf8f5; color:var(--dark); transition:border-color .15s; }
.fi:focus { outline:none; border-color:var(--accent); background:#fff; }
.form-panel {
    background:#fff; border-radius:14px; border:1px solid var(--border);
    padding:24px; position:sticky; top:82px;
    max-height:calc(100vh - 110px); overflow-y:auto;
}

/* Filter */
.filter-bar { display:flex; gap:8px; flex-wrap:wrap; align-items:center; }

/* Profit pill */
.pp { font-size:0.68rem; font-weight:700; padding:2px 7px; border-radius:20px; white-space:nowrap; }
.pp-up   { background:#d1fae5; color:#065f46; }
.pp-down { background:#fee2e2; color:#dc2626; }
.pp-zero { background:#f3f4f6; color:#6b7280; }

/* Chart container */
.chart-wrap { background:#fff; border-radius:14px; border:1px solid var(--border); padding:20px 24px; }

/* Responsive */
@media(max-width:1100px){
    .kpi-strip { grid-template-columns:repeat(3,1fr); }
    .inv-layout { grid-template-columns:1fr; }
    .form-panel { position:static; max-height:none; }
}
@media(max-width:700px){
    .top-grid { grid-template-columns:repeat(2,1fr); }
    .kpi-strip { grid-template-columns:repeat(2,1fr); }
}
</style>

<div class="inv-page">

<!-- ══ HEADER ═══════════════════════════════════════════════════════════════ -->
<div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;">
  <div>
    <h1 class="page-title" style="margin-bottom:2px;">📦 Inventory Dashboard</h1>
    <p style="color:var(--muted);font-size:0.85rem;">Full analytics · <?= count($products) ?> product<?= count($products)!=1?'s':'' ?> · All-time data</p>
  </div>
  <div style="display:flex;gap:10px;">
    <a href="pos.php"       class="btn btn-primary" style="font-size:0.84rem;">🖥️ Open POS</a>
    <a href="inventory.php" class="btn btn-outline"  style="font-size:0.84rem;">↺ Reset</a>
  </div>
</div>

<!-- ══ ALERTS ════════════════════════════════════════════════════════════════ -->
<?php
$alerts=['added'=>['success','✅ Product added!'],'updated'=>['success','✅ Updated!'],
         'restocked'=>['success','📦 Stock restocked!'],'deleted'=>['error','🗑️ Product deleted.']];
if(isset($_GET['msg'],$alerts[$_GET['msg']])):[$t,$tx]=$alerts[$_GET['msg']];?>
<div class="alert alert-<?=$t?>"><?=$tx?></div>
<?php endif;?>

<!-- ══ KPI STRIP ══════════════════════════════════════════════════════════════ -->
<div class="kpi-strip">
  <?php
  $inStock = max(0, $kpi['total'] - $kpi['out'] - $kpi['low']);
  $kpis=[
    ['🛒',$kpi['total'],       'Products',    'var(--dark)'],
    ['✅',$inStock,             'In Stock',    '#059669'],
    ['⚠️',$kpi['low'],         'Low Stock',   '#d97706'],
    ['❌',$kpi['out'],          'Out of Stock','#dc2626'],
    ['⛔',$kpi['expired'],      'Expired',     '#7c3aed'],
    ['🕐',$kpi['soon'],         'Exp. Soon',   '#0891b2'],
    ['💰','₱'.number_format($kpi['inv_val'],0), 'Inv. Value', '#059669'],
    ['📈','₱'.number_format($kpi['revenue'],0), 'Revenue',    'var(--accent)'],
    ['💵','₱'.number_format($kpi['profit'],0),  'Est. Profit','#7c3aed'],
  ];
  foreach($kpis as [$ic,$vl,$lb,$cl]):?>
  <div class="kpi-card">
    <div class="kpi-icon"><?=$ic?></div>
    <div class="kpi-val" style="color:<?=$cl?>;"><?=$vl?></div>
    <div class="kpi-lbl"><?=$lb?></div>
  </div>
  <?php endforeach;?>
</div>

<!-- ══ TOP SELLING ════════════════════════════════════════════════════════════ -->
<div>
  <div class="sec-title">🏆 Top Selling Products <span>Ranked by units sold · All-time</span></div>
  <div class="top-grid">
    <?php
    $medals=['🥇','🥈','🥉'];
    $maxSold = max(1,(int)($topSelling[0]['total_sold']??1));
    $rankCols=['rank1','rank2','rank3'];
    foreach($topSelling as $i=>$tp):
      $sold    = (int)$tp['total_sold'];
      $rev     = (float)$tp['revenue'];
      $buy     = (float)($tp['buy_price']??0);
      $sell    = (float)$tp['price'];
      $margin  = $sell - $buy;
      $mpct    = $buy>0 ? round(($margin/$buy)*100) : null;
      $barW    = round(($sold/max(1,$maxSold))*100);
      $rCls    = $rankCols[$i] ?? 'rank-other';
      $medal   = $medals[$i]   ?? '🏅';
    ?>
    <div class="top-card <?=$rCls?>">
      <div class="top-rank">#<?=$i+1?></div>
      <div class="top-medal"><?=$medal?></div>
      <div class="top-name"><?=htmlspecialchars($tp['name'])?></div>
      <div class="top-cat"><?=htmlspecialchars($tp['category']?:'General')?></div>
      <div style="display:flex;align-items:baseline;gap:6px;">
        <span class="top-sold"><?=$sold?></span>
        <span class="top-lbl">units sold</span>
      </div>
      <div class="top-rev">₱<?=number_format($rev,2)?> revenue</div>
      <?php if($mpct!==null):?>
      <div>
        <span class="margin-tag <?=$mpct>=0?'pp-up':'pp-down'?>">
          <?=$mpct>=0?'+':''?><?=$mpct?>% margin
        </span>
      </div>
      <?php endif;?>
      <div class="top-bar-bg"><div class="top-bar" style="width:<?=$barW?>%;"></div></div>
      <div style="font-size:0.65rem;color:var(--muted);margin-top:5px;">
        Stock: <?=(int)$tp['stock']?> <?=htmlspecialchars($tp['unit']??'pcs')?> &nbsp;·&nbsp;
        ₱<?=number_format($sell,2)?>
      </div>
    </div>
    <?php endforeach;?>
    <?php if(empty($topSelling)):?>
    <div style="grid-column:1/-1;text-align:center;padding:40px;color:var(--muted);">
      No sales yet — start selling in the <a href="pos.php" style="color:var(--accent);font-weight:700;">POS →</a>
    </div>
    <?php endif;?>
  </div>
</div>

<!-- ══ CHARTS + CATEGORY BREAKDOWN ══════════════════════════════════════════ -->
<div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;">

  <!-- Revenue Chart -->
  <div class="chart-wrap">
    <div class="sec-title" style="font-size:1.2rem;margin-bottom:16px;">📊 Monthly Revenue <span>Last 6 months</span></div>
    <canvas id="revenueChart" height="180"></canvas>
  </div>

  <!-- Category Breakdown -->
  <div class="chart-wrap">
    <div class="sec-title" style="font-size:1.2rem;margin-bottom:12px;">🗂️ Category Performance <span>By units sold</span></div>
    <?php if(!empty($catStats)):
      $maxUnits = max(1, array_reduce($catStats, fn($c,$r)=>max($c,(int)$r['units_sold']),0));
      $cColors  = ['var(--accent)','var(--accent2)','#8b5cf6','#f59e0b','#06b6d4','#ec4899','#84cc16','#f97316'];
    ?>
    <table class="cat-table">
      <thead><tr><th>Category</th><th>Items</th><th>Stock</th><th>Sold</th><th>Inv. Value</th><th>Sales Bar</th></tr></thead>
      <tbody>
        <?php foreach($catStats as $ci=>$cs):
          $bw = round(((int)$cs['units_sold']/max(1,$maxUnits))*100);
          $co = $cColors[$ci%count($cColors)];
        ?>
        <tr>
          <td style="font-weight:700;font-size:0.84rem;"><?=htmlspecialchars($cs['category'])?></td>
          <td style="color:var(--muted);"><?=$cs['cnt']?></td>
          <td style="color:var(--muted);"><?=(int)$cs['total_stock']?></td>
          <td style="font-weight:700;color:var(--accent);"><?=(int)$cs['units_sold']?></td>
          <td style="font-size:0.8rem;color:var(--accent2);font-weight:600;">₱<?=number_format($cs['inv_value'],0)?></td>
          <td>
            <div class="cat-bar-bg"><div class="cat-bar" style="width:<?=$bw?>%;background:<?=$co?>;"></div></div>
          </td>
        </tr>
        <?php endforeach;?>
      </tbody>
    </table>
    <?php else:?><p style="color:var(--muted);text-align:center;padding:24px;">No category data yet.</p><?php endif;?>
  </div>
</div>

<!-- ══ FILTER BAR ════════════════════════════════════════════════════════════ -->
<form method="GET" class="filter-bar">
  <input type="text" name="search" class="fi" placeholder="🔍 Search name or category…"
         value="<?=htmlspecialchars($search)?>" style="flex:1;min-width:200px;max-width:280px;">
  <select name="cat" class="fi" style="width:150px;">
    <option value="">All Categories</option>
    <?php foreach($cats as $c):?>
    <option value="<?=htmlspecialchars($c['category'])?>" <?=$filterCat===$c['category']?'selected':''?>>
      <?=htmlspecialchars($c['category'])?>
    </option>
    <?php endforeach;?>
  </select>
  <select name="stock" class="fi" style="width:170px;">
    <option value="">All Status</option>
    <option value="ok"   <?=$filterSt==='ok'  ?'selected':''?>>✅ In Stock (&gt;10)</option>
    <option value="low"  <?=$filterSt==='low' ?'selected':''?>>⚠️ Low Stock (1–10)</option>
    <option value="out"  <?=$filterSt==='out' ?'selected':''?>>❌ Out of Stock</option>
    <option value="exp"  <?=$filterSt==='exp' ?'selected':''?>>⛔ Expired</option>
    <option value="soon" <?=$filterSt==='soon'?'selected':''?>>🕐 Expiring Soon</option>
  </select>
  <select name="sort" class="fi" style="width:175px;">
    <option value="id_desc"    <?=$sortBy==='id_desc'   ?'selected':''?>>Newest First</option>
    <option value="name_asc"   <?=$sortBy==='name_asc'  ?'selected':''?>>Name A–Z</option>
    <option value="price_asc"  <?=$sortBy==='price_asc' ?'selected':''?>>Price Low–High</option>
    <option value="price_desc" <?=$sortBy==='price_desc'?'selected':''?>>Price High–Low</option>
    <option value="stock_asc"  <?=$sortBy==='stock_asc' ?'selected':''?>>Stock Low–High</option>
    <option value="stock_desc" <?=$sortBy==='stock_desc'?'selected':''?>>Stock High–Low</option>
    <option value="sold_desc"  <?=$sortBy==='sold_desc' ?'selected':''?>>Best Selling</option>
    <option value="margin_desc"<?=$sortBy==='margin_desc'?'selected':''?>>Highest Margin</option>
  </select>
  <button type="submit" class="btn btn-secondary">Filter</button>
  <a href="inventory.php" class="btn btn-outline">Clear</a>
</form>

<!-- ══ MAIN TABLE + FORM ═════════════════════════════════════════════════════ -->
<div class="inv-layout">

  <!-- TABLE -->
  <div style="background:#fff;border-radius:14px;border:1px solid var(--border);overflow:auto;">
    <table class="itbl" id="mainTable">
      <thead>
        <tr>
          <th style="width:36px;">ID</th>
          <th>Product Name</th>
          <th>Category</th>
          <th>Buy ₱</th>
          <th>Sell ₱</th>
          <th>Margin</th>
          <th>Unit</th>
          <th>Stock&nbsp;/ Restock</th>
          <th>Sold</th>
          <th>Revenue</th>
          <th>Expiry</th>
          <th>Status</th>
          <th style="width:100px;text-align:center;">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if(empty($products)):?>
        <tr><td colspan="13" style="text-align:center;padding:56px;color:var(--muted);">
          No products found. Add one →
        </td></tr>
        <?php else: foreach($products as $p):
          $sold    = (int)$p['total_sold'];
          $rev     = (float)$p['total_revenue'];
          $buy     = (float)($p['buy_price']??0);
          $sell    = (float)$p['price'];
          $margin  = $sell - $buy;
          $mpct    = $buy>0 ? round(($margin/$buy)*100) : null;
          $stk     = (int)$p['stock'];
          $expiry  = $p['expiry_date']??null;
          $expFmt  = $expiry ? date('M d, Y',strtotime($expiry)) : '—';
          $isExp   = $expiry && strtotime($expiry)<=strtotime('today');
          $isSoon  = $expiry && !$isExp && strtotime($expiry)<=strtotime('+30 days');
          $stkCol  = $stk==0?'#dc2626':($stk<=10?'#d97706':'#059669');
          $isTop   = in_array($p['id'],$topIds);
          // rank
          $rankPos = array_search($p['id'],$topIds);
          $rankLabel = $rankPos===false?'':['🥇','🥈','🥉'][$rankPos]??'🏅';
        ?>
        <tr class="<?=$isTop?'highlight':''?>">
          <td style="color:var(--muted);font-size:0.74rem;font-weight:700;"><?=$p['id']?></td>

          <td style="max-width:220px;">
            <div style="display:flex;align-items:center;gap:9px;">
              <?php
              $hasThumb = !empty($p['image']) && $p['image'] !== 'placeholder.png'
                          && file_exists(__DIR__.'/uploads/products/'.$p['image']);
              $tIcons = ['🥛','🍞','🥤','🍎','🥩','🧃','🍫','🥚','🧀','🍌','🥦','🍗','🧴','🫙','🍜','🛒'];
              $tIcon  = $tIcons[crc32($p['name']) % count($tIcons)];
              ?>
              <div style="width:44px;height:44px;border-radius:8px;overflow:hidden;flex-shrink:0;
                          background:#f5f0e8;display:flex;align-items:center;justify-content:center;
                          border:1px solid var(--border);">
                <?php if($hasThumb):?>
                <img src="uploads/products/<?=htmlspecialchars($p['image'])?>" alt=""
                     style="width:100%;height:100%;object-fit:cover;">
                <?php else:?>
                <span style="font-size:1.4rem;"><?=$tIcon?></span>
                <?php endif;?>
              </div>
              <div>
                <div style="display:flex;align-items:center;gap:4px;">
                  <?php if($isTop):?><span title="Top <?=$rankPos+1?> Seller" style="font-size:0.9rem;"><?=$rankLabel?></span><?php endif;?>
                  <span style="font-weight:700;font-size:0.86rem;"><?=htmlspecialchars($p['name'])?></span>
                </div>
                <?php if($p['description']??''):?>
                <div style="font-size:0.7rem;color:var(--muted);"><?=htmlspecialchars(mb_substr($p['description'],0,38))?>…</div>
                <?php endif;?>
              </div>
            </div>
          </td>

          <td><span class="badge badge-gray" style="font-size:0.68rem;"><?=htmlspecialchars($p['category']?:'—')?></span></td>

          <td style="color:var(--muted);font-size:0.83rem;"><?=$buy>0?'₱'.number_format($buy,2):'—'?></td>

          <td style="font-weight:700;color:var(--accent);">₱<?=number_format($sell,2)?></td>

          <td>
            <?php if($mpct!==null):?>
            <span class="pp <?=$mpct>0?'pp-up':($mpct<0?'pp-down':'pp-zero')?>">
              <?=$mpct>=0?'+':''?><?=$mpct?>%
            </span>
            <?php else:?><span style="color:var(--muted);font-size:0.72rem;">—</span><?php endif;?>
          </td>

          <td style="color:var(--muted);font-size:0.8rem;"><?=htmlspecialchars($p['unit']??'pcs')?></td>

          <td>
            <form method="POST" style="display:flex;align-items:center;gap:4px;white-space:nowrap;">
              <input type="hidden" name="id" value="<?=$p['id']?>">
              <span style="font-weight:800;font-size:0.9rem;min-width:22px;color:<?=$stkCol?>;"><?=$stk?></span>
              <input type="number" name="add_qty" min="1" placeholder="+qty"
                style="width:46px;padding:3px 5px;border:1.5px solid var(--border);border-radius:6px;
                       font-size:0.74rem;text-align:center;font-family:inherit;background:#faf8f5;">
              <button type="submit" name="restock"
                style="background:#059669;color:#fff;border:none;padding:3px 8px;
                       border-radius:6px;cursor:pointer;font-size:0.7rem;font-weight:700;">+Add</button>
            </form>
          </td>

          <td style="text-align:center;">
            <span style="font-family:'Bebas Neue',sans-serif;font-size:1.1rem;
                         color:<?=$sold>0?'var(--accent)':'var(--muted)'?>;"><?=$sold?></span>
          </td>

          <td>
            <?php if($rev>0):?>
            <span style="color:var(--accent2);font-weight:700;font-size:0.8rem;">₱<?=number_format($rev,2)?></span>
            <?php else:?><span style="color:var(--muted);font-size:0.78rem;">—</span><?php endif;?>
          </td>

          <td style="min-width:90px;">
            <?php if($isExp):?>
              <span style="background:#fee2e2;color:#dc2626;padding:3px 7px;border-radius:20px;
                           font-size:0.68rem;font-weight:700;display:inline-block;">⛔ EXPIRED<br>
                <small style="font-weight:400;"><?=$expFmt?></small></span>
            <?php elseif($isSoon):?>
              <span style="background:#fef9c3;color:#713f12;padding:3px 7px;border-radius:20px;
                           font-size:0.68rem;font-weight:700;display:inline-block;">⚠️ SOON<br>
                <small style="font-weight:400;"><?=$expFmt?></small></span>
            <?php else:?>
              <span style="font-size:0.78rem;color:var(--muted);white-space:nowrap;"><?=$expFmt?></span>
            <?php endif;?>
          </td>

          <td>
            <?php if($stk==0):?><span class="badge badge-red">Out of Stock</span>
            <?php elseif($stk<=10):?><span class="badge badge-yellow">Low Stock</span>
            <?php else:?><span class="badge badge-green">In Stock</span>
            <?php endif;?>
          </td>

          <td>
            <div style="display:flex;gap:5px;justify-content:center;">
              <a href="inventory.php?edit=<?=$p['id']?>" class="btn btn-outline" style="padding:5px 10px;font-size:0.73rem;">✏️ Edit</a>
              <a href="inventory.php?delete=<?=$p['id']?>"
                 style="background:#fee2e2;color:#dc2626;padding:5px 10px;border-radius:8px;
                        font-size:0.73rem;font-weight:700;text-decoration:none;display:inline-flex;align-items:center;"
                 onclick="return confirm('Delete \'<?=htmlspecialchars(addslashes($p['name']))?>\'?')">🗑️</a>
            </div>
          </td>
        </tr>
        <?php endforeach;endif;?>
      </tbody>
    </table>

    <!-- Footer -->
    <div style="padding:11px 16px;background:#faf8f5;border-top:2px solid var(--border);
                display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;font-size:0.79rem;color:var(--muted);">
      <div>Showing <strong style="color:var(--dark);"><?=count($products)?></strong> products &nbsp;·&nbsp; 🥇🥈🥉 = Top 3 Sellers</div>
      <div style="display:flex;gap:20px;">
        <span>Inv. Value: <strong style="color:var(--accent2);">₱<?=number_format($kpi['inv_val'],2)?></strong></span>
        <span>Revenue: <strong style="color:var(--accent);">₱<?=number_format($kpi['revenue'],2)?></strong></span>
        <span>Est. Profit: <strong style="color:#7c3aed;">₱<?=number_format($kpi['profit'],2)?></strong></span>
      </div>
    </div>
  </div>

  <!-- ── FORM PANEL ──────────────────────────────────────── -->
  <div class="form-panel">
    <h3 style="font-family:'Bebas Neue',sans-serif;font-size:1.3rem;letter-spacing:.05em;
               margin-bottom:16px;border-bottom:2px solid var(--border);padding-bottom:10px;">
      <?=$edit?'✏️ Edit Product':'➕ Add New Product'?>
    </h3>

    <form method="POST" enctype="multipart/form-data" autocomplete="off">
      <?php if($edit):?><input type="hidden" name="id" value="<?=$edit['id']?>"><?php endif;?>

      <div class="form-group">
        <label class="form-label">Product Name *</label>
        <input type="text" name="name" class="fi" placeholder="e.g. Coca-Cola 500ml"
               value="<?=htmlspecialchars($edit['name']??'')?>" required>
      </div>

      <div class="form-group">
        <label class="form-label">Category</label>
        <input type="text" name="category" class="fi" list="catList" placeholder="e.g. Beverages"
               value="<?=htmlspecialchars($edit['category']??'')?>">
        <datalist id="catList">
          <?php foreach($cats as $c):?><option value="<?=htmlspecialchars($c['category'])?>"><?php endforeach;?>
        </datalist>
      </div>

      <div style="display:grid;grid-template-columns:1fr 1fr;gap:11px;">
        <div class="form-group">
          <label class="form-label">Buying Price (₱)</label>
          <input type="number" name="buy_price" id="fBuy" class="fi" step="0.01" min="0"
                 placeholder="0.00" value="<?=htmlspecialchars($edit['buy_price']??'')?>" oninput="calcM()">
        </div>
        <div class="form-group">
          <label class="form-label">Selling Price (₱) *</label>
          <input type="number" name="price" id="fSell" class="fi" step="0.01" min="0"
                 placeholder="0.00" value="<?=htmlspecialchars($edit['price']??'')?>" oninput="calcM()" required>
        </div>
      </div>

      <!-- margin preview -->
      <div id="mBox" style="display:none;border-radius:9px;padding:10px 13px;margin-bottom:14px;margin-top:-6px;border:1px solid #86efac;background:#f0fdf4;">
        <div style="display:flex;justify-content:space-between;font-size:0.81rem;margin-bottom:3px;">
          <span style="color:var(--muted);">Profit / unit</span><strong id="mPro">₱0.00</strong>
        </div>
        <div style="display:flex;justify-content:space-between;font-size:0.81rem;">
          <span style="color:var(--muted);">Margin</span><strong id="mPct">0%</strong>
        </div>
      </div>

      <div style="display:grid;grid-template-columns:1fr 1fr;gap:11px;">
        <div class="form-group">
          <label class="form-label">Stock Qty</label>
          <input type="number" name="stock" class="fi" min="0" placeholder="0"
                 value="<?=htmlspecialchars((string)($edit['stock']??''))?>">
        </div>
        <div class="form-group">
          <label class="form-label">Sell Unit</label>
          <select name="unit" class="fi">
            <?php $units=['pcs','box','pack','kg','g','L','mL','dozen','bottle','can','sachet','roll','bag'];
            $su=$edit['unit']??'pcs';
            foreach($units as $u):?><option value="<?=$u?>" <?=$su===$u?'selected':''?>><?=$u?></option><?php endforeach;?>
          </select>
        </div>
      </div>

      <div class="form-group">
        <label class="form-label">Expiry Date</label>
        <input type="date" name="expiry_date" class="fi" value="<?=htmlspecialchars($edit['expiry_date']??'')?>">
      </div>

      <div class="form-group">
        <label class="form-label">Description</label>
        <textarea name="description" class="fi" rows="2" placeholder="Short description…"><?=htmlspecialchars($edit['description']??'')?></textarea>
      </div>

      <!-- ── PHOTO UPLOAD ── -->
      <div class="form-group">
        <label class="form-label">Product Photo</label>

        <?php
        $currentImg = $edit['image'] ?? '';
        $hasPhoto   = $currentImg && $currentImg !== 'placeholder.png' && file_exists(__DIR__.'/uploads/products/'.$currentImg);
        ?>
        <?php if($hasPhoto):?>
        <div style="margin-bottom:10px;display:flex;align-items:center;gap:12px;">
          <img src="uploads/products/<?=htmlspecialchars($currentImg)?>" alt="Current"
               style="width:72px;height:72px;object-fit:cover;border-radius:10px;border:2px solid var(--border);">
          <div>
            <div style="font-size:0.78rem;font-weight:600;color:var(--dark);">Current photo</div>
            <div style="font-size:0.7rem;color:var(--muted);">Upload a new one to replace it</div>
          </div>
        </div>
        <?php endif;?>

        <!-- Drop zone -->
        <label id="dropZone"
          style="display:flex;flex-direction:column;align-items:center;justify-content:center;
                 gap:8px;padding:22px;border:2px dashed var(--border);border-radius:12px;
                 cursor:pointer;background:#faf8f5;transition:border-color .15s,background .15s;
                 text-align:center;">
          <div id="dzPreview" style="display:none;position:relative;">
            <img id="dzImg" src="" alt="Preview"
                 style="max-width:120px;max-height:100px;border-radius:9px;object-fit:cover;">
            <button type="button" onclick="clearPhoto(event)"
              style="position:absolute;top:-8px;right:-8px;background:#dc2626;color:#fff;
                     border:none;border-radius:50%;width:22px;height:22px;font-size:0.75rem;
                     cursor:pointer;line-height:1;">✕</button>
          </div>
          <div id="dzPlaceholder">
            <div style="font-size:2rem;">📷</div>
            <div style="font-size:0.83rem;font-weight:600;color:var(--dark);">Click or drag photo here</div>
            <div style="font-size:0.7rem;color:var(--muted);">JPG, PNG, WEBP · Max 4MB</div>
          </div>
          <input type="file" name="photo" id="photoInput" accept="image/*"
                 style="display:none;" onchange="previewPhoto(this)">
        </label>
      </div>

      <?php if($edit):?>
        <button type="submit" name="edit_product" class="btn btn-primary" style="width:100%;justify-content:center;padding:12px;">💾 Update Product</button>
        <a href="inventory.php" class="btn btn-outline" style="width:100%;justify-content:center;margin-top:8px;">Cancel</a>
      <?php else:?>
        <button type="submit" name="add_product"
          style="width:100%;background:var(--accent2);color:#fff;border:none;padding:13px;
                 border-radius:10px;font-size:0.92rem;font-weight:700;cursor:pointer;font-family:inherit;
                 transition:opacity .18s;" onmouseover="this.style.opacity='.85'" onmouseout="this.style.opacity='1'">
          ➕ Add Product
        </button>
      <?php endif;?>
    </form>

    <!-- Quick stats panel -->
    <div style="margin-top:22px;padding-top:16px;border-top:1px solid var(--border);">
      <div style="font-size:0.68rem;font-weight:700;letter-spacing:.09em;text-transform:uppercase;color:var(--muted);margin-bottom:10px;">Quick Stats</div>
      <?php
      $qs=[
        ['Total Products',  $kpi['total'],  'var(--dark)'],
        ['In Stock',        $inStock,       '#059669'],
        ['Low Stock',       $kpi['low'],    '#d97706'],
        ['Out of Stock',    $kpi['out'],    '#dc2626'],
        ['Expired',         $kpi['expired'],'#7c3aed'],
        ['Total Orders',    $kpi['orders'], 'var(--accent2)'],
        ['Inv. Value',      '₱'.number_format($kpi['inv_val'],2), 'var(--accent)'],
        ['Revenue',         '₱'.number_format($kpi['revenue'],2),'var(--accent)'],
        ['Est. Profit',     '₱'.number_format($kpi['profit'],2), '#7c3aed'],
      ];
      foreach($qs as [$lb,$vl,$cl]):?>
      <div style="display:flex;justify-content:space-between;font-size:0.81rem;padding:4px 0;border-bottom:1px solid #f5f0e8;">
        <span style="color:var(--muted);"><?=$lb?></span>
        <strong style="color:<?=$cl?>;"><?=$vl?></strong>
      </div>
      <?php endforeach;?>
    </div>
  </div>

</div><!-- inv-layout -->
</div><!-- inv-page -->

<!-- Chart.js -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
<script>
// ── Margin calc ───────────────────────────────────────────────────────────────
function calcM(){
    const buy=parseFloat(document.getElementById('fBuy')?.value)||0;
    const sell=parseFloat(document.getElementById('fSell')?.value)||0;
    const box=document.getElementById('mBox');
    if(buy>0&&sell>0){
        const p=sell-buy, pct=((p/buy)*100).toFixed(1);
        const col=p>=0?'#059669':'#dc2626';
        document.getElementById('mPro').textContent=(p>=0?'+':'')+'₱'+p.toFixed(2);
        document.getElementById('mPct').textContent=pct+'%';
        document.getElementById('mPro').style.color=col;
        document.getElementById('mPct').style.color=col;
        box.style.background=p>=0?'#f0fdf4':'#fff1f2';
        box.style.borderColor=p>=0?'#86efac':'#fca5a5';
        box.style.display='block';
    } else { box.style.display='none'; }
}
calcM();

// ── Photo upload drop zone ────────────────────────────────────────────────────
const dropZone = document.getElementById('dropZone');
if (dropZone) {
    dropZone.addEventListener('dragover', e => { e.preventDefault(); dropZone.style.borderColor='var(--accent)'; dropZone.style.background='#fff8f4'; });
    dropZone.addEventListener('dragleave', ()=> { dropZone.style.borderColor='var(--border)'; dropZone.style.background='#faf8f5'; });
    dropZone.addEventListener('drop', e => {
        e.preventDefault();
        dropZone.style.borderColor='var(--border)'; dropZone.style.background='#faf8f5';
        const file = e.dataTransfer.files[0];
        if (file && file.type.startsWith('image/')) {
            const dt = new DataTransfer();
            dt.items.add(file);
            document.getElementById('photoInput').files = dt.files;
            showPreview(file);
        }
    });
    dropZone.addEventListener('click', () => document.getElementById('photoInput').click());
}

function previewPhoto(input) {
    if (input.files && input.files[0]) showPreview(input.files[0]);
}

function showPreview(file) {
    const reader = new FileReader();
    reader.onload = e => {
        document.getElementById('dzImg').src = e.target.result;
        document.getElementById('dzPreview').style.display = 'block';
        document.getElementById('dzPlaceholder').style.display = 'none';
    };
    reader.readAsDataURL(file);
}

function clearPhoto(e) {
    e.stopPropagation();
    document.getElementById('photoInput').value = '';
    document.getElementById('dzImg').src = '';
    document.getElementById('dzPreview').style.display = 'none';
    document.getElementById('dzPlaceholder').style.display = 'block';
}

// ── Revenue Chart ─────────────────────────────────────────────────────────────
const monthlyData = <?= json_encode($monthlySales) ?>;
const labels  = monthlyData.map(r => r.month);
const revenue = monthlyData.map(r => parseFloat(r.revenue));
const units   = monthlyData.map(r => parseInt(r.units));

const ctx = document.getElementById('revenueChart').getContext('2d');
new Chart(ctx, {
    type: 'bar',
    data: {
        labels: labels.length ? labels : ['No data yet'],
        datasets: [
            {
                label: 'Revenue (₱)',
                data: revenue.length ? revenue : [0],
                backgroundColor: 'rgba(232,93,38,.75)',
                borderRadius: 6, yAxisID: 'y',
            },
            {
                label: 'Units Sold',
                data: units.length ? units : [0],
                type: 'line',
                borderColor: '#2d6a4f',
                backgroundColor: 'rgba(45,106,79,.1)',
                borderWidth: 2, tension: 0.4,
                pointBackgroundColor: '#2d6a4f',
                fill: true, yAxisID: 'y1',
            }
        ]
    },
    options: {
        responsive: true,
        interaction: { mode:'index', intersect:false },
        plugins: {
            legend: { position:'bottom', labels:{ font:{size:11}, boxWidth:12 } },
            tooltip: {
                callbacks: {
                    label: ctx => ctx.datasetIndex===0
                        ? ' ₱'+ctx.parsed.y.toLocaleString('en',{minimumFractionDigits:2})
                        : ' '+ctx.parsed.y+' units'
                }
            }
        },
        scales: {
            y:  { position:'left',  grid:{color:'#f0ebe3'}, ticks:{ callback:v=>'₱'+v.toLocaleString() } },
            y1: { position:'right', grid:{display:false},   ticks:{ callback:v=>v+' u' } }
        }
    }
});
</script>

<?php require_once 'footer.php'; ?>