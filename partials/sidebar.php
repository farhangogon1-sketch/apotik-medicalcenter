<?php
$currentPage = basename($_SERVER['PHP_SELF']);
$userRole = strtolower(trim($_SESSION['user_rh']['role'] ?? ''));
$position = strtolower(trim($_SESSION['user_rh']['position'] ?? ''));
$division = ems_normalize_division($_SESSION['user_rh']['division'] ?? '');
$isTrainee = ($position === 'trainee');

require_once __DIR__ . '/../assets/design/ui/icon.php';

if (!function_exists('isActive')) {
    function isActive($page)
    {
        global $currentPage;
        return $currentPage === $page ? 'active' : '';
    }
}

if (!function_exists('sidebarItem')) {
    function sidebarItem(string $href, string $page, string $label, string $icon): array
    {
        return [
            'href' => $href,
            'page' => $page,
            'label' => $label,
            'icon' => $icon,
        ];
    }
}

$canAccessFarmasi = ems_can_access_feature('farmasi', $userRole, $division, $position);
$canAccessRegulasiMedis = ems_can_access_feature('regulasi_medis', $userRole, $division, $position);

$gaNav = [];
if (ems_can_access_feature('gaji', $userRole, $division, $position)) {
    $gaNav[] = sidebarItem('/dashboard/gaji.php', 'gaji.php', 'Gaji', 'archive-box');
}
if (ems_can_access_feature('regulasi', $userRole, $division, $position)) {
    $gaNav[] = sidebarItem('/dashboard/regulasi.php', 'regulasi.php', 'Update Regulasi', 'pencil');
}
if (ems_can_access_feature('validasi', $userRole, $division, $position)) {
    $gaNav[] = sidebarItem('/dashboard/validasi.php', 'validasi.php', 'Validasi', 'check-circle');
}
if (ems_can_access_feature('blacklist_nama', $userRole, $division, $position)) {
    $gaNav[] = sidebarItem('/dashboard/blacklist_nama.php', 'blacklist_nama.php', 'Blacklist Nama', 'x-circle');
}
if (ems_can_access_feature('manage_users', $userRole, $division, $position)) {
    $gaNav[] = sidebarItem('/dashboard/manage_users.php', 'manage_users.php', 'Manajemen User', 'user-group');
}
if (ems_can_access_feature('setting_permission', $userRole, $division, $position)) {
    $gaNav[] = sidebarItem('/dashboard/setting_permission.php', 'setting_permission.php', 'Setting Permission & Role GA', 'shield-check');
}

$canAccessGA = !empty($gaNav);
$hasRegulasiInGA = ems_can_access_feature('regulasi', $userRole, $division, $position);

$farmasiNav = [];
if ($canAccessFarmasi) {
    $farmasiNav = [
        sidebarItem('/dashboard/rekap_farmasi.php', 'rekap_farmasi.php', 'Rekap Farmasi', 'beaker'),
        sidebarItem('/dashboard/konsumen.php', 'konsumen.php', 'Konsumen', 'user-group'),
        sidebarItem('/dashboard/ranking.php', 'ranking.php', 'Ranking', 'chart-bar'),
    ];
}

// Jika Update Regulasi belum ada di grup General Affair, tampilkan di grup Farmasi sesuai izin jabatan
if (!$hasRegulasiInGA && $canAccessRegulasiMedis) {
    $farmasiNav[] = sidebarItem('/dashboard/regulasi.php', 'regulasi.php', 'Update Regulasi', 'pencil');
}

$groupedNav = [
    'Utama' => [
        sidebarItem('/dashboard/index.php', 'index.php', 'Dashboard', 'home'),
    ],
    'Farmasi' => $farmasiNav,
];

if ($canAccessGA) {
    $groupedNav['General Affair'] = $gaNav;
}

$groupedNav['Pengaturan'] = [
    sidebarItem('/dashboard/setting_akun.php', 'setting_akun.php', 'Setting Akun', 'adjustments-vertical'),
];
?>

<aside id="sidebar" class="sidebar">
    <div class="sidebar-header">
        <div class="brand">
            <div class="avatar-logo" style="background: <?= htmlspecialchars($avatarColor, ENT_QUOTES, 'UTF-8') ?>;">
                <?= htmlspecialchars($avatarInitials, ENT_QUOTES, 'UTF-8') ?>
            </div>
            <div class="brand-text">
                <strong><?= htmlspecialchars($medicName) ?></strong>
                <span><?= htmlspecialchars($medicJabatan) ?></span>
            </div>
        </div>
    </div>

    <nav class="sidebar-menu">
        <?php foreach ($groupedNav as $groupTitle => $items): ?>
            <?php if (empty($items)) continue; ?>
            <div class="sidebar-group-title"><?= htmlspecialchars($groupTitle) ?></div>
            <?php foreach ($items as $item): ?>
                <a href="<?= htmlspecialchars($item['href']) ?>" class="<?= isActive($item['page']) ?>">
                    <span class="icon"><?= ems_icon($item['icon'], 'h-5 w-5') ?></span>
                    <span class="text"><?= htmlspecialchars($item['label']) ?></span>
                </a>
            <?php endforeach; ?>
        <?php endforeach; ?>

        <a href="/auth/logout.php"
            onclick="return window.emsHandleLogoutClick ? window.emsHandleLogoutClick(event, this.href) : true;"
            class="logout">
            <span class="icon"><?= ems_icon('arrow-right-on-rectangle', 'h-5 w-5') ?></span>
            <span class="text">Keluar</span>
        </a>
    </nav>

    <div class="sidebar-footer">
        EMS &copy; <?= date('Y') ?>
    </div>
</aside>

<div class="sidebar-overlay" id="sidebarOverlay" onclick="document.body.classList.remove('sidebar-open');"></div>
<main class="main-content">
