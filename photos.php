<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once 'db.php';

// Ensure upload folder exists
$uploadDir = __DIR__ . '/uploads/products/';
if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

$msg = '';
$msgType = 'success';

// ── HANDLE SINGLE PRODUCT PHOTO UPLOAD ───────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_photo'])) {
    $pid  = (int)($_POST['product_id'] ?? 0);
    $file = $_FILES['photo'] ?? [];

    if (!$pid) { $msg = 'Invalid product.'; $msgType='error'; }
    elseif (empty($file['name']) || $file['error'] !== UPLOAD_ERR_OK) {
        $msg = 'No file uploaded or upload error.'; $msgType='error';
    } else {
        $allowed = ['image/jpeg','image/jpg','image/png','image/webp','image/gif'];
        $mime    = mime_content_type($file['tmp_name']);
        if (!in_array($mime, $allowed)) { $msg='Only JPG, PNG, WEBP or GIF allowed.'; $msgType='error'; }
        elseif ($file['size'] > 5 * 1024 * 1024) { $msg='File too large (max 5MB).'; $msgType='error'; }
        else {
            // get old image
            $s = $pdo->prepare("SELECT image FROM products WHERE id=?");
            $s->execute([$pid]); $oldImg = $s->fetchColumn();

            $ext  = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            if (!$ext) { // derive from mime
                $ext = ['image/jpeg'=>'jpg','image/jpg'=>'jpg','image/png'=>'png',
                        'image/webp'=>'webp','image/gif'=>'gif'][$mime] ?? 'jpg';
            }
            $newName = 'prod_' . $pid . '_' . time() . '.' . $ext;

            if (move_uploaded_file($file['tmp_name'], $uploadDir . $newName)) {
                // remove old
                if ($oldImg && $oldImg !== 'placeholder.png' && file_exists($uploadDir . $oldImg))
                    unlink($uploadDir . $oldImg);
                $pdo->prepare("UPDATE products SET image=? WHERE id=?")->execute([$newName, $pid]);
                $msg = 'Photo updated successfully!'; $msgType='success';
            } else {
                $msg = 'Failed to save file. Check folder permissions.'; $msgType='error';
            }
        }
    }
}

// ── REMOVE PHOTO ─────────────────────────────────────────────────────────────
if (isset($_GET['remove'])) {
    $pid = (int)$_GET['remove'];
    $s   = $pdo->prepare("SELECT image FROM products WHERE id=?");
    $s->execute([$pid]); $img = $s->fetchColumn();
    if ($img && $img !== 'placeholder.png' && file_exists($uploadDir . $img))
        unlink($uploadDir . $img);
    $pdo->prepare("UPDATE products SET image='placeholder.png' WHERE id=?")->execute([$pid]);
    header('Location: photos.php?msg=removed'); exit;
}

// ── LOAD PRODUCTS ─────────────────────────────────────────────────────────────
$search  = trim($_GET['search'] ?? '');
$filterP = trim($_GET['filter'] ?? ''); // 'with' | 'without'

$wsql = ''; $wparams = [];
if ($search) { $wsql = 'WHERE (name LIKE ? OR category LIKE ?)'; $wparams = ["%$search%","%$search%"]; }

$allProducts = $pdo->prepare("SELECT * FROM products $wsql ORDER BY category, name");
$allProducts->execute($wparams);
$allProducts = $allProducts->fetchAll();

// Apply photo filter client-side (we check file_exists)
$withPhoto    = 0;
$withoutPhoto = 0;
foreach ($allProducts as $p) {
    $has = !empty($p['image']) && $p['image'] !== 'placeholder.png' && file_exists($uploadDir . $p['image']);
    $has ? $withPhoto++ : $withoutPhoto++;
}

require_once 'header.php';
?>

<style>
.photos-page { display:flex; flex-direction:column; gap:24px; }

/* Stats */
.photo-stats { display:grid; grid-template-columns:repeat(4,1fr); gap:12px; }
.pstat { background:#fff; border-radius:12px; border:1px solid var(--border);
         padding:16px; text-align:center; }
.pstat-val { font-family:'Bebas Neue',sans-serif; font-size:1.8rem; line-height:1; }
.pstat-lbl { font-size:0.68rem; color:var(--muted); font-weight:700;
             text-transform:uppercase; letter-spacing:.05em; margin-top:3px; }

/* Filter tabs */
.ftabs { display:flex; gap:8px; }
.ftab  { padding:7px 18px; border-radius:20px; font-size:0.82rem; font-weight:600;
         cursor:pointer; border:1.5px solid var(--border); background:#faf8f5;
         color:var(--dark); text-decoration:none; transition:all .15s; }
