<?php
require_once __DIR__ . '/../config/session_bootstrap.php';
ems_start_session();
require_once __DIR__ . '/../assets/design/ui/icon.php';

// Jika sudah login (session atau remember_login), langsung arahkan ke dashboard agar tablet tidak stuck di halaman login
if (empty($_GET['logged_out']) && empty($_GET['error']) && empty($_SESSION['error']) && empty($_SESSION['success'])) {
    if (!empty($_SESSION['user_rh']['id'])) {
        $pos = strtolower(trim((string)($_SESSION['user_rh']['position'] ?? '')));
        header('Location: ' . ($pos === 'trainee' ? '/dashboard/index.php' : '/dashboard/rekap_farmasi.php'));
        exit;
    }

    if (!empty($_COOKIE['remember_login']) && str_contains($_COOKIE['remember_login'], ':')) {
        require_once __DIR__ . '/../config/database.php';
        require_once __DIR__ . '/../config/helpers.php';
        [$uidCookie, $tokCookie] = explode(':', $_COOKIE['remember_login'], 2);
        $uidCookie = (int)$uidCookie;
        if ($uidCookie > 0 && $tokCookie !== '') {
            try {
                $stmtTok = $pdo->prepare("SELECT token_hash FROM remember_tokens WHERE user_id = ? AND expired_at > NOW()");
                $stmtTok->execute([$uidCookie]);
                foreach ($stmtTok->fetchAll(PDO::FETCH_ASSOC) as $tokRow) {
                    if (password_verify($tokCookie, $tokRow['token_hash'])) {
                        $stmtUsr = $pdo->prepare("SELECT * FROM user_rh WHERE id = ? LIMIT 1");
                        $stmtUsr->execute([$uidCookie]);
                        $usr = $stmtUsr->fetch(PDO::FETCH_ASSOC);
                        if ($usr && (int)($usr['is_active'] ?? 0) === 1 && (int)($usr['is_verified'] ?? 0) === 1) {
                            $_SESSION['user_rh'] = [
                                'id'              => $usr['id'],
                                'name'            => $usr['full_name'],
                                'full_name'       => $usr['full_name'],
                                'citizen_id'      => $usr['citizen_id'] ?? '',
                                'role'            => $usr['role'],
                                'position'        => ems_normalize_position($usr['position'] ?? ''),
                                'division'        => ems_normalize_division($usr['division'] ?? ''),
                                'cuti_status'     => $usr['cuti_status'] ?? null,
                                'cuti_start_date' => $usr['cuti_start_date'] ?? null,
                                'cuti_end_date'   => $usr['cuti_end_date'] ?? null,
                            ];
                            $pos = strtolower(trim((string)($_SESSION['user_rh']['position'] ?? '')));
                            header('Location: ' . ($pos === 'trainee' ? '/dashboard/index.php' : '/dashboard/rekap_farmasi.php'));
                            exit;
                        }
                        break;
                    }
                }
            } catch (Throwable $e) {
                // Tetap tampilkan halaman login
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <title>Masuk - iMe Medical Center</title>

    <!-- Favicon & Icons for Browser and Google Search -->
    <link rel="icon" type="image/x-icon" href="/favicon.ico?v=<?= @filemtime(__DIR__ . '/../favicon.ico') ?: 2 ?>">
    <link rel="shortcut icon" href="/favicon.ico?v=<?= @filemtime(__DIR__ . '/../favicon.ico') ?: 2 ?>">
    <link rel="icon" type="image/png" sizes="192x192" href="/icon-192.png?v=<?= @filemtime(__DIR__ . '/../icon-192.png') ?: 2 ?>">
    <link rel="icon" type="image/png" sizes="512x512" href="/icon-512.png?v=<?= @filemtime(__DIR__ . '/../icon-512.png') ?: 2 ?>">
    <link rel="apple-touch-icon" href="/icon-192.png?v=<?= @filemtime(__DIR__ . '/../icon-192.png') ?: 2 ?>">
    <link rel="manifest" href="/manifest.json">

    <!-- SEO & OpenGraph for Google / Social Preview -->
    <meta name="description" content="Portal Masuk Layanan Medis & Farmasi iMe Medical Center">
    <meta property="og:title" content="Masuk - iMe Medical Center">
    <meta property="og:description" content="Portal Masuk Layanan Medis & Farmasi iMe Medical Center">
    <meta property="og:image" content="/icon-512.png?v=<?= @filemtime(__DIR__ . '/../icon-512.png') ?: 2 ?>">
    <script type="application/ld+json">
    {
      "@context": "https://schema.org",
      "@type": "MedicalOrganization",
      "name": "iMe Medical Center",
      "url": "https://apotik.medicalcenter.my.id",
      "logo": "https://apotik.medicalcenter.my.id/assets/logo.png"
    }
    </script>

    <!-- Local assets & theme -->
    <link rel="stylesheet" href="/assets/css/inter-font.css">
    <link rel="stylesheet" href="/assets/css/font-awesome.min.css">
    <link rel="stylesheet" href="/assets/vendor/photoswipe/photoswipe.css">
    <link rel="stylesheet" href="/assets/design/tailwind/build.css?v=<?= @filemtime(__DIR__ . '/../assets/design/tailwind/build.css') ?: 2 ?>">
    <link rel="stylesheet" href="/assets/css/overrides.css?v=<?= @filemtime(__DIR__ . '/../assets/css/overrides.css') ?: 2 ?>">
</head>

<body class="min-h-screen" style="background: linear-gradient(135deg, #031910 0%, #052e16 48%, #064e3b 100%);">

    <div id="authShell" class="min-h-screen flex items-center justify-center px-4 py-10">
        <div class="mx-auto flex w-full max-w-6xl justify-center">
            <div id="authCard" class="w-full max-w-[420px] transition-[max-width] duration-300">
                <div class="rounded-3xl p-6 sm:p-8 shadow-2xl text-white" style="background: rgba(4, 39, 24, 0.92); border: 1px solid rgba(250, 204, 21, 0.42); box-shadow: 0 24px 60px rgba(0, 0, 0, 0.5);">

                    <!-- BRAND / LOGO -->
                    <div class="mb-6 flex flex-col items-center gap-3 text-center">
                        <img src="/assets/logo.png?v=<?= @filemtime(__DIR__ . '/../assets/logo.png') ?: 2 ?>" alt="Logo iMe Medical Center" class="h-16 w-16 rounded-2xl bg-white/95 object-contain p-2 shadow-lg" style="border: 2px solid rgba(250, 204, 21, 0.55);">
                        <div class="min-w-0">
                            <div class="text-base font-extrabold tracking-wide text-white">iMe Medical Center</div>
                            <div class="text-xs font-semibold" style="color: #fde047;">Emergency Medical System</div>
                        </div>
                    </div>

                    <!-- NOTIFIKASI ERROR -->
                    <?php if (isset($_SESSION['error'])): ?>
                        <div class="alert alert-error">
                            <?= htmlspecialchars($_SESSION['error']) ?>
                        </div>
                        <?php unset($_SESSION['error']); ?>
                    <?php endif; ?>

                    <!-- NOTIFIKASI SUCCESS -->
                    <?php if (isset($_SESSION['success'])): ?>
                        <div class="alert alert-success">
                            <?= htmlspecialchars($_SESSION['success']) ?>
                        </div>
                        <?php unset($_SESSION['success']); ?>
                    <?php endif; ?>

                    <!-- ============================================
                 LOGIN FORM
                 ============================================ -->
                    <form id="loginForm" method="POST" action="/auth/login_process.php" class="space-y-4">
                        <div id="loginAjaxAlert" class="hidden alert alert-error"></div>
                        <div>
                            <div class="text-xl font-bold text-white">Masuk Portal Staf</div>
                            <div class="text-sm text-sky-200">Gunakan nama lengkap dan PIN 4 digit.</div>
                        </div>

                        <div class="form-group">
                            <label class="text-sm font-semibold text-sky-100">Nama Lengkap</label>
                            <input
                                type="text"
                                name="full_name"
                                placeholder="Contoh: Michael Moore"
                                required
                                autocomplete="username"
                                autocorrect="off"
                                autocapitalize="words">
                        </div>

                        <div class="form-group">
                            <label class="text-sm font-semibold text-sky-100">PIN</label>
                            <input
                                type="password"
                                name="pin"
                                placeholder="4 digit"
                                maxlength="4"
                                pattern="[0-9]{4}"
                                inputmode="numeric"
                                required
                                autocomplete="current-password">
                        </div>

                        <div class="form-submit-wrapper">
                            <button type="submit" id="loginSubmitBtn" class="btn-primary w-full justify-center">
                                <?= ems_icon('arrow-right-on-rectangle', 'h-4 w-4') ?>
                                <span id="loginSubmitText">Masuk</span>
                            </button>
                        </div>

                        <p class="mt-4 text-center text-sm text-sky-200">
                            Belum punya akun?
                            <a href="javascript:void(0)" class="font-bold text-cyan-300 hover:text-cyan-100 transition-colors" onclick="showRegister()">Daftar Akun Baru</a>
                        </p>
                    </form>

                    <!-- ============================================
                 REGISTER FORM
                 ============================================ -->
                    <form id="registerForm"
                        method="POST"
                        action="/auth/register_process.php"
                        class="hidden"
                        enctype="multipart/form-data">
                        <div class="space-y-4">
                            <div>
                                <div class="text-lg font-semibold text-white">Daftar</div>
                                <div class="text-sm text-sky-200">Lengkapi data dan unggah lampiran pendukung.</div>
                            </div>

                            <div class="grid gap-4 md:grid-cols-2">
                                <div class="space-y-4">
                                    <div class="form-group">
                                        <label class="text-sm font-semibold text-sky-100">Nama Lengkap</label>
                                        <input
                                            type="text"
                                            name="full_name"
                                            placeholder="Contoh: Michael Moore"
                                            required
                                            autocomplete="name"
                                            autocorrect="off"
                                            autocapitalize="words">
                                    </div>

                                    <div class="form-group">
                                        <label class="text-sm font-semibold text-sky-100">PIN</label>
                                        <input
                                            type="password"
                                            name="pin"
                                            placeholder="4 digit"
                                            maxlength="4"
                                            pattern="[0-9]{4}"
                                            inputmode="numeric"
                                            required
                                            autocomplete="new-password">
                                    </div>

                                    <div class="form-group">
                                        <label class="text-sm font-semibold text-sky-100">Batch</label>
                                        <input
                                            type="number"
                                            name="batch"
                                            placeholder="Contoh: 3"
                                            min="1"
                                            max="26"
                                            required>
                                    </div>

                                    <div class="form-group">
                                        <label class="text-sm font-semibold text-sky-100">Role</label>
                                        <input type="text" value="Staff" disabled class="bg-sky-900/50 text-sky-100">
                                        <input type="hidden" name="role" value="Staff">
                                    </div>
                                </div>

                                <div class="space-y-4">
                                    <div class="section-form-title">Data Pribadi</div>

                                    <div class="form-group">
                                        <label class="text-sm font-semibold text-sky-100">Citizen ID</label>
                                        <input
                                            type="text"
                                            name="citizen_id"
                                            placeholder="Contoh: RH39IQLC"
                                            required>
                                    </div>

                                    <div class="form-group">
                                        <label class="text-sm font-semibold text-sky-100">No HP IC</label>
                                        <input
                                            type="number"
                                            name="no_hp_ic"
                                            placeholder="Contoh: 5523244"
                                            required>
                                    </div>

                                    <div class="form-group">
                                        <label class="text-sm font-semibold text-sky-100">Jenis Kelamin</label>
                                        <select name="jenis_kelamin" required>
                                            <option value="">-- Pilih Jenis Kelamin --</option>
                                            <option value="Laki-laki">Laki-laki</option>
                                            <option value="Perempuan">Perempuan</option>
                                        </select>
                                    </div>
                                </div>
                            </div>

                            <div class="section-form-title">Lampiran Sertifikat (Opsional)</div>

                            <div class="grid gap-4 md:grid-cols-3">
                                <div class="doc-upload-wrapper m-0">
                                    <div class="doc-upload-header">
                                        <label class="text-sm font-semibold text-sky-100">Sertifikat Heli</label>
                                        <span class="badge-muted-mini">Opsional</span>
                                    </div>
                                    <div class="doc-upload-input">
	                                <label for="sertifikatHeli" class="file-upload-label">
                                            <span class="file-icon"><?= ems_icon('document-text', 'h-5 w-5') ?></span>
                                            <span class="file-text">
                                                <strong>Pilih file</strong>
                                                <small>PNG atau JPG</small>
                                            </span>
	                                </label>
	                                <input type="file"
	                                    id="sertifikatHeli"
	                                    name="sertifikat_heli"
	                                    accept="image/png,image/jpeg"
	                                    class="sr-only">
	                                <div class="file-selected-name" data-for="sertifikatHeli"></div>

                                        <div class="mt-3 flex items-start gap-3">
                                            <img id="thumbHeli" class="hidden h-16 w-16 rounded-xl border border-sky-400/35 object-cover identity-photo cursor-zoom-in" alt="Pratinjau Sertifikat Heli">
                                            <div class="min-w-0">
                                                <div id="nameHeli" class="hidden truncate text-xs font-semibold text-sky-100"></div>
                                                <div id="hintHeli" class="hidden mt-0.5 text-xs text-sky-300">Klik gambar untuk perbesar.</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="doc-upload-wrapper m-0">
                                    <div class="doc-upload-header">
                                        <label class="text-sm font-semibold text-sky-100">Sertifikat Operasi</label>
                                        <span class="badge-muted-mini">Opsional</span>
                                    </div>
                                    <div class="doc-upload-input">
	                                <label for="sertifikatOperasi" class="file-upload-label">
                                            <span class="file-icon"><?= ems_icon('document-text', 'h-5 w-5') ?></span>
                                            <span class="file-text">
                                                <strong>Pilih file</strong>
                                                <small>PNG atau JPG</small>
                                            </span>
	                                </label>
	                                <input type="file"
	                                    id="sertifikatOperasi"
	                                    name="sertifikat_operasi"
	                                    accept="image/png,image/jpeg"
	                                    class="sr-only">
	                                <div class="file-selected-name" data-for="sertifikatOperasi"></div>

                                        <div class="mt-3 flex items-start gap-3">
                                            <img id="thumbOperasi" class="hidden h-16 w-16 rounded-xl border border-sky-400/35 object-cover identity-photo cursor-zoom-in" alt="Pratinjau Sertifikat Operasi">
                                            <div class="min-w-0">
                                                <div id="nameOperasi" class="hidden truncate text-xs font-semibold text-sky-100"></div>
                                                <div id="hintOperasi" class="hidden mt-0.5 text-xs text-sky-300">Klik gambar untuk perbesar.</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="doc-upload-wrapper m-0">
                                    <div class="doc-upload-header">
                                        <label class="text-sm font-semibold text-sky-100">Sertifikat Academy</label>
                                        <span class="badge-muted-mini">Opsional</span>
                                    </div>
                                    <div class="doc-upload-input">
	                                <label for="sertifikatAcademy" class="file-upload-label">
                                            <span class="file-icon"><?= ems_icon('document-text', 'h-5 w-5') ?></span>
                                            <span class="file-text">
                                                <strong>Pilih file</strong>
                                                <small>PNG atau JPG</small>
                                            </span>
	                                </label>
	                                <input type="file"
	                                    id="sertifikatAcademy"
	                                    name="academy_doc_file"
	                                    accept="image/png,image/jpeg"
	                                    class="sr-only">
	                                <div class="file-selected-name" data-for="sertifikatAcademy"></div>

                                        <div class="mt-3 flex items-start gap-3">
                                            <img id="thumbAcademy" class="hidden h-16 w-16 rounded-xl border border-sky-400/35 object-cover identity-photo cursor-zoom-in" alt="Pratinjau Sertifikat Academy">
                                            <div class="min-w-0">
                                                <div id="nameAcademy" class="hidden truncate text-xs font-semibold text-sky-100"></div>
                                                <div id="hintAcademy" class="hidden mt-0.5 text-xs text-sky-300">Klik gambar untuk perbesar.</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="form-submit-wrapper">
                                <button type="submit" class="btn-primary w-full justify-center">
                                    <?= ems_icon('plus', 'h-4 w-4') ?>
                                    <span>Daftar Akun</span>
                                </button>
                            </div>
                        </div>

                        <p class="mt-4 text-center text-sm text-sky-200">
                            Sudah punya akun?
                            <a href="javascript:void(0)" class="font-bold text-cyan-300 hover:text-cyan-100 transition-colors" onclick="showLogin()">Masuk Kembali</a>
                        </p>
                    </form>

                </div>
            </div>
        </div>
    </div>

    <script src="/assets/vendor/photoswipe/photoswipe.umd.min.js"></script>
    <script src="/assets/vendor/photoswipe/photoswipe-lightbox.umd.min.js"></script>
    <script src="/assets/design/js/photoswipe-init.js"></script>

    <script>
        // ============================================
        // TOGGLE LOGIN / REGISTER FORM
        // ============================================
        function showRegister() {
            document.getElementById('loginForm').classList.add('hidden');
            document.getElementById('registerForm').classList.remove('hidden');
            const card = document.getElementById('authCard');
            if (card) {
                card.classList.remove('max-w-[420px]');
                card.classList.add('max-w-[860px]');
            }
            const shell = document.getElementById('authShell');
            if (shell) {
                shell.classList.remove('items-center');
                shell.classList.add('items-start');
            }
        }

        function showLogin() {
            document.getElementById('registerForm').classList.add('hidden');
            document.getElementById('loginForm').classList.remove('hidden');
            const card = document.getElementById('authCard');
            if (card) {
                card.classList.remove('max-w-[860px]');
                card.classList.add('max-w-[420px]');
            }
            const shell = document.getElementById('authShell');
            if (shell) {
                shell.classList.remove('items-start');
                shell.classList.add('items-center');
            }
        }

        // ============================================
        // PREVENT DOUBLE-TAP ZOOM (iOS)
        // ============================================
        let lastTouchEnd = 0;
        document.addEventListener('touchend', function(event) {
            const now = (new Date()).getTime();
            if (now - lastTouchEnd <= 300) {
                event.preventDefault();
            }
            lastTouchEnd = now;
        }, false);

        // ============================================
        // AUTO-HIDE NOTIFICATIONS
        // ============================================
        document.addEventListener('DOMContentLoaded', function() {
            const notifications = document.querySelectorAll('.alert');
            notifications.forEach(function(notif) {
                setTimeout(function() {
                    notif.style.transition = 'opacity 0.5s ease, transform 0.5s ease';
                    notif.style.opacity = '0';
                    notif.style.transform = 'translateY(-10px)';
                    setTimeout(function() {
                        notif.remove();
                    }, 500);
                }, 5000); // Hilang setelah 5 detik
            });
        });

        // ============================================
        // FORM VALIDATION ENHANCEMENT
        // ============================================
        const loginForm = document.getElementById('loginForm');
        const registerForm = document.getElementById('registerForm');

        // Validasi PIN harus 4 digit angka
        function validatePIN(input) {
            input.addEventListener('input', function() {
                this.value = this.value.replace(/[^0-9]/g, '');
                if (this.value.length > 4) {
                    this.value = this.value.slice(0, 4);
                }
            });
        }

        // Apply validasi ke semua input PIN
        document.querySelectorAll('input[name="pin"]').forEach(validatePIN);

        // Preview lampiran (PhotoSwipe) untuk form daftar.
        (function() {
            function setSelectedName(inputId) {
                const input = document.getElementById(inputId);
                if (!input) return;
                const nameBox = document.querySelector('.file-selected-name[data-for="' + inputId + '"]');
                if (!nameBox) return;

                input.addEventListener('change', function() {
                    const file = this.files && this.files[0] ? this.files[0] : null;
                    if (!file) {
                        nameBox.textContent = '';
                        nameBox.classList.add('hidden');
                        return;
                    }
                    nameBox.textContent = file.name || 'File dipilih';
                    nameBox.classList.remove('hidden');
                });
            }

            function setupThumb(inputId, thumbId, nameId, hintId) {
                const input = document.getElementById(inputId);
                const thumb = document.getElementById(thumbId);
                const nameEl = document.getElementById(nameId);
                const hintEl = document.getElementById(hintId);
                if (!input || !thumb || !nameEl || !hintEl) return;

                let lastUrl = '';

                input.addEventListener('change', function() {
                    const file = this.files && this.files[0] ? this.files[0] : null;
                    if (lastUrl) {
                        try {
                            URL.revokeObjectURL(lastUrl);
                        } catch (_) {}
                        lastUrl = '';
                    }

                    if (!file) {
                        thumb.classList.add('hidden');
                        nameEl.classList.add('hidden');
                        hintEl.classList.add('hidden');
                        thumb.removeAttribute('src');
                        nameEl.textContent = '';
                        return;
                    }

                    nameEl.textContent = file.name || 'Lampiran';
                    nameEl.classList.remove('hidden');

	                    const mime = (file && file.type ? String(file.type) : '').toLowerCase();
	                    if (!mime.startsWith('image/')) {
	                        hintEl.textContent = 'File dipilih (bukan gambar).';
	                        hintEl.classList.remove('hidden');
	                        thumb.classList.add('hidden');
	                        thumb.removeAttribute('src');
	                        return;
	                    }

                    lastUrl = URL.createObjectURL(file);
                    thumb.src = lastUrl;
                    thumb.classList.remove('hidden');
                    hintEl.textContent = 'Klik gambar untuk perbesar.';
                    hintEl.classList.remove('hidden');
                });
            }

            setSelectedName('sertifikatHeli');
            setSelectedName('sertifikatOperasi');
            setSelectedName('sertifikatAcademy');

            setupThumb('sertifikatHeli', 'thumbHeli', 'nameHeli', 'hintHeli');
            setupThumb('sertifikatOperasi', 'thumbOperasi', 'nameOperasi', 'hintOperasi');
            setupThumb('sertifikatAcademy', 'thumbAcademy', 'nameAcademy', 'hintAcademy');
        })();

        // ============================================
        // AJAX LOGIN (ANTI STUCK POST->302 DI TABLET FIVEM)
        // ============================================
        if (loginForm) {
            let loginSubmitting = false;
            loginForm.addEventListener('submit', async function(e) {
                if (loginSubmitting) {
                    e.preventDefault();
                    return;
                }
                if (typeof fetch !== 'function' || typeof FormData !== 'function') {
                    return;
                }

                e.preventDefault();
                loginSubmitting = true;

                const submitBtn = document.getElementById('loginSubmitBtn');
                const submitText = document.getElementById('loginSubmitText');
                const ajaxAlert = document.getElementById('loginAjaxAlert');

                if (ajaxAlert) {
                    ajaxAlert.classList.add('hidden');
                    ajaxAlert.textContent = '';
                }
                if (submitBtn) submitBtn.disabled = true;
                if (submitText) submitText.textContent = 'Memproses...';

                try {
                    const res = await fetch('/auth/login_process.php', {
                        method: 'POST',
                        credentials: 'same-origin',
                        cache: 'no-store',
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        body: new FormData(loginForm)
                    });

                    const data = await res.json();
                    if (data && data.ok && data.redirect) {
                        if (submitText) submitText.textContent = 'Mengalihkan...';
                        window.location.replace(data.redirect);
                        return;
                    }

                    if (ajaxAlert) {
                        ajaxAlert.textContent = (data && data.error) ? data.error : 'Gagal login. Silakan coba lagi.';
                        ajaxAlert.classList.remove('hidden');
                    }
                } catch (err) {
                    // Fallback ke submit normal bila fetch gagal non-JSON
                    loginSubmitting = false;
                    loginForm.submit();
                    return;
                }

                loginSubmitting = false;
                if (submitBtn) submitBtn.disabled = false;
                if (submitText) submitText.textContent = 'Masuk';
            });
        }

        // Prevent form resubmission
        if (window.history.replaceState) {
            window.history.replaceState(null, null, window.location.href);
        }
    </script>
</body>

</html>
