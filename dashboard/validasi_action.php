<?php
require_once __DIR__ . '/../config/session_bootstrap.php';
ems_start_session();
require_once __DIR__ . '/../auth/auth_guard.php';
require __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';

// Guard role (fail-closed)
$userRole = strtolower(trim($_SESSION['user_rh']['role'] ?? ''));
$userDiv  = ems_normalize_division($_SESSION['user_rh']['division'] ?? '');
$userPos  = strtolower(trim($_SESSION['user_rh']['position'] ?? ''));
if (!ems_can_access_feature('validasi', $userRole, $userDiv, $userPos)) {
    http_response_code(403);
    exit('Akses ditolak');
}

$id  = (int)($_GET['id'] ?? 0);
$act = $_GET['act'] ?? '';

if ($id <= 0 || !in_array($act, ['approve', 'reject'])) {
    header("Location: validasi.php");
    exit;
}

$status = ($act === 'approve') ? 1 : 0;

$stmt = $pdo->prepare("
    UPDATE user_rh
    SET
        is_verified = ?,
        is_active = ?
    WHERE id = ?
");
$stmt->execute([$status, $status, $id]);

header("Location: validasi.php");
exit;
