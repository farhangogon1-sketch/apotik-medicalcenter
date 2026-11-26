<?php
// =====================================================
// LOGOUT — CLEAN & TOTAL
// =====================================================

require_once __DIR__ . '/../config/session_bootstrap.php';
ems_start_session();

require_once __DIR__ . '/../config/database.php';

// -----------------------------------------------------
// Hapus token perangkat ini saja dari database
// (perangkat lain tetap login)
// -----------------------------------------------------
if (!empty($_COOKIE['remember_login']) && str_contains($_COOKIE['remember_login'], ':')) {
    [$userId, $token] = explode(':', $_COOKIE['remember_login'], 2);
    $userId = (int)$userId;

    if ($userId > 0 && $token !== '') {
        try {
            $stmt = $pdo->prepare("SELECT id, token_hash FROM remember_tokens WHERE user_id = ?");
            $stmt->execute([$userId]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                if (password_verify($token, $row['token_hash'])) {
                    $pdo->prepare("DELETE FROM remember_tokens WHERE id = ?")->execute([$row['id']]);
                    break;
                }
            }
        } catch (Throwable $e) {
            // Abaikan error DB saat logout
        }
    }
}

// -----------------------------------------------------
// Hapus cookie
// -----------------------------------------------------
ems_clear_remember_cookie();

// -----------------------------------------------------
// Destroy session
// -----------------------------------------------------
session_unset();
session_destroy();

// -----------------------------------------------------
// Redirect
// -----------------------------------------------------
ems_start_session();
$_SESSION['success'] = 'Anda berhasil logout';
header("Location: login.php");
exit;
