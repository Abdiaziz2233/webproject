<?php require_once 'header.php'; ?>

<!-- HERO -->
<section style="background:var(--dark);border-radius:20px;padding:72px 56px;margin-bottom:60px;position:relative;overflow:hidden;">
    <div style="position:absolute;right:-60px;top:-60px;width:360px;height:360px;background:var(--accent);border-radius:50%;opacity:0.07;"></div>
    <div style="position:relative;max-width:620px;">
        <h1 class="page-title" style="color:#fff;margin-bottom:20px;">About <span style="color:var(--accent);">FRESHBITES</span></h1>
        <p style="color:#bbb;font-size:1rem;line-height:1.8;margin-bottom:24px;">
            QuickMart was founded with a simple belief: everyone deserves access to quality everyday products without the hassle. We've been serving our community since 2020, offering fresh groceries, snacks, beverages and household essentials around the clock.
        </p>
        <a href="products.php" class="btn btn-primary" style="font-size:1rem;padding:13px 28px;">Shop Now →</a>
    </div>
</section>

<!-- VALUES -->
<section style="margin-bottom:60px;">
    <h2 class="page-title" style="margin-bottom:32px;">Our <span style="color:var(--accent);">Values</span></h2>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(250px,1fr));gap:20px;">
        <?php
        $values = [
            ['🤝','Community First','We exist to serve our neighbors. Every product, price and decision is made with our community in mind.','#dbeafe'],
            ['🌱','Sustainability','We source responsibly and reduce waste wherever possible, keeping our footprint small.','#d1fae5'],
            ['⚡','Speed & Convenience','Open 24/7 with fast checkout — because your time matters more than anything.','#fef9c3'],
            ['💯','Quality Always','Every product on our shelves is handpicked for quality. We never compromise on what we offer.','#fce7f3'],
        ];
        foreach ($values as [$icon,$title,$desc,$bg]):
        ?>
        <div style="background:<?= $bg ?>;border-radius:16px;padding:28px;">
            <div style="font-size:2.2rem;margin-bottom:14px;"><?= $icon ?></div>
            <h3 style="font-family:'Bebas Neue',sans-serif;font-size:1.3rem;letter-spacing:0.05em;margin-bottom:10px;"><?= $title ?></h3>
            <p style="font-size:0.88rem;color:#555;line-height:1.7;"><?= $desc ?></p>
        </div>
        <?php endforeach; ?>
    </div>
</section>

<!-- TEAM -->
<section style="margin-bottom:60px;">
    <h2 class="page-title" style="margin-bottom:32px;">Meet the <span style="color:var(--accent);">Team</span></h2>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:20px;">
        <?php
        $team = [
            ['Ali Hadun','Store Manager','🧑‍💼'],
            ['Maryama Salah','Head of Inventory','👩‍💼'],
            ['James Okonkwo','Customer Relations','🧑‍🤝‍🧑'],
            ['Priya Nair','Operations Lead','👩‍🔧'],
        ];
        foreach ($team as [$name,$role,$icon]):
        ?>
        <div class="card" style="padding:28px;text-align:center;">
            <div style="width:72px;height:72px;background:var(--bg);border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:2.2rem;margin:0 auto 16px;">
                <?= $icon ?>
            </div>
            <div style="font-weight:700;font-size:1rem;margin-bottom:4px;"><?= $name ?></div>
            <div style="font-size:0.78rem;color:var(--muted);"><?= $role ?></div>
        </div>
        <?php endforeach; ?>
    </div>
</section>

<!-- MILESTONES -->
<section style="background:var(--dark);border-radius:20px;padding:56px;display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:32px;">
    <?php
    $milestones = [
        ['2020','Founded','Started with 50 products and one small store'],
        ['2022','Expanded','Grew to 500+ products and launched online ordering'],
        ['2024','24/7 Operations','Never closed again — always open for you'],
        ['Today','Still Growing','Serving hundreds of happy customers daily'],
    ];
    foreach ($milestones as [$year,$title,$desc]):
    ?>
    <div style="text-align:center;">
        <div style="font-family:'Bebas Neue',sans-serif;font-size:2rem;color:var(--accent);margin-bottom:4px;"><?= $year ?></div>
        <div style="font-weight:700;color:#fff;margin-bottom:8px;"><?= $title ?></div>
        <div style="font-size:0.78rem;color:#888;line-height:1.6;"><?= $desc ?></div>
    </div>
    <?php endforeach; ?>
</section>

<?php require_once 'footer.php'; ?>