.ftab:hover  { border-color:var(--accent); color:var(--accent); }
.ftab.active { background:var(--dark); color:#fff; border-color:var(--dark); }
.ftab.green.active { background:var(--accent2); border-color:var(--accent2); }
.ftab.red.active   { background:#dc2626; border-color:#dc2626; }

/* Product photo cards */
.photo-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(230px,1fr)); gap:16px; }
.photo-card {
    background:#fff; border-radius:14px; border:1px solid var(--border);
    overflow:hidden; transition:transform .18s, box-shadow .18s;
}
.photo-card:hover { transform:translateY(-3px); box-shadow:0 10px 28px rgba(0,0,0,.1); }

.photo-img-area {
    height:185px; background:#f5f0e8;
    display:flex; align-items:center; justify-content:center;
    position:relative; overflow:hidden;
}
.photo-img-area img { width:100%; height:100%; object-fit:cover; transition:transform .3s; }
.photo-card:hover .photo-img-area img { transform:scale(1.04); }
.no-photo-icon { font-size:3.5rem; opacity:.5; }
.photo-status-badge {
    position:absolute; top:10px; left:10px;
    font-size:0.68rem; font-weight:700; padding:3px 10px; border-radius:20px;
}
.has-photo  { background:#d1fae5; color:#065f46; }
.no-photo   { background:#fee2e2; color:#dc2626; }

/* Drop overlay on card */
.photo-card.drag-over { border-color:var(--accent); border-style:dashed; border-width:2px; }

.card-body { padding:14px 16px; }
.card-pname { font-weight:700; font-size:0.9rem; margin-bottom:2px;
              white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.card-pcat  { font-size:0.7rem; color:var(--muted); text-transform:uppercase;
              letter-spacing:.06em; margin-bottom:12px; }

/* Upload area inside card */
.card-upload {
    display:flex; flex-direction:column; gap:6px;
}
.upload-btn {
    display:flex; align-items:center; justify-content:center; gap:6px;
    width:100%; padding:9px; border-radius:9px;
    font-size:0.8rem; font-weight:700; cursor:pointer;
    font-family:inherit; transition:all .15s; border:none;
}
.btn-choose { background:var(--accent); color:#fff; }
.btn-choose:hover { opacity:.88; }
.btn-remove { background:#fee2e2; color:#dc2626; font-size:0.75rem; padding:6px; }
.btn-remove:hover { background:#fecaca; }

/* Progress bar */
.upload-progress { height:4px; background:var(--border); border-radius:2px; display:none; margin-top:4px; }
.upload-progress-bar { height:4px; background:var(--accent); border-radius:2px; width:0; transition:width .3s; }

/* Bulk upload section */
.bulk-zone {
    border:2px dashed var(--border); border-radius:14px;
    padding:36px; text-align:center; cursor:pointer;
    background:#faf8f5; transition:all .2s;
}
.bulk-zone.over { border-color:var(--accent); background:#fff8f4; }
.bulk-zone-icon { font-size:2.8rem; margin-bottom:10px; }

/* Search bar */
.search-bar { display:flex; gap:10px; align-items:center; }
.si { flex:1; padding:11px 16px; border:2px solid var(--border); border-radius:10px;
      font-size:0.9rem; font-family:inherit; background:#fff; }
.si:focus { outline:none; border-color:var(--accent); }
</style>

<div class="photos-page">

<!-- ── HEADER ──────────────────────────────────────────────────────────────── -->
<div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;">
  <div>
    <h1 class="page-title" style="margin-bottom:2px;">📷 Product Photos</h1>
    <p style="color:var(--muted);font-size:0.85rem;">Upload real photos for each product — drag & drop supported</p>
  </div>
  <div style="display:flex;gap:10px;">
    <a href="inventory.php" class="btn btn-outline" style="font-size:0.84rem;">📦 Inventory</a>
    <a href="products.php"  class="btn btn-primary" style="font-size:0.84rem;">🛍️ View Store</a>
  </div>
</div>

<!-- ── ALERTS ──────────────────────────────────────────────────────────────── -->
<?php if ($msg): ?>
<div class="alert alert-<?= $msgType === 'success' ? 'success' : 'error' ?>"><?= htmlspecialchars($msg) ?></div>
<?php endif; ?>
<?php if (isset($_GET['msg']) && $_GET['msg'] === 'removed'): ?>
<div class="alert alert-success">🗑️ Photo removed.</div>
<?php endif; ?>

<!-- ── STATS ───────────────────────────────────────────────────────────────── -->
<div class="photo-stats">
  <div class="pstat">
    <div class="pstat-val"><?= count($allProducts) ?></div>
    <div class="pstat-lbl">Total Products</div>
  </div>
  <div class="pstat">
    <div class="pstat-val" style="color:#059669;"><?= $withPhoto ?></div>
    <div class="pstat-lbl">✅ Have Photos</div>
  </div>
  <div class="pstat">
    <div class="pstat-val" style="color:#dc2626;"><?= $withoutPhoto ?></div>
    <div class="pstat-lbl">❌ Need Photos</div>
  </div>
  <div class="pstat">
    <div class="pstat-val" style="color:var(--accent);">
      <?= count($allProducts) > 0 ? round(($withPhoto/count($allProducts))*100) : 0 ?>%
    </div>
    <div class="pstat-lbl">Complete</div>
  </div>
</div>

<!-- ── SEARCH + FILTER ─────────────────────────────────────────────────────── -->
<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
  <form method="GET" class="search-bar" style="flex:1;max-width:360px;">
    <input type="text" name="search" class="si"
           placeholder="🔍 Search products…" value="<?= htmlspecialchars($search) ?>">
    <?php if($search): ?><a href="photos.php" class="btn btn-outline" style="white-space:nowrap;">Clear</a><?php endif; ?>
    <button type="submit" class="btn btn-secondary">Search</button>
  </form>

  <div class="ftabs">
    <a href="photos.php<?= $search ? '?search='.urlencode($search) : '' ?>"
       class="ftab <?= !$filterP ? 'active' : '' ?>">All (<?= count($allProducts) ?>)</a>
    <a href="photos.php?filter=with<?= $search ? '&search='.urlencode($search) : '' ?>"
       class="ftab green <?= $filterP==='with' ? 'active' : '' ?>">✅ With Photo (<?= $withPhoto ?>)</a>
    <a href="photos.php?filter=without<?= $search ? '&search='.urlencode($search) : '' ?>"
       class="ftab red <?= $filterP==='without' ? 'active' : '' ?>">❌ Need Photo (<?= $withoutPhoto ?>)</a>
  </div>
</div>

<!-- ── BULK DRAG & DROP ────────────────────────────────────────────────────── -->
<div class="bulk-zone" id="bulkZone" onclick="document.getElementById('bulkInput').click()">
  <input type="file" id="bulkInput" multiple accept="image/*" style="display:none;" onchange="bulkUpload(this.files)">
  <div class="bulk-zone-icon">📂</div>
  <div style="font-weight:700;font-size:1rem;margin-bottom:4px;">Bulk Upload — Drag multiple photos here</div>
  <div style="font-size:0.8rem;color:var(--muted);">
    Name your files exactly as the product name (e.g. <strong>Coca-Cola 500ml.jpg</strong>)<br>
    They'll be matched and uploaded automatically
  </div>
  <div id="bulkStatus" style="margin-top:12px;font-size:0.82rem;color:var(--accent2);font-weight:600;"></div>
</div>

<!-- ── PRODUCT PHOTO GRID ──────────────────────────────────────────────────── -->
<div class="photo-grid" id="photoGrid">
<?php
$productList = $allProducts;

foreach ($productList as $p):
    $hasPhoto = !empty($p['image']) && $p['image'] !== 'placeholder.png'
                && file_exists($uploadDir . $p['image']);

    // Apply filter
    if ($filterP === 'with'    && !$hasPhoto) continue;
    if ($filterP === 'without' &&  $hasPhoto) continue;

    $icons = ['🥛','🍞','🥤','🍎','🥩','🧃','🍫','🥚','🧀','🍌','🥦','🍗','🧴','🫙','🍜','🛒'];
    $icon  = $icons[crc32($p['name']) % count($icons)];
?>
<div class="photo-card" id="card-<?= $p['id'] ?>"
     ondragover="event.preventDefault();this.classList.add('drag-over')"
     ondragleave="this.classList.remove('drag-over')"
     ondrop="dropOnCard(event,<?= $p['id'] ?>)">

  <!-- Photo area -->
  <div class="photo-img-area" id="imgArea-<?= $p['id'] ?>">
    <?php if ($hasPhoto): ?>
    <img src="uploads/products/<?= htmlspecialchars($p['image']) ?>?t=<?= time() ?>"
         alt="<?= htmlspecialchars($p['name']) ?>" id="img-<?= $p['id'] ?>">
    <span class="photo-status-badge has-photo">✅ Photo</span>
    <?php else: ?>
    <span class="no-photo-icon" id="noIcon-<?= $p['id'] ?>"><?= $icon ?></span>
    <span class="photo-status-badge no-photo" id="badge-<?= $p['id'] ?>">📷 No Photo</span>
    <?php endif; ?>
  </div>

  <!-- Card body -->
  <div class="card-body">
    <div class="card-pname" title="<?= htmlspecialchars($p['name']) ?>"><?= htmlspecialchars($p['name']) ?></div>
    <div class="card-pcat"><?= htmlspecialchars($p['category'] ?: 'Uncategorised') ?></div>

    <div class="card-upload">
      <!-- Hidden file input per product -->
      <input type="file" accept="image/*" id="file-<?= $p['id'] ?>"
             style="display:none;" onchange="uploadPhoto(<?= $p['id'] ?>, this)">

      <button type="button" class="upload-btn btn-choose"
              onclick="document.getElementById('file-<?= $p['id'] ?>').click()">
        📷 <?= $hasPhoto ? 'Change Photo' : 'Upload Photo' ?>
      </button>

      <!-- Progress bar -->
      <div class="upload-progress" id="prog-<?= $p['id'] ?>">
        <div class="upload-progress-bar" id="progbar-<?= $p['id'] ?>"></div>
      </div>

      <?php if ($hasPhoto): ?>
      <a href="photos.php?remove=<?= $p['id'] ?>"
         class="upload-btn btn-remove"
         style="text-align:center;text-decoration:none;"
         onclick="return confirm('Remove photo for \'<?= htmlspecialchars(addslashes($p['name'])) ?>\'?')">
        🗑️ Remove Photo
      </a>
      <?php endif; ?>
    </div>
  </div>

</div>
<?php endforeach; ?>

<?php if (empty($productList)): ?>
<div style="grid-column:1/-1;text-align:center;padding:60px;color:var(--muted);">
  <div style="font-size:3rem;margin-bottom:12px;">🔍</div>
  <p>No products found. <a href="inventory.php" style="color:var(--accent);font-weight:600;">Add products first →</a></p>
</div>
<?php endif; ?>
</div><!-- photo-grid -->

</div><!-- photos-page -->

<script>
// ── AJAX single photo upload ─────────────────────────────────────────────────
function uploadPhoto(pid, input) {
    if (!input.files || !input.files[0]) return;
    const file = input.files[0];
    const fd   = new FormData();
    fd.append('upload_photo', '1');
    fd.append('product_id', pid);
    fd.append('photo', file);

    // Show progress bar
    const prog    = document.getElementById('prog-' + pid);
    const progBar = document.getElementById('progbar-' + pid);
    prog.style.display = 'block';

    const xhr = new XMLHttpRequest();
    xhr.open('POST', 'upload_photo.php', true);

    xhr.upload.onprogress = e => {
        if (e.lengthComputable) progBar.style.width = (e.loaded/e.total*100) + '%';
    };

    xhr.onload = () => {
        prog.style.display = 'none';
        progBar.style.width = '0';

        if (xhr.status === 200) {
            const res = JSON.parse(xhr.responseText);
            if (res.success) {
                // Update preview immediately
                const imgArea = document.getElementById('imgArea-' + pid);
                const noIcon  = document.getElementById('noIcon-' + pid);
                const badge   = document.getElementById('badge-' + pid);
                const card    = document.getElementById('card-' + pid);

                // Replace content
                let img = document.getElementById('img-' + pid);
                if (!img) {
                    img = document.createElement('img');
                    img.id = 'img-' + pid;
                    if (noIcon) noIcon.remove();
                    imgArea.prepend(img);
                }
                img.src = res.url + '?t=' + Date.now();
                img.style.cssText = 'width:100%;height:100%;object-fit:cover;transition:transform .3s;';

                // Update badge
                if (badge) { badge.textContent = '✅ Photo'; badge.className = 'photo-status-badge has-photo'; }

                // Update button text
                const btn = card.querySelector('.btn-choose');
                if (btn) btn.textContent = '📷 Change Photo';

                // Show remove button if not already there
                const upload = card.querySelector('.card-upload');
                if (!card.querySelector('.btn-remove')) {
                    const rm = document.createElement('a');
                    rm.href = 'photos.php?remove=' + pid;
                    rm.className = 'upload-btn btn-remove';
                    rm.style.cssText = 'text-align:center;text-decoration:none;';
                    rm.textContent = '🗑️ Remove Photo';
                    rm.onclick = () => confirm('Remove this photo?');
                    upload.appendChild(rm);
                }

                showToast('✅ Photo uploaded!', 'success');
            } else {
                showToast('❌ ' + res.error, 'error');
            }
        }
    };
    xhr.send(fd);
}

// ── Drag & drop on individual cards ──────────────────────────────────────────
function dropOnCard(e, pid) {
    e.preventDefault();
    document.getElementById('card-' + pid).classList.remove('drag-over');
    const file = e.dataTransfer.files[0];
    if (!file || !file.type.startsWith('image/')) return;

    // Inject into the file input and trigger upload
    const input = document.getElementById('file-' + pid);
    const dt    = new DataTransfer();
    dt.items.add(file);
    input.files = dt.files;
    uploadPhoto(pid, input);
}

// ── Bulk upload drop zone ─────────────────────────────────────────────────────
const bulkZone = document.getElementById('bulkZone');
bulkZone.addEventListener('dragover', e => { e.preventDefault(); bulkZone.classList.add('over'); });
bulkZone.addEventListener('dragleave', () => bulkZone.classList.remove('over'));
bulkZone.addEventListener('drop', e => {
    e.preventDefault();
    bulkZone.classList.remove('over');
    bulkUpload(e.dataTransfer.files);
});

// Product name map for bulk matching
const productMap = <?= json_encode(
    array_column($allProducts, 'id', 'name')
) ?>;

function bulkUpload(files) {
    let matched = 0, unmatched = [];
    const arr   = Array.from(files);
    let done    = 0;

    arr.forEach(file => {
        // strip extension from filename
        const baseName = file.name.replace(/\.[^/.]+$/, '').trim();
        // try exact match first, then case-insensitive
        let pid = productMap[baseName];
        if (!pid) {
            const lower = baseName.toLowerCase();
            for (const [name, id] of Object.entries(productMap)) {
                if (name.toLowerCase() === lower) { pid = id; break; }
            }
        }
        if (pid) {
            matched++;
            const fd = new FormData();
            fd.append('upload_photo', '1');
            fd.append('product_id', pid);
            fd.append('photo', file);
            fetch('upload_photo.php', { method:'POST', body:fd })
                .then(r => r.json())
                .then(res => {
                    if (res.success) {
                        // refresh card image
                        const img = document.getElementById('img-' + pid);
                        if (img) img.src = res.url + '?t=' + Date.now();
                        const badge = document.getElementById('badge-' + pid);
                        if (badge) { badge.textContent = '✅ Photo'; badge.className = 'photo-status-badge has-photo'; }
                    }
                    done++;
                    if (done === arr.length) {
                        document.getElementById('bulkStatus').textContent =
                            `✅ ${matched} matched & uploaded · ${unmatched.length} unmatched: ${unmatched.join(', ') || 'none'}`;
                    }
                });
        } else {
            unmatched.push(file.name);
            done++;
            if (done === arr.length) {
                document.getElementById('bulkStatus').textContent =
                    `✅ ${matched} matched & uploaded · ${unmatched.length} unmatched: ${unmatched.join(', ')}`;
            }
        }
    });

    if (arr.length === 0) return;
    document.getElementById('bulkStatus').textContent = `Uploading ${arr.length} file${arr.length>1?'s':''}…`;
}

// ── Toast notification ────────────────────────────────────────────────────────
function showToast(msg, type='success') {
    let t = document.getElementById('toast');
    if (!t) {
        t = document.createElement('div');
        t.id = 'toast';
        t.style.cssText = 'position:fixed;bottom:28px;right:28px;padding:13px 22px;border-radius:10px;font-weight:700;font-size:0.88rem;z-index:9999;transition:opacity .3s;font-family:inherit;box-shadow:0 6px 24px rgba(0,0,0,.2);';
        document.body.appendChild(t);
    }
    t.textContent = msg;
    t.style.background = type === 'success' ? '#d1fae5' : '#fee2e2';
    t.style.color      = type === 'success' ? '#065f46' : '#dc2626';
    t.style.opacity    = '1';
    clearTimeout(t._timer);
    t._timer = setTimeout(() => t.style.opacity = '0', 3000);
}
</script>

<?php
// ── AJAX response for XHR uploads ────────────────────────────────────────────
// Re-run if called via XHR (check for XMLHttpRequest header)
// We handle by outputting JSON after processing if it's an XHR
if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) || isset($_POST['upload_photo'])) {
    // Already processed above — if we're still here it means headers were sent from require_once
    // The AJAX calls reach here after the HTML — we need to output JSON
    // Actually we need a separate endpoint. Let's add one below.
}
?>

<?php require_once 'footer.php'; ?>