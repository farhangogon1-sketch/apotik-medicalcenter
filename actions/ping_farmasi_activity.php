<?php
require_once __DIR__ . '/../config/session_bootstrap.php';
ems_start_session();
$userId = (int)($_SESSION['user_rh']['id'] ?? 0);
ems_release_session_lock();

require __DIR__ . '/../config/database.php';

if ($userId <= 0) {
    http_response_code(204);
    exit;
}

$pdo->prepare("
    UPDATE user_farmasi_status
    SET last_activity_at = NOW()
    WHERE user_id = ?
")->execute([$userId]);

http_response_code(204);
