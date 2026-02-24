<?php
require_once 'db.php';
require_once 'header.php';

// Fetch featured products (latest 6)
$stmt = $pdo->query("SELECT * FROM products ORDER BY id DESC LIMIT 6");
$featured = $stmt->fetchAll();

// Stats
$total_products = $pdo->query("SELECT COUNT(*) FROM products")->fetchColumn();
$total_orders   = $pdo->query("SELECT COUNT(*) FROM orders")->fetchColumn();
?>

<!-- HERO -->
<section style="background:var(--dark);border-radius:20px;padding:72px 56px;margin-bottom:60px;position:relative;overflow:hidden;display:flex;align-items:center;gap:48px;">
    <div style="position:absolute;right:-40px;top:-40px;width:400px;height:400px;background:var(--accent);border-radius:50%;opacity:0.08;"></div>
    <div style="position:absolute;right:120px;bottom:-80px;width:260px;height:260px;background:var(--accent2);border-radius:50%;opacity:0.1;"></div>
    <div style="flex:1;position:relative;">
        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:20px;">
            <div style="display:inline-block;background:var(--accent);color:#fff;font-size:0.72rem;font-weight:700;letter-spacing:0.12em;text-transform:uppercase;padding:5px 14px;border-radius:20px;">🍔 Fast Food</div>
            <div style="display:inline-block;background:var(--accent2);color:#fff;font-size:0.72rem;font-weight:700;letter-spacing:0.12em;text-transform:uppercase;padding:5px 14px;border-radius:20px;">🛒 Convenient Store</div>
            <div style="display:inline-block;background:#555;color:#fff;font-size:0.72rem;font-weight:700;letter-spacing:0.12em;text-transform:uppercase;padding:5px 14px;border-radius:20px;">⏰ Open 24/7</div>
        </div>
        <h1 style="font-family:'Bebas Neue',sans-serif;font-size:clamp(3rem,8vw,5.5rem);color:#fff;line-height:1;letter-spacing:0.04em;margin-bottom:20px;">
            Your Everyday<br>
            <span style="color:var(--accent);">Fast Food</span>
            <span style="color:#fff;font-size:clamp(1.5rem,4vw,2.8rem);"> &amp; </span>
            <span style="color:var(--accent2);">Convenient</span><br>Store
        </h1>
        <p style="color:#aaa;max-width:460px;margin-bottom:32px;font-size:1rem;line-height:1.7;">
            Delicious fast food &amp; fresh groceries, snacks, beverages and daily essentials — all under one roof at prices you'll love.
        </p>
        <div style="display:flex;gap:12px;flex-wrap:wrap;">
            <a href="products.php" class="btn btn-primary" style="font-size:1rem;padding:14px 28px;">Shop Now &rarr;</a>
            <a href="about.php"    class="btn btn-outline"  style="font-size:1rem;padding:14px 28px;color:#fff;border-color:#555;">Learn More</a>
        </div>

        <!-- SOCIAL LINKS -->
        <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:24px;align-items:center;">
            <span style="font-size:0.72rem;color:#888;font-weight:700;text-transform:uppercase;letter-spacing:.08em;">Follow Us:</span>
            <a href="https://facebook.com/QuickMartKenya" target="_blank"
               style="display:flex;align-items:center;justify-content:center;width:38px;height:38px;
                      border-radius:50%;background:rgba(255,255,255,0.1);color:#fff;
                      text-decoration:none;font-size:1.1rem;transition:all .2s;border:1.5px solid rgba(255,255,255,0.15);"
               onmouseover="this.style.background='#1877f2';this.style.borderColor='#1877f2'"
               onmouseout="this.style.background='rgba(255,255,255,0.1)';this.style.borderColor='rgba(255,255,255,0.15)'">
               <svg width="18" height="18" fill="currentColor" viewBox="0 0 24 24"><path d="M24 12.073C24 5.405 18.627 0 12 0S0 5.405 0 12.073C0 18.1 4.388 23.094 10.125 24v-8.437H7.078v-3.49h3.047V9.41c0-3.025 1.792-4.697 4.533-4.697 1.312 0 2.686.235 2.686.235v2.97h-1.513c-1.491 0-1.956.93-1.956 1.874v2.25h3.328l-.532 3.49h-2.796V24C19.612 23.094 24 18.1 24 12.073z"/></svg>
            </a>
            <a href="https://instagram.com/quickmart_kenya" target="_blank"
               style="display:flex;align-items:center;justify-content:center;width:38px;height:38px;
                      border-radius:50%;background:rgba(255,255,255,0.1);color:#fff;
                      text-decoration:none;font-size:1.1rem;transition:all .2s;border:1.5px solid rgba(255,255,255,0.15);"
               onmouseover="this.style.background='#e1306c';this.style.borderColor='#e1306c'"
               onmouseout="this.style.background='rgba(255,255,255,0.1)';this.style.borderColor='rgba(255,255,255,0.15)'">
               <svg width="18" height="18" fill="currentColor" viewBox="0 0 24 24"><path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zm0-2.163c-3.259 0-3.667.014-4.947.072-4.358.2-6.78 2.618-6.98 6.98-.059 1.281-.073 1.689-.073 4.948 0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98 1.281.058 1.689.072 4.948.072 3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98-1.281-.059-1.69-.073-4.949-.073zm0 5.838c-3.403 0-6.162 2.759-6.162 6.162s2.759 6.163 6.162 6.163 6.162-2.759 6.162-6.163c0-3.403-2.759-6.162-6.162-6.162zm0 10.162c-2.209 0-4-1.79-4-4 0-2.209 1.791-4 4-4s4 1.791 4 4c0 2.21-1.791 4-4 4zm6.406-11.845c-.796 0-1.441.645-1.441 1.44s.645 1.44 1.441 1.44c.795 0 1.439-.645 1.439-1.44s-.644-1.44-1.439-1.44z"/></svg>
            </a>
            <a href="https://tiktok.com/@quickmart_kenya" target="_blank"
               style="display:flex;align-items:center;justify-content:center;width:38px;height:38px;
                      border-radius:50%;background:rgba(255,255,255,0.1);color:#fff;
                      text-decoration:none;transition:all .2s;border:1.5px solid rgba(255,255,255,0.15);"
               onmouseover="this.style.background='#000';this.style.borderColor='#69c9d0'"
               onmouseout="this.style.background='rgba(255,255,255,0.1)';this.style.borderColor='rgba(255,255,255,0.15)'">
               <svg width="18" height="18" fill="currentColor" viewBox="0 0 24 24"><path d="M19.59 6.69a4.83 4.83 0 01-3.77-4.25V2h-3.45v13.67a2.89 2.89 0 01-2.88 2.5 2.89 2.89 0 01-2.89-2.89 2.89 2.89 0 012.89-2.89c.28 0 .54.04.79.1V9.01a6.33 6.33 0 00-.79-.05 6.34 6.34 0 00-6.34 6.34 6.34 6.34 0 006.34 6.34 6.34 6.34 0 006.33-6.34V8.69a8.18 8.18 0 004.78 1.52V6.75a4.85 4.85 0 01-1.01-.06z"/></svg>
            </a>
            <a href="https://twitter.com/QuickMartKenya" target="_blank"
               style="display:flex;align-items:center;justify-content:center;width:38px;height:38px;
                      border-radius:50%;background:rgba(255,255,255,0.1);color:#fff;
                      text-decoration:none;transition:all .2s;border:1.5px solid rgba(255,255,255,0.15);"
               onmouseover="this.style.background='#000';this.style.borderColor='#fff'"
               onmouseout="this.style.background='rgba(255,255,255,0.1)';this.style.borderColor='rgba(255,255,255,0.15)'">
               <svg width="18" height="18" fill="currentColor" viewBox="0 0 24 24"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-4.714-6.231-5.401 6.231H2.748l7.73-8.835L1.254 2.25H8.08l4.253 5.622zm-1.161 17.52h1.833L7.084 4.126H5.117z"/></svg>
            </a>
            <a href="https://wa.me/254722337524" target="_blank"
               style="display:flex;align-items:center;justify-content:center;width:38px;height:38px;
                      border-radius:50%;background:rgba(255,255,255,0.1);color:#fff;
                      text-decoration:none;transition:all .2s;border:1.5px solid rgba(255,255,255,0.15);"
               onmouseover="this.style.background='#25d366';this.style.borderColor='#25d366'"
               onmouseout="this.style.background='rgba(255,255,255,0.1)';this.style.borderColor='rgba(255,255,255,0.15)'">
               <svg width="18" height="18" fill="currentColor" viewBox="0 0 24 24"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/></svg>
            </a>
        </div>
    </div>
    <div style="flex-shrink:0;display:flex;flex-direction:column;gap:16px;">
        <div style="background:rgba(255,255,255,0.06);border:1px solid rgba(255,255,255,0.1);border-radius:14px;padding:24px 32px;text-align:center;">
            <div style="font-family:'Bebas Neue',sans-serif;font-size:2.4rem;color:var(--accent);"><?= $total_products ?>+</div>
            <div style="font-size:0.78rem;color:#aaa;text-transform:uppercase;letter-spacing:0.08em;">Products</div>
        </div>
        <div style="background:rgba(255,255,255,0.06);border:1px solid rgba(255,255,255,0.1);border-radius:14px;padding:24px 32px;text-align:center;">
            <div style="font-family:'Bebas Neue',sans-serif;font-size:2.4rem;color:var(--accent2);"><?= $total_orders ?>+</div>
            <div style="font-size:0.78rem;color:#aaa;text-transform:uppercase;letter-spacing:0.08em;">Orders</div>
        </div>
    </div>
