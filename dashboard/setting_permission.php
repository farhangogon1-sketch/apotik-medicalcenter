<?php
date_default_timezone_set('Asia/Jakarta');
require_once __DIR__ . '/../config/session_bootstrap.php';
ems_start_session();

require_once __DIR__ . '/../auth/auth_guard.php';
require_once __DIR__ . '/../auth/csrf.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../assets/design/ui/icon.php';

$sessionUser = $_SESSION['user_rh'] ?? [];
$userRole = strtolower(trim((string)($sessionUser['role'] ?? '')));
$userDiv  = ems_normalize_division($sessionUser['division'] ?? '');
$userPos  = strtolower(trim((string)($sessionUser['position'] ?? '')));
$actorName = trim((string)($sessionUser['name'] ?? 'Admin'));

if (!ems_can_access_feature('setting_permission', $userRole, $userDiv, $userPos, $pdo)) {
    $_SESSION['flash_errors'][] = 'Akses ditolak. Halaman Setting Permission khusus admin / manajemen.';
    header('Location: /dashboard/index.php');
    exit;
}

function permPageUserHasColumn(PDO $pdo, string $column): bool
{
    static $cache = [];
    if (array_key_exists($column, $cache)) {
        return $cache[$column];
    }

    try {
        $stmt = $pdo->prepare("SHOW COLUMNS FROM user_rh LIKE ?");
        $stmt->execute([$column]);
        $cache[$column] = (bool)$stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        $cache[$column] = false;
    }

    return $cache[$column];
}

$hasDivisionColumn = permPageUserHasColumn($pdo, 'division');

$messages = $_SESSION['flash_messages'] ?? [];
$errors   = $_SESSION['flash_errors'] ?? [];
unset($_SESSION['flash_messages'], $_SESSION['flash_errors']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        $_SESSION['flash_errors'][] = 'Token keamanan tidak valid. Silakan muat ulang halaman.';
        header('Location: setting_permission.php');
        exit;
    }

    $action = trim((string)($_POST['action'] ?? ''));

    if ($action === 'save_matrix') {
        $roleSubjects = ems_permission_role_subjects();
        $gaFeatures = ems_permission_ga_features();
        $posSubjects = ems_permission_position_subjects();
        $medicFeatures = ems_permission_medic_features();

        $postedRoles = $_POST['perm_roles'] ?? [];
        $postedPositions = $_POST['perm_positions'] ?? [];

        $newMatrix = [
            'roles' => [],
            'positions' => [],
        ];

        foreach ($roleSubjects as $roleKey => $roleLabel) {
            $newMatrix['roles'][$roleKey] = [];
            foreach ($gaFeatures as $featKey => $featLabel) {
                $newMatrix['roles'][$roleKey][$featKey] = !empty($postedRoles[$roleKey][$featKey]);
            }
        }

        foreach ($posSubjects as $posKey => $posLabel) {
            $newMatrix['positions'][$posKey] = [];
            foreach ($medicFeatures as $featKey => $featLabel) {
                $newMatrix['positions'][$posKey][$featKey] = !empty($postedPositions[$posKey][$featKey]);
            }
        }

        try {
            ems_save_permission_matrix($pdo, $newMatrix, $actorName);
            $_SESSION['flash_messages'][] = 'Setting permission role & jabatan berhasil disimpan dan langsung aktif di web maupun tablet FiveM.';
        } catch (Throwable $e) {
            $_SESSION['flash_errors'][] = 'Gagal menyimpan permission: ' . $e->getMessage();
        }

        header('Location: setting_permission.php');
        exit;
    }

    if ($action === 'reset_matrix') {
        try {
            ems_save_permission_matrix($pdo, ems_default_permission_matrix(), $actorName);
            $_SESSION['flash_messages'][] = 'Setting permission dikembalikan ke pengaturan default jabatan.';
        } catch (Throwable $e) {
            $_SESSION['flash_errors'][] = 'Gagal reset permission: ' . $e->getMessage();
        }

        header('Location: setting_permission.php');
        exit;
    }

    if ($action === 'update_user_ga') {
        $targetId = (int)($_POST['user_id'] ?? 0);
        $newRole = ems_role_label($_POST['role'] ?? 'Staff');
        $newDivision = ems_normalize_division($_POST['division'] ?? 'Medis');
        $quickMode = trim((string)($_POST['quick_mode'] ?? ''));

        if ($quickMode === 'set_ga') {
            $newDivision = 'General Affair';
        } elseif ($quickMode === 'set_medis') {
            $newDivision = 'Medis';
        }

        if ($targetId <= 0 || !ems_is_valid_role($newRole) || !ems_is_valid_division($newDivision)) {
            $_SESSION['flash_errors'][] = 'Data user, role, atau division tidak valid.';
            header('Location: setting_permission.php#ga-users');
            exit;
        }

        try {
            if ($hasDivisionColumn) {
                $stmt = $pdo->prepare("UPDATE user_rh SET role = ?, division = ? WHERE id = ?");
                $stmt->execute([$newRole, $newDivision, $targetId]);
            } else {
                $stmt = $pdo->prepare("UPDATE user_rh SET role = ? WHERE id = ?");
                $stmt->execute([$newRole, $targetId]);
            }

            if ($targetId === (int)($sessionUser['id'] ?? 0)) {
                $_SESSION['user_rh']['role'] = $newRole;
                $_SESSION['user_rh']['division'] = $newDivision;
            }

            $_SESSION['flash_messages'][] = 'Role & division GA user berhasil diperbarui.';
        } catch (Throwable $e) {
            $_SESSION['flash_errors'][] = 'Gagal memperbarui role GA user: ' . $e->getMessage();
        }

        header('Location: setting_permission.php#ga-users');
        exit;
    }
}

