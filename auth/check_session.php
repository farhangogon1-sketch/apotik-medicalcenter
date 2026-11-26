<?php
session_start();
require __DIR__ . '/../config/database.php';

header('Content-Type: application/json');

// Jika tidak ada session login → anggap logout
if (
    !isset($_SESSION['user_rh'], $_COOKIE['remember_login']) ||
    !str_contains($_COOKIE['remember_login'], ':')
) {
    echo json_encode(['valid' => false]);
    exit;
}

[$userId, $token] = explode(':', $_COOKIE['remember_login'], 2);
$userId = (int)$userId;

if ($userId <= 0 || $token === '' || $userId !== (int)($_SESSION['user_rh']['id'] ?? 0)) {
    session_destroy();
    setcookie('remember_login', '', time() - 3600, '/');
    echo json_encode(['valid' => false]);
    exit;
}

// Pastikan akun masih aktif & terverifikasi
$userStmt = $pdo->prepare("SELECT is_active, is_verified FROM user_rh WHERE id = ? LIMIT 1");
$userStmt->execute([$userId]);
$userRow = $userStmt->fetch(PDO::FETCH_ASSOC);

if (!$userRow || (int)$userRow['is_active'] !== 1 || (int)$userRow['is_verified'] !== 1) {
    session_destroy();
    setcookie('remember_login', '', time() - 3600, '/');
    echo json_encode(['valid' => false]);
    exit;
}

// Cari token di DB
$stmt = $pdo->prepare("
    SELECT token_hash 
    FROM remember_tokens
    WHERE user_id = ?
      AND expired_at > NOW()
");
$stmt->execute([$userId]);
$tokens = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Cocokkan token
foreach ($tokens as $row) {
    if (password_verify($token, $row['token_hash'])) {
        echo json_encode(['valid' => true]);
        exit;
    }
}

// Token tidak ditemukan → SESSION DICABUT
session_destroy();
setcookie('remember_login', '', time() - 3600, '/');

echo json_encode(['valid' => false]);
exit;