</section>

<!-- CATEGORIES -->
<section style="margin-bottom:60px;">
    <h2 class="page-title" style="margin-bottom:28px;">Shop by <span style="color:var(--accent);">Category</span></h2>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:16px;">
        <?php
        $cats = [
            ['Beverages','🥤','#dbeafe'],
            ['Snacks','🍟','#fef9c3'],
            ['Bakery','🍞','#fce7f3'],
            ['Food','🍜','#d1fae5'],
            ['Confectionery','🍫','#ede9fe'],
            ['Dairy','🥛','#f0fdf4'],
        ];
        foreach ($cats as [$name,$icon,$bg]):
        ?>
        <a href="products.php?category=<?= urlencode($name) ?>" style="background:<?= $bg ?>;border-radius:12px;padding:24px 16px;text-align:center;text-decoration:none;color:var(--dark);transition:transform 0.18s;display:block;" onmouseover="this.style.transform='translateY(-4px)'" onmouseout="this.style.transform=''">
            <div style="font-size:2rem;margin-bottom:8px;"><?= $icon ?></div>
            <div style="font-size:0.82rem;font-weight:600;"><?= $name ?></div>
        </a>
        <?php endforeach; ?>
    </div>
</section>

<!-- FEATURED PRODUCTS -->
<section>
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:28px;">
        <h2 class="page-title">Featured <span style="color:var(--accent);">Products</span></h2>
        <a href="products.php" class="btn btn-outline">View All &rarr;</a>
    </div>

    <?php if (empty($featured)): ?>
    <div class="alert alert-info">No products yet. <a href="inventory.php">Add some products</a> to get started.</div>
    <?php else: ?>
    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:20px;">
        <?php foreach ($featured as $p): ?>
        <div class="card" style="transition:transform 0.18s,box-shadow 0.18s;" onmouseover="this.style.transform='translateY(-4px)';this.style.boxShadow='0 12px 32px rgba(0,0,0,0.1)'" onmouseout="this.style.transform='';this.style.boxShadow=''">
            <?php
            $hasImg2 = !empty($p['image']) && $p['image'] !== 'placeholder.png'
                       && file_exists(__DIR__.'/uploads/products/'.$p['image']);
            $icons2  = ['🥛','🍞','🥤','🍎','🥩','🧃','🍫','🥚','🧀','🍌','🥦','🍗','🧴','🫙','🍜','🛒'];
            $icon2   = $icons2[crc32($p['name']) % count($icons2)];
            ?>
            <div style="background:#f5f0e8;height:160px;display:flex;align-items:center;justify-content:center;font-size:3.5rem;overflow:hidden;border-radius:12px 12px 0 0;position:relative;">
                <?php if($hasImg2):?>
                <img src="uploads/products/<?=htmlspecialchars($p['image'])?>" alt="<?=htmlspecialchars($p['name'])?>"
                     style="width:100%;height:100%;object-fit:cover;">
                <?php else:?><?=$icon2?><?php endif;?>
            </div>
            <div style="padding:16px;">
                <div style="font-size:0.7rem;font-weight:600;text-transform:uppercase;letter-spacing:0.08em;color:var(--muted);margin-bottom:4px;"><?= htmlspecialchars($p['category']) ?></div>
                <div style="font-weight:600;margin-bottom:6px;font-size:0.95rem;"><?= htmlspecialchars($p['name']) ?></div>
                <div style="display:flex;align-items:center;justify-content:space-between;margin-top:12px;">
                    <span style="font-family:'Bebas Neue',sans-serif;font-size:1.4rem;color:var(--accent);">₱<?= number_format($p['price'],2) ?></span>
                    <form method="POST" action="cart.php">
                        <input type="hidden" name="product_id" value="<?= $p['id'] ?>">
                        <input type="hidden" name="quantity" value="1">
                        <button type="submit" name="add_to_cart" class="btn btn-primary" style="padding:7px 14px;font-size:0.78rem;">+ Cart</button>
                    </form>
                </div>
                <?php if ($p['stock'] <= 5 && $p['stock'] > 0): ?>
                <div style="font-size:0.7rem;color:#b45309;margin-top:6px;">⚠️ Only <?= $p['stock'] ?> left</div>
                <?php elseif ($p['stock'] == 0): ?>
                <div style="font-size:0.7rem;color:#dc2626;margin-top:6px;">❌ Out of stock</div>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</section>

<!-- WHY US -->
<section style="margin-top:72px;background:var(--dark);border-radius:20px;padding:56px;display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:32px;">
    <?php
    $perks = [
        ['🍔','Fast Food Ready','Hot burgers, chicken, pizza and more — made fresh daily.'],
        ['🕐','Open 24/7','We never close. Shop anytime, day or night.'],
        ['💰','Best Prices','Competitive prices on food and daily essentials.'],
        ['✅','Fresh Always','Daily restocking guarantees freshness every time.'],
    ];
    foreach ($perks as [$icon,$title,$desc]):
    ?>
    <div style="text-align:center;">
        <div style="font-size:2.2rem;margin-bottom:12px;"><?= $icon ?></div>
        <div style="font-family:'Bebas Neue',sans-serif;font-size:1.3rem;color:#fff;margin-bottom:8px;letter-spacing:0.05em;"><?= $title ?></div>
        <div style="font-size:0.82rem;color:#888;line-height:1.6;"><?= $desc ?></div>
    </div>
    <?php endforeach; ?>
</section>

<?php require_once 'footer.php'; ?>