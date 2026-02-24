<?php
if (session_status() === PHP_SESSION_NONE) session_start();
$sent  = false;
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name    = trim($_POST['name'] ?? '');
    $email   = trim($_POST['email'] ?? '');
    $subject = trim($_POST['subject'] ?? '');
    $message = trim($_POST['message'] ?? '');

    if (!$name || !$email || !$message) {
        $error = 'Please fill in all required fields.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } else {
        // In a real app: mail($to, $subject, $message);
        // Here we just mark as sent
        $sent = true;
    }
}

require_once 'header.php';
?>

<div style="max-width:900px;margin:0 auto;">
    <div style="text-align:center;margin-bottom:48px;">
        <h1 class="page-title">Get in <span style="color:var(--accent);">Touch</span></h1>
        <p style="color:var(--muted);max-width:480px;margin:12px auto 0;">Have a question, complaint or suggestion? We'd love to hear from you. We typically respond within 24 hours.</p>
    </div>

    <div style="display:grid;grid-template-columns:1fr 300px;gap:32px;align-items:start;">
        <!-- Form -->
        <div class="card" style="padding:36px;">
            <?php if ($sent): ?>
            <div style="text-align:center;padding:32px 0;">
                <div style="font-size:3.5rem;margin-bottom:16px;">✅</div>
                <h2 style="font-family:'Bebas Neue',sans-serif;font-size:2rem;color:var(--accent2);margin-bottom:8px;">Message Sent!</h2>
                <p style="color:var(--muted);">Thanks, <?= htmlspecialchars($_POST['name']) ?>! We'll get back to you at <?= htmlspecialchars($_POST['email']) ?> soon.</p>
                <a href="contact.php" class="btn btn-outline" style="margin-top:20px;">Send Another</a>
            </div>
            <?php else: ?>

            <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

            <form method="POST">
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
                    <div class="form-group">
                        <label class="form-label">Your Name *</label>
                        <input type="text" name="name" class="form-control" placeholder="John Doe" value="<?= htmlspecialchars($_POST['name'] ?? '') ?>" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Email Address *</label>
                        <input type="email" name="email" class="form-control" placeholder="you@example.com" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required>
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Subject</label>
                    <select name="subject" class="form-control">
                        <option value="General Inquiry">General Inquiry</option>
                        <option value="Product Question">Product Question</option>
                        <option value="Order Issue">Order Issue</option>
                        <option value="Complaint">Complaint</option>
                        <option value="Feedback">Feedback</option>
                        <option value="Partnership">Partnership</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Message *</label>
                    <textarea name="message" class="form-control" rows="5" placeholder="Write your message here..." required><?= htmlspecialchars($_POST['message'] ?? '') ?></textarea>
                </div>
                <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;padding:13px;font-size:1rem;">Send Message</button>
            </form>
            <?php endif; ?>
        </div>

        <!-- Contact Info -->
        <div style="display:flex;flex-direction:column;gap:16px;">
            <?php
            $contacts = [
                ['📍','Find Us','Smart Bites, Garissa, City 70100'],
                ['📞','Call Us','+254 (722) 337-524'],
                ['📧','Email Us','hello@quickmart.com'],
                ['🕐','Hours','Open 24/7 — Every Day of the Year'],
            ];
            foreach ($contacts as [$icon,$label,$val]):
            ?>
            <div class="card" style="padding:20px;display:flex;gap:14px;align-items:flex-start;">
                <div style="font-size:1.6rem;flex-shrink:0;"><?= $icon ?></div>
                <div>
                    <div style="font-size:0.72rem;font-weight:700;text-transform:uppercase;letter-spacing:0.1em;color:var(--muted);margin-bottom:3px;"><?= $label ?></div>
                    <div style="font-size:0.9rem;font-weight:600;"><?= $val ?></div>
                </div>
            </div>
            <?php endforeach; ?>

            <!-- Map placeholder -->
            <div style="background:var(--dark);border-radius:12px;padding:28px;text-align:center;color:#aaa;">
                <div style="font-size:2.5rem;margin-bottom:12px;">🗺️</div>
                <div style="font-size:0.82rem;line-height:1.6;">123 Market Street<br>Downtown, City 10001<br><br><a href="https://maps.google.com" target="_blank" style="color:var(--accent);text-decoration:none;">Open in Google Maps →</a></div>
            </div>
        </div>
    </div>
</div>

<?php require_once 'footer.php'; ?>