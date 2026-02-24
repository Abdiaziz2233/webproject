<?php
if (session_status() === PHP_SESSION_NONE) session_start();

require_once 'db.php';
// Initialize cart
if (!isset($_SESSION['cart'])) $_SESSION['cart'] = [];

// ADD TO CART
if (isset($_POST['add_to_cart'])) {
    if (!isset($_SESSION['user_id'])) {
        header('Location: login.php');
        exit;
    }
    $pid = (int)$_POST['product_id'];
    $qty = max(1, (int)$_POST['quantity']);

    // Check stock
    $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ?");
    $stmt->execute([$pid]);
    $product = $stmt->fetch();

    $redirect = $_POST['redirect'] ?? 'products.php';

    if (!$product || $product['stock'] == 0) {
        header("Location: $redirect?msg=outofstock");
        exit;
    }

    if (isset($_SESSION['cart'][$pid])) {
        $_SESSION['cart'][$pid]['quantity'] += $qty;
    } else {
        $_SESSION['cart'][$pid] = [
            'product_id' => $pid,
            'name'       => $product['name'],
            'price'      => $product['price'],
            'quantity'   => $qty,
        ];
    }
    header("Location: $redirect?msg=added");
    exit;
}

// UPDATE QUANTITY
if (isset($_POST['update_cart'])) {
    foreach ($_POST['quantities'] as $pid => $qty) {
        $qty = (int)$qty;
        if ($qty <= 0) {
            unset($_SESSION['cart'][$pid]);
        } else {
            $_SESSION['cart'][$pid]['quantity'] = $qty;
        }
    }
    header('Location: cart.php?msg=updated');
    exit;
}

// REMOVE ITEM
if (isset($_GET['remove'])) {
    $pid = (int)$_GET['remove'];
    unset($_SESSION['cart'][$pid]);
    header('Location: cart.php');
    exit;
}

// CLEAR CART
if (isset($_GET['clear'])) {
    $_SESSION['cart'] = [];
    header('Location: cart.php');
    exit;
}

require_once 'header.php';

$cart  = $_SESSION['cart'];
$total = array_sum(array_map(fn($i) => $i['price'] * $i['quantity'], $cart));
$msg   = $_GET['msg'] ?? '';
?>

<h1 class="page-title" style="margin-bottom:32px;">Shopping <span style="color:var(--accent);">Cart</span></h1>

<?php if ($msg === 'updated'): ?>
<div class="alert alert-success">Cart updated!</div>
<?php endif; ?>

<?php if (empty($cart)): ?>
<div style="text-align:center;padding:80px 20px;">
    <div style="font-size:4rem;margin-bottom:20px;">🛒</div>
    <h2 style="font-family:'Bebas Neue',sans-serif;font-size:2rem;margin-bottom:12px;">Your Cart is Empty</h2>
    <p style="color:var(--muted);margin-bottom:28px;">Looks like you haven't added anything yet.</p>
    <a href="products.php" class="btn btn-primary">Browse Products</a>
</div>

<?php else: ?>

<div style="display:grid;grid-template-columns:1fr 320px;gap:28px;align-items:start;">
    <!-- Cart Items -->
    <div>
        <form method="POST">
            <div class="card" style="overflow:visible;">
                <div style="padding:0;">
                    <table>
                        <thead>
                            <tr>
                                <th>Product</th>
                                <th>Price</th>
                                <th>Qty</th>
                                <th>Subtotal</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($cart as $pid => $item): ?>
                            <tr>
                                <td>
                                    <div style="font-weight:600;"><?= htmlspecialchars($item['name']) ?></div>
                                </td>
                                <td>$<?= number_format($item['price'], 2) ?></td>
                                <td>
                                    <input type="number" name="quantities[<?= $pid ?>]" value="<?= $item['quantity'] ?>" min="0" max="99" style="width:64px;padding:6px;border:1.5px solid var(--border);border-radius:6px;font-size:0.9rem;text-align:center;">
                                </td>
                                <td style="font-weight:600;color:var(--accent);">$<?= number_format($item['price'] * $item['quantity'], 2) ?></td>
                                <td>
                                    <a href="cart.php?remove=<?= $pid ?>" style="color:#dc2626;font-size:1.1rem;text-decoration:none;" title="Remove">✕</a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div style="padding:16px;border-top:1px solid var(--border);display:flex;gap:12px;">
                    <button type="submit" name="update_cart" class="btn btn-outline">Update Cart</button>
                    <a href="cart.php?clear=1" class="btn" style="background:#fee2e2;color:#dc2626;">Clear Cart</a>
                </div>
            </div>
        </form>
    </div>

    <!-- Order Summary -->
    <div class="card" style="padding:28px;position:sticky;top:calc(var(--nav-h) + 16px);">
        <h3 style="font-family:'Bebas Neue',sans-serif;font-size:1.4rem;letter-spacing:0.05em;margin-bottom:20px;">Order Summary</h3>
        <div style="display:flex;flex-direction:column;gap:12px;margin-bottom:20px;">
            <?php foreach ($cart as $item): ?>
            <div style="display:flex;justify-content:space-between;font-size:0.88rem;">
                <span style="color:var(--muted);"><?= htmlspecialchars($item['name']) ?> ×<?= $item['quantity'] ?></span>
                <span>$<?= number_format($item['price'] * $item['quantity'], 2) ?></span>
            </div>
            <?php endforeach; ?>
        </div>
        <div style="border-top:1px solid var(--border);padding-top:16px;margin-bottom:20px;">
            <div style="display:flex;justify-content:space-between;font-size:0.88rem;margin-bottom:8px;">
                <span style="color:var(--muted);">Subtotal</span>
                <span>$<?= number_format($total, 2) ?></span>
            </div>
            <div style="display:flex;justify-content:space-between;font-size:0.88rem;margin-bottom:8px;">
                <span style="color:var(--muted);">Tax (0%)</span>
                <span>$0.00</span>
            </div>
            <div style="display:flex;justify-content:space-between;font-weight:700;font-size:1.1rem;margin-top:12px;">
                <span>Total</span>
                <span style="color:var(--accent);font-family:'Bebas Neue',sans-serif;font-size:1.6rem;">$<?= number_format($total, 2) ?></span>
            </div>
        </div>

        <?php if (isset($_SESSION['user_id'])): ?>
        <a href="checkout.php" class="btn btn-primary" style="width:100%;justify-content:center;padding:14px;font-size:1rem;">Proceed to Checkout →</a>
        <?php else: ?>
        <a href="login.php" class="btn btn-primary" style="width:100%;justify-content:center;padding:14px;font-size:1rem;">Login to Checkout</a>
        <?php endif; ?>

        <a href="products.php" style="display:block;text-align:center;margin-top:14px;font-size:0.82rem;color:var(--muted);text-decoration:none;">← Continue Shopping</a>
    </div>
</div>

<?php endif; ?>

<?php require_once 'footer.php'; ?>