$matrix = ems_get_permission_matrix($pdo, true);
$roleSubjects = ems_permission_role_subjects();
$gaFeatures = ems_permission_ga_features();
$posSubjects = ems_permission_position_subjects();
$medicFeatures = ems_permission_medic_features();
$roleOptions = ems_role_options();
$divisionOptions = ems_division_options();
$csrfToken = generateCsrfToken();

$lastMeta = null;
try {
    $stmtMeta = $pdo->prepare("SELECT updated_by, updated_at FROM app_permission_settings WHERE setting_key = ? LIMIT 1");
    $stmtMeta->execute(['permission_matrix']);
    $lastMeta = $stmtMeta->fetch(PDO::FETCH_ASSOC) ?: null;
} catch (Throwable $e) {
    $lastMeta = null;
}

$users = [];
try {
    $divisionColSql = $hasDivisionColumn ? 'division' : "'' AS division";
    $stmtUsers = $pdo->query("
        SELECT id, full_name, position, role, {$divisionColSql}, is_active
        FROM user_rh
        WHERE is_active = 1
        ORDER BY full_name ASC
    ");
    $users = $stmtUsers->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $users = [];
}

$gaCount = 0;
foreach ($users as $uRow) {
    if (ems_is_ga_account($uRow['role'] ?? '', $uRow['division'] ?? '', $uRow['position'] ?? '')) {
        $gaCount++;
    }
}

$pageTitle = 'Setting Permission & Role GA';

include __DIR__ . '/../partials/header.php';
include __DIR__ . '/../partials/sidebar.php';
?>

<style>
.perm-header {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    align-items: flex-start;
    gap: 14px;
    margin-bottom: 18px;
}
.perm-header-actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 10px;
}
.perm-card {
    margin-bottom: 20px;
}
.perm-note {
    color: rgba(186, 230, 253, 0.85);
    font-size: 0.82rem;
    margin-top: 2px;
}
.perm-check-cell {
    text-align: center;
    vertical-align: middle;
}
.perm-checkbox {
    width: 18px;
    height: 18px;
    accent-color: #0ea5e9;
    cursor: pointer;
}
.perm-footer {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-top: 14px;
    padding-top: 14px;
    border-top: 1px solid rgba(56, 189, 248, 0.22);
}
.perm-footer-actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 10px;
}
</style>

