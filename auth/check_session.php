<?php
require_once __DIR__ . '/../config/session_bootstrap.php';
ems_start_session();
require __DIR__ . '/../config/database.php';

header('Content-Type: application/json');

$sessionUserId = (int)($_SESSION['user_rh']['id'] ?? 0);
$rememberCookie = (string)($_COOKIE['remember_login'] ?? '');
ems_release_session_lock();

if ($sessionUserId <= 0) {
    echo json_encode(['valid' => false]);
    exit;
}

// Pastikan akun masih aktif & terverifikasi
$userStmt = $pdo->prepare("SELECT is_active, is_verified FROM user_rh WHERE id = ? LIMIT 1");
$userStmt->execute([$sessionUserId]);
$userRow = $stmtRow = $userStmt->fetch(PDO::FETCH_ASSOC);

if (!$userRow || (int)$userRow['is_active'] !== 1 || (int)$userRow['is_verified'] !== 1) {
    ems_start_session(true);
    $_SESSION = [];
    session_destroy();
    ems_clear_remember_cookie();
    echo json_encode(['valid' => false]);
    exit;
}

// Jika cookie remember_login tersedia, validasi juga tokennya
if ($rememberCookie !== '') {
    if (!str_contains($rememberCookie, ':')) {
        ems_start_session(true);
        $_SESSION = [];
        session_destroy();
        ems_clear_remember_cookie();
        echo json_encode(['valid' => false]);
        exit;
    }

    [$userId, $token] = explode(':', $rememberCookie, 2);
    $userId = (int)$userId;

    if ($userId <= 0 || $token === '' || $userId !== $sessionUserId) {
        ems_start_session(true);
        $_SESSION = [];
        session_destroy();
        ems_clear_remember_cookie();
        echo json_encode(['valid' => false]);
        exit;
    }

    $stmt = $pdo->prepare("
        SELECT token_hash 
        FROM remember_tokens
        WHERE user_id = ?
          AND expired_at > NOW()
    ");
    $stmt->execute([$userId]);
    $tokens = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($tokens as $row) {
        if (password_verify($token, $row['token_hash'])) {
            echo json_encode(['valid' => true]);
            exit;
        }
    }

    ems_start_session(true);
    $_SESSION = [];
    session_destroy();
    ems_clear_remember_cookie();
    echo json_encode(['valid' => false]);
    exit;
}

// Di iframe tablet tertentu cookie remember_login bisa belum terbaca sementara session aktif valid
echo json_encode(['valid' => true]);
exit;
