<?php
require_once __DIR__ . '/../config/session_bootstrap.php';
ems_start_session();
// =======================================
// ERROR LOG CONFIG (PRODUCTION SAFE)
// =======================================
ini_set('log_errors', 1);
ini_set('display_errors', 0); // JANGAN tampilkan ke user
ini_set(
    'error_log',
    __DIR__ . '/../storage/error_log.txt'
);

function formatDuration($seconds)
{
    $seconds = (int)$seconds;
    if ($seconds <= 0) return '0j 0m';

    $hours = floor($seconds / 3600);
    $minutes = floor(($seconds % 3600) / 60);

    return "{$hours}j {$minutes}m";
}

function formatJoinDurationDetailed(?string $tanggalMasuk): string
{
    if (empty($tanggalMasuk)) {
        return '-';
    }

    try {
        $start = new DateTime((string)$tanggalMasuk);
        $now = new DateTime();

        if ($start > $now) {
            return '-';
        }

        $diff = $start->diff($now);
        $months = ((int)$diff->y * 12) + (int)$diff->m;
        $days = (int)$diff->d;
        $hours = ((int)$diff->h) + (((int)$diff->days) * 24);

        if ($months >= 1) {
            return "{$months} bulan {$days} hari";
        }

        if ((int)$diff->days >= 1) {
            return "{$diff->days} hari";
        }

        return "{$hours} jam";
    } catch (Throwable $e) {
        return '-';
    }
}

// Helper log function
function app_log($message)
{
    $line = '[' . date('Y-m-d H:i:s') . '] ' . $message . PHP_EOL;
    error_log($line, 3, __DIR__ . '/../storage/error_log.txt');
}

function farmasiNormalizeCitizenId(string $citizenId): string
{
    $clean = preg_replace('/[^A-Za-z0-9]/', '', trim($citizenId));
    return strtoupper((string)$clean);
}

function farmasiSalesHasColumn(PDO $pdo, string $column): bool
{
    static $cache = [];

    if (array_key_exists($column, $cache)) {
        return $cache[$column];
    }

    if (isset($_SESSION['_ems_schema']['sales_col_' . $column])) {
        $cache[$column] = (bool)$_SESSION['_ems_schema']['sales_col_' . $column];
        return $cache[$column];
    }

    try {
        $stmt = $pdo->prepare("SHOW COLUMNS FROM sales LIKE ?");
        $stmt->execute([$column]);
        $cache[$column] = (bool)$stmt->fetch(PDO::FETCH_ASSOC);
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['_ems_schema']['sales_col_' . $column] = $cache[$column];
        }
    } catch (Throwable $e) {
        $cache[$column] = false;
    }

    return $cache[$column];
}

function farmasiTableExists(PDO $pdo, string $table): bool
{
    static $cache = [];

    if (array_key_exists($table, $cache)) {
        return $cache[$table];
    }

    if (isset($_SESSION['_ems_schema']['table_' . $table])) {
        $cache[$table] = (bool)$_SESSION['_ems_schema']['table_' . $table];
        return $cache[$table];
    }

    try {
        $stmt = $pdo->prepare("SHOW TABLES LIKE ?");
        $stmt->execute([$table]);
        $cache[$table] = (bool)$stmt->fetchColumn();
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['_ems_schema']['table_' . $table] = $cache[$table];
        }
    } catch (Throwable $e) {
        $cache[$table] = false;
    }

    return $cache[$table];
}

function ensureSalesCitizenIdColumn(PDO $pdo): bool
{
    if (farmasiSalesHasColumn($pdo, 'citizen_id')) {
        return true;
    }

    try {
        $pdo->exec("ALTER TABLE sales ADD COLUMN citizen_id VARCHAR(64) NULL DEFAULT NULL AFTER consumer_name");
    } catch (Throwable $e) {
        // Abaikan jika sudah ada atau tidak punya izin ALTER
    }

    try {
        $stmt = $pdo->query("SHOW COLUMNS FROM sales LIKE 'citizen_id'");
        if ($stmt && $stmt->fetch(PDO::FETCH_ASSOC)) {
            try {
                $pdo->exec("CREATE INDEX idx_sales_citizen_id ON sales (citizen_id)");
            } catch (Throwable $e) {
                // Abaikan jika index sudah ada
            }
            return true;
        }
    } catch (Throwable $e) {
        // Abaikan
    }

    return false;
}

function farmasiConsumerNameComparable(string $name): string
{
    $name = preg_replace("/[^\p{L}\p{N}\s'\-]/u", ' ', $name);
    $name = preg_replace('/\s+/u', ' ', (string)$name);

    return trim(mb_strtolower($name, 'UTF-8'));
}

function farmasiConsumerNameDisplay(string $name): string
{
    $clean = preg_replace("/[^\p{L}\p{N}\s'\-]/u", ' ', $name);
    $clean = preg_replace('/\s+/u', ' ', (string)$clean);
    $clean = trim((string)$clean);
    if ($clean === '') {
        return '';
    }

    return mb_convert_case($clean, MB_CASE_TITLE, 'UTF-8');
}

function farmasiConsumerNameKey(string $name): string
{
    $normalized = farmasiConsumerNameComparable($name);
    if ($normalized === '') {
        return '';
    }

    $tokens = preg_split('/\s+/u', $normalized) ?: [];
    $tokens = array_values(array_filter($tokens, static function ($token) {
        return $token !== '';
    }));
    sort($tokens, SORT_STRING);

    return implode(' ', $tokens);
}

function farmasiAsciiLower(string $value): string
{
    $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
    if ($ascii === false) {
        $ascii = $value;
    }

    return strtolower($ascii);
}

function farmasiNormalizeLooseAscii(string $value): string
{
    $value = farmasiAsciiLower($value);
    $value = preg_replace('/([a-z])\1+/i', '$1', $value);
    $value = preg_replace('/\s+/u', ' ', $value);

    return trim((string)$value);
}

function farmasiTokenDistance(string $left, string $right): int
{
    $left = farmasiNormalizeLooseAscii($left);
    $right = farmasiNormalizeLooseAscii($right);

    if ($left === $right) {
        return 0;
    }

    return levenshtein($left, $right);
}

function farmasiTokenEquivalent(string $left, string $right): bool
{
    $left = farmasiNormalizeLooseAscii($left);
    $right = farmasiNormalizeLooseAscii($right);

    if ($left === '' || $right === '') {
        return false;
    }

    if ($left === $right) {
        return true;
    }

    if (str_contains($left, $right) || str_contains($right, $left)) {
        return true;
    }

    $distance = levenshtein($left, $right);
    $maxLen = max(strlen($left), strlen($right));

    if ($maxLen <= 5) {
        return $distance <= 1;
    }

    if ($maxLen <= 8) {
        return $distance <= 2;
    }

    return $distance <= 3;
}

function farmasiConsumerNamesEquivalent(string $inputName, string $existingName): bool
{
    $inputComparable = farmasiConsumerNameComparable($inputName);
    $existingComparable = farmasiConsumerNameComparable($existingName);

    if ($inputComparable === '' || $existingComparable === '') {
        return false;
    }

    if ($inputComparable === $existingComparable) {
        return true;
    }

    $inputKey = farmasiConsumerNameKey($inputComparable);
    $existingKey = farmasiConsumerNameKey($existingComparable);
    if ($inputKey !== '' && $inputKey === $existingKey) {
        return true;
    }

    $inputAscii = farmasiNormalizeLooseAscii($inputComparable);
    $existingAscii = farmasiNormalizeLooseAscii($existingComparable);
    $distance = levenshtein($inputAscii, $existingAscii);
    $maxLen = max(strlen($inputAscii), strlen($existingAscii));

    if ($maxLen <= 8) {
        if ($distance <= 1) {
            return true;
        }
    } elseif ($maxLen <= 14) {
        if ($distance <= 2) {
            return true;
        }
    } elseif ($distance <= 3) {
        return true;
    }

    $inputTokens = preg_split('/\s+/u', $inputComparable) ?: [];
    $existingTokens = preg_split('/\s+/u', $existingComparable) ?: [];

    if (count($inputTokens) !== count($existingTokens) || empty($inputTokens)) {
        return false;
    }

    sort($inputTokens, SORT_STRING);
    sort($existingTokens, SORT_STRING);

    $matched = 0;
    $totalDistance = 0;

    foreach ($inputTokens as $index => $token) {
        $other = $existingTokens[$index] ?? '';
        if (!farmasiTokenEquivalent($token, $other)) {
            return false;
        }
        $matched++;
        $totalDistance += farmasiTokenDistance($token, $other);
    }

    if ($matched === 0) {
        return false;
    }

    return $totalDistance <= max(2, $matched * 2);
}

function farmasiFindEquivalentConsumerNames(string $canonicalName, array $existingNames): array
{
    $matches = [];

    foreach ($existingNames as $existingName) {
        if (!is_string($existingName)) {
            continue;
        }

        $existingName = trim($existingName);
        if ($existingName === '') {
            continue;
        }

        if (strcasecmp($existingName, $canonicalName) === 0) {
            continue;
        }

        if (farmasiConsumerNamesEquivalent($canonicalName, $existingName)) {
            $matches[] = $existingName;
        }
    }

    return array_values(array_unique($matches));
}

