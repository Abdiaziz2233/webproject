<?php
// Prevent re-inclusion from resetting $pdo
if (isset($pdo)) return;

$host     = 'localhost';
$dbname   = 'convinient_store';   // matches your folder name
$username = 'root';
$password = '';

try {
    $pdo = new PDO(
        "mysql:host=$host;dbname=$dbname;charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
} catch (PDOException $e) {
    die("<div style='font-family:sans-serif;padding:30px;color:#c0392b;background:#fee2e2;border-radius:8px;margin:20px;'>
         <h2>&#9888; Database Connection Error</h2>
         <p>" . htmlspecialchars($e->getMessage()) . "</p>
         <hr style='margin:12px 0;'>
         <p>&#8226; Make sure XAMPP <strong>MySQL</strong> is running (green in XAMPP Control Panel).<br>
            &#8226; Run <code>setup.sql</code> in phpMyAdmin to create the <strong>convinient_store</strong> database.</p>
         </div>");
}

// ── Auth helpers ─────────────────────────────────────────────────────────────

function isLoggedIn(): bool {
    return !empty($_SESSION['user_id']);
}

function isAdmin(): bool {
    return isLoggedIn() && (
        (isset($_SESSION['role'])      && $_SESSION['role']      === 'admin') ||
        (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin')
    );
}

function requireLogin(string $redirect = 'login.php'): void {
    if (!isLoggedIn()) {
        header("Location: $redirect");
        exit;
    }
}

function requireAdmin(string $redirect = 'index.php'): void {
    requireLogin();
    if (!isAdmin()) {
        header("Location: $redirect");
        exit;
    }
}

// ── Cart / session helpers ────────────────────────────────────────────────────

function cartCount(): int {
    if (empty($_SESSION['cart'])) return 0;
    $n = 0;
    foreach ($_SESSION['cart'] as $item) {
        if (is_array($item)) {
            $n += (int)($item['qty'] ?? $item['quantity'] ?? 0);
        }
    }
    return $n;
}

function userName(): string {
    return htmlspecialchars($_SESSION['name'] ?? $_SESSION['user_name'] ?? 'User');
}

?>