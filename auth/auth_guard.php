<?php
require_once __DIR__ . '/../config/session_bootstrap.php';
ems_start_session();

require __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';

function authGuardUserRhHasColumn(PDO $pdo, string $column): bool
{
    static $cache = [];

    if (array_key_exists($column, $cache)) {
        return $cache[$column];
    }

    if (isset($_SESSION['_ems_schema']['user_rh_' . $column])) {
        $cache[$column] = (bool)$_SESSION['_ems_schema']['user_rh_' . $column];
        return $cache[$column];
    }

    $stmt = $pdo->prepare("SHOW COLUMNS FROM user_rh LIKE ?");
    $stmt->execute([$column]);
    $cache[$column] = (bool)$stmt->fetch(PDO::FETCH_ASSOC);
    $_SESSION['_ems_schema']['user_rh_' . $column] = $cache[$column];

    return $cache[$column];
}

if (isset($_SESSION['user_rh'])) {
    $uid = (int)($_SESSION['user_rh']['id'] ?? 0);
    if ($uid > 0) {
        try {
            $hasDivisionColumn = authGuardUserRhHasColumn($pdo, 'division');
            $hasCitizenColumn = authGuardUserRhHasColumn($pdo, 'citizen_id');
            $divisionSelect = $hasDivisionColumn ? ', division' : '';
            $citizenSelect = $hasCitizenColumn ? ', citizen_id' : '';
            $stmt = $pdo->prepare("
                SELECT role, position, full_name, is_active, is_verified, cuti_status, cuti_start_date, cuti_end_date{$citizenSelect}{$divisionSelect}
                FROM user_rh 
                WHERE id = ? 
                LIMIT 1
            ");
            $stmt->execute([$uid]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row && (int)($row['is_active'] ?? 0) === 1 && (int)($row['is_verified'] ?? 0) === 1) {
                $dbRole = trim((string)($row['role'] ?? ''));
                $_SESSION['user_rh']['role'] = $dbRole !== '' ? $dbRole : 'Staff';
                $_SESSION['user_rh']['position'] = ems_normalize_position($row['position'] ?? '');
                if ($hasCitizenColumn) {
                    $_SESSION['user_rh']['citizen_id'] = $row['citizen_id'] ?? ($_SESSION['user_rh']['citizen_id'] ?? '');
                }
                $_SESSION['user_rh']['cuti_status'] = $row['cuti_status'] ?? null;
                $_SESSION['user_rh']['cuti_start_date'] = $row['cuti_start_date'] ?? null;
                $_SESSION['user_rh']['cuti_end_date'] = $row['cuti_end_date'] ?? null;
                $_SESSION['user_rh']['division'] = ems_normalize_division($row['division'] ?? ($_SESSION['user_rh']['division'] ?? ''));
                // Keep backward-compatible name keys in sync
                if (!empty($row['full_name'])) {
                    $_SESSION['user_rh']['name'] = $row['full_name'];
                    $_SESSION['user_rh']['full_name'] = $row['full_name'];
                }
            } else {
                // User deleted atau dinonaktifkan
                unset($_SESSION['user_rh']);
                ems_clear_remember_cookie();
                header("Location: /auth/login.php");
                exit;
            }
        } catch (Throwable $e) {
            // Soft-fail: still normalize whatever is in session
            $sessionRole = trim((string)($_SESSION['user_rh']['role'] ?? ''));
            $_SESSION['user_rh']['role'] = $sessionRole !== '' ? $sessionRole : 'Staff';
            $_SESSION['user_rh']['position'] = ems_normalize_position($_SESSION['user_rh']['position'] ?? '');
        }
    } else {
        $sessionRole = trim((string)($_SESSION['user_rh']['role'] ?? ''));
        $_SESSION['user_rh']['role'] = $sessionRole !== '' ? $sessionRole : 'Staff';
        $_SESSION['user_rh']['position'] = ems_normalize_position($_SESSION['user_rh']['position'] ?? '');
    }

    $currentScript = basename((string)($_SERVER['PHP_SELF'] ?? ''));
    $currentPath = str_replace('\\', '/', (string)($_SERVER['PHP_SELF'] ?? ''));
    if ($currentScript !== '' && str_contains($currentPath, '/dashboard/')) {
        ems_enforce_dashboard_page_access(
            $_SESSION['user_rh']['division'] ?? '',
            $currentScript,
            '/dashboard/index.php'
        );
    }

    return;
}

if (!empty($_COOKIE['remember_login']) && str_contains($_COOKIE['remember_login'], ':')) {

    [$userId, $token] = explode(':', $_COOKIE['remember_login'], 2);
    $userId = (int)$userId;

    if ($userId > 0 && $token !== '') {
        try {
            $stmt = $pdo->prepare("
                SELECT * FROM remember_tokens
                WHERE user_id = ?
                  AND expired_at > NOW()
            ");
            $stmt->execute([$userId]);
            $tokens = $stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($tokens as $row) {
                if (password_verify($token, $row['token_hash'])) {

                    $stmt = $pdo->prepare("SELECT * FROM user_rh WHERE id = ? LIMIT 1");
                    $stmt->execute([$userId]);
                    $user = $stmt->fetch(PDO::FETCH_ASSOC);

                    if ($user && (int)($user['is_active'] ?? 0) === 1 && (int)($user['is_verified'] ?? 0) === 1) {
                        $rememberRole = trim((string)($user['role'] ?? ''));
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
                            'cuti_end_date'   => $user['cuti_end_date'] ?? null
                        ];

                        $currentScript = basename((string)($_SERVER['PHP_SELF'] ?? ''));
                        $currentPath = str_replace('\\', '/', (string)($_SERVER['PHP_SELF'] ?? ''));
                        if ($currentScript !== '' && str_contains($currentPath, '/dashboard/')) {
                            ems_enforce_dashboard_page_access(
                                $_SESSION['user_rh']['division'] ?? '',
                                $currentScript,
                                '/dashboard/index.php'
                            );
                        }

                        return;
                    }
                }
            }
        } catch (Throwable $e) {
            // Fallback ke login saat remember token / query bermasalah
        }
    }
}

// Cookie invalid → hapus
ems_clear_remember_cookie();
header("Location: /auth/login.php");
exit;