<section class="content">
    <div class="page page-shell-md">

        <div class="perm-header">
            <div>
                <h1 class="page-title" style="display:flex;align-items:center;gap:8px;">
                    <?= ems_icon('shield-check', 'h-6 w-6') ?>
                    <span>Setting Permission &amp; Role GA</span>
                </h1>
                <p class="page-subtitle">
                    Atur hak akses menu General Affair per role, izin fitur farmasi per jabatan, serta penugasan Role/Division General Affair (GA).
                </p>
            </div>
            <div class="perm-header-actions">
                <span class="badge-counter">Anggota GA Aktif: <strong><?= (int)$gaCount ?></strong></span>
                <a href="/dashboard/manage_users.php" class="btn-secondary">
                    <?= ems_icon('user-group', 'h-4 w-4') ?>
                    <span>Manajemen User</span>
                </a>
            </div>
        </div>

        <?php if (!empty($lastMeta['updated_at'])): ?>
            <div class="alert alert-info mb-4">
                Terakhir diperbarui oleh <strong><?= htmlspecialchars($lastMeta['updated_by'] ?: 'System') ?></strong>
                pada <?= htmlspecialchars(formatTanggalID($lastMeta['updated_at'])) ?>.
            </div>
        <?php endif; ?>

        <?php foreach ($messages as $msg): ?>
            <div class="alert alert-success mb-3"><?= htmlspecialchars($msg) ?></div>
        <?php endforeach; ?>

        <?php foreach ($errors as $err): ?>
            <div class="alert alert-error mb-3"><?= htmlspecialchars($err) ?></div>
        <?php endforeach; ?>

        <form method="POST" action="setting_permission.php" id="permissionMatrixForm">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
            <input type="hidden" name="action" value="save_matrix">

            <div class="card perm-card">
                <div class="card-header card-toolbar">
                    <span>1. Hak Akses Fitur General Affair per Role &amp; Role GA</span>
                    <small class="perm-note">Berlaku seragam di Website &amp; Tablet FiveM</small>
                </div>

                <div class="table-wrapper">
                    <table class="table-custom">
                        <thead>
                            <tr>
                                <th>Role / Kelompok Akses</th>
                                <?php foreach ($gaFeatures as $featKey => $featLabel): ?>
                                    <th class="perm-check-cell"><?= htmlspecialchars($featLabel) ?></th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($roleSubjects as $roleKey => $roleLabel): ?>
                                <?php $isProtectedDirector = in_array($roleKey, ['vice director', 'director'], true); ?>
                                <tr>
                                    <td>
                                        <strong><?= htmlspecialchars($roleLabel) ?></strong>
                                        <?php if ($roleKey === 'general_affair'): ?>
                                            <div class="perm-note">Berlaku untuk user dengan Division / Role General Affair</div>
                                        <?php elseif ($roleKey === 'staff'): ?>
                                            <div class="perm-note">Default akun non-admin / medis biasa</div>
                                        <?php endif; ?>
                                    </td>
                                    <?php foreach ($gaFeatures as $featKey => $featLabel): ?>
                                        <?php
                                        $checked = !empty($matrix['roles'][$roleKey][$featKey]);
                                        $locked = ($isProtectedDirector && $featKey === 'setting_permission');
                                        ?>
                                        <td class="perm-check-cell">
                                            <label style="display:inline-flex;align-items:center;justify-content:center;cursor:pointer;">
                                                <input
                                                    type="checkbox"
                                                    class="perm-checkbox"
                                                    name="perm_roles[<?= htmlspecialchars($roleKey) ?>][<?= htmlspecialchars($featKey) ?>]"
                                                    value="1"
                                                    <?= $checked ? 'checked' : '' ?>
                                                    <?= $locked ? 'disabled' : '' ?>>
                                                <?php if ($locked): ?>
                                                    <input type="hidden" name="perm_roles[<?= htmlspecialchars($roleKey) ?>][<?= htmlspecialchars($featKey) ?>]" value="1">
                                                <?php endif; ?>
                                            </label>
                                        </td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="card perm-card">
                <div class="card-header card-toolbar">
                    <span>2. Hak Akses Fitur Farmasi &amp; Regulasi per Jabatan Medis</span>
                    <small class="perm-note">Mengatur menu Farmasi &amp; Update Regulasi sesuai jabatan</small>
                </div>

                <div class="table-wrapper">
                    <table class="table-custom">
                        <thead>
                            <tr>
                                <th>Jabatan Medis</th>
                                <?php foreach ($medicFeatures as $featKey => $featLabel): ?>
                                    <th class="perm-check-cell"><?= htmlspecialchars($featLabel) ?></th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($posSubjects as $posKey => $posLabel): ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars($posLabel) ?></strong></td>
                                    <?php foreach ($medicFeatures as $featKey => $featLabel): ?>
                                        <?php $checked = !empty($matrix['positions'][$posKey][$featKey]); ?>
                                        <td class="perm-check-cell">
                                            <label style="display:inline-flex;align-items:center;justify-content:center;cursor:pointer;">
                                                <input
                                                    type="checkbox"
                                                    class="perm-checkbox"
                                                    name="perm_positions[<?= htmlspecialchars($posKey) ?>][<?= htmlspecialchars($featKey) ?>]"
                                                    value="1"
                                                    <?= $checked ? 'checked' : '' ?>>
                                            </label>
                                        </td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="perm-footer">
                    <small class="perm-note">
                        Tip: Centang fitur pada baris <strong>Role / Division General Affair (GA)</strong> untuk menentukan apa saja yang bisa dibuka akun GA.
                    </small>
                    <div class="perm-footer-actions">
                        <button type="button" class="btn-secondary" id="btnResetPermission">
                            <?= ems_icon('arrow-path', 'h-4 w-4') ?>
                            <span>Reset Default</span>
                        </button>
                        <button type="submit" class="btn-success">
                            <?= ems_icon('check', 'h-4 w-4') ?>
                            <span>Simpan Permission</span>
                        </button>
                    </div>
                </div>
            </div>
        </form>

        <form method="POST" action="setting_permission.php" id="resetMatrixForm" class="hidden">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
            <input type="hidden" name="action" value="reset_matrix">
        </form>

        <div class="card" id="ga-users">
            <div class="card-header card-toolbar">
                <span>3. Atur Role &amp; Division General Affair (GA) Anggota</span>
                <div class="toolbar-group">
                    <select id="gaFilterSelect" class="toolbar-select">
                        <option value="all" selected>Semua Anggota (<?= count($users) ?>)</option>
                        <option value="ga">Hanya Role/Division GA (<?= $gaCount ?>)</option>
                        <option value="non_ga">Non-GA</option>
                    </select>
                    <input
                        type="text"
                        id="gaSearchInput"
                        class="toolbar-input"
                        placeholder="Cari nama, jabatan, role, atau division...">
                </div>
            </div>

            <div class="table-wrapper">
                <table class="table-custom" id="gaUsersTable">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Nama</th>
                            <th>Jabatan</th>
                            <th>Role</th>
                            <th>Division (Akses GA)</th>
                            <th>Ubah Cepat</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $idx => $uRow): ?>
                            <?php
                            $uId = (int)$uRow['id'];
                            $uName = (string)($uRow['full_name'] ?? '');
                            $uPos = ems_position_label($uRow['position'] ?? '');
                            $uRoleVal = ems_role_label($uRow['role'] ?? 'Staff');
                            $uDivVal = ems_normalize_division($uRow['division'] ?? '') ?: 'Medis';
                            $isGaUser = ems_is_ga_account($uRow['role'] ?? '', $uRow['division'] ?? '', $uRow['position'] ?? '');
                            $searchBlob = strtolower(trim($uName . ' ' . $uPos . ' ' . $uRoleVal . ' ' . $uDivVal));
                            ?>
                            <tr
                                data-ga="<?= $isGaUser ? '1' : '0' ?>"
                                data-search="<?= htmlspecialchars($searchBlob, ENT_QUOTES) ?>">
                                <td><?= $idx + 1 ?></td>
                                <td>
                                    <strong><?= htmlspecialchars($uName) ?></strong>
                                    <?php if ($isGaUser): ?>
                                        <span class="status-box verified" style="margin-left:6px;">GA</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= htmlspecialchars($uPos) ?></td>
                                <td>
                                    <select name="role" form="gaUserForm_<?= $uId ?>" class="toolbar-select">
                                        <?php foreach ($roleOptions as $opt): ?>
                                            <option value="<?= htmlspecialchars($opt['value'], ENT_QUOTES) ?>" <?= ($uRoleVal === $opt['value']) ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($opt['label']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td>
                                    <select name="division" form="gaUserForm_<?= $uId ?>" class="toolbar-select">
                                        <?php foreach ($divisionOptions as $opt): ?>
                                            <option value="<?= htmlspecialchars($opt['value'], ENT_QUOTES) ?>" <?= ($uDivVal === $opt['value']) ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($opt['label']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td>
                                    <form method="POST" action="setting_permission.php" id="gaUserForm_<?= $uId ?>" class="perm-footer-actions" style="gap:6px;">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                                        <input type="hidden" name="action" value="update_user_ga">
                                        <input type="hidden" name="user_id" value="<?= $uId ?>">
                                        <button type="submit" class="btn-success btn-sm">Simpan</button>
                                        <?php if (!$isGaUser): ?>
                                            <button type="submit" name="quick_mode" value="set_ga" class="btn-secondary btn-sm">
                                                Jadikan GA
                                            </button>
                                        <?php else: ?>
                                            <button type="submit" name="quick_mode" value="set_medis" class="btn-danger btn-sm">
                                                Lepas GA
                                            </button>
                                        <?php endif; ?>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div>
</section>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const btnReset = document.getElementById('btnResetPermission');
    const resetForm = document.getElementById('resetMatrixForm');
    if (btnReset && resetForm) {
        btnReset.addEventListener('click', () => {
            if (window.emsConfirmDialog) {
                window.emsConfirmDialog({
                    title: 'Reset Permission Default',
                    message: 'Kembalikan seluruh setting permission role, GA, dan jabatan ke default sistem?',
                    confirmText: 'Ya, Reset',
                    danger: true,
                    onConfirm: () => resetForm.submit()
                });
                return;
            }
            resetForm.submit();
        });
    }

    const filterSelect = document.getElementById('gaFilterSelect');
    const searchInput = document.getElementById('gaSearchInput');
    const rows = Array.from(document.querySelectorAll('#gaUsersTable tbody tr'));

    function applyUserFilter() {
        const mode = filterSelect ? filterSelect.value : 'all';
        const q = (searchInput ? searchInput.value : '').trim().toLowerCase();

        rows.forEach((tr) => {
            const isGa = tr.getAttribute('data-ga') === '1';
            const hay = tr.getAttribute('data-search') || '';
            const matchMode =
                mode === 'all' ||
                (mode === 'ga' && isGa) ||
                (mode === 'non_ga' && !isGa);
            const matchQuery = !q || hay.includes(q);
            tr.style.display = (matchMode && matchQuery) ? '' : 'none';
        });
    }

    if (filterSelect) filterSelect.addEventListener('change', applyUserFilter);
    if (searchInput) searchInput.addEventListener('input', applyUserFilter);
});
</script>

<?php include __DIR__ . '/../partials/footer.php'; ?>
