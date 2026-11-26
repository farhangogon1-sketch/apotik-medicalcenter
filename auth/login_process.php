<?php
// =====================================================
// LOGIN PROCESS — MULTI-DEVICE AUTH
// =====================================================

require_once __DIR__ . '/../config/session_bootstrap.php';
ems_start_session();

require __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';

// =====================================================
// AMBIL INPUT LOGIN (NAMA LENGKAP + PIN)
// =====================================================
unset($_SESSION['pending_login']);

$full_name = trim($_POST['full_name'] ?? '');
$pin       = trim($_POST['pin'] ?? '');

// Validasi awal
if ($full_name === '' || $pin === '') {
    $_SESSION['error'] = 'Form login tidak valid';
    header("Location: login.php");
    exit;
}

// =====================================================
// CARI USER BERDASARKAN NAMA LENGKAP
// =====================================================
$stmt = $pdo->prepare("SELECT * FROM user_rh WHERE full_name = ? LIMIT 1");
$stmt->execute([$full_name]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user || !password_verify($pin, $user['pin'])) {
    $_SESSION['error'] = 'Nama atau PIN salah';
    header("Location: login.php");
    exit;
}

// =====================================================
// CEK VERIFIKASI AKUN
// =====================================================
if ((int)$user['is_verified'] === 0) {
    $_SESSION['error'] = 'Akun belum diverifikasi';
    header("Location: login.php");
    exit;
}

// =====================================================
// CEK STATUS AKTIF USER (RESIGNED/NONAKTIF)
// =====================================================
if ((int)$user['is_active'] === 0) {
    $hasResigned = !empty($user['resigned_at']) || !empty(trim((string)($user['resign_reason'] ?? '')));
    $_SESSION['error'] = $hasResigned
        ? 'Akun Anda sudah dinonaktifkan. Hubungi administrator.'
        : 'Akun Anda belum aktif. Silakan tunggu aktivasi manager.';
    header("Location: login.php");
    exit;
}

// =====================================================
// CEK STATUS CUTI (INFO ONLY - TIDAK BLOKIR LOGIN)
// =====================================================
if (
    get_cuti_period_status(
        $user['cuti_start_date'] ?? null,
        $user['cuti_end_date'] ?? null,
        $user['cuti_status'] ?? null
    ) === 'active'
) {
    // Set info session untuk ditampilkan di dashboard
    $_SESSION['cuti_info'] = [
        'on_cuti' => true,
        'message' => 'Anda sedang dalam masa cuti. Sistem tetap dapat diakses.'
    ];
}

// =====================================================
// BERSIHKAN TOKEN EXPIRED & TOKEN LAMA PERANGKAT INI SAJA
// (PERANGKAT LAIN TETAP LOGIN)
// =====================================================
try {
    $pdo->prepare("DELETE FROM remember_tokens WHERE user_id = ? AND expired_at <= NOW()")
        ->execute([$user['id']]);

    if (!empty($_COOKIE['remember_login']) && str_contains($_COOKIE['remember_login'], ':')) {
        [$cookieUserId, $cookieToken] = explode(':', $_COOKIE['remember_login'], 2);
        if ((int)$cookieUserId === (int)$user['id'] && $cookieToken !== '') {
            $oldStmt = $pdo->prepare("SELECT id, token_hash FROM remember_tokens WHERE user_id = ? ORDER BY id DESC LIMIT 20");
            $oldStmt->execute([$user['id']]);
            foreach ($oldStmt->fetchAll(PDO::FETCH_ASSOC) as $oldRow) {
                if (password_verify($cookieToken, $oldRow['token_hash'])) {
                    $pdo->prepare("DELETE FROM remember_tokens WHERE id = ?")->execute([$oldRow['id']]);
                    break;
                }
            }
        }
    }
} catch (Throwable $e) {
    // Abaikan error cleanup token agar login tidak gagal 500
}

// =====================================================
// SET SESSION LOGIN
// =====================================================
ems_regenerate_session_id(true);
$_SESSION['user_rh'] = [
    'id'         => $user['id'],
    'name'       => $user['full_name'],
    'full_name'  => $user['full_name'],
    'citizen_id' => $user['citizen_id'] ?? '',
    'role'       => $user['role'],
    'position'   => ems_normalize_position($user['position'] ?? ''),
    'division'   => ems_normalize_division($user['division'] ?? '')
];

// =====================================================
// SIMPAN REMEMBER TOKEN BARU (1 TAHUN) UNTUK PERANGKAT INI
// =====================================================
$token = bin2hex(random_bytes(32));
$hash  = password_hash($token, PASSWORD_BCRYPT, ['cost' => 8]);
$exp   = date('Y-m-d H:i:s', strtotime('+365 days'));

$stmt = $pdo->prepare("
    INSERT INTO remember_tokens (user_id, token_hash, expired_at)
    VALUES (?, ?, ?)
");
$stmt->execute([$user['id'], $hash, $exp]);

ems_set_remember_cookie(
    $user['id'] . ':' . $token,
    time() + (86400 * 365)
);

// =====================================================
// REDIRECT BERDASARKAN POSITION
// =====================================================
$position = ems_normalize_position($user['position'] ?? '');

// trainee → dashboard
if ($position === 'trainee') {
    header("Location: /dashboard/index.php");
    exit;
}

// selain trainee → rekap farmasi
header("Location: /dashboard/rekap_farmasi.php");
exit;
