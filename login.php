<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once 'db.php';

// Already logged in → redirect
if (isset($_SESSION['user_id'])) {
    header('Location: ' . (isAdmin() ? 'admin.php' : 'index.php'));
    exit;
}

$error = '';
$tab   = $_GET['tab'] ?? 'user'; // 'user' or 'admin'

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email']    ?? '');
    $password =      $_POST['password'] ?? '';
    $tab      =      $_POST['tab']      ?? 'user';

    if (empty($email) || empty($password)) {
        $error = 'Please fill in all fields.';
    } else {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {

            // Tab vs actual role check
            if ($tab === 'admin' && $user['role'] !== 'admin') {
                $error = 'This account does not have admin privileges.';
            } elseif ($tab === 'user' && $user['role'] === 'admin') {
                // Admin trying user tab — still let them in, redirect to admin
                $_SESSION['user_id']   = $user['id'];
                $_SESSION['name']      = $user['name'];
                $_SESSION['user_name'] = $user['name'];
                $_SESSION['role']      = $user['role'];
                $_SESSION['user_role'] = $user['role'];
                header('Location: admin.php'); exit;
            } else {
                $_SESSION['user_id']   = $user['id'];
                $_SESSION['name']      = $user['name'];
                $_SESSION['user_name'] = $user['name'];
                $_SESSION['role']      = $user['role'];
                $_SESSION['user_role'] = $user['role'];
                header('Location: ' . ($user['role'] === 'admin' ? 'admin.php' : 'index.php'));
                exit;
            }
        } else {
            $error = 'Invalid email or password.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>QuickMart — Sign In</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0;}
:root{
    --dark:#1a1a2e; --accent:#e85d26; --accent2:#2d6a4f;
    --border:#e8e0d5; --muted:#888; --bg:#faf8f5;
}
body{font-family:'DM Sans',sans-serif;background:var(--bg);min-height:100vh;display:flex;flex-direction:column;}

/* ── Full-page split layout ── */
.login-page{
    display:grid; grid-template-columns:1fr 1fr;
    min-height:100vh;
}

/* Left panel — branding */
.brand-panel{
    background:var(--dark); display:flex; flex-direction:column;
    justify-content:center; align-items:center; padding:60px 48px;
    position:relative; overflow:hidden;
}
.brand-panel::before{
    content:''; position:absolute;
    width:500px; height:500px; border-radius:50%;
    background:var(--accent); opacity:.07;
    top:-120px; right:-120px;
}
.brand-panel::after{
    content:''; position:absolute;
    width:300px; height:300px; border-radius:50%;
    background:var(--accent2); opacity:.1;
    bottom:-80px; left:-60px;
}
.brand-logo{
    font-family:'Bebas Neue',sans-serif;
    font-size:4rem; color:#fff; letter-spacing:.06em;
    margin-bottom:6px; position:relative;
}
.brand-logo span{color:var(--accent);}
.brand-tagline{color:#aaa;font-size:0.9rem;margin-bottom:48px;position:relative;}

.brand-stat{
    background:rgba(255,255,255,.06);
    border:1px solid rgba(255,255,255,.1);
    border-radius:14px; padding:20px 32px;
    text-align:center; width:100%; margin-bottom:14px;
    position:relative;
}
.brand-stat-val{font-family:'Bebas Neue',sans-serif;font-size:2rem;color:var(--accent);}
.brand-stat-lbl{font-size:0.72rem;color:#aaa;text-transform:uppercase;letter-spacing:.08em;margin-top:2px;}

.perks{display:flex;flex-direction:column;gap:12px;margin-top:32px;width:100%;position:relative;}
.perk{display:flex;align-items:center;gap:12px;color:#bbb;font-size:0.84rem;}
.perk-icon{font-size:1.1rem;width:28px;text-align:center;}

/* Right panel — form */
.form-panel{
    display:flex; flex-direction:column;
    justify-content:center; align-items:center;
    padding:60px 48px; background:#fff;
}
.form-inner{width:100%;max-width:400px;}

/* Tabs */
.tab-switcher{
    display:grid; grid-template-columns:1fr 1fr;
    background:var(--bg); border-radius:12px;
    padding:4px; margin-bottom:32px;
}
.tab-btn{
    padding:11px; border:none; background:transparent;
    border-radius:9px; font-family:inherit; font-size:0.88rem;
    font-weight:600; cursor:pointer; color:var(--muted);
    transition:all .2s; display:flex; align-items:center;
    justify-content:center; gap:6px;
}
.tab-btn.active{background:#fff;color:var(--dark);box-shadow:0 2px 8px rgba(0,0,0,.1);}
.tab-btn.admin-tab.active{background:var(--dark);color:#fff;}

/* Form elements */
.fi{
    width:100%; padding:12px 14px;
    border:1.5px solid var(--border); border-radius:10px;
    font-size:0.9rem; font-family:inherit; background:var(--bg);
    color:var(--dark); transition:border-color .15s;
}
.fi:focus{outline:none;border-color:var(--accent);background:#fff;}
.fi-group{margin-bottom:18px;}
.fi-label{display:block;font-size:0.8rem;font-weight:700;color:var(--dark);margin-bottom:6px;letter-spacing:.02em;}

/* Password toggle */
.pw-wrap{position:relative;}
.pw-toggle{
    position:absolute;right:12px;top:50%;transform:translateY(-50%);
    background:none;border:none;cursor:pointer;color:var(--muted);
    font-size:1rem;padding:4px;
}

.btn-submit{
    width:100%; padding:13px; border:none; border-radius:10px;
    font-family:inherit; font-size:0.95rem; font-weight:700;
    cursor:pointer; transition:opacity .18s;
    margin-top:8px;
}
.btn-submit:hover{opacity:.88;}
.btn-user-submit {background:var(--accent);color:#fff;}
.btn-admin-submit{background:var(--dark);color:#fff;}

.alert-err{
    background:#fee2e2;color:#dc2626;
    padding:12px 16px;border-radius:9px;
    font-size:0.84rem;margin-bottom:20px;
    display:flex;align-items:center;gap:8px;
}
.alert-ok{
    background:#d1fae5;color:#065f46;
    padding:12px 16px;border-radius:9px;
    font-size:0.84rem;margin-bottom:20px;
}

.divider{
    display:flex;align-items:center;gap:10px;
    color:var(--muted);font-size:0.78rem;margin:20px 0;
}
.divider::before,.divider::after{content:'';flex:1;height:1px;background:var(--border);}

.demo-hint{
    background:var(--bg);border:1px solid var(--border);
    border-radius:9px;padding:12px 15px;
    font-size:0.76rem;color:var(--muted);margin-top:20px;
}
.demo-hint strong{color:var(--dark);}

/* Admin panel glow when active */
.admin-active .form-panel{background:#fafafa;}
.admin-active .brand-panel::before{background:var(--accent2);}

@media(max-width:768px){
    .login-page{grid-template-columns:1fr;}
    .brand-panel{display:none;}
}
</style>
</head>
<body>
<div class="login-page" id="loginPage">

  <!-- LEFT: Brand Panel -->
  <div class="brand-panel">
    <div style="position:relative;text-align:center;width:100%;">
      <div class="brand-logo">Quick<span>Mart</span></div>
      <div class="brand-tagline">Your everyday convenient store</div>

      <div class="brand-stat">
        <div class="brand-stat-val" id="statProducts">—</div>
        <div class="brand-stat-lbl">Products in Store</div>
      </div>
      <div class="brand-stat" style="--accent:var(--accent2);">
        <div class="brand-stat-val" style="color:var(--accent2);" id="statOrders">—</div>
        <div class="brand-stat-lbl">Orders Completed</div>
      </div>

      <div class="perks">
        <div class="perk"><span class="perk-icon">🕐</span> Open 24/7 — always here for you</div>
        <div class="perk"><span class="perk-icon">🚀</span> Fast in-store & online service</div>
        <div class="perk"><span class="perk-icon">💰</span> Best prices on daily essentials</div>
        <div class="perk"><span class="perk-icon">✅</span> Fresh products, daily restocking</div>
      </div>
    </div>
  </div>

  <!-- RIGHT: Form Panel -->
  <div class="form-panel">
    <div class="form-inner">

      <div style="margin-bottom:28px;">
        <h1 style="font-family:'Bebas Neue',sans-serif;font-size:2.2rem;letter-spacing:.04em;color:var(--dark);margin-bottom:4px;">
          Welcome <span style="color:var(--accent);">Back</span>
        </h1>
        <p style="color:var(--muted);font-size:0.88rem;">Sign in to your account to continue</p>
      </div>

      <!-- Tab Switcher -->
      <div class="tab-switcher">
        <button type="button" class="tab-btn <?= $tab==='user'?'active':'' ?>"
                id="tabUser" onclick="switchTab('user')">
          👤 Customer
        </button>
        <button type="button" class="tab-btn admin-tab <?= $tab==='admin'?'active':'' ?>"
                id="tabAdmin" onclick="switchTab('admin')">
          🔐 Admin
        </button>
      </div>

      <!-- Error / Success -->
      <?php if ($error): ?>
      <div class="alert-err">⚠️ <?= htmlspecialchars($error) ?></div>
      <?php endif; ?>
      <?php if (isset($_GET['registered'])): ?>
      <div class="alert-ok">✅ Account created! You can now sign in.</div>
      <?php endif; ?>
      <?php if (isset($_GET['logout'])): ?>
      <div class="alert-ok">👋 You've been signed out successfully.</div>
      <?php endif; ?>

      <!-- LOGIN FORM -->
      <form method="POST" id="loginForm">
        <input type="hidden" name="tab" id="tabInput" value="<?= htmlspecialchars($tab) ?>">

        <div class="fi-group">
          <label class="fi-label">Email Address</label>
          <input type="email" name="email" class="fi"
                 placeholder="you@example.com"
                 value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required autofocus>
        </div>

        <div class="fi-group">
          <label class="fi-label">Password</label>
          <div class="pw-wrap">
            <input type="password" name="password" class="fi" id="pwField"
                   placeholder="••••••••" required style="padding-right:44px;">
            <button type="button" class="pw-toggle" onclick="togglePw()" id="pwEye">👁️</button>
          </div>
        </div>

        <button type="submit" class="btn-submit btn-user-submit" id="submitBtn">
          Sign In as Customer
        </button>
      </form>

      <div class="divider">or</div>

      <div style="text-align:center;font-size:0.86rem;color:var(--muted);">
        Don't have an account?
        <a href="register.php" style="color:var(--accent);font-weight:700;text-decoration:none;">Create one free →</a>
      </div>

      <!-- Demo credentials -->
      <div class="demo-hint" id="demoHint">
        <div id="demoUser">
          <strong>Customer demo:</strong> customer@store.com / customer123
        </div>
        <div id="demoAdmin" style="display:none;">
          <strong>Admin demo:</strong> admin@store.com / admin123
        </div>
      </div>

    </div>
  </div>

</div>

<script>
function switchTab(tab) {
    document.getElementById('tabInput').value = tab;
    const isAdmin = tab === 'admin';
    document.getElementById('tabUser').classList.toggle('active',  !isAdmin);
    document.getElementById('tabAdmin').classList.toggle('active',  isAdmin);
    document.getElementById('submitBtn').textContent = isAdmin ? '🔐 Sign In as Admin' : '👤 Sign In as Customer';
    document.getElementById('submitBtn').className = 'btn-submit ' + (isAdmin ? 'btn-admin-submit' : 'btn-user-submit');
    document.getElementById('demoUser').style.display  = isAdmin ? 'none'  : 'block';
    document.getElementById('demoAdmin').style.display = isAdmin ? 'block' : 'none';
    document.getElementById('loginPage').className = isAdmin ? 'login-page admin-active' : 'login-page';
}

function togglePw() {
    const f = document.getElementById('pwField');
    const e = document.getElementById('pwEye');
    if (f.type === 'password') { f.type = 'text';     e.textContent = '🙈'; }
    else                       { f.type = 'password'; e.textContent = '👁️'; }
}

// init tab state
switchTab('<?= $tab ?>');

// Load live stats via PHP echo
document.getElementById('statProducts').textContent = '<?= $pdo->query("SELECT COUNT(*) FROM products")->fetchColumn() ?>+';
document.getElementById('statOrders').textContent   = '<?= $pdo->query("SELECT COUNT(*) FROM orders")->fetchColumn() ?>+';
</script>
</body>
</html>