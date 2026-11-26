<?php
date_default_timezone_set('Asia/Jakarta');
session_start();

require_once __DIR__ . '/../auth/auth_guard.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../assets/design/ui/icon.php';

$user = $_SESSION['user_rh'] ?? [];
$userRole = strtolower(trim($user['role'] ?? ''));
$userDiv  = ems_normalize_division($user['division'] ?? '');
$userPos  = strtolower(trim($user['position'] ?? ''));

$canAccess = ems_can_access_division_menu($userDiv, 'General Affair')
    || in_array(strtolower($userDiv), ['general affair', 'administrasi', 'admin', 'executive', 'human resource'])
    || in_array($userPos, ['administrasi', 'admin', 'general affair'])
    || !ems_is_staff_role($userRole);

if (!$canAccess) {
    $_SESSION['flash_errors'][] = 'Akses ditolak. Halaman khusus administrasi / General Affair.';
    header('Location: /dashboard/index.php');
    exit;
}

$pageTitle = 'Blacklist Nama';

// Deteksi apakah menggunakan consumer_blacklist (tabel bawaan DB) atau blacklist_nama
$useConsumerBlacklist = false;
try {
    $stmtCheck = $pdo->query("SHOW TABLES LIKE 'consumer_blacklist'");
    if ($stmtCheck && $stmtCheck->rowCount() > 0) {
        $useConsumerBlacklist = true;
    }
} catch (Throwable $e) {}

if (!$useConsumerBlacklist) {
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS blacklist_nama (
                id INT AUTO_INCREMENT PRIMARY KEY,
                nama VARCHAR(255) NOT NULL UNIQUE,
                alasan TEXT NULL,
                created_by VARCHAR(255) NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_nama (nama)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");
    } catch (Throwable $e) {}
}

// Flash messages
$messages = $_SESSION['flash_messages'] ?? [];
$errors   = $_SESSION['flash_errors']   ?? [];
unset($_SESSION['flash_messages'], $_SESSION['flash_errors']);

// Handle POST actions (Tambah / Hapus)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim($_POST['action'] ?? '');

    if ($action === 'add') {
        $nama = trim($_POST['nama'] ?? '');
        $alasan = trim($_POST['alasan'] ?? '');
        $creator = $user['name'] ?? 'Admin';

        if ($nama === '') {
            $_SESSION['flash_errors'][] = 'Nama konsumen tidak boleh kosong.';
        } else {
            try {
                if ($useConsumerBlacklist) {
                    $key = strtolower(preg_replace('/\s+/', ' ', $nama));
                    $stmt = $pdo->prepare("
                        INSERT INTO consumer_blacklist (consumer_name, consumer_name_key, note, is_active, created_by, created_at)
                        VALUES (?, ?, ?, 1, ?, NOW())
                        ON DUPLICATE KEY UPDATE
                            note = VALUES(note),
                            is_active = 1,
                            updated_at = NOW()
                    ");
                    $stmt->execute([$nama, $key, $alasan, $creator]);
                } else {
                    $stmt = $pdo->prepare("
                        INSERT INTO blacklist_nama (nama, alasan, created_by, created_at)
                        VALUES (?, ?, ?, NOW())
                        ON DUPLICATE KEY UPDATE
                            alasan = VALUES(alasan),
                            created_by = VALUES(created_by),
                            updated_at = NOW()
                    ");
                    $stmt->execute([$nama, $alasan, $creator]);
                }
                $_SESSION['flash_messages'][] = "Nama '{$nama}' berhasil dimasukkan ke daftar blacklist.";
            } catch (Throwable $e) {
                $_SESSION['flash_errors'][] = 'Gagal menyimpan blacklist: ' . $e->getMessage();
            }
        }
        header('Location: blacklist_nama.php');
        exit;
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            try {
                if ($useConsumerBlacklist) {
                    $stmt = $pdo->prepare("DELETE FROM consumer_blacklist WHERE id = ?");
                } else {
                    $stmt = $pdo->prepare("DELETE FROM blacklist_nama WHERE id = ?");
                }
                $stmt->execute([$id]);
                $_SESSION['flash_messages'][] = 'Nama berhasil dihapus dari daftar blacklist.';
            } catch (Throwable $e) {
                $_SESSION['flash_errors'][] = 'Gagal menghapus blacklist: ' . $e->getMessage();
            }
        }
        header('Location: blacklist_nama.php');
        exit;
    }
}

