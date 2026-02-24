<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once 'db.php';

// ── PROCESS SALE ─────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['process_sale'])) {
    $rows    = $_POST['rows']           ?? [];
    $payment = $_POST['payment_method'] ?? 'cash';
    $cash_in = (float)($_POST['cash_tendered'] ?? 0);
    $grand_total = 0;
    $valid_rows  = [];

    foreach ($rows as $row) {
        $pid  = (int)  ($row['product_id'] ?? 0);
        $qty  = (float)($row['qty']        ?? 0);
        $sell = (float)($row['sell_price'] ?? 0);
        $disc = (float)($row['discount']   ?? 0);
        if (!$pid || $qty <= 0 || $sell <= 0) continue;

        $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ?");
        $stmt->execute([$pid]);
        $prod = $stmt->fetch();
        if (!$prod) continue;

        $line_total   = max(0, ($sell * $qty) - $disc);
        $grand_total += $line_total;
        $valid_rows[] = [
            'product'    => $prod,
            'qty'        => $qty,
            'unit'       => $row['unit']      ?? 'pcs',
            'buy_price'  => (float)($row['buy_price'] ?? 0),
            'sell_price' => $sell,
            'discount'   => $disc,
            'line_total' => $line_total,
        ];
    }

    if (!empty($valid_rows)) {
        $pdo->beginTransaction();
        $pdo->prepare("INSERT INTO orders (user_id, total, status, payment_method) VALUES (?,?,'paid',?)")
            ->execute([$_SESSION['user_id'] ?? null, $grand_total, $payment]);
        $oid = $pdo->lastInsertId();
        foreach ($valid_rows as $r) {
            $pdo->prepare("INSERT INTO order_items (order_id, product_id, quantity, price) VALUES (?,?,?,?)")
                ->execute([$oid, $r['product']['id'], $r['qty'], $r['sell_price']]);
            $pdo->prepare("UPDATE products SET stock = stock - ? WHERE id = ?")
                ->execute([$r['qty'], $r['product']['id']]);
        }
        $pdo->commit();
        // Get seller name from session
        $sellerName = $_SESSION['name'] ?? $_SESSION['user_name'] ?? 'Staff';
        $totalQty   = array_sum(array_column($valid_rows, 'qty'));

        $_SESSION['pos_receipt'] = [
            'order_id'    => $oid,
            'rows'        => $valid_rows,
            'grand_total' => $grand_total,
            'payment'     => $payment,
            'cash_in'     => $cash_in,
            'change'      => max(0, $cash_in - $grand_total),
            'mpesa_code'  => trim($_POST['mpesa_code'] ?? ''),
            'seller'      => $sellerName,
            'total_qty'   => $totalQty,
            'date'        => date('M d, Y h:i A'),
        ];
        header('Location: pos.php?receipt=1');
        exit;
    }
}

// ── LOAD PRODUCTS ─────────────────────────────────────────────────────────────
$products = $pdo->query("SELECT * FROM products WHERE stock > 0 ORDER BY category, name")->fetchAll();
$prod_map = [];
foreach ($products as $p) $prod_map[$p['id']] = $p;

// All categories
$categories = [];
foreach ($products as $p) {
    $cat = $p['category'] ?: 'General';
    if (!isset($categories[$cat])) $categories[$cat] = [];
    $categories[$cat][] = $p;
}

$receipt = $_SESSION['pos_receipt'] ?? null;

require_once 'header.php';
?>

<style>
/* ── Layout ──────────────────────────────────────────── */
.pos-layout {
    display: grid;
    grid-template-columns: 1fr 380px;
    gap: 20px;
    align-items: start;
}

/* ── Left panel ──────────────────────────────────────── */
.pos-left { display: flex; flex-direction: column; gap: 16px; }

/* Product search & grid */
.prod-search {
    width: 100%; padding: 11px 16px;
    border: 2px solid var(--border); border-radius: 10px;
    font-size: 0.92rem; font-family: inherit;
    background: #fff; color: var(--dark);
    transition: border-color .15s;
}
.prod-search:focus { outline: none; border-color: var(--accent); }

