<?php
require_once __DIR__ . '/../config/session_bootstrap.php';
ems_start_session();
require_once __DIR__ . '/../auth/auth_guard.php';
require_once __DIR__ . '/../auth/position_guard.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';

ems_require_not_trainee_html('Aksi Gaji');

$userRole = strtolower(trim($_SESSION['user_rh']['role'] ?? ''));
if (!ems_is_manager_plus_role($userRole)) {
    http_response_code(403);
    exit('Akses ditolak');
}

$id = (int)($_GET['id'] ?? 0);
$paidBy = $_SESSION['user_rh']['name'] ?? 'System';

$stmt = $pdo->prepare("
    UPDATE salary
    SET status='paid', paid_at=NOW(), paid_by=?
    WHERE id=?
");
$stmt->execute([$paidBy, $id]);

header('Location: gaji.php');
exit;
