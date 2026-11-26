<?php
// =====================================================
// LOGOUT — CLEAN & TOTAL
// =====================================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';

// -----------------------------------------------------
// Hapus token perangkat ini saja dari database
// (perangkat lain tetap login)
// -----------------------------------------------------
if (!empty($_COOKIE['remember_login']) && str_contains($_COOKIE['remember_login'], ':')) {
    [$userId, $token] = explode(':', $_COOKIE['remember_login'], 2);
    $userId = (int)$userId;

    if ($userId > 0 && $token !== '') {
        $stmt = $pdo->prepare("SELECT id, token_hash FROM remember_tokens WHERE user_id = ?");
        $stmt->execute([$userId]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if (password_verify($token, $row['token_hash'])) {
                $pdo->prepare("DELETE FROM remember_tokens WHERE id = ?")->execute([$row['id']]);
                break;
            }
        }
    }
}

// -----------------------------------------------------
// Hapus cookie
// -----------------------------------------------------
setcookie('remember_login', '', time() - 3600, '/');

// -----------------------------------------------------
// Destroy session
// -----------------------------------------------------
session_unset();
session_destroy();

// -----------------------------------------------------
// Redirect
// -----------------------------------------------------
session_start();
$_SESSION['success'] = 'Anda berhasil logout';
header("Location: login.php");
exit;
