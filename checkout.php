<?php
if (session_status() === PHP_SESSION_NONE) session_start();

require_once 'db.php';
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

if (empty($_SESSION['cart'])) {
    header('Location: products.php');
    exit;
}

$cart  = $_SESSION['cart'];
$total = array_sum(array_map(fn($i) => $i['price'] * $i['quantity'], $cart));
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $payment = $_POST['payment_method'] ?? 'cash';
    $name    = trim($_POST['full_name'] ?? '');
    $phone   = trim($_POST['phone'] ?? '');
    $address = trim($_POST['address'] ?? '');

    if (empty($name) || empty($phone) || empty($address)) {
        $error = 'Please fill in all delivery details.';
    } else {
        try {
            $pdo->beginTransaction();

            // Create order
            $stmt = $pdo->prepare("INSERT INTO orders (user_id, total, status, payment_method) VALUES (?, ?, 'paid', ?)");
            $stmt->execute([$_SESSION['user_id'], $total, $payment]);
            $order_id = $pdo->lastInsertId();

            // Insert order items & reduce stock
            foreach ($cart as $pid => $item) {
                $stmt = $pdo->prepare("INSERT INTO order_items (order_id, product_id, quantity, price) VALUES (?, ?, ?, ?)");
                $stmt->execute([$order_id, $pid, $item['quantity'], $item['price']]);

                $stmt = $pdo->prepare("UPDATE products SET stock = stock - ? WHERE id = ?");
                $stmt->execute([$item['quantity'], $pid]);
            }

            $pdo->commit();

            // Clear cart
            $_SESSION['cart'] = [];

            header("Location: index.php?order=$order_id&success=1");
            exit;
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = 'Order failed. Please try again.';
        }
    }
}

require_once 'header.php';
?>

<h1 class="page-title" style="margin-bottom:32px;">Check<span style="color:var(--accent);">out</span></h1>

<?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

<div style="display:grid;grid-template-columns:1fr 340px;gap:28px;align-items:start;">
    <!-- Form -->
    <div>
        <form method="POST">
            <!-- Delivery Details -->
            <div class="card" style="padding:28px;margin-bottom:20px;">
                <h3 style="font-family:'Bebas Neue',sans-serif;font-size:1.3rem;letter-spacing:0.05em;margin-bottom:20px;">Delivery Details</h3>
                <div class="form-group">
                    <label class="form-label">Full Name</label>
                    <input type="text" name="full_name" class="form-control" value="<?= htmlspecialchars($_SESSION['user_name']) ?>" required>
                </div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
                    <div class="form-group">
                        <label class="form-label">Phone Number</label>
                        <input type="tel" name="phone" class="form-control" placeholder="+1 555 000 1234" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">City</label>
                        <input type="text" name="city" class="form-control" placeholder="Your city" required>
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Delivery Address</label>
                    <textarea name="address" class="form-control" rows="3" placeholder="Street, apartment, zip code..." required></textarea>
                </div>
            </div>

            <!-- Payment -->
            <div class="card" style="padding:28px;margin-bottom:20px;">
                <h3 style="font-family:'Bebas Neue',sans-serif;font-size:1.3rem;letter-spacing:0.05em;margin-bottom:20px;">Payment Method</h3>
                <?php
                $methods = [
                    ['cash',   '💵', 'Cash on Delivery',  'Pay when your order arrives'],
                    ['card',   '💳', 'Credit / Debit Card','Visa, Mastercard, Amex'],
                    ['gcash',  '📱', 'GCash / E-Wallet',   'Digital wallet payment'],
                ];
                foreach ($methods as [$val,$icon,$title,$desc]):
                ?>
                <label style="display:flex;align-items:center;gap:16px;padding:14px 16px;border:1.5px solid var(--border);border-radius:10px;cursor:pointer;margin-bottom:10px;transition:border-color 0.18s;" onmouseover="this.style.borderColor='var(--accent)'" onmouseout="this.style.borderColor='var(--border)'">
                    <input type="radio" name="payment_method" value="<?= $val ?>" <?= $val==='cash'?'checked':'' ?> style="accent-color:var(--accent);width:18px;height:18px;">
                    <span style="font-size:1.6rem;"><?= $icon ?></span>
                    <div>
                        <div style="font-weight:600;font-size:0.92rem;"><?= $title ?></div>
                        <div style="font-size:0.78rem;color:var(--muted);"><?= $desc ?></div>
                    </div>
                </label>
                <?php endforeach; ?>
            </div>

            <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;padding:16px;font-size:1.1rem;">
                Place Order — $<?= number_format($total, 2) ?>
            </button>
        </form>
    </div>

    <!-- Summary -->
    <div class="card" style="padding:28px;position:sticky;top:calc(var(--nav-h)+16px);">
        <h3 style="font-family:'Bebas Neue',sans-serif;font-size:1.3rem;letter-spacing:0.05em;margin-bottom:20px;">Your Order</h3>
        <div style="display:flex;flex-direction:column;gap:12px;margin-bottom:20px;">
            <?php foreach ($cart as $item): ?>
            <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:8px;">
                <div>
                    <div style="font-size:0.88rem;font-weight:600;"><?= htmlspecialchars($item['name']) ?></div>
                    <div style="font-size:0.76rem;color:var(--muted);">×<?= $item['quantity'] ?> @ $<?= number_format($item['price'],2) ?></div>
                </div>
                <span style="font-size:0.92rem;font-weight:600;flex-shrink:0;">$<?= number_format($item['price']*$item['quantity'],2) ?></span>
            </div>
            <?php endforeach; ?>
        </div>
        <div style="border-top:1px solid var(--border);padding-top:16px;">
            <div style="display:flex;justify-content:space-between;margin-bottom:8px;font-size:0.88rem;color:var(--muted);">
                <span>Subtotal</span><span>$<?= number_format($total,2) ?></span>
            </div>
            <div style="display:flex;justify-content:space-between;margin-bottom:8px;font-size:0.88rem;color:var(--muted);">
                <span>Shipping</span><span style="color:var(--accent2);font-weight:600;">FREE</span>
            </div>
            <div style="display:flex;justify-content:space-between;font-size:1.1rem;font-weight:700;margin-top:12px;">
                <span>Total</span>
                <span style="font-family:'Bebas Neue',sans-serif;font-size:1.7rem;color:var(--accent);">$<?= number_format($total,2) ?></span>
            </div>
        </div>
        <a href="cart.php" style="display:block;text-align:center;margin-top:16px;font-size:0.82rem;color:var(--muted);text-decoration:none;">← Back to Cart</a>
    </div>
</div>

<?php require_once 'footer.php'; ?>