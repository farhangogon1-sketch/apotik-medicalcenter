<?php
require_once __DIR__ . '/../config/session_bootstrap.php';
ems_start_session();
require __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';

header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate');

$sessionUserId = (int)($_SESSION['user_rh']['id'] ?? 0);
$rememberCookie = (string)($_COOKIE['remember_login'] ?? '');
ems_release_session_lock();

function checkSessionTryRestoreRemember(PDO $pdo, string $rememberCookie): bool
{
    if ($rememberCookie === '' || !str_contains($rememberCookie, ':')) {
        return false;
    }

    [$userId, $token] = explode(':', $rememberCookie, 2);
    $userId = (int)$userId;
    if ($userId <= 0 || $token === '') {
        return false;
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
            $uStmt = $pdo->prepare("SELECT * FROM user_rh WHERE id = ? LIMIT 1");
            $uStmt->execute([$userId]);
            $user = $uStmt->fetch(PDO::FETCH_ASSOC);

            if ($user && (int)($user['is_active'] ?? 0) === 1 && (int)($user['is_verified'] ?? 0) === 1) {
                $rememberRole = trim((string)($user['role'] ?? ''));
                ems_start_session(true);
                $_SESSION['user_rh'] = [
                    'id'              => $user['id'],
                    'name'            => $user['full_name'],
                    'full_name'       => $user['full_name'],
                    'citizen_id'      => $user['citizen_id'] ?? '',
                    'role'            => $rememberRole !== '' ? $rememberRole : 'Staff',
                    'position'        => ems_normalize_position($user['position'] ?? ''),
                    'division'        => ems_normalize_division($user['division'] ?? ''),
                    'cuti_status'     => $user['cuti_status'] ?? null,
                    'cuti_start_date' => $user['cuti_start_date'] ?? null,
                    'cuti_end_date'   => $user['cuti_end_date'] ?? null,
                ];
                ems_release_session_lock();
                return true;
            }
            return false;
        }
    }

    return false;
}

try {
    // Jika PHP session habis/hilang, coba pulihkan otomatis lewat remember_login sebelum menganggap sesi berakhir
    if ($sessionUserId <= 0) {
        if (checkSessionTryRestoreRemember($pdo, $rememberCookie)) {
            echo json_encode(['valid' => true, 'restored' => true]);
            exit;
        }

        echo json_encode(['valid' => false]);
        exit;
    }

    // Pastikan akun masih aktif & terverifikasi di database
    $userStmt = $pdo->prepare("SELECT is_active, is_verified FROM user_rh WHERE id = ? LIMIT 1");
    $userStmt->execute([$sessionUserId]);
    $userRow = $userStmt->fetch(PDO::FETCH_ASSOC);

    if (!$userRow || (int)$userRow['is_active'] !== 1 || (int)$userRow['is_verified'] !== 1) {
        ems_start_session(true);
        $_SESSION = [];
        session_destroy();
        ems_clear_remember_cookie();
        echo json_encode(['valid' => false]);
        exit;
    }

    echo json_encode(['valid' => true]);
    exit;
} catch (Throwable $e) {
    // Jangan pernah logout paksa user saat gangguan DB/jaringan sementara
    http_response_code(503);
    echo json_encode(['valid' => true, 'transient_error' => true]);
    exit;
}
