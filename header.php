<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Include db only if $pdo not already defined
if (!isset($pdo)) {
    require_once __DIR__ . '/db.php';
}

$current_page = basename($_SERVER['PHP_SELF']);

// Cart count — supports both ['qty'] and ['quantity'] keys
$cart_count = 0;
if (isset($_SESSION['cart'])) {
    foreach ($_SESSION['cart'] as $item) {
        if (is_array($item)) {
            $cart_count += (int)($item['qty'] ?? $item['quantity'] ?? 0);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>QuickMart – Convenient Store</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        :root {
            --bg: #f5f0e8;
            --surface: #ffffff;
            --dark: #1a1a1a;
            --accent: #e85d26;
            --accent2: #2d6a4f;
            --muted: #888;
            --border: #e0d8cc;
            --radius: 12px;
            --nav-h: 68px;
        }

        body {
            background: var(--bg);
            color: var(--dark);
            font-family: 'DM Sans', sans-serif;
            font-size: 15px;
            line-height: 1.6;
            min-height: 100vh;
        }

        /* NAV */
        nav {
            position: sticky;
            top: 0;
            z-index: 1000;
            background: var(--dark);
            height: var(--nav-h);
            display: flex;
            align-items: center;
            padding: 0 32px;
            gap: 32px;
        }

        .nav-logo {
            font-family: 'Bebas Neue', sans-serif;
            font-size: 1.8rem;
            color: var(--accent);
            letter-spacing: 0.05em;
            text-decoration: none;
            flex-shrink: 0;
        }

        .nav-links {
            display: flex;
            gap: 4px;
            flex: 1;
        }

        .nav-links a {
            color: #ccc;
            text-decoration: none;
            font-size: 0.85rem;
            font-weight: 500;
            padding: 7px 14px;
            border-radius: 6px;
            transition: background 0.18s, color 0.18s;
        }

        .nav-links a:hover,
        .nav-links a.active {
            background: rgba(255,255,255,0.1);
            color: #fff;
        }

        .nav-links a.active { color: var(--accent); }

        .nav-right {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-left: auto;
        }

        .cart-btn {
            position: relative;
            display: flex;
            align-items: center;
            gap: 7px;
            background: var(--accent);
            color: #fff;
            text-decoration: none;
            padding: 8px 16px;
            border-radius: 8px;
            font-size: 0.85rem;
            font-weight: 600;
            transition: opacity 0.18s;
        }
        .cart-btn:hover { opacity: 0.88; }
        .cart-count {
            background: #fff;
            color: var(--accent);
            border-radius: 50%;
            width: 20px;
            height: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.72rem;
            font-weight: 700;
        }

        .nav-user {
            font-size: 0.82rem;
            color: #aaa;
        }

        .btn-nav {
            background: transparent;
            border: 1px solid #555;
            color: #ccc;
            padding: 7px 14px;
            border-radius: 7px;
            font-size: 0.82rem;
            cursor: pointer;
            text-decoration: none;
            transition: all 0.18s;
        }
        .btn-nav:hover { border-color: #fff; color: #fff; }

        /* MAIN CONTENT WRAPPER */
        main {
            max-width: 1200px;
            margin: 0 auto;
            padding: 40px 24px 80px;
        }

        /* SHARED COMPONENTS */
        .page-title {
            font-family: 'Bebas Neue', sans-serif;
            font-size: clamp(2.4rem, 6vw, 4rem);
            letter-spacing: 0.04em;
            line-height: 1;
            margin-bottom: 8px;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 10px 22px;
            border-radius: 8px;
            font-size: 0.88rem;
            font-weight: 600;
            cursor: pointer;
            border: none;
            text-decoration: none;
            transition: all 0.18s;
        }
        .btn-primary { background: var(--accent); color: #fff; }
        .btn-primary:hover { background: #c94d1a; }
        .btn-secondary { background: var(--dark); color: #fff; }
        .btn-secondary:hover { background: #333; }
        .btn-outline { background: transparent; border: 1.5px solid var(--dark); color: var(--dark); }
        .btn-outline:hover { background: var(--dark); color: #fff; }
        .btn-green { background: var(--accent2); color: #fff; }
        .btn-green:hover { background: #235740; }

        .card {
            background: var(--surface);
            border-radius: var(--radius);
            border: 1px solid var(--border);
            overflow: hidden;
        }

        .alert {
            padding: 12px 16px;
            border-radius: 8px;
            font-size: 0.88rem;
            margin-bottom: 20px;
            font-weight: 500;
        }
        .alert-success { background: #d1fae5; color: #065f46; border: 1px solid #6ee7b7; }
        .alert-error   { background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; }
        .alert-info    { background: #dbeafe; color: #1e40af; border: 1px solid #93c5fd; }

        /* FORMS */
        .form-group { margin-bottom: 18px; }
        .form-label { display: block; font-size: 0.82rem; font-weight: 600; margin-bottom: 6px; color: #444; text-transform: uppercase; letter-spacing: 0.05em; }
        .form-control {
            width: 100%;
            padding: 10px 14px;
            border: 1.5px solid var(--border);
            border-radius: 8px;
            font-size: 0.92rem;
            font-family: inherit;
            background: #faf8f5;
            color: var(--dark);
            transition: border-color 0.18s;
        }
        .form-control:focus { outline: none; border-color: var(--accent); background: #fff; }

        /* TABLE */
        table { width: 100%; border-collapse: collapse; }
        th { background: var(--dark); color: #fff; padding: 12px 16px; text-align: left; font-size: 0.78rem; text-transform: uppercase; letter-spacing: 0.07em; }
        td { padding: 12px 16px; border-bottom: 1px solid var(--border); font-size: 0.9rem; }
        tr:last-child td { border-bottom: none; }
        tr:hover td { background: #faf8f5; }

        /* BADGE */
        .badge {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 20px;
            font-size: 0.72rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }
        .badge-green  { background: #d1fae5; color: #065f46; }
        .badge-red    { background: #fee2e2; color: #991b1b; }
        .badge-yellow { background: #fef9c3; color: #713f12; }
        .badge-gray   { background: #f3f4f6; color: #374151; }
    </style>
</head>
<body>

<nav>
    <a href="index.php" class="nav-logo">CrispNest </a>

    <div class="nav-links">
        <a href="index.php"     class="<?= $current_page === 'index.php'    ? 'active' : '' ?>">Home</a>
        <a href="products.php"  class="<?= $current_page === 'products.php' ? 'active' : '' ?>">Products</a>
        <a href="about.php"     class="<?= $current_page === 'about.php'    ? 'active' : '' ?>">About</a>
        <a href="contact.php"   class="<?= $current_page === 'contact.php'  ? 'active' : '' ?>">Contact</a>
        <a href="inventory.php" class="<?= $current_page === 'inventory.php'? 'active' : '' ?>">📦 Inventory</a>
        <a href="photos.php"    class="<?= $current_page === 'photos.php'    ? 'active' : '' ?>">📷 Photos</a>
        <a href="pos.php"       class="<?= $current_page === 'pos.php'      ? 'active' : '' ?>">🖥️ POS</a>
    </div>

    <div class="nav-right">
        <a href="cart.php" class="cart-btn">
            🛒 Cart
            <?php if ($cart_count > 0): ?>
            <span class="cart-count"><?= $cart_count ?></span>
            <?php endif; ?>
        </a>

        <?php if (isset($_SESSION['user_id'])): ?>
            <span class="nav-user">Hi, <?= htmlspecialchars($_SESSION['name'] ?? $_SESSION['user_name'] ?? 'User') ?></span>
            <a href="logout.php" class="btn-nav">Logout</a>
        <?php else: ?>
            <a href="login.php"    class="btn-nav">Login</a>
            <a href="register.php" class="btn-nav">Register</a>
        <?php endif; ?>
    </div>
</nav>

<main>