.cat-tabs {
    display: flex; gap: 8px; flex-wrap: wrap;
    padding: 12px 14px; background: #fff;
    border-radius: 10px; border: 1px solid var(--border);
}
.cat-tab {
    padding: 5px 14px; border-radius: 20px; font-size: 0.78rem;
    font-weight: 600; cursor: pointer; border: 1.5px solid var(--border);
    background: #faf8f5; color: var(--dark); transition: all .15s;
    font-family: inherit;
}
.cat-tab:hover  { border-color: var(--accent); color: var(--accent); }
.cat-tab.active { background: var(--dark); color: #fff; border-color: var(--dark); }

.prod-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(130px, 1fr));
    gap: 10px;
    max-height: 340px; overflow-y: auto;
    padding: 14px; background: #fff;
    border-radius: 10px; border: 1px solid var(--border);
}
.prod-btn {
    background: #faf8f5; border: 2px solid var(--border);
    border-radius: 10px; padding: 12px 10px;
    cursor: pointer; text-align: center;
    transition: all .15s; font-family: inherit;
    position: relative;
}
.prod-btn:hover  { border-color: var(--accent); background: #fff8f4; transform: translateY(-2px); box-shadow: 0 4px 12px rgba(0,0,0,.08); }
.prod-btn.out-of-stock { opacity: .4; cursor: not-allowed; }
.prod-btn .pname { font-size: 0.78rem; font-weight: 600; line-height: 1.3; margin-bottom: 4px; color: var(--dark); }
.prod-btn .pprice { font-family: 'Bebas Neue', sans-serif; font-size: 1.1rem; color: var(--accent); }
.prod-btn .pstock { font-size: 0.68rem; color: var(--muted); margin-top: 2px; }
.prod-btn .pcat   { font-size: 0.65rem; color: var(--muted); text-transform: uppercase; letter-spacing: .05em; margin-bottom: 3px; }

/* ── Transaction table ───────────────────────────────── */
.txn-wrap { background: #fff; border-radius: 12px; border: 1px solid var(--border); overflow: auto; }
.txn-table { width: 100%; border-collapse: collapse; font-size: 0.81rem; }
.txn-table thead th {
    background: var(--dark); color: #fff;
    padding: 10px 9px; text-align: left;
    font-size: 0.69rem; font-weight: 700;
    letter-spacing: .07em; text-transform: uppercase; white-space: nowrap;
}
.txn-table tbody td { padding: 7px 8px; border-bottom: 1px solid #f0ebe3; vertical-align: middle; }
.txn-table tbody tr:last-child td { border-bottom: none; }
.txn-table tbody tr:hover td { background: #fffaf6; }
.ti {
    width: 100%; padding: 6px 8px;
    border: 1.5px solid var(--border); border-radius: 7px;
    font-size: 0.8rem; font-family: inherit;
    background: #faf8f5; color: var(--dark);
    transition: border-color .15s;
}
.ti:focus { outline: none; border-color: var(--accent); background: #fff; }

/* ── Right summary panel ─────────────────────────────── */
.summary-panel {
    background: #fff; border-radius: 14px;
    border: 1px solid var(--border); padding: 22px;
    position: sticky; top: 82px;
}
.s-row { display:flex; justify-content:space-between; align-items:center; margin-bottom:9px; font-size:0.88rem; }

/* ── Receipt modal ───────────────────────────────────── */
.modal-bg { display:none; position:fixed; inset:0; background:rgba(0,0,0,.6); z-index:3000; align-items:center; justify-content:center; }
.modal-bg.open { display:flex; }
.modal-box { background:#fff; border-radius:18px; padding:32px 28px; max-width:440px; width:94%; box-shadow:0 28px 70px rgba(0,0,0,.3); max-height:90vh; overflow-y:auto; }

@media print {
    nav, .pos-left, .summary-panel, .modal-bg > div > div:last-child { display:none !important; }
    .modal-box { box-shadow:none; padding:0; }
}
</style>

<!-- ── PAGE HEADER ──────────────────────────────────────────────────────────── -->
<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:20px;flex-wrap:wrap;gap:12px;">
  <div>
    <h1 class="page-title" style="margin-bottom:2px;">🖥️ POS Terminal</h1>
    <p style="color:var(--muted);font-size:0.85rem;">Click a product to add it — or type in the table below</p>
  </div>
  <div style="display:flex;gap:10px;">
    <a href="inventory.php" class="btn btn-outline" style="font-size:0.82rem;">📦 Inventory</a>
    <button type="button" onclick="clearAll()" class="btn" style="background:#fee2e2;color:#dc2626;font-size:0.82rem;">🗑️ Clear All</button>
  </div>
</div>

<!-- ── RECEIPT MODAL ────────────────────────────────────────────────────────── -->
<?php if (isset($_GET['receipt']) && $receipt): ?>
<div class="modal-bg open" id="receiptModal">
 <div class="modal-box" id="receiptPrint">

  <?php
  $subtotal = array_sum(array_map(fn($r)=>$r['sell_price']*$r['qty'], $receipt['rows']));
  $totDisc  = array_sum(array_map(fn($r)=>$r['discount'], $receipt['rows']));
  $totalQty = $receipt['total_qty'] ?? array_sum(array_column($receipt['rows'],'qty'));
  $seller   = $receipt['seller'] ?? 'Staff';
  $isMpesa  = $receipt['payment'] === 'mpesa';
  ?>

  <!-- ── STORE HEADER ── -->
  <div style="text-align:center;padding-bottom:14px;border-bottom:2px dashed #ddd;margin-bottom:14px;">
    <div style="font-family:'Bebas Neue',sans-serif;font-size:2rem;color:var(--dark);letter-spacing:.06em;">
      Quick<span style="color:var(--accent);">Mart</span>
    </div>
    <div style="font-size:0.72rem;color:var(--muted);margin-top:2px;">Your Everyday Convenient Store</div>
    <div style="font-size:0.7rem;color:var(--muted);">Garissa, Kenya · Open 24/7</div>
    <div style="font-size:0.72rem;color:var(--muted);margin-top:3px;">📞 0722 337 524</div>
  </div>

  <!-- ── ORDER META ── -->
  <div style="display:grid;grid-template-columns:1fr 1fr;gap:4px;font-size:0.75rem;margin-bottom:14px;">
    <div><span style="color:var(--muted);">Order #</span> <strong><?= str_pad($receipt['order_id'],6,'0',STR_PAD_LEFT) ?></strong></div>
    <div style="text-align:right;"><span style="color:var(--muted);">Date:</span> <strong><?= htmlspecialchars($receipt['date']) ?></strong></div>
    <div><span style="color:var(--muted);">Served by:</span> <strong style="color:var(--accent);"><?= htmlspecialchars($seller) ?></strong></div>
    <div style="text-align:right;"><span style="color:var(--muted);">Total Items:</span> <strong><?= (int)$totalQty ?> pcs</strong></div>
  </div>

  <!-- ── ITEMS TABLE ── -->
  <div style="background:#faf8f5;border-radius:10px;padding:14px;margin-bottom:14px;">
    <div style="font-size:0.68rem;font-weight:800;text-transform:uppercase;letter-spacing:.08em;color:var(--muted);margin-bottom:10px;">Items Purchased</div>
    <table style="width:100%;border-collapse:collapse;font-size:0.79rem;">
      <thead>
        <tr style="border-bottom:1.5px solid #ddd;">
          <th style="text-align:left;padding:0 0 7px;color:var(--muted);font-size:0.67rem;text-transform:uppercase;letter-spacing:.05em;">Item Name</th>
          <th style="text-align:center;padding:0 0 7px;color:var(--muted);font-size:0.67rem;text-transform:uppercase;letter-spacing:.05em;">Qty</th>
          <th style="text-align:right;padding:0 0 7px;color:var(--muted);font-size:0.67rem;text-transform:uppercase;letter-spacing:.05em;">Price</th>
          <th style="text-align:right;padding:0 0 7px;color:var(--muted);font-size:0.67rem;text-transform:uppercase;letter-spacing:.05em;">Disc</th>
          <th style="text-align:right;padding:0 0 7px;color:var(--muted);font-size:0.67rem;text-transform:uppercase;letter-spacing:.05em;">Total</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach($receipt['rows'] as $r): ?>
        <tr style="border-bottom:1px solid #ede8e0;">
          <td style="padding:6px 0;">
            <div style="font-weight:700;color:var(--dark);"><?= htmlspecialchars($r['product']['name']) ?></div>
            <div style="font-size:0.67rem;color:var(--muted);"><?= htmlspecialchars($r['unit'] ?? 'pcs') ?></div>
          </td>
          <td style="text-align:center;padding:6px 4px;font-weight:700;"><?= (int)$r['qty'] ?></td>
          <td style="text-align:right;padding:6px 0;">KSh <?= number_format($r['sell_price'],2) ?></td>
          <td style="text-align:right;padding:6px 0;color:<?= $r['discount']>0 ? '#059669' : '#bbb' ?>;">
            <?= $r['discount'] > 0 ? '-KSh '.number_format($r['discount'],2) : '—' ?>
          </td>
          <td style="text-align:right;padding:6px 0;font-weight:800;">KSh <?= number_format($r['line_total'],2) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>

    <!-- ── TOTALS ── -->
    <div style="border-top:2px dashed #ccc;margin-top:10px;padding-top:10px;">

      <?php if($totDisc > 0): ?>
      <div style="display:flex;justify-content:space-between;font-size:.81rem;margin-bottom:5px;">
        <span style="color:var(--muted);">Subtotal</span>
        <span>KSh <?= number_format($subtotal,2) ?></span>
      </div>
      <div style="display:flex;justify-content:space-between;font-size:.81rem;margin-bottom:5px;">
        <span style="color:#059669;font-weight:700;">💰 Total Discount</span>
        <span style="color:#059669;font-weight:700;">-KSh <?= number_format($totDisc,2) ?></span>
      </div>
      <?php endif; ?>

      <div style="display:flex;justify-content:space-between;font-size:.81rem;margin-bottom:5px;">
        <span style="color:var(--muted);">Total Qty</span>
        <span style="font-weight:700;"><?= (int)$totalQty ?> item<?= $totalQty!=1?'s':'' ?></span>
      </div>

      <!-- Grand Total -->
      <div style="display:flex;justify-content:space-between;align-items:baseline;
                  padding:10px 0 6px;border-top:2px solid var(--dark);margin-top:6px;">
        <span style="font-weight:800;font-size:0.95rem;">GRAND TOTAL</span>
        <span style="font-family:'Bebas Neue',sans-serif;font-size:1.8rem;color:var(--accent);">
          KSh <?= number_format($receipt['grand_total'],2) ?>
        </span>
      </div>
    </div>
  </div>

  <!-- ── PAYMENT DETAILS ── -->
  <div style="border-radius:10px;padding:14px;margin-bottom:14px;
              background:<?= $isMpesa ? '#e8f5e2' : '#eff6ff' ?>;
              border:1.5px solid <?= $isMpesa ? '#4caf50' : '#93c5fd' ?>;">

    <div style="font-size:0.68rem;font-weight:800;text-transform:uppercase;letter-spacing:.08em;
                color:<?= $isMpesa ? '#1b5e20' : '#1e40af' ?>;margin-bottom:10px;">
      <?= $isMpesa ? '📲' : ($receipt['payment']==='cash' ? '💵' : ($receipt['payment']==='card' ? '💳' : '📱')) ?>
      Payment — <?= strtoupper(htmlspecialchars($receipt['payment'])) ?>
    </div>

    <?php if($isMpesa): ?>
    <!-- M-PESA BLOCK -->
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:6px;font-size:0.8rem;">
      <div style="background:#fff;border-radius:7px;padding:8px 10px;">
        <div style="font-size:0.67rem;color:#555;margin-bottom:2px;">Business</div>
        <div style="font-weight:800;color:#1b5e20;">QuickMart Store</div>
      </div>
      <div style="background:#fff;border-radius:7px;padding:8px 10px;">
        <div style="font-size:0.67rem;color:#555;margin-bottom:2px;">Till / Paybill</div>
        <div style="font-weight:800;color:#1b5e20;letter-spacing:.06em;">522533</div>
      </div>
      <div style="background:#fff;border-radius:7px;padding:8px 10px;grid-column:1/-1;">
        <div style="font-size:0.67rem;color:#555;margin-bottom:2px;">M-Pesa Confirmation Code</div>
        <div style="font-weight:800;font-size:1.1rem;color:#1b5e20;letter-spacing:.1em;">
          <?= htmlspecialchars($receipt['mpesa_code'] ?: '—') ?>
        </div>
      </div>
      <div style="background:#fff;border-radius:7px;padding:8px 10px;grid-column:1/-1;">
        <div style="font-size:0.67rem;color:#555;margin-bottom:2px;">Amount Paid</div>
        <div style="font-weight:800;font-size:1rem;color:var(--accent);">KSh <?= number_format($receipt['grand_total'],2) ?></div>
      </div>
    </div>

    <?php elseif($receipt['payment'] === 'cash'): ?>
    <!-- CASH BLOCK -->
    <div style="font-size:0.82rem;">
      <div style="display:flex;justify-content:space-between;margin-bottom:6px;background:#fff;padding:8px 10px;border-radius:7px;">
        <span style="color:#555;">Cash Tendered</span>
        <strong>KSh <?= number_format($receipt['cash_in'],2) ?></strong>
      </div>
      <div style="display:flex;justify-content:space-between;background:#fff;padding:8px 10px;border-radius:7px;">
        <span style="color:#555;font-weight:700;">Change</span>
        <strong style="color:#1e40af;font-size:1rem;">KSh <?= number_format($receipt['change'],2) ?></strong>
      </div>
    </div>

    <?php else: ?>
    <!-- CARD / GCASH BLOCK -->
    <div style="font-size:0.82rem;background:#fff;padding:8px 10px;border-radius:7px;">
      <div style="display:flex;justify-content:space-between;">
        <span style="color:#555;">Amount Charged</span>
        <strong>KSh <?= number_format($receipt['grand_total'],2) ?></strong>
      </div>
    </div>
    <?php endif; ?>
  </div>

  <!-- ── SELLER + FOOTER ── -->
  <div style="text-align:center;font-size:0.72rem;color:var(--muted);
              padding-top:12px;border-top:2px dashed #ddd;margin-bottom:16px;">
    <div style="margin-bottom:4px;">Served by: <strong style="color:var(--dark);"><?= htmlspecialchars($seller) ?></strong></div>
    <div>Thank you for shopping at QuickMart! 🛍️</div>
    <div style="margin-top:4px;font-size:0.65rem;">Please come again · Keep this receipt for reference</div>
  </div>

  <?php unset($_SESSION['pos_receipt']); ?>
  <div style="display:flex;gap:10px;">
    <button onclick="window.print()" class="btn btn-outline" style="flex:1;justify-content:center;">🖨️ Print Receipt</button>
    <a href="pos.php" class="btn btn-primary" style="flex:1;justify-content:center;">+ New Sale</a>
  </div>

 </div>
</div>
<?php endif; ?>

<!-- ── MAIN POS FORM ─────────────────────────────────────────────────────────── -->
<form method="POST" id="posForm">
<div class="pos-layout">

  <!-- ════ LEFT PANEL ════ -->
  <div class="pos-left">

    <!-- Product Search -->
    <input type="text" class="prod-search" id="prodSearch"
           placeholder="🔍 Search products by name or category…"
           oninput="filterProducts(this.value)" autocomplete="off">

    <!-- Category Tabs -->
    <div class="cat-tabs" id="catTabs">
      <button type="button" class="cat-tab active" onclick="filterCat('all',this)">All</button>
      <?php foreach(array_keys($categories) as $cat): ?>
      <button type="button" class="cat-tab"
              onclick="filterCat('<?= htmlspecialchars(addslashes($cat)) ?>',this)">
        <?= htmlspecialchars($cat) ?>
      </button>
      <?php endforeach; ?>
    </div>

    <!-- Product Grid -->
    <div class="prod-grid" id="prodGrid">
      <?php foreach($products as $p):
        $cat = $p['category'] ?: 'General';
        $icons = ['🥛','🍞','🥤','🍎','🥩','🧃','🍫','🥚','🧀','🍌','🥦','🍗','🧴','🫙','🧹','🪥'];
        $icon  = $icons[crc32($p['name']) % count($icons)];
      ?>
      <button type="button"
              class="prod-btn <?= $p['stock']<=0 ? 'out-of-stock' : '' ?>"
              data-name="<?= htmlspecialchars($p['name']) ?>"
              data-cat="<?= htmlspecialchars($cat) ?>"
              data-id="<?= $p['id'] ?>"
              data-price="<?= $p['price'] ?>"
              data-buy="<?= $p['buy_price'] ?? 0 ?>"
              data-unit="<?= htmlspecialchars($p['unit'] ?? 'pcs') ?>"
              data-expiry="<?= htmlspecialchars($p['expiry_date'] ?? '') ?>"
              data-stock="<?= $p['stock'] ?>"
              onclick="addProductRow(this)"
              <?= $p['stock']<=0 ? 'disabled' : '' ?>>
        <div class="pcat"><?= htmlspecialchars($cat) ?></div>
        <?php
        $hasThumbP = !empty($p['image']) && $p['image'] !== 'placeholder.png'
                     && file_exists(__DIR__.'/uploads/products/'.$p['image']);
        ?>
        <div style="width:54px;height:54px;border-radius:10px;overflow:hidden;margin:0 auto 6px;
                    background:#f0ebe3;display:flex;align-items:center;justify-content:center;">
          <?php if($hasThumbP):?>
          <img src="uploads/products/<?=htmlspecialchars($p['image'])?>" alt=""
               style="width:100%;height:100%;object-fit:cover;">
          <?php else:?>
          <span style="font-size:1.6rem;"><?= $icon ?></span>
          <?php endif;?>
        </div>
        <div class="pname"><?= htmlspecialchars($p['name']) ?></div>
        <div class="pprice">KSh <?= number_format($p['price'],2) ?></div>
        <div class="pstock">Stock: <?= (int)$p['stock'] ?></div>
      </button>
      <?php endforeach; ?>
      <?php if(empty($products)): ?>
      <div style="grid-column:1/-1;text-align:center;padding:32px;color:var(--muted);">
        No products in stock. <a href="inventory.php" style="color:var(--accent);font-weight:600;">Add some →</a>
      </div>
      <?php endif; ?>
    </div>

    <!-- Transaction Table -->
    <div class="txn-wrap">
      <table class="txn-table" id="txnTable">
        <thead>
          <tr>
            <th style="width:28px;">#</th>
            <th style="min-width:150px;">Item Name</th>
            <th style="width:95px;">Buy Price</th>
            <th style="width:100px;">Expiry Date</th>
            <th style="width:88px;">Sell Price</th>
            <th style="width:58px;">Qty</th>
            <th style="width:76px;">Unit</th>
            <th style="width:88px;">Discount (KSh)</th>
            <th style="width:90px;">Line Total</th>
            <th style="width:28px;"></th>
          </tr>
        </thead>
        <tbody id="txnBody">
          <tr id="emptyRow">
            <td colspan="10" style="text-align:center;padding:28px;color:var(--muted);font-size:0.85rem;">
              Click a product above or press <strong>+ Add Row</strong> to start
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <!-- Add row button -->
    <div style="display:flex;gap:10px;align-items:center;">
      <button type="button" onclick="addEmptyRow()"
        style="background:var(--accent2);color:#fff;border:none;padding:9px 20px;
               border-radius:9px;font-size:0.84rem;font-weight:700;cursor:pointer;font-family:inherit;">
        + Add Row Manually
      </button>
      <span style="font-size:0.75rem;color:var(--muted);">
        Tab on last Qty field to auto-add a new row
      </span>
    </div>

  </div><!-- end left -->

  <!-- ════ RIGHT SUMMARY PANEL ════ -->
  <div class="summary-panel">
    <h3 style="font-family:'Bebas Neue',sans-serif;font-size:1.4rem;letter-spacing:.05em;
               margin-bottom:18px;padding-bottom:10px;border-bottom:2px solid var(--border);">
      Sale Summary
    </h3>

    <div class="s-row"><span style="color:var(--muted);">Items</span>          <span id="sumItems" style="font-weight:700;">0</span></div>
    <div class="s-row"><span style="color:var(--muted);">Subtotal</span>       <span id="sumSubtotal" style="font-weight:600;">KSh 0.00</span></div>
    <div class="s-row"><span style="color:var(--muted);">Total Discount</span> <span id="sumDiscount" style="font-weight:600;color:var(--accent2);">-KSh 0.00</span></div>

    <div style="border-top:2px solid var(--dark);margin:14px 0;padding-top:14px;">
      <div style="display:flex;justify-content:space-between;align-items:baseline;">
        <span style="font-weight:700;font-size:1rem;">GRAND TOTAL</span>
        <span id="sumGrand" style="font-family:'Bebas Neue',sans-serif;font-size:2rem;color:var(--accent);">KSh 0.00</span>
      </div>
    </div>

    <!-- Payment -->
    <div class="form-group" style="margin-bottom:12px;">
      <label class="form-label">Payment Method</label>
      <select name="payment_method" id="payMethod" class="form-control" onchange="toggleCash()">
        <option value="cash">💵 Cash</option>
        <option value="mpesa">📲 M-Pesa</option>
        <option value="card">💳 Card</option>
        <option value="gcash">📱 GCash</option>
      </select>
    </div>

    <!-- CASH -->
    <div id="cashSection">
      <div class="form-group" style="margin-bottom:8px;">
        <label class="form-label">Cash Tendered (KSh)</label>
        <input type="number" name="cash_tendered" id="cashInput"
               class="form-control" placeholder="0.00" step="0.01" min="0"
               oninput="updateChange()"
               style="font-size:1rem;padding:10px 12px;">
      </div>
      <div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:12px;" id="quickCash"></div>
      <div class="s-row" style="background:#f0fdf4;padding:10px 14px;border-radius:9px;margin-bottom:14px;">
        <span style="font-weight:600;color:var(--accent2);">Change</span>
        <span id="changeDisplay" style="font-weight:800;font-size:1.1rem;color:var(--accent2);">KSh 0.00</span>
      </div>
    </div>

    <!-- M-PESA -->
    <div id="mpesaSection" style="display:none;">
      <div style="background:#e8f5e2;border:1.5px solid #4caf50;border-radius:12px;padding:16px;margin-bottom:14px;">
        <div style="display:flex;align-items:center;gap:10px;margin-bottom:12px;">
          <span style="font-size:1.8rem;">📲</span>
          <div>
            <div style="font-weight:800;color:#1b5e20;font-size:0.95rem;">M-Pesa Payment</div>
            <div style="font-size:0.73rem;color:#388e3c;font-weight:600;">Lipa na M-Pesa · Till/Paybill</div>
          </div>
        </div>
        <div style="background:#fff;border-radius:9px;padding:13px;margin-bottom:12px;font-size:0.83rem;">
          <div style="display:flex;justify-content:space-between;margin-bottom:7px;">
            <span style="color:#555;">Till / Paybill No.</span>
            <strong style="color:#1b5e20;font-size:1rem;letter-spacing:.08em;">522533</strong>
          </div>
          <div style="display:flex;justify-content:space-between;margin-bottom:7px;">
            <span style="color:#555;">Business Name</span>
            <strong>QuickMart Store</strong>
          </div>
          <div style="display:flex;justify-content:space-between;padding-top:7px;border-top:1px solid #eee;">
            <span style="color:#555;">Amount Due</span>
            <strong id="mpesaAmount" style="color:#e85d26;font-size:1.05rem;">KSh 0.00</strong>
          </div>
        </div>
        <div class="form-group" style="margin-bottom:0;">
          <label class="form-label" style="font-size:0.78rem;color:#1b5e20;">M-Pesa Confirmation Code *</label>
          <input type="text" name="mpesa_code" id="mpesaCode" class="form-control"
                 placeholder="e.g. QHG7X2K9PL" maxlength="12"
                 style="text-transform:uppercase;font-weight:700;letter-spacing:.1em;font-size:1rem;border-color:#4caf50;"
                 oninput="this.value=this.value.toUpperCase();validateMpesa()">
          <div id="mpesaStatus" style="font-size:0.72rem;margin-top:5px;color:#555;">
            📩 Enter the code from the M-Pesa SMS confirmation
          </div>
        </div>
      </div>
    </div>

    <!-- CARD -->
    <div id="cardSection" style="display:none;">
      <div style="background:#eff6ff;border:1.5px solid #3b82f6;border-radius:12px;padding:16px;margin-bottom:14px;">
        <div style="display:flex;align-items:center;gap:10px;margin-bottom:10px;">
          <span style="font-size:1.8rem;">💳</span>
          <div>
            <div style="font-weight:800;color:#1e3a8a;font-size:0.95rem;">Card Payment</div>
            <div style="font-size:0.73rem;color:#3b82f6;font-weight:600;">Visa · Mastercard · Debit</div>
          </div>
        </div>
        <div style="background:#fff;border-radius:9px;padding:13px;font-size:0.83rem;">
          <div style="display:flex;justify-content:space-between;">
            <span style="color:#555;">Amount to Charge</span>
            <strong id="cardAmount" style="color:#e85d26;font-size:1.05rem;">KSh 0.00</strong>
          </div>
          <div style="margin-top:8px;color:#64748b;font-size:0.75rem;">👆 Swipe, insert or tap card on POS terminal</div>
        </div>
      </div>
    </div>

    <!-- GCASH -->
    <div id="gcashSection" style="display:none;">
      <div style="background:#f0f0ff;border:1.5px solid #6366f1;border-radius:12px;padding:16px;margin-bottom:14px;">
        <div style="display:flex;align-items:center;gap:10px;margin-bottom:10px;">
          <span style="font-size:1.8rem;">📱</span>
          <div>
            <div style="font-weight:800;color:#3730a3;font-size:0.95rem;">GCash Payment</div>
            <div style="font-size:0.73rem;color:#6366f1;font-weight:600;">Scan QR to pay</div>
          </div>
        </div>
        <div style="background:#fff;border-radius:9px;padding:13px;font-size:0.83rem;">
          <div style="display:flex;justify-content:space-between;">
            <span style="color:#555;">Amount</span>
            <strong id="gcashAmount" style="color:#e85d26;font-size:1.05rem;">KSh 0.00</strong>
          </div>
          <div style="margin-top:8px;color:#64748b;font-size:0.75rem;">📷 Ask customer to scan your GCash QR code</div>
        </div>
      </div>
    </div>

    <button type="submit" name="process_sale" id="submitBtn"
      class="btn btn-primary"
      style="width:100%;justify-content:center;padding:14px;font-size:1rem;margin-top:4px;"
      disabled>
      ✓ Complete Sale
    </button>

    <div style="margin-top:10px;font-size:0.74rem;color:var(--muted);text-align:center;" id="saleStatus">
      Add items to begin a sale
    </div>
  </div>

</div>
</form>

<script>
// ── Product data ──────────────────────────────────────────────────────────────
const PRODUCTS = <?= json_encode(array_values($prod_map)) ?>;
const UNITS    = ['pcs','box','pack','kg','g','L','mL','dozen','bottle','can','sachet','roll','bag'];

// build datalist for manual search
const dl = document.createElement('datalist');
dl.id = 'prodList';
PRODUCTS.forEach(p => { const o = document.createElement('option'); o.value = p.name; dl.appendChild(o); });
document.body.appendChild(dl);

let rowCount = 0;

// ── Quick cash preset buttons ─────────────────────────────────────────────────
const presets = [20,50,100,200,500,1000];
const qcEl = document.getElementById('quickCash');
presets.forEach(v => {
    const b = document.createElement('button');
    b.type = 'button';
    b.textContent = 'KSh ' + v;
    b.style.cssText = 'padding:5px 10px;border:1.5px solid var(--border);border-radius:7px;font-size:0.78rem;font-weight:600;cursor:pointer;background:#faf8f5;font-family:inherit;transition:all .15s;';
    b.onmouseover = () => b.style.borderColor = 'var(--accent)';
    b.onmouseout  = () => b.style.borderColor = 'var(--border)';
    b.onclick = () => {
        const grand = parseFloat(document.getElementById('sumGrand').textContent.replace('KSh ','')) || 0;
        // round up to nearest preset
        const needed = Math.ceil(grand / v) * v;
        document.getElementById('cashInput').value = needed;
        updateChange();
    };
    qcEl.appendChild(b);
});

// ── Add row from product button click ─────────────────────────────────────────
function addProductRow(btn) {
    removeEmptyState();
    const id     = btn.dataset.id;
    const name   = btn.dataset.name;
    const sell   = parseFloat(btn.dataset.price)  || 0;
    const buy    = parseFloat(btn.dataset.buy)    || 0;
    const unit   = btn.dataset.unit   || 'pcs';
    const expiry = btn.dataset.expiry || '';

    // if product already in table, just bump qty
    const existing = document.getElementById('pid-ref-' + id);
    if (existing) {
        const rowId = existing.dataset.row;
        const qtyEl = document.getElementById('qty-' + rowId);
        if (qtyEl) { qtyEl.value = parseInt(qtyEl.value || 1) + 1; recalc(rowId); }
        highlightRow(rowId);
        return;
    }
    insertRow(id, name, buy, expiry, sell, 1, unit, 0);
}

// ── Add blank row manually ────────────────────────────────────────────────────
function addEmptyRow() {
    removeEmptyState();
    insertRow(0, '', 0, '', 0, 1, 'pcs', 0);
}

// ── Core row builder ──────────────────────────────────────────────────────────
function insertRow(pid, name, buy, expiry, sell, qty, unit, disc) {
    rowCount++;
    const n    = rowCount;
    const tbody = document.getElementById('txnBody');
    const tr   = document.createElement('tr');
    tr.id = 'row-' + n;

    const uopts = UNITS.map(u => `<option value="${u}" ${u===unit?'selected':''}>${u}</option>`).join('');

    tr.innerHTML = `
      <td style="color:var(--muted);font-weight:700;padding-left:8px;font-size:0.78rem;">${n}</td>

      <td>
        <input class="ti" list="prodList" placeholder="Search product…"
               id="name-${n}" value="${escH(name)}" autocomplete="off"
               oninput="onNameInput(${n},this.value)"
               style="min-width:140px;">
        <input type="hidden" name="rows[${n}][product_id]" id="pid-${n}" value="${pid}">
        ${pid ? `<span id="pid-ref-${pid}" data-row="${n}" style="display:none;"></span>` : ''}
      </td>

      <td>
        <input class="ti" type="number" step="0.01" min="0" placeholder="0.00"
               id="buy-${n}" name="rows[${n}][buy_price]" value="${buy||''}"
               style="width:82px;">
      </td>

      <td>
        <input class="ti" type="date" id="exp-${n}" name="rows[${n}][expiry]"
               value="${expiry}" style="width:110px;">
      </td>

      <td>
        <input class="ti" type="number" step="0.01" min="0" placeholder="0.00"
               id="sell-${n}" name="rows[${n}][sell_price]" value="${sell||''}"
               oninput="recalc(${n})" style="width:78px;">
      </td>

      <td>
        <input class="ti" type="number" step="1" min="1" value="${qty}"
               id="qty-${n}" name="rows[${n}][qty]"
               oninput="recalc(${n})"
               onkeydown="tabLast(event,${n})"
               style="width:50px;">
      </td>

      <td>
        <select class="ti" name="rows[${n}][unit]" id="unit-${n}" style="width:70px;">
          ${uopts}
        </select>
      </td>

      <td>
        <input class="ti" type="number" step="0.01" min="0" value="${disc}"
               id="disc-${n}" name="rows[${n}][discount]"
               oninput="recalc(${n})" style="width:76px;">
      </td>

      <td>
        <span id="lt-${n}"
          style="font-weight:800;font-family:'Bebas Neue',sans-serif;font-size:1rem;color:var(--dark);">
          KSh 0.00
        </span>
      </td>

      <td>
        <button type="button" onclick="delRow(${n},${pid})"
          style="background:#fee2e2;color:#dc2626;border:none;width:26px;height:26px;
                 border-radius:6px;cursor:pointer;font-size:0.82rem;line-height:1;">✕</button>
      </td>`;

    tbody.appendChild(tr);
    recalc(n);
    document.getElementById('name-' + n).focus();
    highlightRow(n);
}

// ── Auto-fill row when product typed in name field ───────────────────────────
function onNameInput(n, val) {
    const prod = PRODUCTS.find(p => p.name.toLowerCase() === val.toLowerCase());
    if (prod) {
        document.getElementById('pid-'  + n).value = prod.id;
        document.getElementById('buy-'  + n).value = prod.buy_price || '';
        document.getElementById('sell-' + n).value = prod.price;
        document.getElementById('exp-'  + n).value = prod.expiry_date || '';
        const unitEl = document.getElementById('unit-' + n);
        if (unitEl && prod.unit) {
            for (let o of unitEl.options) { if (o.value === prod.unit) { o.selected = true; break; } }
        }
    } else {
        document.getElementById('pid-' + n).value = 0;
    }
    recalc(n);
}

// ── Recalculate line total ────────────────────────────────────────────────────
function recalc(n) {
    const sell = parseFloat(document.getElementById('sell-' + n)?.value) || 0;
    const qty  = parseFloat(document.getElementById('qty-'  + n)?.value) || 0;
    const disc = parseFloat(document.getElementById('disc-' + n)?.value) || 0;
    const lt   = Math.max(0, (sell * qty) - disc);
    const el   = document.getElementById('lt-' + n);
    if (el) el.textContent = 'KSh ' + lt.toFixed(2);
    updateSummary();
}

// ── Summary panel ─────────────────────────────────────────────────────────────
function updateSummary() {
    let items = 0, subtotal = 0, totalDisc = 0, grand = 0;
    document.querySelectorAll('#txnBody tr[id^="row-"]').forEach(tr => {
        const id   = tr.id.replace('row-','');
        const sell = parseFloat(document.getElementById('sell-' + id)?.value) || 0;
        const qty  = parseFloat(document.getElementById('qty-'  + id)?.value) || 0;
        const disc = parseFloat(document.getElementById('disc-' + id)?.value) || 0;
        if (qty > 0 && sell > 0) {
            items++;
            subtotal  += sell * qty;
            totalDisc += disc;
            grand     += Math.max(0, (sell * qty) - disc);
        }
    });

    document.getElementById('sumItems').textContent    = items;
    document.getElementById('sumSubtotal').textContent = 'KSh ' + subtotal.toFixed(2);
    document.getElementById('sumDiscount').textContent = '-KSh ' + totalDisc.toFixed(2);
    document.getElementById('sumGrand').textContent    = 'KSh ' + grand.toFixed(2);

    const btn = document.getElementById('submitBtn');
    btn.disabled = items === 0;
    btn.style.opacity = items > 0 ? '1' : '0.5';

    document.getElementById('saleStatus').textContent = items > 0
        ? `${items} item${items>1?'s':''} · Grand total KSh ${grand.toFixed(2)}`
        : 'Add items to begin a sale';

    updateChange();
    updatePaymentAmounts();
}

// ── Cash change ───────────────────────────────────────────────────────────────
function updateChange() {
    const grand  = parseFloat(document.getElementById('sumGrand').textContent.replace('KSh ','')) || 0;
    const cash   = parseFloat(document.getElementById('cashInput')?.value) || 0;
    const change = Math.max(0, cash - grand);
    const el = document.getElementById('changeDisplay');
    if (el) el.textContent = 'KSh ' + change.toFixed(2);
}

function toggleCash() {
    const method = document.getElementById('payMethod').value;
    document.getElementById('cashSection').style.display  = method === 'cash'  ? 'block' : 'none';
    document.getElementById('mpesaSection').style.display = method === 'mpesa' ? 'block' : 'none';
    document.getElementById('cardSection').style.display  = method === 'card'  ? 'block' : 'none';
    document.getElementById('gcashSection').style.display = method === 'gcash' ? 'block' : 'none';
    updatePaymentAmounts();
}

function updatePaymentAmounts() {
    const grand = parseFloat(document.getElementById('sumGrand').textContent.replace('KSh ','')) || 0;
    const fmt = 'KSh ' + grand.toFixed(2);
    const ma = document.getElementById('mpesaAmount');
    const ca = document.getElementById('cardAmount');
    const ga = document.getElementById('gcashAmount');
    if (ma) ma.textContent = fmt;
    if (ca) ca.textContent = fmt;
    if (ga) ga.textContent = fmt;
}

function validateMpesa() {
    const code = document.getElementById('mpesaCode').value.trim();
    const st   = document.getElementById('mpesaStatus');
    if (code.length === 0) {
        st.textContent = '📩 Enter the code from the M-Pesa SMS confirmation';
        st.style.color = '#555';
    } else if (code.length < 8) {
        st.textContent = '⚠️ Code looks too short — usually 10 characters';
        st.style.color = '#d97706';
    } else {
        st.textContent = '✅ Code looks good!';
        st.style.color = '#059669';
    }
}

// ── Row helpers ───────────────────────────────────────────────────────────────
function delRow(n, pid) {
    const r = document.getElementById('row-' + n);
    if (r) r.remove();
    if (pid) { const ref = document.getElementById('pid-ref-' + pid); if(ref) ref.remove(); }
    if (!document.querySelectorAll('#txnBody tr[id^="row-"]').length) showEmptyState();
    updateSummary();
}

function clearAll() {
    document.getElementById('txnBody').innerHTML = '';
    rowCount = 0;
    showEmptyState();
    updateSummary();
}

function showEmptyState() {
    const tbody = document.getElementById('txnBody');
    if (!document.getElementById('emptyRow')) {
        tbody.innerHTML = `<tr id="emptyRow"><td colspan="10" style="text-align:center;padding:28px;color:var(--muted);font-size:0.85rem;">Click a product above or press <strong>+ Add Row</strong> to start</td></tr>`;
    }
}

function removeEmptyState() {
    const er = document.getElementById('emptyRow');
    if (er) er.remove();
}

function highlightRow(n) {
    const tr = document.getElementById('row-' + n);
    if (!tr) return;
    tr.style.background = '#fff8f4';
    setTimeout(() => { tr.style.background = ''; }, 600);
}

function tabLast(e, n) {
    if (e.key !== 'Tab') return;
    const rows = document.querySelectorAll('#txnBody tr[id^="row-"]');
    if (rows.length && rows[rows.length-1].id === 'row-' + n) {
        e.preventDefault();
        addEmptyRow();
    }
}

// ── Product search & filter ───────────────────────────────────────────────────
function filterProducts(q) {
    q = q.toLowerCase();
    document.querySelectorAll('.prod-btn').forEach(btn => {
        const match = btn.dataset.name.toLowerCase().includes(q) ||
                      btn.dataset.cat.toLowerCase().includes(q);
        btn.style.display = match ? '' : 'none';
    });
}

function filterCat(cat, el) {
    document.querySelectorAll('.cat-tab').forEach(t => t.classList.remove('active'));
    el.classList.add('active');
    document.querySelectorAll('.prod-btn').forEach(btn => {
        btn.style.display = (cat === 'all' || btn.dataset.cat === cat) ? '' : 'none';
    });
    document.getElementById('prodSearch').value = '';
}

// ── Utils ─────────────────────────────────────────────────────────────────────
function escH(s) { return String(s).replace(/&/g,'&amp;').replace(/"/g,'&quot;').replace(/</g,'&lt;'); }

// ── Init ──────────────────────────────────────────────────────────────────────
updateSummary();
</script>

<?php require_once 'footer.php'; ?>