function fetchCitizenConsumerMap(PDO $pdo, bool $hasSalesCitizenCol, bool $hasSalesIdentityCol, bool $hasIdentityMaster, int $limit = 0): array
{
    $map = [];
    $limitClause = $limit > 0 ? (' LIMIT ' . (int)$limit) : '';

    // 1) Prioritas utama: warga/pasien yang sudah pernah beli di sales
    try {
        if ($hasSalesCitizenCol && $hasSalesIdentityCol && $hasIdentityMaster) {
            $sql = "
                SELECT
                    s.citizen_id AS sales_citizen_id,
                    im.citizen_id AS master_citizen_id,
                    s.consumer_name
                FROM sales s
                LEFT JOIN identity_master im ON im.id = s.identity_id
                WHERE (s.citizen_id IS NOT NULL AND TRIM(s.citizen_id) <> '')
                   OR (im.citizen_id IS NOT NULL AND TRIM(im.citizen_id) <> '')
                ORDER BY s.id DESC{$limitClause}
            ";
        } elseif ($hasSalesCitizenCol) {
            $sql = "
                SELECT citizen_id AS sales_citizen_id, consumer_name
                FROM sales
                WHERE citizen_id IS NOT NULL
                  AND TRIM(citizen_id) <> ''
                ORDER BY id DESC{$limitClause}
            ";
        } elseif ($hasSalesIdentityCol && $hasIdentityMaster) {
            $sql = "
                SELECT im.citizen_id AS master_citizen_id, s.consumer_name
                FROM sales s
                INNER JOIN identity_master im ON im.id = s.identity_id
                WHERE im.citizen_id IS NOT NULL
                  AND TRIM(im.citizen_id) <> ''
                ORDER BY s.id DESC{$limitClause}
            ";
        } else {
            $sql = '';
        }

        if ($sql !== '') {
            $rows = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $r) {
                $rawCid = trim((string)($r['sales_citizen_id'] ?? ''));
                if ($rawCid === '') {
                    $rawCid = trim((string)($r['master_citizen_id'] ?? ''));
                }
                $cid = farmasiNormalizeCitizenId($rawCid);
                $cname = trim((string)($r['consumer_name'] ?? ''));
                if ($cid === '') continue;
                if (!isset($map[$cid]) || $map[$cid] === '') {
                    $map[$cid] = $cname;
                }
            }
        }
    } catch (Throwable $e) {
        // Abaikan
    }

    // 2) Master identitas warga (identity_master)
    if ($hasIdentityMaster) {
        try {
            $rows = $pdo->query("
                SELECT citizen_id, TRIM(CONCAT(COALESCE(first_name, ''), ' ', COALESCE(last_name, ''))) AS full_name
                FROM identity_master
                WHERE citizen_id IS NOT NULL
                  AND TRIM(citizen_id) <> ''
                ORDER BY id DESC{$limitClause}
            ")->fetchAll(PDO::FETCH_ASSOC);

            foreach ($rows as $r) {
                $cid = farmasiNormalizeCitizenId((string)($r['citizen_id'] ?? ''));
                $cname = trim((string)($r['full_name'] ?? ''));
                if ($cid === '') continue;
                if (!isset($map[$cid]) || $map[$cid] === '') {
                    $map[$cid] = $cname;
                }
            }
        } catch (Throwable $e) {
            // Abaikan jika query identity_master gagal
        }
    }

    if ($limit === 0) {
        // 3) Riwayat versi identitas warga (identity_versions)
        if (farmasiTableExists($pdo, 'identity_versions')) {
            try {
                $rows = $pdo->query("
                    SELECT citizen_id, TRIM(CONCAT(COALESCE(first_name, ''), ' ', COALESCE(last_name, ''))) AS full_name
                    FROM identity_versions
                    WHERE citizen_id IS NOT NULL
                      AND TRIM(citizen_id) <> ''
                    ORDER BY id DESC
                ")->fetchAll(PDO::FETCH_ASSOC);

                foreach ($rows as $r) {
                    $cid = farmasiNormalizeCitizenId((string)($r['citizen_id'] ?? ''));
                    $cname = trim((string)($r['full_name'] ?? ''));
                    if ($cid === '') continue;
                    if (!isset($map[$cid]) || $map[$cid] === '') {
                        $map[$cid] = $cname;
                    }
                }
            } catch (Throwable $e) {
                // Abaikan jika query identity_versions gagal
            }
        }

        // 4) Rekam medis pasien (medical_records)
        if (farmasiTableExists($pdo, 'medical_records')) {
            try {
                $hasMrCid = $_SESSION['_ems_schema']['mr_patient_citizen_id'] ?? null;
                if ($hasMrCid === null) {
                    $stmtMrCol = $pdo->query("SHOW COLUMNS FROM medical_records LIKE 'patient_citizen_id'");
                    $hasMrCid = (bool)($stmtMrCol && $stmtMrCol->fetch(PDO::FETCH_ASSOC));
                    if (session_status() === PHP_SESSION_ACTIVE) {
                        $_SESSION['_ems_schema']['mr_patient_citizen_id'] = $hasMrCid;
                    }
                }
                if ($hasMrCid) {
                    $rows = $pdo->query("
                        SELECT patient_citizen_id AS citizen_id, patient_name AS full_name
                        FROM medical_records
                        WHERE patient_citizen_id IS NOT NULL
                          AND TRIM(patient_citizen_id) <> ''
                          AND patient_name IS NOT NULL
                          AND TRIM(patient_name) <> ''
                        ORDER BY id DESC
                    ")->fetchAll(PDO::FETCH_ASSOC);

                    foreach ($rows as $r) {
                        $cid = farmasiNormalizeCitizenId((string)($r['citizen_id'] ?? ''));
                        $cname = trim((string)($r['full_name'] ?? ''));
                        if ($cid === '' || $cname === '') continue;
                        if (!isset($map[$cid]) || $map[$cid] === '') {
                            $map[$cid] = $cname;
                        }
                    }
                }
            } catch (Throwable $e) {
                // Abaikan
            }
        }
    }

    return $map;
}

function farmasiLookupConsumerByCitizenId(PDO $pdo, string $citizenId, bool $hasSalesCitizenCol, bool $hasSalesIdentityCol, bool $hasIdentityMaster): string
{
    $cid = farmasiNormalizeCitizenId($citizenId);
    if ($cid === '') {
        return '';
    }

    if ($hasSalesCitizenCol) {
        try {
            $stmt = $pdo->prepare("
                SELECT consumer_name
                FROM sales
                WHERE UPPER(TRIM(citizen_id)) = ?
                  AND consumer_name IS NOT NULL
                  AND TRIM(consumer_name) <> ''
                ORDER BY id DESC
                LIMIT 1
            ");
            $stmt->execute([$cid]);
            $name = trim((string)($stmt->fetchColumn() ?: ''));
            if ($name !== '') {
                return $name;
            }
        } catch (Throwable $e) {
            // Abaikan
        }
    }

    if ($hasSalesIdentityCol && $hasIdentityMaster) {
        try {
            $stmt = $pdo->prepare("
                SELECT s.consumer_name
                FROM sales s
                INNER JOIN identity_master im ON im.id = s.identity_id
                WHERE UPPER(TRIM(im.citizen_id)) = ?
                  AND s.consumer_name IS NOT NULL
                  AND TRIM(s.consumer_name) <> ''
                ORDER BY s.id DESC
                LIMIT 1
            ");
            $stmt->execute([$cid]);
            $name = trim((string)($stmt->fetchColumn() ?: ''));
            if ($name !== '') {
                return $name;
            }
        } catch (Throwable $e) {
            // Abaikan
        }
    }

    if ($hasIdentityMaster) {
        try {
            $stmt = $pdo->prepare("
                SELECT TRIM(CONCAT(COALESCE(first_name, ''), ' ', COALESCE(last_name, ''))) AS full_name
                FROM identity_master
                WHERE UPPER(TRIM(citizen_id)) = ?
                ORDER BY id DESC
                LIMIT 1
            ");
            $stmt->execute([$cid]);
            $name = trim((string)($stmt->fetchColumn() ?: ''));
            if ($name !== '') {
                return $name;
            }
        } catch (Throwable $e) {
            // Abaikan
        }
    }

    if (farmasiTableExists($pdo, 'identity_versions')) {
        try {
            $stmt = $pdo->prepare("
                SELECT TRIM(CONCAT(COALESCE(first_name, ''), ' ', COALESCE(last_name, ''))) AS full_name
                FROM identity_versions
                WHERE UPPER(TRIM(citizen_id)) = ?
                ORDER BY id DESC
                LIMIT 1
            ");
            $stmt->execute([$cid]);
            $name = trim((string)($stmt->fetchColumn() ?: ''));
            if ($name !== '') {
                return $name;
            }
        } catch (Throwable $e) {
            // Abaikan
        }
    }

    if (farmasiTableExists($pdo, 'medical_records')) {
        try {
            $stmtMrCol = $pdo->query("SHOW COLUMNS FROM medical_records LIKE 'patient_citizen_id'");
            if ($stmtMrCol && $stmtMrCol->fetch(PDO::FETCH_ASSOC)) {
                $stmt = $pdo->prepare("
                    SELECT patient_name
                    FROM medical_records
                    WHERE UPPER(TRIM(patient_citizen_id)) = ?
                      AND patient_name IS NOT NULL
                      AND TRIM(patient_name) <> ''
                    ORDER BY id DESC
                    LIMIT 1
                ");
                $stmt->execute([$cid]);
                $name = trim((string)($stmt->fetchColumn() ?: ''));
                if ($name !== '') {
                    return $name;
                }
            }
        } catch (Throwable $e) {
            // Abaikan
        }
    }

    return '';
}

function ensureFarmasiOnline(PDO $pdo, int $userId, string $medicName, string $medicJabatan, bool $confirmActivity = false): void
{
    if ($userId <= 0) {
        return;
    }

    $lastConfirmSql = $confirmActivity ? 'last_confirm_at = NOW(),' : '';

    $stmtStatus = $pdo->prepare("
        INSERT INTO user_farmasi_status
            (user_id, status, last_activity_at, last_confirm_at, auto_offline_at)
        VALUES
            (?, 'online', NOW(), " . ($confirmActivity ? "NOW()" : "NULL") . ", NULL)
        ON DUPLICATE KEY UPDATE
            status = 'online',
            last_activity_at = NOW(),
            {$lastConfirmSql}
            auto_offline_at = NULL,
            updated_at = NOW()
    ");
    $stmtStatus->execute([$userId]);

    $stmtCheckSession = $pdo->prepare("
        SELECT id
        FROM user_farmasi_sessions
        WHERE user_id = ?
          AND session_end IS NULL
        LIMIT 1
    ");
    $stmtCheckSession->execute([$userId]);
    $activeSessionId = $stmtCheckSession->fetchColumn();

    if (!$activeSessionId) {
        $stmtCreateSession = $pdo->prepare("
            INSERT INTO user_farmasi_sessions
                (user_id, medic_name, medic_jabatan, session_start)
            VALUES
                (?, ?, ?, NOW())
        ");
        $stmtCreateSession->execute([
            $userId,
            $medicName,
            $medicJabatan
        ]);
    }
}

require_once __DIR__ . '/../auth/auth_guard.php';
require_once __DIR__ . '/../auth/csrf.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/date_range.php'; // hasilkan $rangeStart, $rangeEnd, $rangeLabel
require_once __DIR__ . '/../assets/design/ui/icon.php';

// Block access for users on cuti
require_not_on_cuti('/dashboard/pengajuan_cuti_resign.php');

// ===============================
// HARD GUARD date_range (WAJIB DI HOSTING)
// ===============================
$range       = $range       ?? 'today';
$rangeLabel  = $rangeLabel  ?? 'Hari ini';
$rangeStart  = $rangeStart  ?? date('Y-m-d 00:00:00');
$rangeEnd    = $rangeEnd    ?? date('Y-m-d 23:59:59');
$weeks       = $weeks       ?? [];
$startDT     = $startDT     ?? new DateTime($rangeStart);
$endDT       = $endDT       ?? new DateTime($rangeEnd);

$user = $_SESSION['user_rh'] ?? [];

if (empty($user['name']) || empty($user['position'])) {
    // Redirect ke login jika session invalid
    header('Location: ' . ems_url('/auth/login.php?error=session_expired'));
    exit;
}

$medicName    = $user['name'] ?? '';
$medicJabatan = ems_position_label($user['position'] ?? '');
$medicRole    = $user['role'] ?? '';
$userId       = (int)($user['id'] ?? 0);

$stmtCurrentUser = $pdo->prepare("
    SELECT tanggal_masuk, citizen_id, batch
    FROM user_rh
    WHERE id = ?
    LIMIT 1
");
$stmtCurrentUser->execute([$userId]);
$currentUserProfile = $stmtCurrentUser->fetch(PDO::FETCH_ASSOC) ?: [];

$missingProfileFields = [];
if (empty($currentUserProfile['tanggal_masuk'])) {
    $missingProfileFields[] = 'Tanggal join ke iMe Medical Center';
}
if (empty($currentUserProfile['citizen_id'])) {
    $missingProfileFields[] = 'Citizen ID';
}
if (empty($currentUserProfile['batch'])) {
    $missingProfileFields[] = 'Batch';
}
$profileIncompleteForFarmasi = !empty($missingProfileFields);

// ===============================
// VALIDASI AKSES REKAP FARMASI
// ===============================
// aturan:
// - trainee tidak boleh
// - selain trainee boleh

$position = strtolower(trim($medicJabatan));
$canAccessFarmasi = ems_can_access_feature('farmasi', $medicRole, $user['division'] ?? '', $user['position'] ?? '');

if (!$canAccessFarmasi) {
    http_response_code(403);
    include __DIR__ . '/../partials/header.php';
?>
    <div class="card access-card">
        <h3 class="access-title">Akses Ditolak</h3>
        <p class="access-copy">
            Akun dengan jabatan <strong><?= htmlspecialchars($medicJabatan ?: ucfirst($position ?: '-')) ?></strong>
            tidak memiliki izin untuk mengakses
            <strong>Rekap Farmasi</strong>.
        </p>
        <a href="/dashboard/index.php" class="btn-secondary top-spaced-button">
            Kembali ke Dashboard
        </a>
    </div>
<?php
    include __DIR__ . '/../partials/footer.php';
    exit;
}

$avatarInitials = initialsFromName($medicName);
$avatarColor    = avatarColorFromName($medicName);

$messages = $_SESSION['flash_messages'] ?? [];
$warnings = $_SESSION['flash_warnings'] ?? [];
$errors   = $_SESSION['flash_errors']   ?? [];
unset($_SESSION['flash_messages'], $_SESSION['flash_warnings'], $_SESSION['flash_errors']);

$shouldClearForm = !empty($_SESSION['clear_form'] ?? false);
unset($_SESSION['clear_form']);

// Flag sementara untuk request POST saat ini
$clearFormNextLoad = false;

// Tanggal lokal hari ini (WITA)
$todayDate = date('Y-m-d');
$hasSalesCitizenCol = ensureSalesCitizenIdColumn($pdo) || farmasiSalesHasColumn($pdo, 'citizen_id');
$hasSalesIdentityCol = farmasiSalesHasColumn($pdo, 'identity_id');
$hasIdentityMaster = farmasiTableExists($pdo, 'identity_master');

if (isset($_GET['ajax_citizen_map']) && $_GET['ajax_citizen_map'] === '1') {
    ems_release_session_lock();
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $fullMap = fetchCitizenConsumerMap($pdo, $hasSalesCitizenCol, $hasSalesIdentityCol, $hasIdentityMaster, 0);
    echo json_encode([
        'map' => $fullMap,
    ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if (isset($_GET['ajax_citizen_lookup']) && $_GET['ajax_citizen_lookup'] === '1') {
    ems_release_session_lock();
    header('Content-Type: application/json; charset=utf-8');
    $lookupCid = farmasiNormalizeCitizenId((string)($_GET['citizen_id'] ?? ''));
    $foundName = $lookupCid !== ''
        ? farmasiLookupConsumerByCitizenId($pdo, $lookupCid, $hasSalesCitizenCol, $hasSalesIdentityCol, $hasIdentityMaster)
        : '';
    echo json_encode([
        'found'         => $foundName !== '',
        'citizen_id'    => $lookupCid,
        'consumer_name' => $foundName,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if (isset($_GET['ajax_citizen_suggest']) && $_GET['ajax_citizen_suggest'] === '1') {
    ems_release_session_lock();
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');

    $rawQ = trim((string)($_GET['q'] ?? ''));
    $normCidQ = farmasiNormalizeCitizenId($rawQ);
    $normNameQ = mb_strtolower($rawQ, 'UTF-8');
    $allMap = fetchCitizenConsumerMap($pdo, $hasSalesCitizenCol, $hasSalesIdentityCol, $hasIdentityMaster, 0);

    $prefixMatches = [];
    $otherMatches = [];

    foreach ($allMap as $cidOpt => $cnameOpt) {
        $cidUpper = (string)$cidOpt;
        $cnameStr = (string)$cnameOpt;
        $cnameLower = mb_strtolower($cnameStr, 'UTF-8');

        $isCidPrefix = ($normCidQ !== '' && str_starts_with($cidUpper, $normCidQ));
        $isCidMatch = ($normCidQ !== '' && str_contains($cidUpper, $normCidQ));
        $isNameMatch = ($normNameQ !== '' && str_contains($cnameLower, $normNameQ));

        if ($rawQ === '' || $isCidMatch || $isNameMatch) {
            $item = [
                'citizen_id'    => $cidUpper,
                'consumer_name' => $cnameStr,
            ];
            if ($isCidPrefix) {
                $prefixMatches[] = $item;
            } else {
                $otherMatches[] = $item;
            }
            if ((count($prefixMatches) + count($otherMatches)) >= 60 && $rawQ !== '') {
                break;
            }
        }
    }

    $items = array_slice(array_merge($prefixMatches, $otherMatches), 0, 15);
    echo json_encode([
        'items' => $items,
    ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

// Muat 150 pasien terbaru secara cepat saat render awal; histori lengkap di-hydrate asinkron via ?ajax_citizen_map=1
$citizenConsumerMap = fetchCitizenConsumerMap($pdo, $hasSalesCitizenCol, $hasSalesIdentityCol, $hasIdentityMaster, 150);

// ===============================
// TOTAL TRANSAKSI MINGGU BERJALAN (SENIN–MINGGU)
// ===============================
$weekStart = date('Y-m-d 00:00:00', strtotime('monday this week'));
$weekEnd   = date('Y-m-d 23:59:59', strtotime('sunday this week'));

$weeklyTxCount = 0;

if (!empty($_SESSION['user_rh']['id'])) {
    $stmtWeekly = $pdo->prepare("
        SELECT COUNT(*) 
        FROM sales
        WHERE medic_user_id = :uid
          AND created_at BETWEEN :start AND :end
    ");
    $stmtWeekly->execute([
        ':uid'   => $_SESSION['user_rh']['id'],
        ':start' => $weekStart,
        ':end'   => $weekEnd,
    ]);

    $weeklyTxCount = (int)$stmtWeekly->fetchColumn();
}

// Flag untuk PRG
$redirectAfterPost = false;

// ======================================================
// HANDLE REQUEST POST (SEMUA ACTION FORM DI SINI)
// ======================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // 2.6) Hapus banyak transaksi (checkbox + bulk delete)
    if ($action === 'delete_selected') {
        // Auto-set dari session jika kosong
        if ($medicName === '' || $medicJabatan === '') {
            if (!empty($_SESSION['user_rh']['name']) && !empty($_SESSION['user_rh']['position'])) {
                $medicName = $_SESSION['user_rh']['name'];
                $medicJabatan = $_SESSION['user_rh']['position'];
                $medicRole = $_SESSION['user_rh']['role'] ?? '';
            } else {
                $errors[] = "Session login tidak valid. Silakan login ulang.";
            }
        }

        // Lanjutkan validasi setelah auto-set
        if (empty($errors) && ($medicName === '' || $medicJabatan === '')) {
            $errors[] = "Set dulu nama petugas medis sebelum input transaksi.";
        } else {
            $ids = $_POST['sale_ids'] ?? [];
            if (!is_array($ids) || empty($ids)) {
                $errors[] = "Tidak ada transaksi yang dipilih untuk dihapus.";
            } else {
                // Sanitasi -> integer > 0
                $cleanIds = [];
                foreach ($ids as $id) {
                    $id = (int)$id;
                    if ($id > 0) {
                        $cleanIds[] = $id;
                    }
                }

                if (empty($cleanIds)) {
                    $errors[] = "ID transaksi tidak valid.";
                } else {
                    $placeholders = implode(',', array_fill(0, count($cleanIds), '?'));
                    $params       = $cleanIds;
                    $params[]     = $medicName;

                    $stmtDel = $pdo->prepare("
                        DELETE FROM sales
                        WHERE id IN ($placeholders)
                          AND medic_name = ?
                    ");
                    $stmtDel->execute($params);
                    $deleted = $stmtDel->rowCount();

                    if ($deleted > 0) {
                        $messages[] = "{$deleted} transaksi berhasil dihapus (sesuai hak akses Anda).";

                        /* =====================================================
                           LOG ACTIVITY (HAPUS TRANSAKSI)
                           ===================================================== */
                        try {
                            $description = "Menghapus {$deleted} transaksi";

                            $logActivity = $pdo->prepare("
                                INSERT INTO farmasi_activities 
                                    (activity_type, medic_user_id, medic_name, description)
                                VALUES (?, ?, ?, ?)
                            ");

                            $logActivity->execute([
                                'delete',
                                $_SESSION['user_rh']['id'] ?? 0,
                                $medicName,
                                $description
                            ]);
                        } catch (Exception $e) {
                            error_log('[ACTIVITY LOG ERROR] ' . $e->getMessage());
                        }
                        /* ===================================================== */
                    } else {
                        $errors[] = "Tidak ada transaksi yang dapat dihapus. Pastikan transaksi milik Anda.";
                    }
                }
            }
        }

        $redirectAfterPost = true;
    }

    // 3) Tambah transaksi penjualan (bisa beberapa paket sekaligus)
    if ($action === 'add_sale') {
        // ===============================
        // COOLDOWN ANTI-SPAM (SERVER - SESSION BASED)
        // ===============================
        $nowTs = time();

        // Inisialisasi jika belum ada
        if (!isset($_SESSION['last_tx_ts'])) {
            $_SESSION['last_tx_ts'] = 0;
        }

        // Hitung selisih detik
        $diffSeconds = $nowTs - (int)$_SESSION['last_tx_ts'];

        // Cooldown FIXED 10 detik (ANTI SPAM KLIK)
        // ini BUKAN fairness dan BUKAN limit harian
        if ($diffSeconds < 10) {
            $remain = 10 - $diffSeconds;
            $errors[] = "Mohon tunggu {$remain} detik sebelum input transaksi berikutnya.";
        }

        $postedToken = $_POST['tx_token'] ?? '';

        if (
            empty($postedToken) ||
            empty($_SESSION['tx_token']) ||
            !hash_equals($_SESSION['tx_token'], $postedToken)
        ) {
            $errors[] = 'Permintaan tidak valid atau sudah diproses.';
        } elseif ($profileIncompleteForFarmasi) {
            $errors[] = 'Transaksi tidak dapat disimpan. Lengkapi dulu: ' . implode(', ', $missingProfileFields) . '.';
        } else {

            unset($_SESSION['tx_token']);

            if ($medicName === '' || $medicJabatan === '') {
                $errors[] = "Set dulu nama petugas medis sebelum input transaksi.";
            } else {
                try {
                    // Sinkronkan status lebih awal agar tombol simpan tidak terblokir
                    // hanya karena status sebelumnya masih OFFLINE.
                    ensureFarmasiOnline($pdo, $userId, $medicName, $medicJabatan, false);
                } catch (Throwable $e) {
                    app_log('[FARMASI AUTO-ONLINE ERROR] user_id=' . $userId . ' | error=' . $e->getMessage());
                }

                // ===============================
                // AMBIL INPUT CITIZEN ID + NAMA KONSUMEN
                // ===============================
                $rawCitizenId = trim((string)($_POST['citizen_id'] ?? ''));
                $citizenId = farmasiNormalizeCitizenId($rawCitizenId);
                $rawConsumerName = trim((string)($_POST['consumer_name'] ?? ''));
                $consumerName = farmasiConsumerNameDisplay($rawConsumerName);

                $packageMainRaw = trim((string)($_POST['package_main'] ?? ''));
                $isCustomPackage = $packageMainRaw === 'custom';
                $pkgMainId    = $isCustomPackage ? 0 : (int)$packageMainRaw;
                $pkgBandageId = (int)($_POST['package_bandage'] ?? 0);
                $pkgIfaksId   = (int)($_POST['package_ifaks'] ?? 0);
                $pkgPainId    = (int)($_POST['package_painkiller'] ?? 0);

                $forceOverLimit = isset($_POST['force_overlimit']) && $_POST['force_overlimit'] === '1';

                if ($citizenId === '') {
                    $errors[] = "Citizen ID konsumen wajib diisi.";
                } elseif (!preg_match('/^[A-Z0-9]+$/', $citizenId)) {
                    $errors[] = "Citizen ID hanya boleh berisi huruf dan angka tanpa spasi.";
                }

                if ($consumerName === '') {
                    $errors[] = "Nama konsumen wajib diisi.";
                }

                $identityId = null;
                if (empty($errors) && $hasIdentityMaster) {
                    try {
                        $stmtIdentity = $pdo->prepare("SELECT id FROM identity_master WHERE UPPER(TRIM(citizen_id)) = ? LIMIT 1");
                        $stmtIdentity->execute([$citizenId]);
                        $foundIdentityId = $stmtIdentity->fetchColumn();
                        if ($foundIdentityId) {
                            $identityId = (int)$foundIdentityId;
                        }
                    } catch (Throwable $e) {
                        $identityId = null;
                    }
                }

                // ===============================
                // KUMPULKAN PAKET DIPILIH
                // ===============================
                $selectedIds = [];
                if ($pkgMainId > 0)    $selectedIds[] = $pkgMainId;
                if ($pkgBandageId > 0) $selectedIds[] = $pkgBandageId;
                if ($pkgIfaksId > 0)   $selectedIds[] = $pkgIfaksId;
                if ($pkgPainId > 0)    $selectedIds[] = $pkgPainId;

                if (empty($selectedIds) && empty($errors)) {
                    $errors[] = "Pilih minimal satu paket.";
                }

                // ===============================
                // AMBIL DETAIL PAKET DARI DB
                // ===============================
                if (empty($errors)) {
                    $placeholders = implode(',', array_fill(0, count($selectedIds), '?'));
                    $stmtPkg = $pdo->prepare("SELECT * FROM packages WHERE id IN ($placeholders)");
                    $stmtPkg->execute($selectedIds);
                    $rows = $stmtPkg->fetchAll(PDO::FETCH_ASSOC);

                    $packagesSelected = [];
                    foreach ($rows as $r) {
                        $packagesSelected[(int)$r['id']] = $r;
                    }

                    foreach ($selectedIds as $id) {
                        if (!isset($packagesSelected[$id])) {
                            $errors[] = "Ada paket yang tidak ditemukan di database.";
                            break;
                        }
                    }
                }

                $transactionStarted = false;

                // ===============================
                // HITUNG TOTAL ITEM BARU
                // ===============================
                if (empty($errors)) {
                    $pdo->beginTransaction();
                    $transactionStarted = true;

                    $addBandage = 0;
                    $addIfaks   = 0;
                    $addPain    = 0;

                    foreach ($selectedIds as $id) {
                        $p = $packagesSelected[$id];
                        $addBandage += (int)$p['bandage_qty'];
                        $addIfaks   += (int)$p['ifaks_qty'];
                        $addPain    += (int)$p['painkiller_qty'];
                    }

                    // ===============================
                    // TOTAL HARI INI (DETEKSI HANYA BERDASARKAN CITIZEN ID)
                    // ===============================
                    $totals = [
                        'total_bandage' => 0,
                        'total_ifaks' => 0,
                        'total_painkiller' => 0,
                    ];

                    $selectCheckCols = "s.qty_bandage, s.qty_ifaks, s.qty_painkiller";
                    $joinCheckSql = "";
                    if ($hasSalesCitizenCol) {
                        $selectCheckCols .= ", s.citizen_id AS sales_citizen_id";
                    }
                    if ($hasSalesIdentityCol && $hasIdentityMaster) {
                        $selectCheckCols .= ", im.citizen_id AS master_citizen_id";
                        $joinCheckSql = "LEFT JOIN identity_master im ON im.id = s.identity_id";
                    }

                    if ($hasSalesCitizenCol || ($hasSalesIdentityCol && $hasIdentityMaster)) {
                        try {
                            $stmt = $pdo->prepare("
                                SELECT {$selectCheckCols}
                                FROM sales s
                                {$joinCheckSql}
                                WHERE DATE(s.created_at) = :today
                            ");
                            $stmt->execute([':today' => $todayDate]);
                            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                                $rowCid = farmasiNormalizeCitizenId((string)(($r['sales_citizen_id'] ?? '') !== '' ? $r['sales_citizen_id'] : ($r['master_citizen_id'] ?? '')));
                                if ($rowCid !== '' && $rowCid === $citizenId) {
                                    $totals['total_bandage'] += (int)$r['qty_bandage'];
                                    $totals['total_ifaks'] += (int)$r['qty_ifaks'];
                                    $totals['total_painkiller'] += (int)$r['qty_painkiller'];
                                }
                            }
                        } catch (Throwable $e) {
                            app_log('DAILY CHECK ERROR: ' . $e->getMessage());
                        }
                    }

                    // ===============================
                    // VALIDASI 1 CITIZEN ID = 1 TRANSAKSI / HARI (SERVER)
                    // ===============================
                    $totalToday =
                        (int)$totals['total_bandage'] +
                        (int)$totals['total_ifaks'] +
                        (int)$totals['total_painkiller'];

                    if ($totalToday > 0) {
                        $errors[] = "Citizen ID {$citizenId} sudah melakukan transaksi hari ini.";
                    }

                    $newBandage = $totals['total_bandage'] + $addBandage;
                    $newIfaks   = $totals['total_ifaks'] + $addIfaks;
                    $newPain    = $totals['total_painkiller'] + $addPain;

                    // ===============================
                    // BATAS HARIAN
                    // ===============================
                    $maxBandage = 30;
                    $maxIfaks   = 10;
                    $maxPain    = 10;

                    $overLimit = false;

                    if ($newBandage > $maxBandage) {
                        $warnings[] = "{$consumerName} (Citizen ID: {$citizenId}) melebihi batas BANDAGE ({$newBandage}/{$maxBandage}).";
                        $overLimit = true;
                    }
                    if ($newIfaks > $maxIfaks) {
                        $warnings[] = "{$consumerName} (Citizen ID: {$citizenId}) melebihi batas IFAKS ({$newIfaks}/{$maxIfaks}).";
                        $overLimit = true;
                    }
                    if ($newPain > $maxPain) {
                        $warnings[] = "{$consumerName} (Citizen ID: {$citizenId}) melebihi batas PAINKILLER ({$newPain}/{$maxPain}).";
                        $overLimit = true;
                    }

                    if ($overLimit && !$forceOverLimit) {
                        $errors[] = "Transaksi dibatalkan karena melebihi batas harian.";
                    }
                }

                // ===============================
                // SERVER SIDE FAIRNESS LOCK
                // ===============================
                if (empty($errors)) {

                    $stmtFair = $pdo->query("
                        SELECT
                            ufs.user_id AS user_id,
                            COALESCE(COUNT(s.id), 0) AS total
                        FROM user_farmasi_status ufs
                        LEFT JOIN sales s
                            ON s.medic_user_id = ufs.user_id
                        AND DATE(s.created_at) = CURDATE()
                        WHERE ufs.status = 'online'
                        GROUP BY ufs.user_id
                        ORDER BY total ASC
                    ");

                    $rows = $stmtFair->fetchAll(PDO::FETCH_ASSOC);
                    $lowest = $rows[0] ?? null;

                    if ($lowest && (int)$lowest['user_id'] !== (int)$_SESSION['user_rh']['id']) {

                        $current = null;
                        foreach ($rows as $r) {
                            if ((int)$r['user_id'] === (int)$_SESSION['user_rh']['id']) {
                                $current = $r;
                                break;
                            }
                        }

                        if ($current && ((int)$current['total'] - (int)$lowest['total']) >= 10) {
                            $warnings[] =
                                'Distribusi transaksi tidak seimbang. ' .
                                'Pertimbangkan mengarahkan konsumen ke petugas medis lain.';
                        }
                    }
                }

                // ===============================
                // INSERT TRANSAKSI (AMAN + SESSION FIX)
                // ===============================
                if (empty($errors)) {

                    $now    = date('Y-m-d H:i:s');

                    $insertColumns = [
                        'consumer_name',
                        'medic_name',
                        'medic_user_id',
                        'medic_jabatan',
                        'package_id',
                        'package_name',
                        'price',
                        'qty_bandage',
                        'qty_ifaks',
                        'qty_painkiller',
                        'created_at',
                        'tx_hash',
                    ];
                    $insertPlaceholders = [
                        ':cname',
                        ':mname',
                        ':muid',
                        ':mjab',
                        ':pid',
                        ':pname',
                        ':price',
                        ':qb',
                        ':qi',
                        ':qp',
                        ':created',
                        ':tx',
                    ];

                    if ($hasSalesCitizenCol) {
                        array_unshift($insertColumns, 'citizen_id');
                        array_unshift($insertPlaceholders, ':citizen_id');
                    }
                    if ($hasSalesIdentityCol) {
                        array_unshift($insertColumns, 'identity_id');
                        array_unshift($insertPlaceholders, ':identity_id');
                    }

                    $stmtInsert = $pdo->prepare(
                        "INSERT INTO sales (" . implode(', ', $insertColumns) . ") VALUES (" . implode(', ', $insertPlaceholders) . ")"
                    );

                    try {
                        // ===============================
                        // INSERT SALES
                        // custom => 1 baris "Paket Custom"
                        // selain custom => tetap per paket
                        // ===============================
                        if ($isCustomPackage) {
                            $customPrice = 0;
                            $customBandage = 0;
                            $customIfaks = 0;
                            $customPain = 0;
                            $customPackageId = (int)($selectedIds[0] ?? 0);

                            foreach ($selectedIds as $id) {
                                $p = $packagesSelected[$id];
                                $customPrice += (int)$p['price'];
                                $customBandage += (int)$p['bandage_qty'];
                                $customIfaks += (int)$p['ifaks_qty'];
                                $customPain += (int)$p['painkiller_qty'];
                            }

                            $txHash = hash('sha256', $postedToken . '|custom');

                            $insertParams = [
                                ':cname'   => $consumerName,
                                ':mname'   => $medicName,
                                ':muid'    => $userId,
                                ':mjab'    => $medicJabatan,
                                ':pid'     => $customPackageId,
                                ':pname'   => 'Paket Custom',
                                ':price'   => $customPrice,
                                ':qb'      => $customBandage,
                                ':qi'      => $customIfaks,
                                ':qp'      => $customPain,
                                ':created' => $now,
                                ':tx'      => $txHash,
                            ];
                            if ($hasSalesCitizenCol) {
                                $insertParams[':citizen_id'] = $citizenId;
                            }
                            if ($hasSalesIdentityCol) {
                                $insertParams[':identity_id'] = $identityId;
                            }

                            $stmtInsert->execute($insertParams);
                        } else {
                            foreach ($selectedIds as $id) {
                                $p = $packagesSelected[$id];

                                $txHash = hash('sha256', $postedToken . '|' . $id);

                                $insertParams = [
                                    ':cname'   => $consumerName,
                                    ':mname'   => $medicName,
                                    ':muid'    => $userId,
                                    ':mjab'    => $medicJabatan,
                                    ':pid'     => (int)$p['id'],
                                    ':pname'   => $p['name'],
                                    ':price'   => (int)$p['price'],
                                    ':qb'      => (int)$p['bandage_qty'],
                                    ':qi'      => (int)$p['ifaks_qty'],
                                    ':qp'      => (int)$p['painkiller_qty'],
                                    ':created' => $now,
                                    ':tx'      => $txHash,
                                ];
                                if ($hasSalesCitizenCol) {
                                    $insertParams[':citizen_id'] = $citizenId;
                                }
                                if ($hasSalesIdentityCol) {
                                    $insertParams[':identity_id'] = $identityId;
                                }

                                $stmtInsert->execute($insertParams);
                            }
                        }

                        /* =====================================================
                           LOG ACTIVITY (TRANSAKSI BARU)
                           ===================================================== */
                        try {
                            // Hitung total dari data yang sudah ada
                            $logTotalBandage = 0;
                            $logTotalIfaks = 0;
                            $logTotalPain = 0;
                            $logTotalPrice = 0;

                            foreach ($selectedIds as $id) {
                                $p = $packagesSelected[$id];
                                $logTotalBandage += (int)$p['bandage_qty'];
                                $logTotalIfaks   += (int)$p['ifaks_qty'];
                                $logTotalPain    += (int)$p['painkiller_qty'];
                                $logTotalPrice   += (int)$p['price'];
                            }

                            // Buat deskripsi singkat
                            $itemsText = [];
                            if ($logTotalBandage > 0) $itemsText[] = "{$logTotalBandage} Bandage";
                            if ($logTotalIfaks > 0) $itemsText[] = "{$logTotalIfaks} IFAKS";
                            if ($logTotalPain > 0) $itemsText[] = "{$logTotalPain} Painkiller";

                            $description = sprintf(
                                'Transaksi: %s [%s] - %s (%s)',
                                $consumerName,
                                $citizenId,
                                implode(', ', $itemsText),
                                dollar($logTotalPrice)
                            );

                            $logActivity = $pdo->prepare("
                                INSERT INTO farmasi_activities 
                                    (activity_type, medic_user_id, medic_name, description)
                                VALUES (?, ?, ?, ?)
                            ");

                            $logActivity->execute([
                                'transaction',
                                $userId,
                                $medicName,
                                $description
                            ]);
                        } catch (Exception $e) {
                            error_log('[ACTIVITY LOG ERROR] ' . $e->getMessage());
                        }
                        /* ===================================================== */

                        // ======================================================
                        // UPDATE STATUS FARMASI → ONLINE (AKTIVITAS VALID)
                        // ======================================================
                        ensureFarmasiOnline($pdo, $userId, $medicName, $medicJabatan, true);

                        // ===============================
                        // UPDATE COOLDOWN TIMESTAMP
                        // ===============================
                        $_SESSION['last_tx_ts'] = time();

                        $messages[] = "Transaksi {$consumerName} (Citizen ID: {$citizenId}) berhasil disimpan (" . count($selectedIds) . " paket).";
                        $clearFormNextLoad = true;
                    } catch (PDOException $e) {
                        if ($transactionStarted && $pdo->inTransaction()) {
                            $pdo->rollBack();
                        }

                        $dbMessage = $e->getMessage();
                        if (
                            $e->getCode() === '23000' &&
                            (
                                stripos($dbMessage, 'uniq_tx_hash') !== false ||
                                stripos($dbMessage, 'tx_hash') !== false
                            )
                        ) {
                            $warnings[] = 'Transaksi ini sudah pernah diproses.';
                        } else {
                            app_log(
                                '[FARMASI INSERT ERROR] ' .
                                    'consumer=' . $consumerName .
                                    ' | user_id=' . $userId .
                                    ' | package_main=' . $packageMainRaw .
                                    ' | selected_ids=' . json_encode($selectedIds) .
                                    ' | error=' . $dbMessage
                            );
                            $errors[] = 'Terjadi kesalahan sistem saat menyimpan transaksi.';
                        }
                    } catch (Throwable $e) {
                        if ($transactionStarted && $pdo->inTransaction()) {
                            $pdo->rollBack();
                        }
                        app_log('[FARMASI TRANSACTION ERROR] ' . $e->getMessage());
                        $errors[] = 'Terjadi kesalahan sistem saat memproses transaksi.';
                    }
                }

                if ($transactionStarted && $pdo->inTransaction()) {
                    if (empty($errors)) {
                        $pdo->commit();
                    } else {
                        $pdo->rollBack();
                    }
                }
            }
        }

        $redirectAfterPost = true;
    }
}

// ======================================================
// POST-REDIRECT-GET: lakukan redirect setelah POST
// ======================================================
if ($redirectAfterPost) {
    // simpan pesan ke session agar bisa ditampilkan setelah redirect
    $_SESSION['flash_messages'] = $messages;
    $_SESSION['flash_warnings'] = $warnings;
    $_SESSION['flash_errors']   = $errors;

    // kalau transaksi barusan sukses, beri tanda untuk kosongkan form setelah redirect
    if ($clearFormNextLoad) {
        $_SESSION['clear_form'] = true;
    }

    // redirect ke URL yang sama tapi dengan GET (tanpa resubmit)
    $redirectUrl = strtok($_SERVER['REQUEST_URI'], '#');
    header('Location: ' . $redirectUrl);
    exit;
}

// Siapkan token form & CSRF sebelum melepas kunci session agar query berat & render tidak menahan navigasi tab/tablet
if (empty($_SESSION['tx_token'])) {
    $_SESSION['tx_token'] = bin2hex(random_bytes(32));
}
generateCsrfToken();
$activeUserIdForPage = (int)($_SESSION['user_rh']['id'] ?? 0);
ems_release_session_lock();


// -------------------------------------------
// Data untuk tampilan: paket & konsumen
// -------------------------------------------

// Ambil semua paket
$packages = $pdo->query("SELECT * FROM packages ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);

// Kelompokkan paket menjadi 4 kategori
$paketAB            = []; // Paket A / B (combo)
$bandagePackages    = [];
$ifaksPackages      = [];
$painkillerPackages = [];

$packagesById = [];

foreach ($packages as $p) {
    $id   = (int)$p['id'];
    $name = strtoupper($p['name']);

    $packagesById[$id] = [
        'name'       => $p['name'],
        'price'      => (int)$p['price'],
        'bandage'    => (int)$p['bandage_qty'],
        'ifaks'      => (int)$p['ifaks_qty'],
        'painkiller' => (int)$p['painkiller_qty'],
    ];

    $isSingleBandage    = ($p['bandage_qty'] > 0 && $p['ifaks_qty'] == 0 && $p['painkiller_qty'] == 0);
    $isSingleIfaks      = ($p['ifaks_qty'] > 0 && $p['bandage_qty'] == 0 && $p['painkiller_qty'] == 0);
    $isSinglePainkiller = ($p['painkiller_qty'] > 0 && $p['bandage_qty'] == 0 && $p['ifaks_qty'] == 0);

    if (strpos($name, 'PAKET') === 0 || (!$isSingleBandage && !$isSingleIfaks && !$isSinglePainkiller)) {
        $paketAB[] = $p;
    } elseif ($isSingleBandage) {
        $bandagePackages[] = $p;
    } elseif ($isSingleIfaks) {
        $ifaksPackages[] = $p;
    } elseif ($isSinglePainkiller) {
        $painkillerPackages[] = $p;
    }
}

// ===============================
// HITUNG HARGA REAL PER PCS DARI DB
// ===============================
$pricePerPcs = [
    'bandage'    => 0,
    'ifaks'      => 0,
    'painkiller' => 0,
];

foreach ($packages as $p) {
    if ($p['bandage_qty'] > 0 && $p['ifaks_qty'] == 0 && $p['painkiller_qty'] == 0) {
        $pricePerPcs['bandage'] = (int)($p['price'] / max(1, $p['bandage_qty']));
    }
    if ($p['ifaks_qty'] > 0 && $p['bandage_qty'] == 0 && $p['painkiller_qty'] == 0) {
        $pricePerPcs['ifaks'] = (int)($p['price'] / max(1, $p['ifaks_qty']));
    }
    if ($p['painkiller_qty'] > 0 && $p['bandage_qty'] == 0 && $p['ifaks_qty'] == 0) {
        $pricePerPcs['painkiller'] = (int)($p['price'] / max(1, $p['painkiller_qty']));
    }
}

$stmtOnlineMedics = $pdo->query("
    SELECT
        ufs.user_id,
        ur.full_name AS medic_name,
        ur.position  AS medic_jabatan,
        ur.role AS medic_role,
        ur.division AS medic_division,
        ur.batch AS medic_batch,
        ur.tanggal_masuk,
        COUNT(s.id)  AS total_transaksi,
        COALESCE(SUM(s.price),0) AS total_pendapatan,
        FLOOR(COALESCE(SUM(s.price),0) * 0.4) AS bonus_40,
        (SELECT COUNT(*) FROM sales WHERE medic_user_id = ufs.user_id) AS total_transaksi_semua,
        
        -- TAMBAHAN: HITUNG TRANSAKSI MINGGU INI
        (SELECT COUNT(*)
         FROM sales
         WHERE medic_user_id = ufs.user_id
           AND created_at >= DATE_FORMAT(NOW(), '%Y-%m-%d 00:00:00') - INTERVAL (WEEKDAY(NOW())) DAY
           AND created_at <  DATE_FORMAT(NOW(), '%Y-%m-%d 23:59:59') + INTERVAL (6 - WEEKDAY(NOW())) DAY
        ) AS weekly_transaksi,
        
        -- TAMBAHAN: HITUNG JAM ONLINE MINGGU INI
        (SELECT COALESCE(SUM(duration_seconds), 0)
         FROM user_farmasi_sessions
         WHERE user_id = ufs.user_id
           AND session_start >= DATE_FORMAT(NOW(), '%Y-%m-%d 00:00:00') - INTERVAL (WEEKDAY(NOW())) DAY
           AND session_start <  DATE_FORMAT(NOW(), '%Y-%m-%d 23:59:59') + INTERVAL (6 - WEEKDAY(NOW())) DAY
        ) AS weekly_online_seconds
        
    FROM user_farmasi_status ufs
    JOIN user_rh ur
        ON ur.id = ufs.user_id
    LEFT JOIN sales s
        ON s.medic_user_id = ufs.user_id
       AND DATE(s.created_at) = CURDATE()
    WHERE ufs.status = 'online'
    GROUP BY ufs.user_id, ur.full_name, ur.position, ur.role, ur.division, ur.batch, ur.tanggal_masuk
    ORDER BY total_transaksi ASC, total_pendapatan ASC
");

$onlineMedics = $stmtOnlineMedics->fetchAll(PDO::FETCH_ASSOC);

// FORMAT DURASI UNTUK TAMPILAN
foreach ($onlineMedics as &$m) {
    $seconds = (int)($m['weekly_online_seconds'] ?? 0);
    $hours = floor($seconds / 3600);
    $minutes = floor(($seconds % 3600) / 60);
    $secs = $seconds % 60;
    $m['weekly_online_text'] = "{$hours}j {$minutes}m {$secs}d";
    $m['join_duration_text'] = formatJoinDurationDetailed($m['tanggal_masuk'] ?? null);
    $m['medic_role_label'] = ems_role_label($m['medic_role'] ?? '');
    $m['medic_division_label'] = ems_normalize_division($m['medic_division'] ?? '') ?: '-';
    $m['medic_position_label'] = ems_position_label($m['medic_jabatan'] ?? '');
}
unset($m);

// ======================================================
// FAIRNESS MEDIS (SELISIH >= 5 TRANSAKSI)
// ======================================================
$FAIRNESS_REDIRECT = null;

if (!empty($onlineMedics) && !empty($_SESSION['user_rh']['id'])) {
    $activeUserId = (int)$_SESSION['user_rh']['id'];

    $lowestMedic  = $onlineMedics[0]; // paling sedikit
    $currentMedic = null;

    foreach ($onlineMedics as $m) {
        if ((int)$m['user_id'] === $activeUserId) {
            $currentMedic = $m;
            break;
        }
    }

    // VALIDASI KETAT
    if (
        $currentMedic &&
        $lowestMedic &&
        (int)$currentMedic['user_id'] !== (int)$lowestMedic['user_id']
    ) {
        $diff = (int)$currentMedic['total_transaksi']
            - (int)$lowestMedic['total_transaksi'];

        // HARUS BENAR-BENAR >= 5
        // if ($diff >= 15) {
        //     $FAIRNESS_REDIRECT = [
        //         'medic_name'       => $lowestMedic['medic_name'],
        //         'medic_jabatan'    => $lowestMedic['medic_jabatan'],
        //         'total_transaksi'  => (int)$lowestMedic['total_transaksi'],
        //         'selisih'          => $diff
        //     ];
        // }
    }
}

// Totals & detail harian per Citizen ID untuk limit-check di JS (DETEKSI HANYA VIA CITIZEN ID)
$dailyTotalsJS = [];
$dailyDetailJS = [];

if ($hasSalesCitizenCol || ($hasSalesIdentityCol && $hasIdentityMaster)) {
    try {
        $dailyCols = "s.consumer_name, s.medic_name, s.package_name, s.created_at, s.qty_bandage, s.qty_ifaks, s.qty_painkiller";
        $dailyJoinSql = "";
        if ($hasSalesCitizenCol) {
            $dailyCols .= ", s.citizen_id AS sales_citizen_id";
        }
        if ($hasSalesIdentityCol && $hasIdentityMaster) {
            $dailyCols .= ", im.citizen_id AS master_citizen_id";
            $dailyJoinSql = "LEFT JOIN identity_master im ON im.id = s.identity_id";
        }

        $stmtDailyRows = $pdo->prepare("
            SELECT {$dailyCols}
            FROM sales s
            {$dailyJoinSql}
            WHERE DATE(s.created_at) = :today
            ORDER BY s.created_at ASC
        ");
        $stmtDailyRows->execute([':today' => $todayDate]);
        $detailRows = $stmtDailyRows->fetchAll(PDO::FETCH_ASSOC);

        foreach ($detailRows as $row) {
            $rawCid = trim((string)($row['sales_citizen_id'] ?? ''));
            if ($rawCid === '') {
                $rawCid = trim((string)($row['master_citizen_id'] ?? ''));
            }
            $key = farmasiNormalizeCitizenId($rawCid);
            if ($key === '') {
                continue;
            }

            if (!isset($dailyTotalsJS[$key])) {
                $dailyTotalsJS[$key] = [
                    'bandage'    => 0,
                    'ifaks'      => 0,
                    'painkiller' => 0,
                ];
            }
            $dailyTotalsJS[$key]['bandage']    += (int)$row['qty_bandage'];
            $dailyTotalsJS[$key]['ifaks']      += (int)$row['qty_ifaks'];
            $dailyTotalsJS[$key]['painkiller'] += (int)$row['qty_painkiller'];

            if (!isset($dailyDetailJS[$key])) {
                $dailyDetailJS[$key] = [];
            }
            $dailyDetailJS[$key][] = [
                'citizen_id'    => $key,
                'consumer_name' => trim((string)$row['consumer_name']),
                'medic'         => $row['medic_name'],
                'package'       => $row['package_name'],
                'time'          => formatTanggalID($row['created_at']),
                'bandage'       => (int)$row['qty_bandage'],
                'ifaks'         => (int)$row['qty_ifaks'],
                'painkiller'    => (int)$row['qty_painkiller'],
            ];
        }
    } catch (Throwable $e) {
        app_log('DAILY SUMMARY ERROR: ' . $e->getMessage());
        $dailyTotalsJS = [];
        $dailyDetailJS = [];
    }
}

// Ambil data transaksi sesuai filter tanggal.
// Default: hanya transaksi milik medis aktif (session).
// Jika ?show_all=1 → tampilkan semua medis.
$useIdentityJoin = ($hasSalesIdentityCol && $hasIdentityMaster);
$selectCitizen = $useIdentityJoin ? ", im.citizen_id AS master_citizen_id" : "";
$salesJoin = $useIdentityJoin ? "LEFT JOIN identity_master im ON im.id = s.identity_id" : "";

$sqlSales = "
    SELECT s.*{$selectCitizen}
    FROM sales s
    {$salesJoin}
    WHERE s.created_at >= :start
      AND s.created_at <  DATE_ADD(:end, INTERVAL 1 SECOND)
";

$paramsSales = [
    ':start' => $rangeStart,
    ':end'   => $rangeEnd,
];

$showAll = isset($_GET['show_all']) && $_GET['show_all'] === '1';

// Kalau TIDAK show_all dan ada medis aktif → filter berdasarkan medic_name
if (!$showAll && $medicName !== '') {
    $sqlSales .= " AND s.medic_name = :mname";
    $paramsSales[':mname'] = $medicName;
}

$sqlSales .= " ORDER BY s.created_at DESC";

$stmtSales = $pdo->prepare($sqlSales);
$stmtSales->execute($paramsSales);
$filteredSales = $stmtSales->fetchAll(PDO::FETCH_ASSOC);

foreach ($filteredSales as &$saleRow) {
    $rawCid = trim((string)($saleRow['citizen_id'] ?? ''));
    if ($rawCid === '') {
        $rawCid = trim((string)($saleRow['master_citizen_id'] ?? ''));
    }
    $saleRow['display_citizen_id'] = farmasiNormalizeCitizenId($rawCid);
}
unset($saleRow);

// ======================================================
// EXPORT EXCEL (FINAL - SATU KALI SAJA)
// ======================================================

// =====================
// SET NAMA FILE EXPORT
// =====================
$fileName = 'rekap_farmasi_' . date('Ymd_His') . '.xls';

// =====================
// SUMBER DATA EXPORT
// =====================
$rowsExport = $filteredSales;

// Rekapan bonus: selalu berdasarkan medis aktif (session)
$singleMedicStats = null;

if ($medicName !== '') {
    $stmtSingle = $pdo->prepare("
        SELECT
            medic_user_id,
            MAX(medic_name) AS medic_name,
            MAX(medic_jabatan) AS medic_jabatan,
            COUNT(*) AS total_transaksi,
            SUM(qty_bandage + qty_ifaks + qty_painkiller) AS total_item,
            SUM(price) AS total_harga,
            FLOOR(SUM(price) * 0.4) AS bonus_40
        FROM sales
        WHERE created_at BETWEEN :start AND :end
        AND medic_user_id = :uid
        GROUP BY medic_user_id
        LIMIT 1
    ");
    $stmtSingle->execute([
        ':start' => $rangeStart,
        ':end'   => $rangeEnd,
        ':uid'   => $_SESSION['user_rh']['id'],
    ]);
    $singleMedicStats = $stmtSingle->fetch(PDO::FETCH_ASSOC) ?: null;
}

// ======================================================
// TOTAL TRANSAKSI HARI INI (KHUSUS TODAY, TIDAK TERPENGARUH FILTER)
// ======================================================
$todayStats = null;

if (!empty($_SESSION['user_rh']['id'])) {
    $stmtToday = $pdo->prepare("
        SELECT 
            COUNT(*) AS total_transaksi,
            SUM(qty_bandage + qty_ifaks + qty_painkiller) AS total_item,
            COALESCE(SUM(price),0) AS total_harga,
            FLOOR(COALESCE(SUM(price),0) * 0.4) AS bonus_40
        FROM sales
        WHERE DATE(created_at) = CURDATE()
          AND medic_user_id = :uid
    ");
    $stmtToday->execute([
        ':uid' => $_SESSION['user_rh']['id'],
    ]);

    $todayStats = $stmtToday->fetch(PDO::FETCH_ASSOC) ?: null;
}

// Untuk form custom date supaya tetap isi
$fromDateInput = ($range === 'custom' && $startDT instanceof DateTime)
    ? $startDT->format('Y-m-d')
    : '';

$toDateInput = ($range === 'custom' && $endDT instanceof DateTime)
    ? $endDT->format('Y-m-d')
    : '';

$canAcknowledgeIncomingLetter = ems_is_letter_receiver_role($medicRole);
$incomingLetterAlerts = [];
$incomingLetterAlertCount = 0;

try {
    $stmtIncomingLetters = $pdo->query("
        SELECT
            id,
            letter_code,
            institution_name,
            sender_name,
            sender_phone,
            meeting_topic,
            appointment_date,
            appointment_time,
            target_user_id,
            target_name_snapshot,
            target_role_snapshot,
            submitted_at
        FROM incoming_letters
        WHERE status = 'unread'
        ORDER BY submitted_at DESC
        LIMIT 5
    ");
    $incomingLetterAlerts = $stmtIncomingLetters->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $incomingLetterAlertCount = (int)$pdo->query("
        SELECT COUNT(*)
        FROM incoming_letters
        WHERE status = 'unread'
    ")->fetchColumn();
} catch (Throwable $e) {
    $incomingLetterAlerts = [];
    $incomingLetterAlertCount = 0;
}

?>
<?php
$pageTitle = 'Rekap Farmasi EMS';
include __DIR__ . '/../partials/header.php';
include __DIR__ . '/../partials/sidebar.php';
?>
<section class="content">
    <!-- ===== CONTENT ===== -->
    <div class="page page-shell">

        <h1 class="page-title">Rekap Farmasi EMS</h1>

        <p class="section-intro">
            Input penjualan Bandage / IFAKS / Painkiller dengan batas harian per konsumen.
        </p>

        <!-- NOTIFIKASI -->
        <?php foreach ($messages as $m): ?>
            <div class="alert alert-info"><?= htmlspecialchars($m) ?></div>
        <?php endforeach; ?>
        <?php foreach ($warnings as $w): ?>
            <div class="alert alert-warning"><?= htmlspecialchars($w) ?></div>
        <?php endforeach; ?>
        <?php foreach ($errors as $e): ?>
            <div class="alert alert-error"><?= htmlspecialchars($e) ?></div>
        <?php endforeach; ?>

        <?php if (!empty($incomingLetterAlerts)): ?>
            <div class="card card-section">
                <div class="card-header-between">
                    <div>
                        <div class="card-header">Surat Masuk Belum Dibaca</div>
                        <p class="muted-copy-tight">
                            Ada <strong><?= (int)$incomingLetterAlertCount ?></strong> surat masuk. Medis lain bisa bantu menginfokan ke manager.
                        </p>
                    </div>
                    <?php if ($canAcknowledgeIncomingLetter): ?>
                        <a href="surat_menyurat.php" class="btn-secondary">
                            <?= ems_icon('document-text', 'h-4 w-4') ?> <span>Lihat Semua</span>
                        </a>
                    <?php else: ?>
                        <span class="badge-counter">Info Manager</span>
                    <?php endif; ?>
                </div>

                <div class="space-y-2 mt-3" style="max-height: 400px; overflow-y: auto;">
                    <?php foreach ($incomingLetterAlerts as $letter): ?>
                        <div class="rounded-xl border border-amber-500 bg-amber-50 px-4 py-3.5">
                            <div class="flex flex-col gap-2 md:flex-row md:items-start md:justify-between">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <strong class="text-amber-700"><?= htmlspecialchars((string)$letter['institution_name']) ?></strong>
                                        <span class="meta-text-xs"><?= htmlspecialchars((string)$letter['letter_code']) ?></span>
                                    </div>
                                    <div class="text-sm text-amber-900 mt-1"><?= htmlspecialchars((string)$letter['meeting_topic']) ?></div>
                                    <div class="meta-text-xs mt-1">
                                        Pengirim: <strong><?= htmlspecialchars((string)$letter['sender_name']) ?></strong> · <?= htmlspecialchars((string)$letter['sender_phone']) ?>
                                    </div>
                                    <div class="meta-text-xs">
                                        Jadwal: <strong><?= htmlspecialchars((string)$letter['appointment_date']) ?></strong> <?= htmlspecialchars(substr((string)$letter['appointment_time'], 0, 5)) ?> WIB ·
                                        Tujuan: <strong><?= htmlspecialchars((string)$letter['target_name_snapshot']) ?></strong> (<?= htmlspecialchars((string)$letter['target_role_snapshot']) ?>)
                                    </div>
                                    <div class="meta-text-xs">
                                        Tanggal Dibuat: <?= htmlspecialchars((string)$letter['submitted_at']) ?>
                                    </div>
                                </div>

                                <?php if ($canAcknowledgeIncomingLetter): ?>
                                    <div class="flex flex-wrap items-center gap-2 md:justify-end">
                                        <form method="POST" action="surat_menyurat_action.php" class="inline">
                                            <?= csrfField(); ?>
                                            <input type="hidden" name="action" value="mark_incoming_read">
                                            <input type="hidden" name="letter_id" value="<?= (int)$letter['id'] ?>">
                                            <input type="hidden" name="redirect_to" value="rekap_farmasi.php">
                                            <button type="submit" class="btn-success">
                                                <?= ems_icon('check-circle', 'h-4 w-4') ?> <span>Tandai Dibaca</span>
                                            </button>
                                        </form>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <!-- Card Petugas Medis (hanya muncul jika BELUM ada petugas) -->

        <?php if ($medicName): ?>
            <!-- Card Input Transaksi -->
            <div class="card">
                <div class="card-header card-header-actions card-header-flex">
                    <div class="card-header-actions-title">
                        Input Transaksi Baru
                    </div>
                </div>

                <?php if ($medicName): ?>
                    <?php
                    // Ambil status farmasi (aman, fallback offline)
                    $stmt = $pdo->prepare("
                        SELECT status 
                        FROM user_farmasi_status 
                        WHERE user_id = ?
                    ");
                    $stmt->execute([$_SESSION['user_rh']['id']]);
                    $statusFarmasi = $stmt->fetchColumn() ?: 'offline';
                    $isOnline = $statusFarmasi === 'online';
                    ?>

                    <div class="medic-info">
                        <div class="medic-name">
                            Anda telah login sebagai
                            <strong><?= htmlspecialchars($medicName) ?></strong>
                            <span class="medic-role">(<?= htmlspecialchars($medicJabatan) ?>)</span>
                        </div>

                        <div class="medic-status">
                            <span id="farmasiStatusBadge"
                                data-status="<?= $isOnline ? 'online' : 'offline' ?>"
                                class="status-badge <?= $isOnline ? 'status-online' : 'status-offline' ?> status-clickable"
                                title="Klik untuk ubah status">
                                <span class="dot"></span>
                                <span id="farmasiStatusText">
                                    <?= $isOnline ? ' ONLINE' : ' OFFLINE' ?>
                                </span>
                            </span>
                        </div>
                    </div>

                    <!-- <div id="dailyNotice" class="info-notice">
                        <strong>Informasi:</strong><br>
                        <strong>1 konsumen / pasien hanya diperbolehkan melakukan 1 transaksi dalam 1 hari.</strong><br>
                        Jika pasien menyatakan belum pernah membeli hari ini,
                        <em>kemungkinan nama pasien telah digunakan oleh temannya atau orang lain</em>.
                        Mohon lakukan konfirmasi berdasarkan
                        <a href="/dashboard/konsumen.php"
                            target="_blank"
                            class="info-link">
                            riwayat transaksi
                        </a>
                        yang ditampilkan oleh sistem.
                    </div> -->
                <?php endif; ?>

                <!-- NOTICE COOLDOWN GLOBAL (REALTIME) -->
                <div id="cooldownNotice" class="notice-box notice-info">
                </div>

                <?php if ($profileIncompleteForFarmasi): ?>
                    <div id="profileRequirementNotice" class="notice-box notice-danger" style="display: block;">
                        <strong>Data profil belum lengkap</strong><br><br>
                        Transaksi farmasi belum bisa disimpan karena data berikut belum diisi:
                        <strong><?= htmlspecialchars(implode(', ', $missingProfileFields)) ?></strong>.<br>
                        Silakan lengkapi data tersebut di <strong>Setting Akun</strong> terlebih dahulu.
                    </div>
                <?php endif; ?>

                <!-- NOTICE FAIRNESS (GLOBAL, TIDAK TERPENGARUH INPUT) -->
                <div id="fairnessNotice" class="notice-box notice-warning">
                </div>

                <!-- NOTICE KONSUMEN (LOKAL, HANYA BERDASARKAN CITIZEN ID) -->
                <div id="consumerNotice" class="notice-box notice-danger">
                </div>

                <?php
                // ===============================
                // IDEMPOTENCY TOKEN (ANTI DOUBLE)
                // ===============================
                if (empty($_SESSION['tx_token'])) {
                    $_SESSION['tx_token'] = bin2hex(random_bytes(32));
                }
                ?>

                <form method="post" id="saleForm">
                    <input type="hidden" name="action" value="add_sale">
                    <input type="hidden" name="tx_token" value="<?= $_SESSION['tx_token'] ?>">
                    <!-- Tambahan: flag untuk override batas harian -->
                    <input type="hidden" name="force_overlimit" id="force_overlimit" value="0">
                    <div class="row-form-3">
                        <div class="col">
                            <label>Citizen ID Konsumen</label>
                            <div class="citizen-autocomplete-wrap" style="position:relative;">
                                <input type="text"
                                    name="citizen_id"
                                    id="citizenIdInput"
                                    list="citizen-list"
                                    placeholder="Contoh: RH39IQLC (ketik CID / nama pasien)"
                                    class="uppercase"
                                    autocomplete="off"
                                    autocapitalize="characters"
                                    spellcheck="false"
                                    aria-autocomplete="list"
                                    aria-controls="citizenSuggestDropdown"
                                    required>
                                <div id="citizenSuggestDropdown" class="citizen-suggest-dropdown hidden" role="listbox" aria-label="Saran Citizen ID Pasien"></div>
                            </div>
                            <datalist id="citizen-list">
                                <?php foreach (array_slice($citizenConsumerMap, 0, 250, true) as $cidOpt => $cnameOpt): ?>
                                    <option value="<?= htmlspecialchars($cidOpt) ?>"><?= htmlspecialchars($cnameOpt !== '' ? ($cidOpt . ' - ' . $cnameOpt) : $cidOpt) ?></option>
                                <?php endforeach; ?>
                            </datalist>
                            <style>
                                .citizen-suggest-dropdown {
                                    position: absolute;
                                    top: calc(100% + 4px);
                                    left: 0;
                                    right: 0;
                                    z-index: 60;
                                    max-height: 240px;
                                    overflow-y: auto;
                                    background: #041f14;
                                    border: 1px solid rgba(250, 204, 21, 0.42);
                                    border-radius: 10px;
                                    box-shadow: 0 14px 30px rgba(2, 18, 10, 0.7);
                                    padding: 4px;
                                }
                                .citizen-suggest-dropdown.hidden {
                                    display: none;
                                }
                                .citizen-suggest-item {
                                    display: flex;
                                    align-items: center;
                                    justify-content: space-between;
                                    gap: 10px;
                                    width: 100%;
                                    text-align: left;
                                    background: transparent;
                                    border: none;
                                    border-radius: 7px;
                                    padding: 8px 10px;
                                    color: #fef9c3;
                                    cursor: pointer;
                                    font-size: 0.88rem;
                                }
                                .citizen-suggest-item:hover,
                                .citizen-suggest-item.active {
                                    background: rgba(250, 204, 21, 0.22);
                                    color: #ffffff;
                                }
                                .citizen-suggest-cid {
                                    font-weight: 700;
                                    color: #fde047;
                                    letter-spacing: 0.03em;
                                    white-space: nowrap;
                                }
                                .citizen-suggest-name {
                                    color: #d1fae5;
                                    font-size: 0.84rem;
                                    overflow: hidden;
                                    text-overflow: ellipsis;
                                    white-space: nowrap;
                                }
                            </style>
                            <small>
                                Deteksi batas pembelian harian hanya menggunakan <strong>Citizen ID</strong> (bukan nama). Saran otomatis muncul untuk pasien yang pernah membeli.
                            </small>
                        </div>

                        <div class="col">
                            <label>Nama Konsumen</label>
                            <input type="text"
                                name="consumer_name"
                                id="consumerNameInput"
                                placeholder="Nama lengkap konsumen sesuai KTP"
                                autocomplete="off"
                                required>
                            <small>
                                Terisi otomatis jika Citizen ID sudah pernah tercatat; nama yang sama tidak memblokir transaksi selama Citizen ID berbeda.
                            </small>
                        </div>

                        <div class="col">
                            <label>Pilihan Paket</label>
                            <select name="package_main" id="pkg_main">
                                <option value="">-- Tidak Pakai Paket --</option>
                                <?php foreach ($paketAB as $pkg): ?>
                                    <option value="<?= (int)$pkg['id'] ?>">
                                        <?= htmlspecialchars($pkg['name']) ?> (<?= (int)$pkg['price'] ?>)
                                    </option>
                                <?php endforeach; ?>
                                <option value="custom">Paket Custom</option>
                            </select>
                            <small>Pilih paket combo atau gunakan Paket Custom untuk memilih item satu per satu.</small>
                        </div>
                    </div>

                    <div class="row-form-3 hidden" id="customPackageRow">
                        <div class="col">
                            <label>Paket Bandage</label>
                            <select name="package_bandage" id="pkg_bandage">
                                <option value="">-- Tidak pilih paket Bandage --</option>
                                <?php foreach ($bandagePackages as $pkg): ?>
                                    <option value="<?= (int)$pkg['id'] ?>">
                                        <?= htmlspecialchars($pkg['name']) ?> (<?= (int)$pkg['price'] ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col">
                            <label>Paket IFAKS</label>
                            <select name="package_ifaks" id="pkg_ifaks">
                                <option value="">-- Tidak pilih paket IFAKS --</option>
                                <?php foreach ($ifaksPackages as $pkg): ?>
                                    <option value="<?= (int)$pkg['id'] ?>">
                                        <?= htmlspecialchars($pkg['name']) ?> (<?= (int)$pkg['price'] ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col">
                            <label>Paket Painkiller</label>
                            <select name="package_painkiller" id="pkg_painkiller">
                                <option value="">-- Tidak pilih paket Painkiller --</option>
                                <?php foreach ($painkillerPackages as $pkg): ?>
                                    <option value="<?= (int)$pkg['id'] ?>">
                                        <?= htmlspecialchars($pkg['name']) ?> (<?= (int)$pkg['price'] ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="farmasi-summary-grid">
                        <div class="total-item-info">
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <div>
                                    <div class="text-xs font-bold uppercase tracking-wide text-sky-300">Ringkasan Item</div>
                                    <div class="meta-text-xs text-slate-300">Jumlah item dan bonus akan berubah otomatis sesuai mode paket aktif.</div>
                                </div>
                                <span class="badge-counter">Bonus 40%: <span id="totalBonus">0</span></span>
                            </div>
                            <div class="grid gap-2 mt-3 sm:grid-cols-2">
                                <div class="rounded-xl border border-sky-500/20 bg-slate-900/60 px-3 py-3">
                                    <div class="meta-text-xs text-sky-300">Bandage</div>
                                    <div class="font-semibold text-white"><span id="totalBandage">0</span> pcs</div>
                                    <div class="meta-text-xs text-slate-400">Harga satuan: <span id="priceBandage" class="text-sky-300">-</span>/pcs</div>
                                </div>
                                <div class="rounded-xl border border-sky-500/20 bg-slate-900/60 px-3 py-3">
                                    <div class="meta-text-xs text-sky-300">IFAKS</div>
                                    <div class="font-semibold text-white"><span id="totalIfaks">0</span> pcs</div>
                                    <div class="meta-text-xs text-slate-400">Harga satuan: <span id="priceIfaks" class="text-sky-300">-</span>/pcs</div>
                                </div>
                                <div class="rounded-xl border border-sky-500/20 bg-slate-900/60 px-3 py-3">
                                    <div class="meta-text-xs text-sky-300">Painkiller</div>
                                    <div class="font-semibold text-white"><span id="totalPainkiller">0</span> pcs</div>
                                    <div class="meta-text-xs text-slate-400">Harga satuan: <span id="pricePainkiller" class="text-sky-300">-</span>/pcs</div>
                                </div>
                                <div class="rounded-xl border border-emerald-500/30 bg-emerald-950/40 px-3 py-3">
                                    <div class="meta-text-xs text-emerald-400">Mode Paket Aktif</div>
                                    <div class="font-semibold text-emerald-300" id="activePackageLabel">Paket Combo</div>
                                    <div class="meta-text-xs text-emerald-400/80">Pilih mode custom jika ingin atur item manual.</div>
                                </div>
                            </div>
                        </div>

                        <div class="farmasi-cashier-col">
                            <!-- DISPLAY KASIR: Total Harga besar -->
                            <div class="total-display border border-emerald-500/40 bg-emerald-950/50">
                                <div class="flex flex-wrap items-end justify-between gap-3">
                                    <div>
                                        <div class="total-display-label text-emerald-300">Total yang harus dibayar</div>
                                        <div class="meta-text-xs text-emerald-400/80">Nominal akhir transaksi yang siap dikonfirmasi.</div>
                                    </div>
                                    <div class="total-amount mt-0 text-emerald-300" id="totalPriceDisplay">$ 0</div>
                                </div>
                            </div>

                            <div class="action-row-wrap farmasi-submit-actions">
                                <button type="button" id="btnSubmit" class="btn-success<?= $profileIncompleteForFarmasi ? ' btn-disabled' : '' ?>" onclick="handleSaveClick();" <?= $profileIncompleteForFarmasi ? 'disabled' : '' ?>>
                                    Simpan Transaksi
                                </button>

                                <!-- Tombol CLEAR untuk menghapus inputan yang lengket -->
                                <button type="button" class="btn-secondary" onclick="clearFormInputs();">
                                    Bersihkan
                                </button>
                            </div>
                        </div>
                    </div>
                </form>

            </div>

            <!-- Aktivitas + Medis Online (fokus setelah input) -->
            <div class="farmasi-side-grid">
                <div class="activity-feed-container">

                    <div class="activity-feed-card">

                        <!-- HEADER -->
                        <div class="activity-feed-header">
                            <span class="activity-feed-title"><?= ems_icon('document-text', 'h-4 w-4 text-primary') ?> Aktivitas</span>
                        </div>

                        <div class="activity-feed-list" id="activityFeedList"></div>

                    </div>
                </div>

                <div class="card card-online-medics">
                    <div class="card-header-between">
                        <div class="flex min-w-0 flex-wrap items-center gap-2">
                            <?= ems_icon('user-group', 'h-5 w-5 text-sky-400') ?>
                            <span class="font-semibold text-white">Medis Online Hari Ini</span>
                            <span id="totalMedicsBadge" class="badge-counter">0 orang</span>
                        </div>
                        <small class="card-subnote text-sky-300/80 hidden md:block">
                            (prioritas penjualan paling sedikit di sortir paling atas)
                        </small>
                    </div>
                    <div class="meta-text-xs text-sky-300/80 md:hidden">
                        (prioritas penjualan paling sedikit di sortir paling atas)
                    </div>

                    <div class="online-medics-list" id="onlineMedicsContainer">

                        <?php if (empty($onlineMedics)): ?>

                            <p class="meta-text text-slate-400 p-3">
                                Tidak ada medis yang sedang online.
                            </p>

                        <?php else: ?>

                            <?php foreach ($onlineMedics as $m): ?>
                                <div class="online-medic-row border border-sky-500/20 bg-slate-900/70">
                                    <div class="online-medic-main">
                                        <div class="online-medic-head">
                                            <div class="online-medic-identity">
                                                <strong class="text-white font-bold"><?= htmlspecialchars($m['medic_name']) ?></strong>
                                                <div class="online-medic-subtitle text-sky-300">
                                                    <?= htmlspecialchars($m['medic_position_label']) ?> •
                                                    <?= htmlspecialchars($m['medic_role_label']) ?> •
                                                    <?= htmlspecialchars($m['medic_division_label']) ?>
                                                </div>
                                            </div>
                                            <div class="online-medic-badges">
                                                <span class="weekly-badge bg-sky-950/80 text-sky-300 border border-sky-500/30">Minggu ini: <?= (int)$m['weekly_transaksi'] ?> trx</span>
                                                <span class="weekly-badge weekly-badge-muted bg-slate-800 text-slate-300 border border-slate-700">Batch <?= !empty($m['medic_batch']) ? (int)$m['medic_batch'] : '-' ?></span>
                                            </div>
                                        </div>

                                        <div class="online-medic-inline-meta text-slate-300">
                                            <span><strong class="text-sky-200">Join:</strong> <?= htmlspecialchars($m['join_duration_text']) ?></span>
                                            <span><strong class="text-sky-200">Online:</strong>
                                                <strong class="weekly-online text-white"
                                                    data-seconds="<?= (int)($m['weekly_online_seconds'] ?? 0) ?>"
                                                    data-user-id="<?= (int)$m['user_id'] ?>">
                                                    <?= htmlspecialchars($m['weekly_online_text'] ?? '0j 0m') ?>
                                                </strong>
                                            </span>
                                        </div>

                                        <button
                                            type="button"
                                            class="btn-force-offline"
                                            data-user-id="<?= (int)$m['user_id'] ?>"
                                            data-name="<?= htmlspecialchars($m['medic_name']) ?>"
                                            data-jabatan="<?= htmlspecialchars($m['medic_position_label']) ?>">
                                            <?= ems_icon('exclamation-triangle', 'h-4 w-4') ?> Force Offline
                                        </button>
                                    </div>

                                    <div class="online-medic-stats">
                                        <div class="online-medic-stat-card border border-sky-500/20 bg-slate-950/70">
                                            <span class="online-medic-stat-label text-sky-300">Transaksi Hari Ini</span>
                                            <strong class="tx text-white font-bold"><?= (int)$m['total_transaksi'] ?> trx</strong>
                                        </div>
                                        <div class="online-medic-stat-card border border-sky-500/20 bg-slate-950/70">
                                            <span class="online-medic-stat-label text-sky-300">Total Seluruh Transaksi</span>
                                            <strong class="text-white font-bold"><?= (int)($m['total_transaksi_semua'] ?? 0) ?> trx</strong>
                                        </div>
                                        <div class="online-medic-stat-card border border-sky-500/20 bg-slate-950/70">
                                            <span class="online-medic-stat-label text-sky-300">Pendapatan Hari Ini</span>
                                            <strong class="amount text-white font-bold"><?= dollar((int)$m['total_pendapatan']) ?></strong>
                                        </div>
                                        <div class="online-medic-stat-card online-medic-stat-card-success border border-emerald-500/30 bg-emerald-950/40">
                                            <span class="online-medic-stat-label text-emerald-300">Bonus Hari Ini</span>
                                            <strong class="bonus text-emerald-400 font-bold"><?= dollar((int)$m['bonus_40']) ?></strong>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>

                        <?php endif; ?>

                    </div>

                </div>
            </div>

            <!-- TOTAL TRANSAKSI HARI INI -->
            <div class="card">
                <h3 class="section-title-compact text-white font-bold text-base flex items-center gap-2" style="color: #ffffff !important;">
                    <?= ems_icon('chart-bar', 'h-5 w-5 text-sky-400') ?> Total Transaksi Hari Ini
                </h3>

                <p class="muted-copy-tight text-slate-300">
                    Rekap otomatis <strong class="text-sky-200">khusus hari ini</strong> (reset setiap pergantian tanggal).
                </p>

                <?php if ($todayStats && $todayStats['total_transaksi'] > 0): ?>
                    <div class="table-wrapper table-wrapper-sm">
                        <table class="table-custom">
                            <thead>
                                <tr>
                                    <th>Total Transaksi</th>
                                    <th>Total Harga</th>
                                    <th>Bonus (40%)</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td><?= (int)$todayStats['total_transaksi'] ?></td>
                                    <td><?= dollar((int)$todayStats['total_harga']) ?></td>
                                    <td><?= dollar((int)$todayStats['bonus_40']) ?></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <p class="empty-copy text-sky-200 font-semibold py-4 text-center">
                        Belum ada transaksi hari ini.
                    </p>
                <?php endif; ?>
            </div>

            <!-- Card Filter & Transaksi -->
            <div class="card">
                <div class="card-header text-white font-bold text-base flex items-center gap-2" style="color: #ffffff !important;">
                    <?= ems_icon('funnel', 'h-5 w-5 text-sky-400') ?> Filter Tanggal & Transaksi
                </div>

                <!-- Form Filter (GET) -->
                <form method="get" class="mb-2.5">
                    <div class="row-form-2">
                        <div class="col">
                            <label class="text-sky-200 font-bold">Rentang Tanggal</label>
                            <select name="range" id="rangeSelect">
                                <option value="today" <?= $range === 'today' ? 'selected' : '' ?>>Hari ini</option>
                                <option value="yesterday" <?= $range === 'yesterday' ? 'selected' : '' ?>>Kemarin</option>
                                <option value="last7" <?= $range === 'last7' ? 'selected' : '' ?>>7 hari terakhir</option>

                                <option value="week1" <?= $range === 'week1' ? 'selected' : '' ?>>
                                    <?= $weeks['week1']['start']->format('d M') ?> – <?= $weeks['week1']['end']->format('d M') ?>
                                </option>

                                <option value="week2" <?= $range === 'week2' ? 'selected' : '' ?>>
                                    <?= $weeks['week2']['start']->format('d M') ?> – <?= $weeks['week2']['end']->format('d M') ?>
                                </option>

                                <option value="week3" <?= $range === 'week3' ? 'selected' : '' ?>>
                                    <?= $weeks['week3']['start']->format('d M') ?> – <?= $weeks['week3']['end']->format('d M') ?>
                                </option>

                                <option value="week4" <?= $range === 'week4' ? 'selected' : '' ?>>
                                    <?= $weeks['week4']['start']->format('d M') ?> – <?= $weeks['week4']['end']->format('d M') ?>
                                </option>

                                <option value="custom" <?= $range === 'custom' ? 'selected' : '' ?>>Custom (pilih tanggal)</option>
                            </select>

                        </div>
                    </div>
                    <div class="row-form-2 hidden" id="customDateRow">
                        <div class="col">
                            <label class="text-sky-200 font-bold">Dari tanggal</label>
                            <input type="date" name="from" value="<?= htmlspecialchars($fromDateInput) ?>">
                        </div>
                        <div class="col">
                            <label class="text-sky-200 font-bold">Sampai tanggal</label>
                            <input type="date" name="to" value="<?= htmlspecialchars($toDateInput) ?>">
                        </div>
                    </div>

                    <?php if ($showAll): ?>
                        <!-- Kalau lagi mode "tampilkan semua data", pertahankan saat ganti filter -->
                        <input type="hidden" name="show_all" value="1">
                    <?php endif; ?>

                    <div class="mt-2">
                        <button type="submit" class="btn-secondary">Terapkan Filter</button>
                    </div>
                </form>

                <p class="muted-copy-tight text-slate-300">
                    Rentang aktif: <strong class="text-sky-200"><?= htmlspecialchars($rangeLabel) ?></strong>
                </p>
            </div>

            <!-- Rekapan Bonus Medis (berdasarkan filter tanggal) -->
            <div class="card">
                <h3 class="section-title-compact text-white font-bold text-base flex items-center gap-2" style="color: #ffffff !important;">
                    <?= ems_icon('banknotes', 'h-5 w-5 text-sky-400') ?> Rekapan Bonus Medis (berdasarkan filter tanggal)
                </h3>
                <p class="muted-copy-tight text-slate-300">
                    Ditampilkan berdasarkan <strong class="text-sky-200">petugas medis yang sedang aktif</strong> pada rentang tanggal aktif.
                </p>

                <?php if ($singleMedicStats): ?>
                    <div class="table-wrapper table-wrapper-sm table-section-spacer">
                        <table class="table-custom">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Nama Medis</th>
                                    <th>Jabatan</th>
                                    <th>Total Transaksi</th>
                                    <th>Total Item</th>
                                    <th>Total Harga</th>
                                    <th>Bonus (40%)</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td>1</td>
                                    <td><?= htmlspecialchars($singleMedicStats['medic_name']) ?></td>
                                    <td><?= htmlspecialchars($singleMedicStats['medic_jabatan']) ?></td>
                                    <td><?= (int)$singleMedicStats['total_transaksi'] ?></td>
                                    <td><?= (int)$singleMedicStats['total_item'] ?></td>
                                    <td><?= dollar((int)$singleMedicStats['total_harga']) ?></td>
                                    <td><?= dollar((int)$singleMedicStats['bonus_40']) ?></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <p class="empty-copy mb-3 text-sky-200 font-semibold py-4 text-center">
                        Belum ada data untuk petugas medis aktif pada rentang tanggal yang dipilih.
                    </p>
                <?php endif; ?>
            </div>

            <!-- Tabel Transaksi dengan DataTables + checkbox -->
            <div class="card">
                <div class="switcher-bar">
                    <div>
                        <h3 class="section-title-tight text-white font-bold text-base flex items-center gap-2" style="color: #ffffff !important;">
                            <?= ems_icon('document-text', 'h-5 w-5 text-sky-400') ?> Transaksi (sesuai filter)
                        </h3>
                        <div class="switcher-caption">
                            <?php if ($showAll): ?>
                                Mode: <strong>Semua medis</strong>
                            <?php else: ?>
                                Mode: <strong>Medis aktif (<?= htmlspecialchars($medicName) ?>)</strong>
                            <?php endif; ?>
                        </div>
                    </div>

                    <form method="get" class="switcher-form">
                        <!-- bawa filter range yang sedang aktif -->
                        <input type="hidden" name="range" value="<?= htmlspecialchars($range) ?>">
                        <?php if ($range === 'custom'): ?>
                            <input type="hidden" name="from" value="<?= htmlspecialchars($fromDateInput) ?>">
                            <input type="hidden" name="to" value="<?= htmlspecialchars($toDateInput) ?>">
                        <?php endif; ?>

                        <?php if ($showAll): ?>
                            <!-- Sedang mode "tampilkan semua data" → tombol kembali ke hanya medis aktif -->
                            <button type="submit" class="btn-secondary">
                                Kembali (Hanya Medis Aktif)
                            </button>
                        <?php else: ?>
                            <!-- Sedang mode hanya medis aktif → tombol untuk tampilkan semua data -->
                            <input type="hidden" name="show_all" value="1">
                            <button type="submit" class="btn-secondary">
                                Tampilkan Semua Data
                            </button>
                        <?php endif; ?>
                    </form>
                </div>

                <?php if (!$filteredSales): ?>
                    <p class="empty-copy">Belum ada transaksi pada rentang ini.</p>
                <?php else: ?>
                    <form method="post" id="bulkDeleteForm">
                        <input type="hidden" name="action" value="delete_selected">
                        <div class="table-wrapper-sm">
                            <table id="salesTable" class="table-custom">
                                <thead>
                                    <tr>
                                        <th class="checkbox-col">
                                            <input type="checkbox" id="selectAll">
                                        </th>
                                        <th>Waktu</th>
                                        <th>Citizen ID</th>
                                        <th>Nama Konsumen</th>
                                        <th>Nama Medis</th>
                                        <th>Jabatan</th>
                                        <th>Paket</th>
                                        <th>Bandage</th>
                                        <th>IFAKS</th>
                                        <th>Painkiller</th>
                                        <th>Harga</th>
                                        <th>Bonus (40%)</th>
                                    </tr>
                                </thead>
                                <tfoot>
                                    <tr>
                                        <th colspan="7" class="table-align-right">TOTAL</th>
                                        <th></th>
                                        <th></th>
                                        <th></th>
                                        <th></th>
                                        <th></th>
                                    </tr>
                                </tfoot>
                                <tbody>
                                    <?php foreach ($filteredSales as $s): ?>
                                        <?php $bonus = (int)floor(((int)$s['price']) * 0.4); ?>
                                        <tr>
                                            <td class="table-align-center">
                                                <?php if ($medicName && $s['medic_name'] === $medicName): ?>
                                                    <input type="checkbox"
                                                        class="row-check"
                                                        name="sale_ids[]"
                                                        value="<?= (int)$s['id'] ?>">
                                                <?php else: ?>
                                                    <span class="switcher-caption">-</span>
                                                <?php endif; ?>
                                            </td>
                                            <td data-order="<?= strtotime($s['created_at']) ?>">
                                                <?= formatTanggalID($s['created_at']) ?>
                                            </td>
                                            <td><?= htmlspecialchars($s['display_citizen_id'] ?: '-') ?></td>
                                            <td><?= htmlspecialchars($s['consumer_name']) ?></td>
                                            <td><?= htmlspecialchars($s['medic_name']) ?></td>
                                            <td><?= htmlspecialchars($s['medic_jabatan']) ?></td>
                                            <td><?= htmlspecialchars($s['package_name']) ?></td>
                                            <td><?= (int)$s['qty_bandage'] ?></td>
                                            <td><?= (int)$s['qty_ifaks'] ?></td>
                                            <td><?= (int)$s['qty_painkiller'] ?></td>
                                            <td><?= dollar((int)$s['price']) ?></td>
                                            <td><?= dollar($bonus) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <div class="action-row-wrap">
                            <button type="submit" class="btn-danger" id="btnBulkDelete" disabled>
                                Hapus Data Terpilih
                            </button>
                            <small class="muted-copy">
                                Checklist baris yang ingin dihapus. Hanya transaksi milik Anda yang akan dihapus.
                            </small>
                        </div>
                    </form>
                <?php endif; ?>
            </div>

        <?php else: ?>
            <!-- Kalau tidak ada petugas, info kecil saja -->
            <p class="empty-copy">
                Silakan set <strong>Petugas Medis Aktif</strong> terlebih dahulu untuk dapat input transaksi dan melihat rekap.
            </p>
        <?php endif; ?>

    </div>

    <!-- =========================
     MODAL FORCE OFFLINE (EMS)
     ========================= -->
    <div id="emsForceModal" class="modal-overlay hidden">
        <div class="modal-box modal-shell modal-frame-md">
            <div class="modal-head">
                <div class="modal-title">Force Offline Medis</div>
                <button type="button" class="modal-close-btn btn-cancel" aria-label="Tutup modal">
                    <?= ems_icon('x-mark', 'h-5 w-5') ?>
                </button>
            </div>

            <div class="modal-content">
                <p id="emsForceDesc">
                    Anda akan memaksa petugas medis menjadi <strong>OFFLINE</strong>.
                </p>

                <div class="force-offline-body">
                    <label for="emsForceReason" class="force-offline-label">
                        Alasan Force Offline
                    </label>
                    <textarea id="emsForceReason"
                        placeholder="Contoh: sudah tidak duty / tidak berada di kota"
                        class="force-offline-textarea"></textarea>

                    <small class="force-offline-hint">
                        Minimal 5 karakter
                    </small>
                </div>
            </div>

            <div class="modal-foot">
                <div class="modal-actions force-offline-actions">
                    <button type="button" class="btn-secondary ems-btn-cancel">Batal</button>
                    <button type="button" class="btn-danger ems-btn-confirm">Force Offline</button>
                </div>
            </div>
        </div>
    </div>

    <script>
        //Global
        function normalizeName(str) {
            return (str || '')
                .toLowerCase()
                .replace(/\d+/g, ' ')
                .replace(/[^a-z\s]/g, '') // hapus simbol
                .replace(/\s+/g, ' ') // rapikan spasi
                .trim();
        }

        function normalizeLooseName(str) {
            return normalizeName(str)
                .replace(/([a-z])\1+/g, '$1')
                .replace(/\s+/g, ' ')
                .trim();
        }

        function getConsumerIdentityKey(str) {
            const normalized = normalizeLooseName(str);
            if (!normalized) return '';
            return normalized
                .split(' ')
                .filter(Boolean)
                .sort()
                .join(' ');
        }

        function levenshteinDistance(a, b) {
            a = normalizeLooseName(a);
            b = normalizeLooseName(b);

            if (a === b) return 0;
            if (!a.length) return b.length;
            if (!b.length) return a.length;

            const matrix = Array.from({
                length: b.length + 1
            }, () => []);

            for (let i = 0; i <= b.length; i++) matrix[i][0] = i;
            for (let j = 0; j <= a.length; j++) matrix[0][j] = j;

            for (let i = 1; i <= b.length; i++) {
                for (let j = 1; j <= a.length; j++) {
                    const cost = b.charAt(i - 1) === a.charAt(j - 1) ? 0 : 1;
                    matrix[i][j] = Math.min(
                        matrix[i - 1][j] + 1,
                        matrix[i][j - 1] + 1,
                        matrix[i - 1][j - 1] + cost
                    );
                }
            }

            return matrix[b.length][a.length];
        }

        function tokenEquivalent(left, right) {
            const a = normalizeLooseName(left);
            const b = normalizeLooseName(right);
            if (!a || !b) return false;
            if (a === b) return true;
            if (a.includes(b) || b.includes(a)) return true;

            const distance = levenshteinDistance(a, b);
            const maxLen = Math.max(a.length, b.length);
            if (maxLen <= 5) return distance <= 1;
            if (maxLen <= 8) return distance <= 2;
            return distance <= 3;
        }

        function namesEquivalent(left, right) {
            const a = normalizeLooseName(left);
            const b = normalizeLooseName(right);
            if (!a || !b) return false;
            if (a === b) return true;

            const keyA = getConsumerIdentityKey(a);
            const keyB = getConsumerIdentityKey(b);
            if (keyA && keyA === keyB) return true;

            const directDistance = levenshteinDistance(a, b);
            const maxLen = Math.max(a.length, b.length);
            if ((maxLen <= 8 && directDistance <= 1) ||
                (maxLen <= 14 && directDistance <= 2) ||
                directDistance <= 3) {
                return true;
            }

            const tokensA = a.split(' ').filter(Boolean).sort();
            const tokensB = b.split(' ').filter(Boolean).sort();
            if (tokensA.length !== tokensB.length || tokensA.length === 0) {
                return false;
            }

            let totalDistance = 0;
            for (let i = 0; i < tokensA.length; i++) {
                if (!tokenEquivalent(tokensA[i], tokensB[i])) {
                    return false;
                }
                totalDistance += levenshteinDistance(tokensA[i], tokensB[i]);
            }

            return totalDistance <= Math.max(2, tokensA.length * 2);
        }

        function findSimilarConsumers(input, consumers) {
            const keyword = normalizeName(input);
            if (!keyword || keyword.length < 3) return [];

            const tokens = keyword.split(' ');
            const keywordKey = getConsumerIdentityKey(input);

            return consumers.filter(name => {
                const normalized = normalizeName(name);
                const currentKey = getConsumerIdentityKey(name);

                // aturan DataTables-like:
                // 1. keyword ada di nama
                if (normalized.includes(keyword)) return true;
                if (keywordKey && currentKey === keywordKey) return true;
                if (namesEquivalent(input, name)) return true;

                // 2. semua token ada di nama
                return tokens.every(t => normalized.includes(t));
            });
        }

        function normalizeCitizenId(str) {
            return String(str || '').replace(/[^A-Za-z0-9]/g, '').toUpperCase();
        }

        const CITIZEN_CONSUMER_MAP = <?= json_encode($citizenConsumerMap, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE); ?> || {};
        (function restoreCachedPatientMap() {
            try {
                const cachedRaw = sessionStorage.getItem('ems_patient_citizen_map_v1');
                if (!cachedRaw) return;
                const parsed = JSON.parse(cachedRaw);
                if (parsed && parsed.map && typeof parsed.map === 'object') {
                    Object.assign(CITIZEN_CONSUMER_MAP, parsed.map);
                }
            } catch (e) {}
        })();
        // Flag dari PHP: apakah form perlu dikosongkan setelah transaksi sukses?
        const SHOULD_CLEAR_FORM = <?= $shouldClearForm ? 'true' : 'false'; ?>;
        const PROFILE_INCOMPLETE = <?= $profileIncompleteForFarmasi ? 'true' : 'false'; ?>;
        const PROFILE_NOTICE_TEXT = <?= json_encode(
            $profileIncompleteForFarmasi
                ? 'Transaksi belum bisa disimpan. Lengkapi dulu: ' . implode(', ', $missingProfileFields) . '.'
                : ''
        ) ?>;

        // Konstanta batas harian
        const MAX_BANDAGE = 30;
        const MAX_IFAKS = 10;
        const MAX_PAINKILLER = 10;

        // Data paket dari PHP untuk perhitungan realtime
        const PACKAGES = <?= json_encode($packagesById, JSON_UNESCAPED_UNICODE); ?>;
        const PRICE_PER_PCS = <?= json_encode($pricePerPcs, JSON_NUMERIC_CHECK); ?>;
        // Total harian per Citizen ID dari PHP (deteksi hanya berdasarkan Citizen ID)
        const DAILY_TOTALS = <?= json_encode($dailyTotalsJS, JSON_UNESCAPED_UNICODE); ?>;
        const DAILY_DETAIL = <?= json_encode($dailyDetailJS, JSON_UNESCAPED_UNICODE); ?>;
        // Flag global: apakah pilihan saat ini menyebabkan melewati batas harian
        let IS_OVER_LIMIT = false;
        let PRIORITY_LOCK = false;
        let LAST_CITIZEN_ID = '';
        let LAST_AUTOFILLED_NAME = '';
        let LAST_MATCHED_CITIZEN_ID = '';
        let CITIZEN_LOOKUP_TIMER = null;
        let CONSUMER_LOCK = false;
        let NOTICE_STATE = 'NONE';

        const STORAGE_KEY = 'farmasi_ems_form';
        const DEFAULT_PACKAGE_MODE = 'combo';

        const FAIRNESS_STATE = {
            locked: false,
            data: null
        };

        function escapeHtml(str) {
            return (str || '').replace(/[&<>"']/g, function(c) {
                return ({
                    '&': '&amp;',
                    '<': '&lt;',
                    '>': '&gt;',
                    '"': '&quot;',
                    "'": '&#39;'
                })[c] || c;
            });
        }

        function formatDollar(num) {
            num = parseInt(num || 0, 10);
            if (typeof Intl !== 'undefined' && Intl.NumberFormat) {
                return '$ ' + new Intl.NumberFormat('en-US').format(num);
            }
            return '$ ' + num.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ",");
        }

        function applyProfileRequirementLock() {
            const btnSubmit = document.getElementById('btnSubmit');
            if (!PROFILE_INCOMPLETE || !btnSubmit) return;

            btnSubmit.disabled = true;
            btnSubmit.classList.add('btn-disabled');
        }

        function getBaseTotalsForCitizenId(citizenId) {
            const key = normalizeCitizenId(citizenId);
            if (!key) {
                return {
                    bandage: 0,
                    ifaks: 0,
                    painkiller: 0
                };
            }
            const data = DAILY_TOTALS[key];
            if (!data) {
                return {
                    bandage: 0,
                    ifaks: 0,
                    painkiller: 0
                };
            }
            return {
                bandage: parseInt(data.bandage || 0, 10),
                ifaks: parseInt(data.ifaks || 0, 10),
                painkiller: parseInt(data.painkiller || 0, 10),
            };
        }

        function saveFormState() {
            const citizenInput = document.getElementById('citizenIdInput');
            const consumerInput = document.querySelector('input[name="consumer_name"]');

            function getValue(id) {
                const el = document.getElementById(id);
                return el ? (el.value || '') : '';
            }
            const data = {
                citizen_id: citizenInput ? normalizeCitizenId(citizenInput.value) : '',
                consumer_name: consumerInput ? consumerInput.value : '',
                pkg_main: getValue('pkg_main'),
                pkg_bandage: getValue('pkg_bandage'),
                pkg_ifaks: getValue('pkg_ifaks'),
                pkg_painkiller: getValue('pkg_painkiller'),
            };
            try {
                localStorage.setItem(STORAGE_KEY, JSON.stringify(data));
            } catch (e) {
                // abaikan
            }
        }

        function restoreFormState() {
            try {
                const raw = localStorage.getItem(STORAGE_KEY);
                if (!raw) return;
                const data = JSON.parse(raw);
                const citizenInput = document.getElementById('citizenIdInput');
                if (citizenInput && data.citizen_id) {
                    citizenInput.value = normalizeCitizenId(data.citizen_id);
                }
                const consumerInput = document.querySelector('input[name="consumer_name"]');
                if (consumerInput && data.consumer_name) {
                    consumerInput.value = data.consumer_name;
                }
                ['pkg_main', 'pkg_bandage', 'pkg_ifaks', 'pkg_painkiller'].forEach(function(id) {
                    const el = document.getElementById(id);
                    if (!el) return;
                    if (typeof data[id] !== 'undefined') {
                        el.value = data[id];
                    }
                });
            } catch (e) {
                // abaikan
            }
        }

        function getSelectedPackageMode() {
            const mainEl = document.getElementById('pkg_main');
            return mainEl && mainEl.value === 'custom' ? 'custom' : DEFAULT_PACKAGE_MODE;
        }

        function inferPackageMode() {
            const customIds = ['pkg_bandage', 'pkg_ifaks', 'pkg_painkiller'];
            const hasCustomSelection = customIds.some(function(id) {
                const el = document.getElementById(id);
                return el && el.value;
            });
            if (hasCustomSelection) {
                return 'custom';
            }

            const mainEl = document.getElementById('pkg_main');
            if (mainEl && mainEl.value === 'custom') {
                return 'custom';
            }
            if (mainEl && mainEl.value) {
                return DEFAULT_PACKAGE_MODE;
            }

            return DEFAULT_PACKAGE_MODE;
        }

        function applyPackageMode(mode, options) {
            const settings = options || {};
            const preserveSelections = !!settings.preserveSelections;
            const normalizedMode = mode === 'custom' ? 'custom' : DEFAULT_PACKAGE_MODE;
            const mainEl = document.getElementById('pkg_main');
            const customRow = document.getElementById('customPackageRow');
            const activeLabel = document.getElementById('activePackageLabel');

            if (customRow) {
                customRow.classList.toggle('hidden', normalizedMode !== 'custom');
            }
            if (activeLabel) {
                activeLabel.textContent = normalizedMode === 'custom' ? 'Custom' : 'Paket Combo';
            }

            if (!preserveSelections) {
                if (normalizedMode === 'custom') {
                    if (mainEl) {
                        mainEl.value = 'custom';
                    }
                } else {
                    ['pkg_bandage', 'pkg_ifaks', 'pkg_painkiller'].forEach(function(id) {
                        const el = document.getElementById(id);
                        if (el) el.value = '';
                    });
                    if (mainEl && mainEl.value === 'custom') {
                        mainEl.value = '';
                    }
                }
            }
        }

        function formatConsumerName(name) {
            if (!name) return '';

            return name
                .toLowerCase()
                .replace(/\d+/g, ' ')
                .replace(/[^a-z\s]/g, ' ')
                .replace(/\s+/g, ' ')
                .trim()
                .split(' ')
                .map(w => w.charAt(0).toUpperCase() + w.slice(1))
                .join(' ');
        }

        function showFairnessNotice(html) {
            const box = document.getElementById('fairnessNotice');
            if (!box) return;

            FAIRNESS_STATE.locked = false;

            box.innerHTML = html;
            box.style.display = 'block';
        }

        function clearFairnessNotice() {
            const box = document.getElementById('fairnessNotice');

            FAIRNESS_STATE.locked = false;

            if (box) {
                box.style.display = 'none';
                box.innerHTML = '';
            }
        }

        // ===============================
        // Consumer notice (lokal)
        // ===============================
        function showConsumerNotice(html) {
            const box = document.getElementById('consumerNotice');
            if (!box) return;

            CONSUMER_LOCK = true;

            box.innerHTML = html;
            box.style.display = 'block';
        }

        function clearConsumerNotice() {
            const box = document.getElementById('consumerNotice');
            if (!box) return;

            CONSUMER_LOCK = false;

            box.style.display = 'none';
            box.innerHTML = '';
        }

        function updateSimilarConsumerBox() {
            // Dinonaktifkan: deteksi penjualan hanya berdasarkan Citizen ID, bukan nama.
        }

        function syncMergeHiddenFields() {
            // Dinonaktifkan: tidak ada penggabungan berdasarkan nama.
        }

        function recalcTotals() {
            // Fairness hanya mengunci submit, bukan logic input
            const fairnessLocked = FAIRNESS_STATE.locked;

            // Kumpulkan ID paket yang dipilih
            const ids = [];
            const activeMode = getSelectedPackageMode();
            const activeIds = activeMode === 'custom' ?
                ['pkg_bandage', 'pkg_ifaks', 'pkg_painkiller'] :
                ['pkg_main'];

            activeIds.forEach(function(id) {
                const el = document.getElementById(id);
                if (el && el.value) {
                    ids.push(el.value);
                }
            });

            let totalBandage = 0;
            let totalIfaks = 0;
            let totalPain = 0;
            let totalPrice = 0;

            ids.forEach(function(id) {
                const pkg = PACKAGES[id];
                if (!pkg) return;

                totalBandage += parseInt(pkg.bandage || 0, 10);
                totalIfaks += parseInt(pkg.ifaks || 0, 10);
                totalPain += parseInt(pkg.painkiller || 0, 10);
                totalPrice += parseInt(pkg.price || 0, 10);
            });

            // ===============================
            // FLAG OVER LIMIT (UNTUK CONFIRM)
            // ===============================
            IS_OVER_LIMIT =
                totalBandage > MAX_BANDAGE ||
                totalIfaks > MAX_IFAKS ||
                totalPain > MAX_PAINKILLER;

            const bonus = Math.floor(totalPrice * 0.4);

            // Update teks "Total item terpilih"
            document.getElementById('totalBandage').textContent = totalBandage;
            document.getElementById('totalIfaks').textContent = totalIfaks;
            document.getElementById('totalPainkiller').textContent = totalPain;

            // Update display kasir besar
            const totalPriceDisplay = document.getElementById('totalPriceDisplay');
            if (totalPriceDisplay) {
                totalPriceDisplay.textContent = formatDollar(totalPrice);
            }

            // Update bonus 40%
            const bonusEl = document.getElementById('totalBonus');
            if (bonusEl) {
                bonusEl.textContent = formatDollar(bonus);
            }

            // ===== Cek limit harian HANYA berdasarkan Citizen ID =====
            const citizenInput = document.getElementById('citizenIdInput');
            const consumerInput = document.querySelector('input[name="consumer_name"]');
            const cid = citizenInput ? normalizeCitizenId(citizenInput.value) : '';
            const cname = consumerInput ? consumerInput.value.trim() : '';
            const btnSubmit = document.getElementById('btnSubmit');

            if (cid !== LAST_CITIZEN_ID) {
                clearConsumerNotice();
                LAST_CITIZEN_ID = cid;
            }

            if (btnSubmit) {
                if (PROFILE_INCOMPLETE) {
                    applyProfileRequirementLock();
                } else {
                    btnSubmit.disabled = false;
                }
            }

            if (!cid) {
                clearConsumerNotice();
                IS_OVER_LIMIT = false;
                return;
            }

            const detail = DAILY_DETAIL[cid] || [];
            const exactBoughtToday = detail.length > 0;

            if (exactBoughtToday) {
                IS_OVER_LIMIT = false;
                CONSUMER_LOCK = true;

                let html = '';

                html += 'Citizen ID <strong>' + escapeHtml(cid) + '</strong>';
                if (cname) {
                    html += ' (' + escapeHtml(cname) + ')';
                }
                html += ' sudah melakukan <strong>1 transaksi hari ini</strong>.<br>';
                html += 'Transaksi tambahan <strong>tidak diperbolehkan</strong>.<br><br>';

                // ===============================
                // DETAIL TRANSAKSI HARI INI
                // ===============================
                html += '<strong>Detail pembelian hari ini:</strong>';
                html += '<ul class="notice-detail-list">';

                detail.forEach(function(d) {
                    const waktu = d.time ? d.time : '-';

                    html += '<li class="notice-detail-item">' +
                        '<strong>' + escapeHtml(d.package || '-') + '</strong><br>' +
                        '<small>' +
                        'Konsumen: ' + escapeHtml(d.consumer_name || '-') +
                        ' &nbsp;|&nbsp; Waktu: ' + escapeHtml(waktu) +
                        ' &nbsp;|&nbsp; Medis: ' + escapeHtml(d.medic || '-') +
                        '</small>' +
                        '</li>';
                });

                html += '</ul>';

                // ===============================
                // INFO TAMBAHAN & ATURAN SISTEM
                // ===============================
                html += '<small class="notice-detail-help">';
                html += 'Silakan konfirmasi ke konsumen bahwa pembelian dengan Citizen ID ini telah dilakukan ';
                html += 'pada waktu dan petugas medis yang tercantum di atas.<br><br>';

                // Hitung jam reset (00:00 besok)
                const now = new Date();
                const nextDay = new Date(
                    now.getFullYear(),
                    now.getMonth(),
                    now.getDate() + 1,
                    0, 0, 0
                );

                const monthsID = [
                    'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
                    'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'
                ];

                const nextDateStr =
                    nextDay.getDate() + ' ' +
                    monthsID[nextDay.getMonth()] + ' ' +
                    nextDay.getFullYear() +
                    ' 00:00';

                html += 'Transaksi baru dapat dilakukan kembali pada ';
                html += '<strong>' + nextDateStr + '</strong>.<br><br>';

                html += '<strong>Ketentuan Sistem:</strong><br>';
                html += 'Deteksi batas transaksi harian didasarkan hanya pada ';
                html += '<strong>Citizen ID</strong> dan <strong>tanggal kalender</strong>, ';
                html += 'bukan nama konsumen atau durasi 24 jam sejak transaksi terakhir.';
                html += '</small>';

                // ===============================
                // TAMPILKAN NOTICE KONSUMEN
                // ===============================
                showConsumerNotice(html);
                return; // STOP: tidak lanjut ke proses lain
            }
        }

        function onPackageChange() {
            applyPackageMode(getSelectedPackageMode(), {
                preserveSelections: true
            });
            saveFormState();
            recalcTotals();
        }

        function updateCustomDateVisibility() {
            const rangeSel = document.getElementById('rangeSelect');
            const customRow = document.getElementById('customDateRow');
            if (!rangeSel || !customRow) return;

            customRow.classList.toggle('hidden', rangeSel.value !== 'custom');
        }

        function clearFormInputs() {
            const citizenInput = document.getElementById('citizenIdInput');
            const consumerInput = document.querySelector('input[name="consumer_name"]');
            const btnSubmit = document.getElementById('btnSubmit');

            if (citizenInput) citizenInput.value = '';
            if (consumerInput) consumerInput.value = '';
            LAST_AUTOFILLED_NAME = '';
            LAST_MATCHED_CITIZEN_ID = '';

            ['pkg_main', 'pkg_bandage', 'pkg_ifaks', 'pkg_painkiller'].forEach(id => {
                const el = document.getElementById(id);
                if (el) el.value = '';
            });
            applyPackageMode(DEFAULT_PACKAGE_MODE, {
                preserveSelections: true
            });

            // clear localStorage
            try {
                localStorage.removeItem(STORAGE_KEY);
            } catch (e) {}

            // Jangan hapus notice kalau fairness sedang aktif
            if (!FAIRNESS_STATE.locked) {
                clearConsumerNotice();
            }

            if (btnSubmit) {
                if (PROFILE_INCOMPLETE) {
                    applyProfileRequirementLock();
                } else {
                    btnSubmit.disabled = false;
                    btnSubmit.classList.remove('btn-disabled');
                }
            }

            IS_OVER_LIMIT = false;
            const forceOver = document.getElementById('force_overlimit');
            if (forceOver) forceOver.value = '0';

            recalcTotals();
        }

        function handleSaveClick() {
            const btnSubmit = document.getElementById('btnSubmit');
            const form = document.getElementById('saleForm');
            const citizenInput = document.getElementById('citizenIdInput');
            const consumerInput = document.getElementById('consumerNameInput');

            if (PROFILE_INCOMPLETE) {
                alert(PROFILE_NOTICE_TEXT || 'Lengkapi data profil terlebih dahulu.');
                applyProfileRequirementLock();
                return;
            }

            const cid = citizenInput ? normalizeCitizenId(citizenInput.value) : '';
            if (citizenInput) {
                citizenInput.value = cid;
            }
            if (!cid) {
                alert('Citizen ID konsumen wajib diisi.');
                if (citizenInput) citizenInput.focus();
                return;
            }

            const cname = formatConsumerName(consumerInput ? consumerInput.value : '');
            if (consumerInput) {
                consumerInput.value = cname;
            }
            if (!cname) {
                alert('Nama konsumen wajib diisi.');
                if (consumerInput) consumerInput.focus();
                return;
            }

            const baseTotals = getBaseTotalsForCitizenId(cid);
            const hasPrevious = (baseTotals.bandage + baseTotals.ifaks + baseTotals.painkiller) > 0;

            const totalPriceDisplay = document.getElementById('totalPriceDisplay');
            const totalText = totalPriceDisplay ? totalPriceDisplay.textContent : '$ 0';

            const forceOverInput = document.getElementById('force_overlimit');

            // if (FAIRNESS_STATE.locked) {
            //     alert('Transaksi diblokir oleh sistem fairness.');
            //     return;
            // }

            // ===============================
            // COOLDOWN CLIENT (UX SAJA)
            // ===============================
            if (window.__lastSubmitAt) {
                const now = Date.now();
                const diff = Math.floor((now - window.__lastSubmitAt) / 1000);

                if (diff < 60) {
                    alert(`Mohon tunggu ${60 - diff} detik sebelum transaksi berikutnya.`);
                    return;
                }
            }

            if (CONSUMER_LOCK) {
                alert('Konsumen ini sudah melakukan transaksi hari ini.');
                return;
            }

            if (forceOverInput) {
                // default: tidak override
                forceOverInput.value = '0';
            }

            let msg = "";

            const submitConfirmedSale = function() {
                if (IS_OVER_LIMIT && forceOverInput) {
                    forceOverInput.value = '1';
                }
                if (cid && cname) {
                    CITIZEN_CONSUMER_MAP[cid] = cname;
                    try {
                        const rawCache = sessionStorage.getItem('ems_patient_citizen_map_v1');
                        const parsed = rawCache ? JSON.parse(rawCache) : { ts: Date.now(), map: {} };
                        if (!parsed.map || typeof parsed.map !== 'object') parsed.map = {};
                        parsed.map[cid] = cname;
                        sessionStorage.setItem('ems_patient_citizen_map_v1', JSON.stringify(parsed));
                    } catch (e) {}
                }
                if (btnSubmit) {
                    btnSubmit.disabled = true;
                }
                if (form) {
                    window.__lastSubmitAt = Date.now();
                    form.submit();
                }
            };

            if (IS_OVER_LIMIT) {
                // Kasus: kalau disimpan, dia akan MELEBIHI batas harian
                msg += "Orang ini telah mencapai atau akan melewati batas maksimal pembelian harian.\n\n";

                msg += "Citizen ID   : " + cid + "\n" +
                    "Nama konsumen: " + cname + "\n\n" +
                    "Total SEBELUM transaksi ini (data di database):\n" +
                    "- Bandage   : " + baseTotals.bandage + "/" + MAX_BANDAGE + "\n" +
                    "- IFAKS     : " + baseTotals.ifaks + "/" + MAX_IFAKS + "\n" +
                    "- Painkiller: " + baseTotals.painkiller + "/" + MAX_PAINKILLER + "\n\n";

                msg +=
                    "Yakin ingin TETAP memasukkan transaksi ini ke database " +
                    "walaupun batas maksimal satu hari sudah tercapai?\n\n" +
                    "Total saat ini: " + totalText;

                if (window.emsConfirmDialog) {
                    window.emsConfirmDialog({
                        title: 'Konfirmasi Batas Harian',
                        message: msg,
                        confirmText: 'Ya, Simpan',
                        danger: true,
                        onConfirm: submitConfirmedSale
                    });
                    return;
                }

                if (!confirm(msg)) {
                    return;
                }
                submitConfirmedSale();
            } else {
                // Tidak melewati batas, tapi mungkin sudah pernah beli
                msg += "Yakin ingin menyimpan transaksi ke database?\n\n";

                msg += "Citizen ID   : " + cid + "\n" +
                    "Nama konsumen: " + cname + "\n\n";

                if (hasPrevious) {
                    msg +=
                        "Catatan: Citizen ID ini sudah pernah melakukan pembelian hari ini.\n" +
                        "Total SEBELUM transaksi ini (data di database):\n" +
                        "- Bandage   : " + baseTotals.bandage + "/" + MAX_BANDAGE + "\n" +
                        "- IFAKS     : " + baseTotals.ifaks + "/" + MAX_IFAKS + "\n" +
                        "- Painkiller: " + baseTotals.painkiller + "/" + MAX_PAINKILLER + "\n\n";
                }

                msg += "Total saat ini: " + totalText;

                if (window.emsConfirmDialog) {
                    window.emsConfirmDialog({
                        title: 'Konfirmasi Transaksi',
                        message: msg,
                        confirmText: 'Simpan Transaksi',
                        danger: false,
                        onConfirm: submitConfirmedSale
                    });
                    return;
                }

                if (!confirm(msg)) {
                    return;
                }
                submitConfirmedSale();
            }
        }

        applyProfileRequirementLock();

        (function initBulkDeleteForm() {
            const bulkForm = document.getElementById('bulkDeleteForm');
            if (!bulkForm) return;
            let bulkConfirmed = false;
            bulkForm.addEventListener('submit', function(e) {
                if (bulkConfirmed) {
                    bulkConfirmed = false;
                    return;
                }
                e.preventDefault();
                const checked = document.querySelectorAll('.row-check:checked').length;
                if (!checked) {
                    alert('Tidak ada transaksi yang dipilih untuk dihapus.');
                    return;
                }
                const message = 'Yakin ingin menghapus ' + checked + ' transaksi terpilih?\nHanya transaksi milik Anda yang akan dihapus di server.';
                if (window.emsConfirmDialog) {
                    window.emsConfirmDialog({
                        title: 'Hapus Transaksi Terpilih',
                        message: message,
                        confirmText: 'Ya, Hapus',
                        danger: true,
                        onConfirm: function() {
                            bulkConfirmed = true;
                            bulkForm.submit();
                        }
                    });
                    return;
                }
                if (confirm(message)) {
                    bulkConfirmed = true;
                    bulkForm.submit();
                }
            });
        })();

        // Fallback: tetap hitung TOTAL footer meski DataTables gagal ter-load
        function updateSalesTableFooterTotalsFallback() {
            const table = document.getElementById('salesTable');
            if (!table) return;

            const tfootRow = table.querySelector('tfoot tr');
            if (!tfootRow || !tfootRow.cells || tfootRow.cells.length < 6) return;

            function intVal(text) {
                if (text == null) return 0;
                if (typeof text === 'number') return text;
                return String(text).replace(/[^\d]/g, '') * 1 || 0;
            }

            let totalBandage = 0;
            let totalIfaks = 0;
            let totalPain = 0;
            let totalPrice = 0;
            let totalBonus = 0;

            const rows = table.querySelectorAll('tbody tr');
            rows.forEach(function(row) {
                const cells = row.cells;
                if (!cells || cells.length < 12) return;
                totalBandage += intVal(cells[7].textContent);
                totalIfaks += intVal(cells[8].textContent);
                totalPain += intVal(cells[9].textContent);
                totalPrice += intVal(cells[10].textContent);
                totalBonus += intVal(cells[11].textContent);
            });

            // Struktur footer: [TOTAL(colspan=7), bandage, ifaks, pain, price, bonus]
            tfootRow.cells[1].textContent = totalBandage;
            tfootRow.cells[2].textContent = totalIfaks;
            tfootRow.cells[3].textContent = totalPain;
            tfootRow.cells[4].textContent = formatDollar(totalPrice);
            tfootRow.cells[5].textContent = formatDollar(totalBonus);
        }

        // ===== JAM & TANGGAL REALTIME (BERDASARKAN WAKTU LOKAL PERANGKAT) =====
        function getIndonesiaTimeZoneName(date) {
            // getTimezoneOffset = selisih terhadap UTC dalam menit (WIB = -420, WITA = -480, WIT = -540)
            const offsetMinutes = -date.getTimezoneOffset();

            if (offsetMinutes === 7 * 60) return 'WIB (UTC+7)';
            if (offsetMinutes === 8 * 60) return 'WIB (UTC+7)';
            if (offsetMinutes === 9 * 60) return 'WIB (UTC+7)';

            // Jika di luar Indonesia, fallback ke label umum
            return 'Zona waktu lokal';
        }

        function updateLocalClock() {
            const el = document.getElementById('localClock');
            if (!el) return;
            try {
                const now = new Date();
                const tzName = getIndonesiaTimeZoneName(now);

                let tanggal = '';
                let jam = '';

                if (now.toLocaleDateString) {
                    try {
                        tanggal = now.toLocaleDateString('id-ID', {
                            weekday: 'long',
                            year: 'numeric',
                            month: 'long',
                            day: 'numeric'
                        });
                    } catch (e) {
                        tanggal = now.toLocaleDateString();
                    }
                }

                if (now.toLocaleTimeString) {
                    try {
                        jam = now.toLocaleTimeString('id-ID', {
                            hour: '2-digit',
                            minute: '2-digit',
                            second: '2-digit',
                            hour12: false
                        });
                    } catch (e) {
                        jam = now.toLocaleTimeString();
                    }
                }

                if (!tanggal && !jam) {
                    el.textContent = now.toString();
                    return;
                }

                el.textContent = (tanggal || '') + ' • ' + (jam || '') + ' (' + tzName + ')';
            } catch (e) {
                // Jangan sampai error jam mematikan fitur lain (total/Datatables)
            }
        }

        document.addEventListener('DOMContentLoaded', function() {
            // ===== Inisialisasi jam & tanggal realtime =====
            updateLocalClock();
            setInterval(updateLocalClock, 1000);

            function renderPricePerPcs() {
                if (document.getElementById('priceBandage')) {
                    document.getElementById('priceBandage').textContent =
                        formatDollar(PRICE_PER_PCS.bandage || 0);
                }
                if (document.getElementById('priceIfaks')) {
                    document.getElementById('priceIfaks').textContent =
                        formatDollar(PRICE_PER_PCS.ifaks || 0);
                }
                if (document.getElementById('pricePainkiller')) {
                    document.getElementById('pricePainkiller').textContent =
                        formatDollar(PRICE_PER_PCS.painkiller || 0);
                }
            }

            // Bersihkan atau restore form state tergantung flag dari server
            if (SHOULD_CLEAR_FORM) {
                try {
                    localStorage.removeItem(STORAGE_KEY);
                } catch (e) {
                    // abaikan error localStorage
                }
                // form dibiarkan kosong (tidak di-restore)
            } else {
                // Kalau transaksi sebelumnya gagal / batal, tetap restore agar user bisa koreksi
                restoreFormState();
            }
            applyPackageMode(inferPackageMode(), {
                preserveSelections: true
            });

            // Listener perubahan paket
            ['pkg_main', 'pkg_bandage', 'pkg_ifaks', 'pkg_painkiller'].forEach(function(id) {
                const el = document.getElementById(id);
                if (el) {
                    el.addEventListener('change', onPackageChange);
                }
            });
            function autoFillConsumerByCitizenId(rawCid, options) {
                const opts = options || {};
                const cidInput = document.getElementById('citizenIdInput');
                const nameInput = document.querySelector('input[name="consumer_name"]');
                if (!nameInput) return;

                const cid = normalizeCitizenId(rawCid);
                if (!cid) {
                    if (LAST_AUTOFILLED_NAME && nameInput.value.trim() === LAST_AUTOFILLED_NAME) {
                        nameInput.value = '';
                    }
                    LAST_AUTOFILLED_NAME = '';
                    LAST_MATCHED_CITIZEN_ID = '';
                    return;
                }

                const mappedName = CITIZEN_CONSUMER_MAP[cid] || '';
                if (mappedName) {
                    const shouldReplace =
                        !!opts.forceReplace ||
                        cid !== LAST_MATCHED_CITIZEN_ID ||
                        !nameInput.value.trim() ||
                        nameInput.value.trim() === LAST_AUTOFILLED_NAME;

                    if (shouldReplace) {
                        nameInput.value = mappedName;
                        LAST_AUTOFILLED_NAME = mappedName;
                        LAST_MATCHED_CITIZEN_ID = cid;
                        saveFormState();
                    }
                    return;
                }

                if (cid !== LAST_MATCHED_CITIZEN_ID && LAST_AUTOFILLED_NAME && nameInput.value.trim() === LAST_AUTOFILLED_NAME) {
                    nameInput.value = '';
                    LAST_AUTOFILLED_NAME = '';
                }
                LAST_MATCHED_CITIZEN_ID = '';

                if (cid.length >= 4) {
                    if (CITIZEN_LOOKUP_TIMER) {
                        clearTimeout(CITIZEN_LOOKUP_TIMER);
                    }
                    CITIZEN_LOOKUP_TIMER = setTimeout(function() {
                        fetch('?ajax_citizen_lookup=1&citizen_id=' + encodeURIComponent(cid), {
                            credentials: 'same-origin',
                            cache: 'no-store'
                        })
                        .then(function(res) {
                            return res.ok ? res.json() : null;
                        })
                        .then(function(payload) {
                            if (!payload || !payload.found || !payload.consumer_name) return;
                            CITIZEN_CONSUMER_MAP[cid] = payload.consumer_name;
                            const currentCid = cidInput ? normalizeCitizenId(cidInput.value) : '';
                            if (currentCid === cid) {
                                nameInput.value = payload.consumer_name;
                                LAST_AUTOFILLED_NAME = payload.consumer_name;
                                LAST_MATCHED_CITIZEN_ID = cid;
                                saveFormState();
                                recalcTotals();
                            }
                        })
                        .catch(function() {});
                    }, 120);
                }
            }

            function refreshCitizenDatalist(rawQuery) {
                const datalist = document.getElementById('citizen-list');
                if (!datalist) return;

                const query = normalizeCitizenId(rawQuery);
                const keys = Object.keys(CITIZEN_CONSUMER_MAP);
                const matched = [];

                for (let i = 0; i < keys.length; i++) {
                    const cid = keys[i];
                    if (!query || cid.indexOf(query) !== -1) {
                        matched.push(cid);
                        if (matched.length >= 60) break;
                    }
                }

                datalist.innerHTML = matched.map(function(cid) {
                    const cname = CITIZEN_CONSUMER_MAP[cid] || '';
                    const label = cname ? (cid + ' - ' + cname) : cid;
                    return '<option value="' + escapeHtml(cid) + '">' + escapeHtml(label) + '</option>';
                }).join('');
            }

            const citizenInput = document.getElementById('citizenIdInput');
            const consumerInput = document.querySelector('input[name="consumer_name"]');
            const citizenSuggestBox = document.getElementById('citizenSuggestDropdown');
            let citizenSuggestActiveIndex = -1;
            let citizenSuggestItems = [];
            let citizenSuggestFetchTimer = null;

            function hideCitizenSuggestions() {
                if (!citizenSuggestBox) return;
                citizenSuggestBox.classList.add('hidden');
                citizenSuggestActiveIndex = -1;
            }

            function selectCitizenSuggestion(cid, cname) {
                if (!citizenInput) return;
                const cleanCid = normalizeCitizenId(cid);
                citizenInput.value = cleanCid;
                if (consumerInput && cname) {
                    consumerInput.value = cname;
                    LAST_AUTOFILLED_NAME = cname;
                    LAST_MATCHED_CITIZEN_ID = cleanCid;
                } else {
                    autoFillConsumerByCitizenId(cleanCid, { forceReplace: true });
                }
                hideCitizenSuggestions();
                saveFormState();
                recalcTotals();
            }

            function findLocalCitizenSuggestions(rawQuery) {
                const rawTrim = String(rawQuery || '').trim();
                const cidQuery = normalizeCitizenId(rawTrim);
                const nameQuery = rawTrim.toLowerCase();
                const prefixMatches = [];
                const otherMatches = [];
                const keys = Object.keys(CITIZEN_CONSUMER_MAP);

                for (let i = 0; i < keys.length; i++) {
                    const cid = keys[i];
                    const cname = String(CITIZEN_CONSUMER_MAP[cid] || '');
                    const isPrefix = cidQuery && cid.indexOf(cidQuery) === 0;
                    const isCidMatch = cidQuery && cid.indexOf(cidQuery) !== -1;
                    const isNameMatch = nameQuery && cname.toLowerCase().indexOf(nameQuery) !== -1;

                    if (!rawTrim || isCidMatch || isNameMatch) {
                        const row = { citizen_id: cid, consumer_name: cname };
                        if (isPrefix) {
                            prefixMatches.push(row);
                        } else {
                            otherMatches.push(row);
                        }
                        if ((prefixMatches.length + otherMatches.length) >= 60 && rawTrim) break;
                    }
                }

                return prefixMatches.concat(otherMatches).slice(0, 15);
            }

            function renderCitizenSuggestions(items) {
                if (!citizenSuggestBox) return;
                citizenSuggestItems = items || [];
                citizenSuggestActiveIndex = -1;

                if (!citizenSuggestItems.length) {
                    citizenSuggestBox.innerHTML = '';
                    citizenSuggestBox.classList.add('hidden');
                    return;
                }

                citizenSuggestBox.innerHTML = citizenSuggestItems.map(function(item, idx) {
                    const cid = normalizeCitizenId(item.citizen_id || '');
                    const cname = String(item.consumer_name || '');
                    return '<button type="button" class="citizen-suggest-item" role="option" data-idx="' + idx + '">' +
                        '<span class="citizen-suggest-cid">' + escapeHtml(cid) + '</span>' +
                        '<span class="citizen-suggest-name">' + escapeHtml(cname || '-') + '</span>' +
                        '</button>';
                }).join('');

                citizenSuggestBox.querySelectorAll('.citizen-suggest-item').forEach(function(btn) {
                    btn.addEventListener('mousedown', function(ev) {
                        ev.preventDefault();
                    });
                    btn.addEventListener('click', function() {
                        const idx = parseInt(btn.getAttribute('data-idx') || '-1', 10);
                        const chosen = citizenSuggestItems[idx];
                        if (chosen) {
                            selectCitizenSuggestion(chosen.citizen_id, chosen.consumer_name);
                        }
                    });
                });

                citizenSuggestBox.classList.remove('hidden');
            }

            function updateCitizenSuggestions(rawQuery, allowRemote) {
                if (!citizenSuggestBox) return;
                const localItems = findLocalCitizenSuggestions(rawQuery);
                renderCitizenSuggestions(localItems);

                const rawTrim = String(rawQuery || '').trim();
                if (!allowRemote || rawTrim.length < 2 || localItems.length >= 10) {
                    return;
                }

                if (citizenSuggestFetchTimer) {
                    clearTimeout(citizenSuggestFetchTimer);
                }
                citizenSuggestFetchTimer = setTimeout(function() {
                    if (window.__emsIsUnloading) return;
                    fetch('?ajax_citizen_suggest=1&q=' + encodeURIComponent(rawTrim), {
                        credentials: 'same-origin',
                        cache: 'no-store'
                    })
                    .then(function(res) { return res.ok ? res.json() : null; })
                    .then(function(payload) {
                        if (!payload || !Array.isArray(payload.items)) return;
                        payload.items.forEach(function(it) {
                            const k = normalizeCitizenId(it.citizen_id || '');
                            if (k && it.consumer_name && !CITIZEN_CONSUMER_MAP[k]) {
                                CITIZEN_CONSUMER_MAP[k] = it.consumer_name;
                            }
                        });
                        const currentVal = citizenInput ? String(citizenInput.value || '').trim() : '';
                        if (currentVal.toLowerCase() === rawTrim.toLowerCase() || document.activeElement === citizenInput) {
                            renderCitizenSuggestions(payload.items);
                        }
                    })
                    .catch(function() {});
                }, 140);
            }

            function setActiveCitizenSuggestion(nextIdx) {
                if (!citizenSuggestBox || !citizenSuggestItems.length) return;
                const btns = citizenSuggestBox.querySelectorAll('.citizen-suggest-item');
                if (!btns.length) return;
                if (nextIdx < 0) nextIdx = btns.length - 1;
                if (nextIdx >= btns.length) nextIdx = 0;
                citizenSuggestActiveIndex = nextIdx;
                btns.forEach(function(b, i) {
                    b.classList.toggle('active', i === citizenSuggestActiveIndex);
                });
                if (btns[citizenSuggestActiveIndex] && btns[citizenSuggestActiveIndex].scrollIntoView) {
                    btns[citizenSuggestActiveIndex].scrollIntoView({ block: 'nearest' });
                }
            }

            // Listener Citizen ID → saran otomatis pasien + auto-fill nama + cek limit + save state
            if (citizenInput) {
                citizenInput.addEventListener('focus', function() {
                    updateCitizenSuggestions(this.value, true);
                });

                citizenInput.addEventListener('keydown', function(ev) {
                    if (!citizenSuggestBox || citizenSuggestBox.classList.contains('hidden')) return;
                    if (ev.key === 'ArrowDown') {
                        ev.preventDefault();
                        setActiveCitizenSuggestion(citizenSuggestActiveIndex + 1);
                    } else if (ev.key === 'ArrowUp') {
                        ev.preventDefault();
                        setActiveCitizenSuggestion(citizenSuggestActiveIndex - 1);
                    } else if (ev.key === 'Enter' && citizenSuggestActiveIndex >= 0 && citizenSuggestItems[citizenSuggestActiveIndex]) {
                        ev.preventDefault();
                        const chosen = citizenSuggestItems[citizenSuggestActiveIndex];
                        selectCitizenSuggestion(chosen.citizen_id, chosen.consumer_name);
                    } else if (ev.key === 'Escape') {
                        hideCitizenSuggestions();
                    }
                });

                ['input', 'change', 'keyup', 'paste', 'blur'].forEach(function(evt) {
                    citizenInput.addEventListener(evt, function() {
                        const rawVal = this.value;
                        const normalized = normalizeCitizenId(rawVal);
                        // Jika user mengetik spasi / cari berdasarkan nama, biarkan filter saran dulu sampai spasi dihapus/dipilih
                        const hasSpaceSearch = (evt === 'input' || evt === 'keyup') && /\s/.test(rawVal);
                        if (!hasSpaceSearch && this.value !== normalized) {
                            this.value = normalized;
                        }
                        if (evt === 'input' || evt === 'keyup') {
                            refreshCitizenDatalist(normalized);
                            updateCitizenSuggestions(hasSpaceSearch ? rawVal : normalized, true);
                        } else if (evt === 'blur') {
                            if (this.value !== normalized) this.value = normalized;
                            setTimeout(hideCitizenSuggestions, 160);
                        }
                        autoFillConsumerByCitizenId(normalized, {
                            forceReplace: evt === 'change' || evt === 'paste'
                        });
                        saveFormState();
                        recalcTotals();
                    });
                });

                document.addEventListener('click', function(ev) {
                    if (!citizenSuggestBox || !citizenInput) return;
                    if (ev.target !== citizenInput && !citizenSuggestBox.contains(ev.target)) {
                        hideCitizenSuggestions();
                    }
                });

                if (citizenInput.value) {
                    autoFillConsumerByCitizenId(citizenInput.value, {
                        forceReplace: !consumerInput || !consumerInput.value.trim()
                    });
                }
            }

            // Muat cache seluruh pasien lama secara asinkron agar login & load halaman tetap cepat
            (function hydrateFullPatientCitizenCache() {
                if (SHOULD_CLEAR_FORM) {
                    try {
                        sessionStorage.removeItem('ems_patient_citizen_map_v1');
                    } catch (e) {}
                }
                let cacheFresh = false;
                try {
                    const raw = sessionStorage.getItem('ems_patient_citizen_map_v1');
                    if (raw) {
                        const parsed = JSON.parse(raw);
                        if (parsed && parsed.ts && parsed.map && typeof parsed.map === 'object' && (Date.now() - parsed.ts) < 180000) {
                            Object.assign(CITIZEN_CONSUMER_MAP, parsed.map);
                            cacheFresh = true;
                        }
                    }
                } catch (e) {}

                if (cacheFresh) {
                    if (citizenInput) {
                        refreshCitizenDatalist(citizenInput.value || '');
                        if (document.activeElement === citizenInput) {
                            updateCitizenSuggestions(citizenInput.value || '', false);
                        }
                    }
                    return;
                }

                setTimeout(function() {
                    if (window.__emsIsUnloading) return;
                    fetch('?ajax_citizen_map=1', {
                        credentials: 'same-origin',
                        cache: 'no-store'
                    })
                    .then(function(res) {
                        return res.ok ? res.json() : null;
                    })
                    .then(function(payload) {
                        if (!payload || !payload.map || typeof payload.map !== 'object') return;
                        Object.assign(CITIZEN_CONSUMER_MAP, payload.map);
                        try {
                            sessionStorage.setItem('ems_patient_citizen_map_v1', JSON.stringify({
                                ts: Date.now(),
                                map: CITIZEN_CONSUMER_MAP
                            }));
                        } catch (e) {}
                        if (citizenInput) {
                            refreshCitizenDatalist(citizenInput.value || '');
                            if (document.activeElement === citizenInput) {
                                updateCitizenSuggestions(citizenInput.value || '', false);
                            }
                            if (citizenInput.value) {
                                autoFillConsumerByCitizenId(citizenInput.value, {
                                    forceReplace: !consumerInput || !consumerInput.value.trim()
                                });
                            }
                        }
                    })
                    .catch(function() {});
                }, 400);
            })();

            if (consumerInput) {
                ['input', 'change', 'blur'].forEach(function(evt) {
                    consumerInput.addEventListener(evt, function() {
                        saveFormState();
                        recalcTotals();
                    });
                });
            }

            const rangeSel = document.getElementById('rangeSelect');
            if (rangeSel) {
                rangeSel.addEventListener('change', updateCustomDateVisibility);
            }

            updateCustomDateVisibility();
            updateSimilarConsumerBox();
            syncMergeHiddenFields();
            recalcTotals(); // hitung awal berdasarkan form yang dipulihkan
            renderPricePerPcs();
            updateSalesTableFooterTotalsFallback();

            // ===== Auto hide alert setelah 5 detik =====
            setTimeout(function() {
                document.querySelectorAll('.alert-warning, .alert-error, .alert-info').forEach(function(el) {
                    el.style.transition = 'opacity 0.5s';
                    el.style.opacity = '0';
                    setTimeout(function() {
                        if (el.parentNode) {
                            el.parentNode.removeChild(el);
                        }
                    }, 600);
                });
            }, 5000);

            // ===== Inisialisasi DataTables untuk tabel transaksi =====
            if (!window.jQuery) {
                console.warn('jQuery tidak tersedia: tabel transaksi tanpa DataTables.');
                return;
            }

            let table = null;
            if (jQuery.fn.DataTable) {
                table = jQuery('#salesTable').DataTable({
                    pageLength: 10,
                    scrollX: true,
                    autoWidth: false,
                    order: [
                        [1, 'desc']
                    ],
                    language: {
                        url: "<?= htmlspecialchars(ems_asset('/assets/design/js/datatables-id.json'), ENT_QUOTES, 'UTF-8') ?>"
                    },
                    footerCallback: function(row, data, start, end, display) {
                        let api = this.api();

                        function intVal(i) {
                            return typeof i === 'string' ?
                                i.replace(/[^\d]/g, '') * 1 :
                                typeof i === 'number' ?
                                i :
                                0;
                        }

                        let totalBandage = api.column(7, {
                                search: 'applied'
                            }).data()
                            .reduce((a, b) => intVal(a) + intVal(b), 0);

                        let totalIfaks = api.column(8, {
                                search: 'applied'
                            }).data()
                            .reduce((a, b) => intVal(a) + intVal(b), 0);

                        let totalPain = api.column(9, {
                                search: 'applied'
                            }).data()
                            .reduce((a, b) => intVal(a) + intVal(b), 0);

                        let totalPrice = api.column(10, {
                                search: 'applied'
                            }).data()
                            .reduce((a, b) => intVal(a) + intVal(b), 0);

                        let totalBonus = api.column(11, {
                                search: 'applied'
                            }).data()
                            .reduce((a, b) => intVal(a) + intVal(b), 0);

                        // ⬇️ INI KUNCI UTAMANYA
                        jQuery(api.column(7).footer()).html(totalBandage);
                        jQuery(api.column(8).footer()).html(totalIfaks);
                        jQuery(api.column(9).footer()).html(totalPain);
                        jQuery(api.column(10).footer()).html(formatDollar(totalPrice));
                        jQuery(api.column(11).footer()).html(formatDollar(totalBonus));
                    }
                });
            } else {
                console.warn('DataTables tidak tersedia: fallback ke tabel biasa.');
            }

            const $selectAll = jQuery('#selectAll');
            const $bulkBtn = jQuery('#btnBulkDelete');

            function updateBulkButton() {
                const anyChecked = jQuery('.row-check:checked').length > 0;
                $bulkBtn.prop('disabled', !anyChecked);
            }

            // Select/Deselect all (hanya yang ada checkboxnya)
            $selectAll.on('click', function() {
                const checked = this.checked;
                jQuery('#salesTable tbody .row-check').prop('checked', checked);
                updateBulkButton();
            });

            // Per row checkbox
            jQuery(document).on('change', '.row-check', function() {
                const total = jQuery('#salesTable tbody .row-check').length;
                const checked = jQuery('#salesTable tbody .row-check:checked').length;

                if (!this.checked) {
                    $selectAll.prop('checked', false);
                } else if (checked === total && total > 0) {
                    $selectAll.prop('checked', true);
                }

                updateBulkButton();
            });
        });
    </script>
    <script>
        (function() {
            if (window.EMSRealtime) {
                return;
            }

            const loggedErrors = {};

            function logOnce(key, message, detail) {
                if (loggedErrors[key]) {
                    return;
                }
                loggedErrors[key] = true;
                if (typeof detail === 'undefined') {
                    console.warn(message);
                    return;
                }
                console.warn(message, detail);
            }

            function previewText(value) {
                return String(value || '').replace(/\s+/g, ' ').trim().slice(0, 140);
            }

            async function safeFetchJSON(url, fetchOptions, runtimeOptions) {
                if (window.__emsIsUnloading) {
                    return { ok: false, url: url, status: 0, reason: 'unloading' };
                }
                const options = fetchOptions || {};
                const settings = runtimeOptions || {};
                const timeoutMs = settings.timeoutMs || 8000;
                const controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
                if (controller && window.__emsActiveControllers) window.__emsActiveControllers.add(controller);
                const requestOptions = Object.assign({
                    cache: 'no-store',
                    credentials: 'same-origin'
                }, options);

                let timeoutId = null;
                if (controller) {
                    requestOptions.signal = controller.signal;
                    timeoutId = setTimeout(function() {
                        controller.abort();
                    }, timeoutMs);
                }

                try {
                    const res = await fetch(url, requestOptions);
                    const contentType = String(res.headers.get('content-type') || '').toLowerCase();

                    if (!res.ok) {
                        let bodyPreview = '';
                        try {
                            bodyPreview = previewText(await res.text());
                        } catch (e) {}

                        return {
                            ok: false,
                            url: url,
                            status: res.status,
                            reason: 'http',
                            contentType: contentType,
                            bodyPreview: bodyPreview
                        };
                    }

                    if (contentType.indexOf('application/json') === -1 && contentType.indexOf('text/json') === -1) {
                        let bodyPreview = '';
                        try {
                            bodyPreview = previewText(await res.text());
                        } catch (e) {}

                        return {
                            ok: false,
                            url: url,
                            status: res.status,
                            reason: 'invalid_content_type',
                            contentType: contentType,
                            bodyPreview: bodyPreview
                        };
                    }

                    try {
                        return {
                            ok: true,
                            url: url,
                            status: res.status,
                            data: await res.json()
                        };
                    } catch (e) {
                        return {
                            ok: false,
                            url: url,
                            status: res.status,
                            reason: 'invalid_json',
                            error: e.message || String(e)
                        };
                    }
                } catch (e) {
                    return {
                        ok: false,
                        url: url,
                        status: 0,
                        reason: e && e.name === 'AbortError' ? 'timeout' : 'network',
                        error: e && e.message ? e.message : String(e)
                    };
                } finally {
                    if (timeoutId) {
                        clearTimeout(timeoutId);
                    }
                    if (controller && window.__emsActiveControllers) {
                        window.__emsActiveControllers.delete(controller);
                    }
                }
            }

            function createPollingTask(config) {
                const interval = config.interval || 3000;
                const maxInterval = config.maxInterval || 30000;
                const runWhenHidden = !!config.runWhenHidden;
                const serverErrorPauseMs = config.serverErrorPauseMs || 300000;
                let stopped = false;
                let timer = null;
                let inFlight = false;
                let failCount = 0;
                let lastFailureStatus = 0;
                let pauseUntil = 0;

                function canPollNow() {
                    return runWhenHidden || !document.hidden;
                }

                function getPauseRemaining() {
                    return Math.max(0, pauseUntil - Date.now());
                }

                function nextDelay() {
                    const pauseRemaining = getPauseRemaining();
                    if (pauseRemaining > 0) {
                        return pauseRemaining;
                    }

                    if (failCount <= 0) {
                        return interval;
                    }

                    const multiplier = (lastFailureStatus === 507 || lastFailureStatus >= 500) ? 4 : 2;
                    return Math.min(maxInterval, interval * multiplier * Math.pow(2, Math.min(failCount - 1, 3)));
                }

                function schedule(delay) {
                    if (stopped) {
                        return;
                    }
                    if (timer) {
                        clearTimeout(timer);
                    }
                    timer = setTimeout(run, Math.max(250, delay));
                }

                async function run() {
                    if (stopped || inFlight) {
                        return;
                    }

                    const pauseRemaining = getPauseRemaining();
                    if (pauseRemaining > 0) {
                        schedule(pauseRemaining);
                        return;
                    }

                    if (!canPollNow()) {
                        schedule(interval);
                        return;
                    }

                    inFlight = true;

                    try {
                        const result = await safeFetchJSON(config.url, config.fetchOptions || {}, {
                            timeoutMs: config.timeoutMs || 8000
                        });

                        if (result.ok) {
                            failCount = 0;
                            lastFailureStatus = 0;
                            if (config.onSuccess) {
                                config.onSuccess(result.data, result);
                            }
                        } else {
                            failCount += 1;
                            lastFailureStatus = parseInt(result.status || 0, 10);
                            if (lastFailureStatus === 507 || lastFailureStatus >= 500) {
                                pauseUntil = Date.now() + serverErrorPauseMs;
                            }
                            if (config.onError) {
                                config.onError(result, failCount);
                            } else {
                                logOnce(
                                    'poll:' + config.url + ':' + result.reason,
                                    'Realtime request failed: ' + config.url,
                                    result
                                );
                            }
                        }
                    } finally {
                        inFlight = false;
                        schedule(nextDelay());
                    }
                }

                return {
                    start: function() {
                        document.addEventListener('visibilitychange', handleVisibilityChange);
                        schedule(700);
                    },
                    stop: function() {
                        stopped = true;
                        if (timer) {
                            clearTimeout(timer);
                        }
                        document.removeEventListener('visibilitychange', handleVisibilityChange);
                    },
                    trigger: function() {
                        schedule(0);
                    }
                };

                function handleVisibilityChange() {
                    if (stopped) {
                        return;
                    }

                    if (canPollNow()) {
                        schedule(getPauseRemaining() || 1000);
                        return;
                    }

                    if (timer) {
                        clearTimeout(timer);
                        timer = null;
                    }
                }
            }

            window.EMSRealtime = {
                createPollingTask: createPollingTask,
                logOnce: logOnce,
                safeFetchJSON: safeFetchJSON
            };
        })();
    </script>
    <script>
        (function() {
            const container = document.getElementById('onlineMedicsContainer');
            const totalBadge = document.getElementById('totalMedicsBadge');
            if (!container || !totalBadge) return;

            // STATE GLOBAL (JANGAN RESET SETIAP RENDER)
            let baseTimestamp = {};
            let lastDataHash = '';

            function updateTotal(count) {
                totalBadge.textContent = count + ' orang';
                totalBadge.style.background = count === 0 ? '#fee2e2' : '#dcfce7';
                totalBadge.style.color = count === 0 ? '#991b1b' : '#166534';
            }

            function escapeHtml(str) {
                return (str || '').replace(/[&<>"']/g, c =>
                    ({
                        '&': '&amp;',
                        '<': '&lt;',
                        '>': '&gt;',
                        '"': '&quot;',
                        "'": '&#39;'
                    } [c])
                );
            }

            // =============================================
            // RENDER MEDIS (HANYA KALAU DATA BERUBAH)
            // =============================================
            function renderMedics(data) {
                const dataHash = JSON.stringify(data.map(m => ({
                    id: m.user_id,
                    name: m.medic_name,
                    tx: m.total_transaksi,
                    seconds: m.weekly_online_seconds,
                    allTx: m.total_transaksi_semua,
                    batch: m.medic_batch,
                    role: m.medic_role_label,
                    division: m.medic_division_label
                })));

                // ⬇️ SKIP RENDER KALAU DATA SAMA
                if (dataHash === lastDataHash) return;
                lastDataHash = dataHash;

                // ⬇️ RESET baseTimestamp HANYA KALAU RENDER ULANG
                baseTimestamp = {};

                container.innerHTML = '';
                updateTotal(data.length);

                if (!data.length) {
                    container.innerHTML = '<p class="meta-text">Tidak ada medis yang sedang online.</p>';
                    return;
                }

                data.forEach(m => {
                    const row = document.createElement('div');
                    row.className = 'online-medic-row';
                    row.innerHTML = `
                <div class="online-medic-main">
                    <div class="online-medic-head">
                        <div class="online-medic-identity">
                            <strong>${escapeHtml(m.medic_name)}</strong>
                            <div class="online-medic-subtitle">
                                ${escapeHtml(m.medic_position_label || m.medic_jabatan || '-')} •
                                ${escapeHtml(m.medic_role_label || '-')} •
                                ${escapeHtml(m.medic_division_label || '-')}
                            </div>
                        </div>
                        <div class="online-medic-badges">
                            <span class="weekly-badge">Minggu ini: ${m.weekly_transaksi} trx</span>
                            <span class="weekly-badge weekly-badge-muted">Batch ${m.medic_batch ? escapeHtml(String(m.medic_batch)) : '-'}</span>
                        </div>
                    </div>
                    <div class="online-medic-inline-meta">
                        <span><strong>Join:</strong> ${escapeHtml(m.join_duration_text || '-')}</span>
                        <span><strong>Online:</strong> <strong class="weekly-online" data-seconds="${m.weekly_online_seconds}" data-user-id="${m.user_id}">${escapeHtml(m.weekly_online_text)}</strong></span>
                    </div>
                    <button type="button" class="btn-force-offline"
                        data-user-id="${m.user_id}"
                        data-name="${escapeHtml(m.medic_name)}"
                        data-jabatan="${escapeHtml(m.medic_position_label || m.medic_jabatan || '-')}">
                        Force Offline
                    </button>
                </div>
                <div class="online-medic-stats">
                    <div class="online-medic-stat-card">
                        <span class="online-medic-stat-label">Transaksi Hari Ini</span>
                        <strong class="tx">${m.total_transaksi} trx</strong>
                    </div>
                    <div class="online-medic-stat-card">
                        <span class="online-medic-stat-label">Total Seluruh Transaksi</span>
                        <strong>${m.total_transaksi_semua} trx</strong>
                    </div>
                    <div class="online-medic-stat-card">
                        <span class="online-medic-stat-label">Pendapatan Hari Ini</span>
                        <strong class="amount">$ ${Number(m.total_pendapatan).toLocaleString()}</strong>
                    </div>
                    <div class="online-medic-stat-card online-medic-stat-card-success">
                        <span class="online-medic-stat-label">Bonus Hari Ini</span>
                        <strong class="bonus text-success-xs">$ ${Number(m.bonus_40).toLocaleString()}</strong>
                    </div>
                </div>
            `;
                    container.appendChild(row);
                });
            }

            // =============================================
            // UPDATE TIMER (JALAN TERUS TANPA RENDER ULANG)
            // =============================================
            function updateOnlineDurations() {
                const spans = document.querySelectorAll('.weekly-online');

                spans.forEach(span => {
                    const baseSeconds = parseInt(span.dataset.seconds || 0);
                    const userId = span.dataset.userId || 'unknown';

                    // ⬇️ SIMPAN TIMESTAMP PERTAMA KALI SAJA
                    if (!baseTimestamp[userId]) {
                        baseTimestamp[userId] = {
                            start: Date.now(),
                            base: baseSeconds
                        };
                    }

                    // ⬇️ HITUNG ELAPSED (DETIK SEJAK PERTAMA KALI KETEMU)
                    const elapsed = Math.floor((Date.now() - baseTimestamp[userId].start) / 1000);
                    const totalSeconds = baseTimestamp[userId].base + elapsed;

                    const hours = Math.floor(totalSeconds / 3600);
                    const minutes = Math.floor((totalSeconds % 3600) / 60);
                    const seconds = totalSeconds % 60;

                    span.textContent = `${hours}j ${minutes}m ${seconds}d`;
                });
            }

            function handleMedicsError(result, failCount) {
                if (!lastDataHash) {
                    container.innerHTML = '<p class="meta-text">Data realtime medis sementara tidak tersedia.</p>';
                    updateTotal(0);
                }

                if (failCount === 1) {
                    window.EMSRealtime.logOnce(
                        'online-medics:' + result.reason,
                        'Realtime medis sementara gagal dimuat.',
                        result
                    );
                }
            }

            const medicsPoller = window.EMSRealtime.createPollingTask({
                url: window.emsUrl('/actions/get_online_medics.php'),
                interval: 15000,
                maxInterval: 180000,
                timeoutMs: 6000,
                onSuccess: function(data) {
                    if (!Array.isArray(data)) {
                        handleMedicsError({
                            reason: 'invalid_payload'
                        }, 1);
                        return;
                    }

                    renderMedics(data);
                },
                onError: handleMedicsError
            });

            setInterval(updateOnlineDurations, 1000);
            medicsPoller.start();
        })();
    </script>

    <script>
        (function() {
            const container = document.getElementById('activityFeedList');
            if (!container) return;

            const MAX_ITEMS = 30;
            let lastActivityHash = '';

            let lastActivityKey = null;
            let isFirstLoad = true;

            function playSound() {
                return;
            }

            // ===============================
            // ICON MAPPING
            // ===============================
            const ACTIVITY_ICONS = {
                'transaction': 'TRX',
                'online': 'ON',
                'offline': 'OFF',
                'force_offline': 'FORCE',
                'delete': 'DEL',
                'leave_request': 'CUTI',
                'leave_approved': 'OK',
                'leave_rejected': 'NO',
                'on_leave': 'IZIN',
                'resign_request': 'RESIGN',
                'resign': 'OUT',
                'promotion_request': 'JBTN',
                'promotion_approved': 'UP',
                'promotion_rejected': 'NO',
                'medical_record': 'RM',
                'medical_service': 'EMS',
                'account_created': 'NEW',
                'applicant_new': 'DAFTAR',
                'candidate_accepted': 'OK',
                'candidate_rejected': 'FAIL'
            };

            // ===============================
            // FORMAT RELATIVE TIME (REALTIME)
            // ===============================
            function getRelativeTime(timestamp) {
                const now = Math.floor(Date.now() / 1000);
                const diff = now - timestamp;

                if (diff < 60) return 'Baru saja';
                if (diff < 3600) {
                    const mins = Math.floor(diff / 60);
                    return `${mins} menit lalu`;
                }
                if (diff < 86400) {
                    const hours = Math.floor(diff / 3600);
                    return `${hours} jam lalu`;
                }

                // Lebih dari 1 hari, tampilkan tanggal
                const date = new Date(timestamp * 1000);
                const day = String(date.getDate()).padStart(2, '0');
                const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
                const month = months[date.getMonth()];
                const hours = String(date.getHours()).padStart(2, '0');
                const mins = String(date.getMinutes()).padStart(2, '0');

                return `${day} ${month} ${hours}:${mins}`;
            }

            // ===============================
            // RENDER ITEM
            // ===============================
            function renderActivity(data) {
                const item = document.createElement('div');
                item.className = 'activity-feed-item';
                item.dataset.id = data.id;
                item.dataset.timestamp = data.timestamp; // ⬅️ SIMPAN TIMESTAMP

                const iconClass = `activity-icon type-${data.type}`;

                item.innerHTML = `
            <div class="${iconClass}">
                ${ACTIVITY_ICONS[data.type] || 'LOG'}
            </div>
            <div class="activity-content">
                <div class="activity-medic text-white font-bold" style="color: #ffffff !important; font-weight: 700 !important; font-size: 13.5px !important;">${escapeHtml(data.medic_name)}</div>
                <div class="activity-description text-sky-200" style="color: #fef9c3 !important; font-size: 12.5px !important; margin-top: 2px !important;">${escapeHtml(data.description)}</div>
                <div class="activity-time text-sky-400" data-timestamp="${data.timestamp}" style="color: #fde047 !important; font-size: 11px !important; margin-top: 4px !important;">
                    ${getRelativeTime(data.timestamp)}
                </div>
            </div>
        `;

                return item;
            }

            // ===============================
            // UPDATE TIME (SEMUA ITEM)
            // ===============================
            function updateAllTimes() {
                const timeElements = container.querySelectorAll('.activity-time');

                timeElements.forEach(el => {
                    const timestamp = parseInt(el.dataset.timestamp);
                    if (!timestamp) return;

                    el.textContent = getRelativeTime(timestamp);
                });
            }

            // ===============================
            // UPDATE LIST
            // ===============================
            function updateList(newActivities) {
                if (!newActivities.length) {
                    if (!lastActivityHash) {
                        container.innerHTML = '<p class="meta-text">Belum ada activity terbaru.</p>';
                    }
                    return;
                }

                const newestKey = `${newActivities[0].id}:${newActivities[0].timestamp}`;

                // BUNYI HANYA JIKA ADA ACTIVITY BARU
                lastActivityKey = newestKey;
                isFirstLoad = false;

                // ===== LOGIC LAMA TETAP =====
                const trimmedActivities = newActivities.slice(0, MAX_ITEMS);
                const newHash = JSON.stringify(trimmedActivities.map(function(activity) {
                    return activity.id;
                }));
                if (newHash === lastActivityHash) return;
                lastActivityHash = newHash;

                container.innerHTML = '';

                trimmedActivities.forEach(activity => {
                    container.appendChild(renderActivity(activity));
                });
            }

            // ===============================
            // FETCH DARI SERVER
            // ===============================
            function handleActivityError(result, failCount) {
                if (!lastActivityHash) {
                    container.innerHTML = '<p class="meta-text">Activity feed sementara tidak tersedia.</p>';
                }

                if (failCount === 1) {
                    window.EMSRealtime.logOnce(
                        'activities:' + result.reason,
                        'Activity feed sementara gagal dimuat.',
                        result
                    );
                }
            }

            // ===============================
            // ESCAPE HTML
            // ===============================
            function escapeHtml(str) {
                return (str || '').replace(/[&<>"']/g, c =>
                    ({
                        '&': '&amp;',
                        '<': '&lt;',
                        '>': '&gt;',
                        '"': '&quot;',
                        "'": '&#39;'
                    } [c])
                );
            }

            // ===============================
            // INIT & POLLING
            // ===============================
            const activitiesPoller = window.EMSRealtime.createPollingTask({
                url: window.emsUrl('/actions/get_activities.php'),
                interval: 20000,
                maxInterval: 180000,
                timeoutMs: 6000,
                onSuccess: function(data) {
                    if (!Array.isArray(data)) {
                        handleActivityError({
                            reason: 'invalid_payload'
                        }, 1);
                        return;
                    }

                    updateList(data);
                },
                onError: handleActivityError
            });

            activitiesPoller.start();

            // UPDATE TIME SETIAP 10 DETIK
            setInterval(updateAllTimes, 10000);

        })();
    </script>
</section>
<script>
    function koreksiNamaKonsumen(oldName, newName) {
        const msg =
            `Yakin ingin mengoreksi nama konsumen?\n\n` +
            `DARI : ${oldName}\n` +
            `KE   : ${newName}\n\n` +
            `Semua transaksi lama akan ikut diperbaiki.\n\n` +
            `Klik OK untuk lanjut.`;

        if (!confirm(msg)) return;

        fetch(window.emsUrl('/actions/koreksi_nama_konsumen.php'), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded'
                },
                body: 'old_name=' + encodeURIComponent(oldName) +
                    '&new_name=' + encodeURIComponent(newName)
            })
            .then(res => res.text())
            .then(text => {
                if (text.startsWith('OK|')) {
                    const count = text.split('|')[1];
                    alert(`Berhasil.\n${count} transaksi diperbaiki.`);
                    location.reload();
                } else {
                    alert('Gagal:\n' + text);
                }
            })
            .catch(err => {
                alert('Error koneksi');
                console.error(err);
            });
    }
</script>

<script>
    (function() {
        const notice = document.getElementById('dailyNotice');
        if (!notice) return;

        // Tampilkan hanya saat reload / first load
        notice.style.display = 'block';

        // Hilang otomatis setelah 10 detik
        setTimeout(function() {
            notice.style.transition = 'opacity 0.6s ease';
            notice.style.opacity = '0';

            setTimeout(function() {
                notice.style.display = 'none';
            }, 600);
        }, 10000);
    })();
</script>

<script>
    (function() {
        const badge = document.getElementById('farmasiStatusBadge');
        const text = document.getElementById('farmasiStatusText');
        if (!badge || !text) return;

        let lastStatus = null;

        function updateUI(status) {
            if (status === lastStatus) return;
            lastStatus = status;

            badge.classList.remove('status-online', 'status-offline');

            if (status === 'online') {
                badge.classList.add('status-online');
                text.textContent = 'ONLINE';
            } else {
                badge.classList.add('status-offline');
                text.textContent = 'OFFLINE';
            }
        }

        const statusPoller = window.EMSRealtime.createPollingTask({
            url: window.emsUrl('/actions/get_farmasi_status.php'),
            interval: 15000,
            maxInterval: 120000,
            timeoutMs: 5000,
            onSuccess: function(data) {
                if (!data || typeof data.status !== 'string') {
                    return;
                }
                badge.title = '';
                updateUI(data.status);
            },
            onError: function(result, failCount) {
                badge.title = 'Status realtime sementara tidak tersedia.';
                if (failCount === 1) {
                    window.EMSRealtime.logOnce(
                        'farmasi-status:' + result.reason,
                        'Status farmasi sementara gagal dimuat.',
                        result
                    );
                }
            }
        });

        statusPoller.start();
    })();
</script>

<script>
    (function() {

        let lastState = null;

        function applyFairnessData(data) {
            const selisih = parseInt(data.selisih || 0, 10);
            const blocked = !!data.blocked;

            const stateKey = blocked + ':' + selisih + ':' + data.user_status;
            if (stateKey === lastState) return;
            lastState = stateKey;

            clearFairnessNotice();

            // ===============================
            // HARD LOCK (FAIRNESS BLOCK)
            // ===============================
            if (blocked) {
                //     showFairnessNotice(`
                //     <strong>Distribusi transaksi tidak seimbang</strong><br><br>
                //     Anda memiliki <strong>${selisih}</strong> transaksi lebih banyak.<br><br>
                //     [Dokter] <strong>Silakan arahkan konsumen ke:</strong><br>
                //     <strong>${escapeHtml(data.medic_name || '-')}</strong><br>
                //     <small>
                //         ${escapeHtml(data.medic_jabatan || '-')}
                //         • ${parseInt(data.total_transaksi || 0, 10)} trx
                //     </small>
                // `);
                //     return;
            }

            // // ===============================
            // // EARLY WARNING (BELUM LOCK)
            // // ===============================
            // if (!blocked && selisih > 0) {

            //     clearFairnessNotice();

            //     const box = document.getElementById('fairnessNotice');
            //     if (!box) return;

            //     box.innerHTML = `
            //     ℹ️ <strong>Monitoring distribusi transaksi</strong><br>
            //     Selisih transaksi Anda saat ini:
            //     <strong>${selisih}</strong>.<br>
            //     Sistem akan <strong>mengunci otomatis</strong>
            //     jika selisih mencapai
            //     <strong>${threshold}</strong>.
            // `;
            //     box.style.display = 'block';
            //     return;
            // }

            // if (selisih >= threshold) {
            //     const box = document.getElementById('fairnessNotice');
            //     box.innerHTML = `
            //         <strong>Distribusi transaksi tidak seimbang</strong><br>
            //         Selisih transaksi Anda saat ini:
            //         <strong>${selisih}</strong>.<br><br>
            //         [Dokter] Medis dengan transaksi paling sedikit:<br>
            //         <strong>${escapeHtml(data.medic_name || '-')}</strong><br>
            //         <small>${escapeHtml(data.medic_jabatan || '-')}</small>
            //     `;
            //     box.style.display = 'block';
            //     return;
            // }

            // ===============================
            // AMAN TOTAL (SELISIH = 0)
            // ===============================
            clearFairnessNotice();
        }

        const fairnessPoller = window.EMSRealtime.createPollingTask({
            url: window.emsUrl('/actions/get_fairness_status.php'),
            interval: 20000,
            maxInterval: 120000,
            timeoutMs: 5000,
            onSuccess: function(data) {
                if (!data || typeof data.user_status !== 'string') {
                    return;
                }
                applyFairnessData(data);
            },
            onError: function(result, failCount) {
                clearFairnessNotice();
                if (failCount === 1) {
                    window.EMSRealtime.logOnce(
                        'fairness:' + result.reason,
                        'Fairness check sementara gagal dimuat.',
                        result
                    );
                }
            }
        });

        fairnessPoller.start();

    })();
</script>

<script>
    (function() {
        const box = document.getElementById('cooldownNotice');
        const btn = document.getElementById('btnSubmit');
        if (!box || !btn) return;

        let timer = null;

        function clearCooldownUI() {
            box.style.display = 'none';
            box.innerHTML = '';
            btn.disabled = false;
            btn.classList.remove('btn-disabled');
            if (timer) {
                clearInterval(timer);
                timer = null;
            }
        }

        function applyCooldownData(data) {
            if (!data.active) {
                clearCooldownUI();
                return;
            }

            btn.disabled = true;
            btn.classList.add('btn-disabled');

            const remain = parseInt(data.remain || 0, 10);
            box.innerHTML = `
                <strong>Cooldown transaksi</strong><br>
                Anda baru saja menyimpan transaksi.<br>
                Silakan tunggu <strong>${remain} detik</strong>
                sebelum transaksi berikutnya.
            `;
            box.style.display = 'block';
        }

        const cooldownPoller = window.EMSRealtime.createPollingTask({
            url: window.emsUrl('/actions/get_global_cooldown.php'),
            interval: 10000,
            maxInterval: 90000,
            timeoutMs: 5000,
            onSuccess: function(data) {
                if (!data || typeof data.active === 'undefined') {
                    clearCooldownUI();
                    return;
                }
                applyCooldownData(data);
            },
            onError: function(result, failCount) {
                clearCooldownUI();
                if (failCount === 1) {
                    window.EMSRealtime.logOnce(
                        'cooldown:' + result.reason,
                        'Cooldown status sementara gagal dimuat.',
                        result
                    );
                }
            }
        });

        cooldownPoller.start();
    })();
</script>


<script>
    (function() {
        const badge = document.getElementById('farmasiStatusBadge');
        const text = document.getElementById('farmasiStatusText');
        if (!badge || !text) return;

        let isBusy = false;

        badge.addEventListener('click', async function() {
            if (isBusy) return;

            const current = badge.dataset.status; // online / offline
            const next = current === 'online' ? 'offline' : 'online';

            // ==========================
            // KONFIRMASI USER
            // ==========================
            const message =
                next === 'offline' ?
                "Apakah Anda yakin ingin OFFLINE?\n\nAnda tidak akan menerima transaksi farmasi." :
                "Apakah Anda yakin ingin ONLINE?\n\nAnda akan mulai menerima transaksi farmasi.";

            if (!confirm(message)) {
                return; // batal
            }

            isBusy = true;

            try {
                const res = await fetch(window.emsUrl('/actions/toggle_farmasi_status.php'), {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify({
                        status: next
                    })
                });

                const json = await res.json();
                if (!json.success) {
                    alert(json.message || 'Gagal mengubah status');
                    isBusy = false;
                    return;
                }

                // ==========================
                // UPDATE UI LANGSUNG
                // ==========================
                badge.dataset.status = next;
                badge.classList.remove('status-online', 'status-offline');

                if (next === 'online') {
                    badge.classList.add('status-online');
                    text.textContent = 'ONLINE';
                } else {
                    badge.classList.add('status-offline');
                    text.textContent = 'OFFLINE';
                }

            } catch (e) {
                alert('Koneksi ke server gagal');
                console.error(e);
            }

            isBusy = false;
        });
    })();
</script>

<script>
    (function() {
        let targetUserId = null;
        let targetName = null;
        let targetJabatan = null; // TAMBAHAN (TIDAK MENGGANGGU YANG LAIN)

        const modal = document.getElementById('emsForceModal');
        const desc = document.getElementById('emsForceDesc');
        const reasonInput = document.getElementById('emsForceReason');
        if (!modal || !desc || !reasonInput) {
            return;
        }
        const btnConfirm = modal.querySelector('.ems-btn-confirm');
        const closeButtons = modal.querySelectorAll('.ems-btn-cancel, .modal-close-btn');
        if (!btnConfirm || !closeButtons.length) {
            return;
        }

        function openModal(userId, name, jabatan) {
            targetUserId = userId;
            targetName = name || '-';
            targetJabatan = jabatan;

            desc.innerHTML =
                `Nama Medis: <strong>${name}</strong><br>` +
                `Jabatan: <strong>${jabatan}</strong><br>` +
                `Status akan diubah menjadi <strong class="text-danger-strong">OFFLINE</strong>.`;

            reasonInput.value = '';
            modal.classList.remove('hidden');
            document.body.classList.add('modal-open');

            setTimeout(() => reasonInput.focus(), 50);
        }

        function closeModal() {
            modal.classList.add('hidden');
            document.body.classList.remove('modal-open');
            targetUserId = null;
            targetName = null;
            targetJabatan = null;
        }

        // Klik tombol Force Offline (delegation)
        document.addEventListener('click', function(e) {
            const btn = e.target.closest('.btn-force-offline');
            if (!btn) return;

            e.preventDefault();
            e.stopPropagation();

            openModal(
                btn.dataset.userId,
                btn.dataset.name,
                btn.dataset.jabatan // AMBIL JABATAN
            );
        });

        // Batal
        closeButtons.forEach(function(button) {
            button.addEventListener('click', closeModal);
        });

        // Klik overlay untuk tutup
        modal.addEventListener('click', function(e) {
            if (e.target === modal) closeModal();
        });

        // Konfirmasi Force Offline
        btnConfirm.addEventListener('click', async function() {
            const reason = reasonInput.value.trim();

            if (reason.length < 5) {
                alert('Alasan wajib diisi (min. 5 karakter)');
                reasonInput.focus();
                return;
            }

            btnConfirm.textContent = 'Memproses...';
            btnConfirm.style.pointerEvents = 'none';

            try {
                const res = await fetch(window.emsUrl('/actions/force_offline_medis.php'), {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify({
                        target_user_id: targetUserId,
                        reason: reason
                    })
                });

                const json = await res.json();

                if (!json.success) {
                    alert(json.message || 'Gagal force offline');
                    btnConfirm.textContent = 'Force Offline';
                    btnConfirm.style.pointerEvents = 'auto';
                    return;
                }

                closeModal();
                alert('Berhasil di-force offline');

            } catch (err) {
                console.error(err);
                alert('Koneksi server gagal');
            }

            btnConfirm.textContent = 'Force Offline';
            btnConfirm.style.pointerEvents = 'auto';
        });

    })();
</script>


<?php include __DIR__ . '/../partials/footer.php'; ?>
<?php
register_shutdown_function(function () {
    $error = error_get_last();
    if ($error && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR])) {
        app_log('FATAL ERROR');
        app_log(print_r($error, true));
        app_log('--------------------------------');
    }
});
?>
