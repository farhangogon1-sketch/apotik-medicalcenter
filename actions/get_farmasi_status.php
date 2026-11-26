<?php
require_once __DIR__ . '/../config/session_bootstrap.php';
ems_start_session();
$medicName = $_SESSION['user_rh']['name'] ?? '';
$sessionUserId = $_SESSION['user_rh']['id'] ?? 0;
ems_release_session_lock();

require __DIR__ . '/../config/database.php';
require __DIR__ . '/../config/helpers.php';

try {
    if ($medicName === '') {
        ems_json_response(['status' => 'offline']);
    }

    $stmt = $pdo->prepare("
        SELECT status
        FROM user_farmasi_status
        WHERE user_id = ?
        LIMIT 1
    ");
    $stmt->execute([$sessionUserId]);

    $status = $stmt->fetchColumn() ?: 'offline';
    ems_json_response(['status' => $status]);
} catch (Throwable $e) {
    error_log('[get_farmasi_status] ' . $e->getMessage());
    ems_json_error('Failed to load farmasi status', 503, ['status' => 'offline']);
}