// Filter pencarian
$q = trim($_GET['q'] ?? '');
$params = [];

if ($useConsumerBlacklist) {
    $sql = "SELECT id, consumer_name AS nama, note AS alasan, created_by, created_at FROM consumer_blacklist WHERE is_active = 1";
    if ($q !== '') {
        $sql .= " AND (consumer_name LIKE ? OR note LIKE ? OR created_by LIKE ?)";
        $params[] = "%{$q}%";
        $params[] = "%{$q}%";
        $params[] = "%{$q}%";
    }
    $sql .= " ORDER BY created_at DESC";
} else {
    $sql = "SELECT id, nama, alasan, created_by, created_at FROM blacklist_nama WHERE 1=1";
    if ($q !== '') {
        $sql .= " AND (nama LIKE ? OR alasan LIKE ? OR created_by LIKE ?)";
        $params[] = "%{$q}%";
        $params[] = "%{$q}%";
        $params[] = "%{$q}%";
    }
    $sql .= " ORDER BY created_at DESC";
}

try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $blacklists = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $blacklists = [];
}

$totalBlacklist = count($blacklists);

include __DIR__ . '/../partials/header.php';
include __DIR__ . '/../partials/sidebar.php';
?>

<section class="content">
    <div class="page page-shell">
        <div class="page-header" style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 16px; margin-bottom: 24px;">
            <div>
                <h1 class="page-title" style="margin: 0; font-size: 1.6rem; font-weight: 700; color: #fff; display: flex; align-items: center; gap: 10px;">
                    <span style="display: inline-flex; align-items: center; justify-content: center; width: 36px; height: 36px; border-radius: 8px; background: rgba(239, 68, 68, 0.15); color: #ef4444;">
                        <?= ems_icon('x-circle', 'h-6 w-6') ?>
                    </span>
                    Blacklist Nama
                </h1>
                <p class="page-subtitle" style="margin: 6px 0 0; color: #bae6fd; font-size: 0.9rem;">
                    Daftar nama konsumen yang diblacklist dan diblokir dari transaksi layanan apotik / farmasi.
                </p>
            </div>
            <div>
                <button type="button" class="btn btn-danger" onclick="openAddModal()" style="display: inline-flex; align-items: center; gap: 8px; background: #dc2626; color: #fff; padding: 10px 18px; border-radius: 8px; border: none; font-weight: 600; cursor: pointer; transition: all 0.2s;">
                    <?= ems_icon('plus', 'h-5 w-5') ?>
                    <span>Tambah Blacklist</span>
                </button>
            </div>
        </div>

        <?php if (!empty($messages)): ?>
            <?php foreach ($messages as $msg): ?>
                <div class="alert alert-success" style="margin-bottom: 16px;">
                    <?= htmlspecialchars($msg) ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>

        <?php if (!empty($errors)): ?>
            <?php foreach ($errors as $err): ?>
                <div class="alert alert-danger" style="margin-bottom: 16px;">
                    <?= htmlspecialchars($err) ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>

        <!-- Search Card -->
        <div class="card" style="padding: 16px 20px; margin-bottom: 20px;">
            <form method="GET" action="blacklist_nama.php" style="display: flex; gap: 12px; align-items: center; flex-wrap: wrap;">
                <div style="flex: 1; min-width: 240px; position: relative;">
                    <input type="text" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="Cari nama konsumen, alasan, atau penambah...">
                </div>
                <button type="submit" class="btn btn-primary">
                    <?= ems_icon('magnifying-glass', 'h-4 w-4') ?>
                    <span>Cari</span>
                </button>
                <?php if ($q !== ''): ?>
                    <a href="blacklist_nama.php" class="btn btn-secondary">
                        Reset
                    </a>
                <?php endif; ?>
                <div style="margin-left: auto; color: #bae6fd; font-size: 0.85rem;">
                    Total Terdata: <strong style="color: #fca5a5;"><?= number_format($totalBlacklist, 0, ',', '.') ?></strong> orang
                </div>
            </form>
        </div>

        <!-- Table Card -->
        <div class="card" style="overflow: hidden;">
            <div class="table-responsive" style="overflow-x: auto;">
                <table class="table-custom" style="width: 100%; border-collapse: collapse; text-align: left;">
                    <thead>
                        <tr>
                            <th style="width: 60px;">No</th>
                            <th>Nama Konsumen</th>
                            <th>Alasan Blacklist</th>
                            <th>Ditambahkan Oleh</th>
                            <th>Tanggal</th>
                            <th style="text-align: center; width: 110px;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($blacklists)): ?>
                            <tr>
                                <td colspan="6" style="padding: 36px 16px; text-align: center; color: #cbd5e1;">
                                    <div style="font-size: 1.05rem; font-weight: 600; color: #ffffff; margin-bottom: 4px;">Tidak ada data blacklist</div>
                                    <small style="color: #bae6fd;">Nama konsumen yang diblacklist akan ditampilkan di sini.</small>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($blacklists as $idx => $b): ?>
                                <tr>
                                    <td style="color: #cbd5e1; font-size: 0.9rem;"><?= $idx + 1 ?></td>
                                    <td style="font-size: 0.95rem;">
                                        <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                                            <span style="display: inline-block; width: 8px; height: 8px; border-radius: 50%; background: #ef4444;"></span>
                                            <strong style="color: #fff;"><?= htmlspecialchars($b['nama']) ?></strong>
                                            <span style="font-size: 0.72rem; background: rgba(239, 68, 68, 0.22); border: 1px solid rgba(248, 113, 113, 0.45); color: #fecaca; padding: 2px 8px; border-radius: 9999px; font-weight: 700;">BLACKLIST</span>
                                        </div>
                                    </td>
                                    <td style="color: #f8fafc; font-size: 0.9rem;">
                                        <?= htmlspecialchars($b['alasan'] ?: '-') ?>
                                    </td>
                                    <td style="color: #bae6fd; font-size: 0.85rem;">
                                        <?= htmlspecialchars($b['created_by'] ?: '-') ?>
                                    </td>
                                    <td style="color: #bae6fd; font-size: 0.85rem;">
                                        <?= formatTanggalID($b['created_at']) ?>
                                    </td>
                                    <td style="text-align: center;">
                                        <form method="POST" action="blacklist_nama.php" onsubmit="return confirm('Apakah Anda yakin ingin menghapus nama ini dari daftar blacklist?');" style="display: inline;">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?= (int)$b['id'] ?>">
                                            <button type="submit" class="btn-danger btn-compact" title="Hapus Blacklist">
                                                <?= ems_icon('trash', 'h-4 w-4') ?>
                                                <span>Hapus</span>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</section>

