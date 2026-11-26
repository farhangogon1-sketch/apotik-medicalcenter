<?php
// =====================================================
// LOGOUT — CLEAN & TOTAL
// =====================================================

require_once __DIR__ . '/../config/session_bootstrap.php';
ems_start_session();

header('Cache-Control: no-store, no-cache, must-revalidate');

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
            $stmt = $pdo->prepare("SELECT id, token_hash FROM remember_tokens WHERE user_id = ? ORDER BY id DESC LIMIT 20");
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
// Hapus cookie & session secara bersih (Partitioned & Unpartitioned)
// -----------------------------------------------------
$_SESSION = [];
if (session_status() === PHP_SESSION_ACTIVE) {
    session_unset();
    session_destroy();
}
ems_clear_remember_cookie();
ems_clear_session_cookie();

// -----------------------------------------------------
// Redirect ke halaman login dengan flag logged_out
// -----------------------------------------------------
ems_start_session(true);
ems_regenerate_session_id(true);
$_SESSION['success'] = 'Anda berhasil logout';
ems_release_session_lock();
header("Location: /auth/login.php?logged_out=1");
exit;
