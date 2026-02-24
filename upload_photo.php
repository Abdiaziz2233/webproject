<?php
// ── AJAX Photo Upload Endpoint ────────────────────────────────────────────────
if (session_status() === PHP_SESSION_NONE) session_start();
require_once 'db.php';

header('Content-Type: application/json');

$uploadDir = __DIR__ . '/uploads/products/';
if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_POST['product_id'])) {
    echo json_encode(['success'=>false,'error'=>'Invalid request']); exit;
}

$pid  = (int)$_POST['product_id'];
$file = $_FILES['photo'] ?? [];

if (empty($file['name']) || $file['error'] !== UPLOAD_ERR_OK) {
    echo json_encode(['success'=>false,'error'=>'Upload error: '.$file['error']]); exit;
}

$allowed = ['image/jpeg','image/jpg','image/png','image/webp','image/gif'];
$mime    = mime_content_type($file['tmp_name']);

if (!in_array($mime, $allowed)) {
    echo json_encode(['success'=>false,'error'=>'Only JPG, PNG, WEBP or GIF allowed']); exit;
}
if ($file['size'] > 5 * 1024 * 1024) {
    echo json_encode(['success'=>false,'error'=>'Max file size is 5MB']); exit;
}

// Get old image
$s = $pdo->prepare("SELECT image FROM products WHERE id=?");
$s->execute([$pid]);
$oldImg = $s->fetchColumn();

if (!$oldImg && $oldImg !== '0') {
    echo json_encode(['success'=>false,'error'=>'Product not found']); exit;
}

$extMap = ['image/jpeg'=>'jpg','image/jpg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/gif'=>'gif'];
$ext    = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)) ?: ($extMap[$mime] ?? 'jpg');
$newName = 'prod_' . $pid . '_' . time() . '.' . $ext;

if (move_uploaded_file($file['tmp_name'], $uploadDir . $newName)) {
    // Delete old image
    if ($oldImg && $oldImg !== 'placeholder.png' && file_exists($uploadDir . $oldImg))
        unlink($uploadDir . $oldImg);
    $pdo->prepare("UPDATE products SET image=? WHERE id=?")->execute([$newName, $pid]);

    echo json_encode([
        'success' => true,
        'url'     => 'uploads/products/' . $newName,
        'name'    => $newName,
    ]);
} else {
    echo json_encode(['success'=>false,'error'=>'Failed to move file. Check folder permissions.']);
}