<!-- Modal Tambah Blacklist -->
<div id="addModal" class="modal-overlay" style="display: none; position: fixed; inset: 0; z-index: 9999; align-items: center; justify-content: center;">
    <div class="modal-box" style="width: 100%; max-width: 480px; padding: 24px;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px;">
            <h3 style="margin: 0; font-size: 1.2rem; color: #fff; font-weight: 700; display: flex; align-items: center; gap: 8px;">
                <span style="color: #f87171;"><?= ems_icon('x-circle', 'h-5 w-5') ?></span>
                Tambah Blacklist Nama
            </h3>
            <button type="button" onclick="closeAddModal()" style="background: transparent; border: none; color: #cbd5e1; cursor: pointer; font-size: 1.4rem;">&times;</button>
        </div>

        <form method="POST" action="blacklist_nama.php">
            <input type="hidden" name="action" value="add">

            <div style="margin-bottom: 16px;">
                <label>
                    Nama Konsumen <span style="color: #f87171;">*</span>
                </label>
                <input type="text" name="nama" required placeholder="Masukkan nama lengkap konsumen...">
            </div>

            <div style="margin-bottom: 20px;">
                <label>
                    Alasan Blacklist
                </label>
                <textarea name="alasan" rows="3" placeholder="Tuliskan alasan blacklist (penyalahgunaan kuota, tindakan curang, dsb)..."></textarea>
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 10px;">
                <button type="button" onclick="closeAddModal()" class="btn-secondary">
                    Batal
                </button>
                <button type="submit" class="btn-danger">
                    Simpan Blacklist
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function openAddModal() {
    const m = document.getElementById('addModal');
    m.style.display = 'flex';
}
function closeAddModal() {
    const m = document.getElementById('addModal');
    m.style.display = 'none';
}
window.addEventListener('click', function(e) {
    const m = document.getElementById('addModal');
    if (e.target === m) {
        closeAddModal();
    }
});
</script>

<?php include __DIR__ . '/../partials/footer.php'; ?>
