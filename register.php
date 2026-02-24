<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once 'db.php';

if (isset($_SESSION['user_id'])) {
    header('Location: index.php'); exit;
}

$error = '';
$vals  = ['name'=>'','email'=>''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name    = trim($_POST['name']     ?? '');
    $email   = trim($_POST['email']    ?? '');
    $pass    =      $_POST['password'] ?? '';
    $confirm =      $_POST['confirm']  ?? '';
    $vals    = ['name'=>$name,'email'=>$email];

    if (!$name || !$email || !$pass) {
        $error = 'All fields are required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif (strlen($pass) < 6) {
        $error = 'Password must be at least 6 characters long.';
    } elseif ($pass !== $confirm) {
        $error = 'Passwords do not match.';
    } else {
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email=?");
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            $error = 'An account with this email already exists.';
        } else {
            $pdo->prepare("INSERT INTO users(name,email,password,role)VALUES(?,?,?,'customer')")
                ->execute([$name,$email,password_hash($pass,PASSWORD_DEFAULT)]);
            header('Location: login.php?registered=1'); exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>QuickMart — Create Account</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0;}
:root{
    --dark:#1a1a2e; --accent:#e85d26; --accent2:#2d6a4f;
    --border:#e8e0d5; --muted:#888; --bg:#faf8f5;
}
body{font-family:'DM Sans',sans-serif;background:var(--bg);min-height:100vh;display:flex;}

.reg-page{display:grid;grid-template-columns:1fr 1fr;min-height:100vh;width:100%;}

/* Left branding */
.brand-panel{
    background:var(--dark);display:flex;flex-direction:column;
    justify-content:center;align-items:center;padding:60px 48px;
    position:relative;overflow:hidden;
}
.brand-panel::before{
    content:'';position:absolute;width:500px;height:500px;border-radius:50%;
    background:var(--accent2);opacity:.08;bottom:-150px;right:-150px;
}
.brand-panel::after{
    content:'';position:absolute;width:280px;height:280px;border-radius:50%;
    background:var(--accent);opacity:.07;top:-80px;left:-60px;
}

.brand-logo{font-family:'Bebas Neue',sans-serif;font-size:3.8rem;color:#fff;letter-spacing:.06em;position:relative;}
.brand-logo span{color:var(--accent);}

/* Steps indicator */
.steps{display:flex;flex-direction:column;gap:0;margin-top:40px;width:100%;position:relative;}
.step{
    display:flex;align-items:flex-start;gap:16px;padding:16px 0;
    border-bottom:1px solid rgba(255,255,255,.07);
}
.step:last-child{border-bottom:none;}
.step-num{
    width:32px;height:32px;border-radius:50%;
    background:rgba(255,255,255,.1);border:1.5px solid rgba(255,255,255,.2);
    display:flex;align-items:center;justify-content:center;
    font-size:0.78rem;font-weight:700;color:#fff;flex-shrink:0;
}
.step-num.done{background:var(--accent2);border-color:var(--accent2);}
.step-title{font-weight:700;color:#fff;font-size:0.88rem;margin-bottom:2px;}
.step-desc{font-size:0.76rem;color:#888;}

/* Form panel */
.form-panel{
    display:flex;flex-direction:column;justify-content:center;
    align-items:center;padding:60px 48px;background:#fff;
}
.form-inner{width:100%;max-width:420px;}

.fi{
    width:100%;padding:12px 14px;border:1.5px solid var(--border);border-radius:10px;
    font-size:0.9rem;font-family:inherit;background:var(--bg);color:var(--dark);
    transition:border-color .15s;
}
.fi:focus{outline:none;border-color:var(--accent);background:#fff;}
.fi.err{border-color:#dc2626;background:#fff5f5;}
.fi.ok {border-color:var(--accent2);}
.fi-group{margin-bottom:18px;}
.fi-label{display:block;font-size:0.8rem;font-weight:700;color:var(--dark);margin-bottom:6px;letter-spacing:.02em;}
.fi-hint{font-size:0.72rem;color:var(--muted);margin-top:4px;}

.pw-wrap{position:relative;}
.pw-toggle{
    position:absolute;right:12px;top:50%;transform:translateY(-50%);
    background:none;border:none;cursor:pointer;color:var(--muted);font-size:1rem;padding:4px;
}

/* Strength meter */
.strength-bar-bg{height:4px;background:var(--border);border-radius:2px;margin-top:6px;}
.strength-bar{height:4px;border-radius:2px;transition:width .3s,background .3s;width:0;}
.strength-label{font-size:0.7rem;margin-top:3px;}

.btn-submit{
    width:100%;padding:13px;border:none;border-radius:10px;
    background:var(--accent2);color:#fff;font-family:inherit;
    font-size:0.95rem;font-weight:700;cursor:pointer;transition:opacity .18s;margin-top:8px;
}
.btn-submit:hover{opacity:.88;}

.alert-err{
    background:#fee2e2;color:#dc2626;padding:12px 16px;border-radius:9px;
    font-size:0.84rem;margin-bottom:20px;display:flex;align-items:center;gap:8px;
}

/* Password match indicator */
.match-ok   {color:var(--accent2);font-size:0.72rem;margin-top:4px;}
.match-fail {color:#dc2626;font-size:0.72rem;margin-top:4px;}

@media(max-width:768px){
    .reg-page{grid-template-columns:1fr;}
    .brand-panel{display:none;}
}
</style>
</head>
<body>
<div class="reg-page">

  <!-- LEFT: Brand + Steps -->
  <div class="brand-panel">
    <div style="position:relative;width:100%;text-align:center;">
      <div class="brand-logo">Quick<span>Mart</span></div>
      <div style="color:#aaa;font-size:0.88rem;margin-bottom:40px;">Join thousands of happy customers</div>

      <div class="steps">
        <div class="step">
          <div class="step-num done">1</div>
          <div>
            <div class="step-title">Create Your Account</div>
            <div class="step-desc">Fill in your name, email and password to get started</div>
          </div>
        </div>
        <div class="step">
          <div class="step-num">2</div>
          <div>
            <div class="step-title">Browse Products</div>
            <div class="step-desc">Explore our full catalog of fresh groceries & essentials</div>
          </div>
        </div>
        <div class="step">
          <div class="step-num">3</div>
          <div>
            <div class="step-title">Add to Cart & Checkout</div>
            <div class="step-desc">Easy checkout with multiple payment options</div>
          </div>
        </div>
        <div class="step">
          <div class="step-num">4</div>
          <div>
            <div class="step-title">Enjoy & Reorder</div>
            <div class="step-desc">Track orders and reorder your favorites anytime</div>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- RIGHT: Register Form -->
  <div class="form-panel">
    <div class="form-inner">

      <div style="margin-bottom:28px;">
        <a href="login.php" style="color:var(--muted);font-size:0.82rem;text-decoration:none;display:inline-flex;align-items:center;gap:5px;margin-bottom:16px;">
          ← Back to Sign In
        </a>
        <h1 style="font-family:'Bebas Neue',sans-serif;font-size:2.2rem;letter-spacing:.04em;color:var(--dark);margin-bottom:4px;">
          Create <span style="color:var(--accent2);">Account</span>
        </h1>
        <p style="color:var(--muted);font-size:0.88rem;">Free forever · No credit card needed</p>
      </div>

      <?php if($error):?>
      <div class="alert-err">⚠️ <?=htmlspecialchars($error)?></div>
      <?php endif;?>

      <form method="POST" id="regForm" novalidate>

        <div class="fi-group">
          <label class="fi-label">Full Name</label>
          <input type="text" name="name" class="fi" id="fName"
                 placeholder="e.g. Juan dela Cruz"
                 value="<?=htmlspecialchars($vals['name'])?>" required
                 oninput="validateName()">
          <div class="fi-hint" id="nameHint"></div>
        </div>

        <div class="fi-group">
          <label class="fi-label">Email Address</label>
          <input type="email" name="email" class="fi" id="fEmail"
                 placeholder="you@example.com"
                 value="<?=htmlspecialchars($vals['email'])?>" required
                 oninput="validateEmail()">
          <div class="fi-hint" id="emailHint"></div>
        </div>

        <div class="fi-group">
          <label class="fi-label">Password</label>
          <div class="pw-wrap">
            <input type="password" name="password" class="fi" id="fPass"
                   placeholder="Min. 6 characters" required
                   style="padding-right:44px;" oninput="checkStrength();checkMatch()">
            <button type="button" class="pw-toggle" onclick="togglePw('fPass','eye1')" id="eye1">👁️</button>
          </div>
          <div class="strength-bar-bg"><div class="strength-bar" id="strengthBar"></div></div>
          <div class="strength-label" id="strengthLabel" style="color:var(--muted);">Enter a password</div>
        </div>

        <div class="fi-group">
          <label class="fi-label">Confirm Password</label>
          <div class="pw-wrap">
            <input type="password" name="confirm" class="fi" id="fConfirm"
                   placeholder="Repeat your password" required
                   style="padding-right:44px;" oninput="checkMatch()">
            <button type="button" class="pw-toggle" onclick="togglePw('fConfirm','eye2')" id="eye2">👁️</button>
          </div>
          <div id="matchMsg"></div>
        </div>

        <button type="submit" class="btn-submit">🎉 Create My Account</button>
      </form>

      <div style="text-align:center;margin-top:24px;padding-top:20px;border-top:1px solid var(--border);font-size:0.86rem;color:var(--muted);">
        Already have an account?
        <a href="login.php" style="color:var(--accent);font-weight:700;text-decoration:none;">Sign in →</a>
      </div>

      <div style="text-align:center;margin-top:16px;font-size:0.72rem;color:#bbb;">
        By creating an account you agree to our terms of service
      </div>

    </div>
  </div>

</div>

<script>
function togglePw(id, eyeId) {
    const f = document.getElementById(id);
    const e = document.getElementById(eyeId);
    if (f.type === 'password') { f.type = 'text';     e.textContent = '🙈'; }
    else                       { f.type = 'password'; e.textContent = '👁️'; }
}

function checkStrength() {
    const v   = document.getElementById('fPass').value;
    const bar = document.getElementById('strengthBar');
    const lbl = document.getElementById('strengthLabel');
    let score = 0;
    if (v.length >= 6)  score++;
    if (v.length >= 10) score++;
    if (/[A-Z]/.test(v)) score++;
    if (/[0-9]/.test(v)) score++;
    if (/[^A-Za-z0-9]/.test(v)) score++;

    const levels = [
        [0,   'Too short',  '#dc2626'],
        [20,  'Weak',       '#ef4444'],
        [40,  'Fair',       '#f97316'],
        [70,  'Good',       '#eab308'],
        [100, 'Strong 💪',  '#22c55e'],
    ];
    const idx   = Math.min(score, levels.length-1);
    const [pct, label, color] = levels[idx];
    bar.style.width    = pct+'%';
    bar.style.background = color;
    lbl.textContent    = label;
    lbl.style.color    = color;
}

function checkMatch() {
    const p = document.getElementById('fPass').value;
    const c = document.getElementById('fConfirm').value;
    const m = document.getElementById('matchMsg');
    if (!c) { m.textContent=''; return; }
    if (p === c) { m.className='match-ok';   m.textContent='✅ Passwords match'; }
    else          { m.className='match-fail'; m.textContent='❌ Passwords do not match'; }
}

function validateName() {
    const v = document.getElementById('fName').value.trim();
    const h = document.getElementById('nameHint');
    if (v.length < 2) { h.textContent='Name too short'; h.style.color='#dc2626'; }
    else               { h.textContent='';  }
}

function validateEmail() {
    const v   = document.getElementById('fEmail').value.trim();
    const h   = document.getElementById('emailHint');
    const ok  = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v);
    if (v && !ok) { h.textContent='Enter a valid email'; h.style.color='#dc2626'; }
    else           { h.textContent=''; }
}
</script>
</body>
</html>