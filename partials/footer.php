<?php
require_once __DIR__ . '/../config/helpers.php';
if (function_exists('ems_release_session_lock')) {
    ems_release_session_lock();
}
?>
</main>

</div>

<script src="<?= htmlspecialchars(ems_asset('/assets/js/app.js'), ENT_QUOTES, 'UTF-8') ?>"></script>
<script src="<?= htmlspecialchars(ems_asset('/assets/design/js/app-shell.js'), ENT_QUOTES, 'UTF-8') ?>"></script>
<script src="<?= htmlspecialchars(ems_asset('/assets/vendor/photoswipe/photoswipe.umd.min.js'), ENT_QUOTES, 'UTF-8') ?>"></script>
<script src="<?= htmlspecialchars(ems_asset('/assets/vendor/photoswipe/photoswipe-lightbox.umd.min.js'), ENT_QUOTES, 'UTF-8') ?>"></script>
<script src="<?= htmlspecialchars(ems_asset('/assets/design/js/photoswipe-init.js'), ENT_QUOTES, 'UTF-8') ?>"></script>
<script src="<?= htmlspecialchars(ems_asset('/assets/vendor/jquery/jquery.min.js'), ENT_QUOTES, 'UTF-8') ?>"></script>
<script src="<?= htmlspecialchars(ems_asset('/assets/vendor/datatables/dataTables.min.js'), ENT_QUOTES, 'UTF-8') ?>"></script>
<script src="<?= htmlspecialchars(ems_asset('/assets/vendor/jszip/jszip.min.js'), ENT_QUOTES, 'UTF-8') ?>"></script>
<script src="<?= htmlspecialchars(ems_asset('/assets/vendor/datatables/dataTables.buttons.min.js'), ENT_QUOTES, 'UTF-8') ?>"></script>
<script src="<?= htmlspecialchars(ems_asset('/assets/vendor/datatables/buttons.html5.min.js'), ENT_QUOTES, 'UTF-8') ?>"></script>
<script src="<?= htmlspecialchars(ems_asset('/assets/vendor/chartjs/chart.umd.js'), ENT_QUOTES, 'UTF-8') ?>"></script>

<!-- Sidebar Toggle Script -->
<script>
// Close sidebar on window resize to desktop
window.addEventListener('resize', function() {
    if (window.innerWidth >= 768) {
        document.body.classList.remove('sidebar-open');
    }
});
</script>

<script>
    (function realtimeSessionCheck() {
	        let timer = null;
	        let failCount = 0;
	        let inFlight = false;
            let pauseUntil = 0;

	        async function safeFetchJSON(url, options = {}, timeoutMs = 6000) {
	            if (navigator.onLine === false || window.__emsIsUnloading) return null;

	            const controller = new AbortController();
                if (window.__emsActiveControllers) window.__emsActiveControllers.add(controller);
	            const timeoutId = setTimeout(() => controller.abort(), timeoutMs);

	            try {
	                const res = await fetch(url, {
	                    credentials: 'same-origin',
	                    cache: 'no-store',
	                    ...options,
	                    signal: controller.signal
	                });
	                if (!res.ok) return null;
	                return await res.json();
	            } catch (e) {
	                return null;
	            } finally {
	                clearTimeout(timeoutId);
                    if (window.__emsActiveControllers) window.__emsActiveControllers.delete(controller);
	            }
	        }

	        function schedule(ms) {
	            if (timer) clearTimeout(timer);
	            timer = setTimeout(runOnce, ms);
	        }

	        async function runOnce() {
	            const pauseRemaining = Math.max(0, pauseUntil - Date.now());
	            if (pauseRemaining > 0) {
	                schedule(pauseRemaining);
	                return;
	            }

	            if (document.hidden) {
	                schedule(60000);
	                return;
	            }

	            if (inFlight) return;
	            inFlight = true;

	            const beforeFail = failCount;
	            try {
		                const data = await safeFetchJSON(window.emsUrl('/auth/check_session.php'));
		                if (!data) {
		                    failCount++;
                            pauseUntil = Date.now() + 300000;
		                    if (beforeFail === 0) {
		                        window.emsLogOnce('session-check-backoff', 'Session check sementara gagal dimuat, polling dibackoff.');
		                    }
		                    return;
		                }

	                failCount = 0;
                    pauseUntil = 0;

	                if (data && data.valid === false) {
	                    document.body.innerHTML = `
	                        <div style="
	                            position:fixed;inset:0;
	                            display:flex;
	                            align-items:center;
	                            justify-content:center;
	                            background:rgba(0,0,0,.6);
	                            color:#fff;
	                            font-size:18px;
	                            z-index:99999">
	                            <div>
	                                <p>Sesi Anda telah berakhir</p>
	                                <p>Anda akan diarahkan ke halaman login...</p>
	                            </div>
	                        </div>`;
		                    setTimeout(() => {
		                        window.location.href = window.emsUrl('/auth/login.php');
		                    }, 1500);
	                }
	            } finally {
	                inFlight = false;
	                const base = 30000;
	                const backoff = Math.min(300000, 60000 * Math.pow(2, Math.min(Math.max(0, failCount - 1), 3)));
	                schedule(failCount ? backoff : base);
	            }
	        }

	        schedule(2500); // tunda pemeriksaan sesi awal agar tidak menyaingi pemuatan halaman
	        document.addEventListener('click', (e) => {
                const link = e.target && e.target.closest ? e.target.closest('a[href]') : null;
                if (!link || link.target === '_blank') return;
                const href = link.getAttribute('href') || '';
                if (!href || href.startsWith('#') || href.startsWith('javascript:')) return;
                if (window.emsAbortAllPolling) window.emsAbortAllPolling();
            }, true);
	        document.addEventListener('visibilitychange', () => {
	            if (!document.hidden) {
                    const pauseRemaining = Math.max(0, pauseUntil - Date.now());
                    if (pauseRemaining > 0) {
                        schedule(pauseRemaining);
                        return;
                    }
	                runOnce();
	            }
	        });
	        window.addEventListener('online', () => {
	            failCount = 0;
	            runOnce();
	        });
	    })();
	</script>

<script>
    setInterval(function() {
        if (document.hidden) {
            return;
        }

        var elements = document.querySelectorAll('.realtime-duration');
        if (!elements.length) {
            return;
        }

        for (var index = 0; index < elements.length; index++) {
            var el = elements[index];
            var timestamp = parseInt(el.getAttribute('data-start-timestamp'));

            if (!timestamp) {
                continue;
            }

            var now = Math.floor(Date.now() / 1000);
            var elapsed = now - timestamp;

            if (elapsed < 0) elapsed = 0;

            var hours = Math.floor(elapsed / 3600);
            var minutes = Math.floor((elapsed % 3600) / 60);
            var seconds = elapsed % 60;

            var display =
                (hours < 10 ? '0' : '') + hours + ':' +
                (minutes < 10 ? '0' : '') + minutes + ':' +
                (seconds < 10 ? '0' : '') + seconds;

            el.textContent = display;
        }
    }, 1000);
</script>

<!-- Modal Konfirmasi & Notifikasi In-Page (Kompatibel Tablet FiveM CEF) -->
<div id="emsConfirmModal" class="modal-overlay hidden" style="z-index: 100000;" role="dialog" aria-modal="true" aria-labelledby="emsConfirmTitle">
    <div class="modal-box modal-shell modal-frame-md" style="max-width: 460px;">
        <div class="modal-head">
            <div id="emsConfirmTitle" class="modal-title">Konfirmasi</div>
            <button type="button" id="emsConfirmCloseBtn" class="modal-close-btn" aria-label="Tutup">&times;</button>
        </div>
        <div class="modal-content">
            <div id="emsConfirmMessage" style="white-space: pre-line; line-height: 1.55; color: #e0f2fe; font-size: 13.5px;"></div>
        </div>
        <div class="modal-foot">
            <div class="modal-actions" style="justify-content: flex-end;">
                <button type="button" id="emsConfirmCancelBtn" class="btn-secondary">Batal</button>
                <button type="button" id="emsConfirmOkBtn" class="btn-primary">Ya, Lanjutkan</button>
            </div>
        </div>
    </div>
</div>

<div id="emsAlertModal" class="modal-overlay hidden" style="z-index: 100001;" role="dialog" aria-modal="true" aria-labelledby="emsAlertTitle">
    <div class="modal-box modal-shell modal-frame-md" style="max-width: 420px;">
        <div class="modal-head">
            <div id="emsAlertTitle" class="modal-title">Informasi</div>
            <button type="button" id="emsAlertCloseBtn" class="modal-close-btn" aria-label="Tutup">&times;</button>
        </div>
        <div class="modal-content">
            <div id="emsAlertMessage" style="white-space: pre-line; line-height: 1.55; color: #e0f2fe; font-size: 13.5px;"></div>
        </div>
        <div class="modal-foot">
            <div class="modal-actions" style="justify-content: flex-end;">
                <button type="button" id="emsAlertOkBtn" class="btn-primary">OK</button>
            </div>
        </div>
    </div>
</div>

<script>
(function initTabletDialogAndNavigationHelpers() {
    let activeConfirmCb = null;

    function closeConfirmModal() {
        const modal = document.getElementById('emsConfirmModal');
        if (modal) modal.classList.add('hidden');
        document.body.classList.remove('modal-open');
        activeConfirmCb = null;
    }

    function closeAlertModal() {
        const modal = document.getElementById('emsAlertModal');
        if (modal) modal.classList.add('hidden');
        document.body.classList.remove('modal-open');
    }

    window.emsConfirmDialog = function(opts) {
        const options = opts || {};
        const modal = document.getElementById('emsConfirmModal');
        const titleEl = document.getElementById('emsConfirmTitle');
        const msgEl = document.getElementById('emsConfirmMessage');
        const okBtn = document.getElementById('emsConfirmOkBtn');
        const cancelBtn = document.getElementById('emsConfirmCancelBtn');

        if (!modal || !titleEl || !msgEl || !okBtn) {
            if (typeof options.onConfirm === 'function') options.onConfirm();
            return;
        }

        titleEl.textContent = options.title || 'Konfirmasi';
        msgEl.textContent = options.message || '';
        okBtn.textContent = options.confirmText || 'Ya, Lanjutkan';
        if (cancelBtn) cancelBtn.textContent = options.cancelText || 'Batal';
        okBtn.className = options.danger ? 'btn-danger' : 'btn-success';

        activeConfirmCb = typeof options.onConfirm === 'function' ? options.onConfirm : null;
        modal.classList.remove('hidden');
        document.body.classList.add('modal-open');
    };

    window.emsAlertDialog = function(message, title) {
        const modal = document.getElementById('emsAlertModal');
        const titleEl = document.getElementById('emsAlertTitle');
        const msgEl = document.getElementById('emsAlertMessage');
        if (!modal || !msgEl) return;

        if (titleEl) titleEl.textContent = title || 'Informasi';
        msgEl.textContent = String(message == null ? '' : message);
        modal.classList.remove('hidden');
        document.body.classList.add('modal-open');
    };

    window.emsHandleLogoutClick = function(event, href) {
        if (event) event.preventDefault();
        const targetHref = href || (window.emsUrl ? window.emsUrl('/auth/logout.php') : '/auth/logout.php');
        window.emsConfirmDialog({
            title: 'Konfirmasi Keluar',
            message: 'Yakin ingin keluar dari akun ini?',
            confirmText: 'Ya, Keluar',
            danger: true,
            onConfirm: function() {
                try { sessionStorage.removeItem('farmasi_activity_closed'); } catch (e) {}
                try { sessionStorage.removeItem('ems_patient_citizen_map_v1'); } catch (e) {}
                if (window.emsAbortAllPolling) window.emsAbortAllPolling();
                window.location.href = targetHref;
            }
        });
        return false;
    };

    document.getElementById('emsConfirmCancelBtn')?.addEventListener('click', closeConfirmModal);
    document.getElementById('emsConfirmCloseBtn')?.addEventListener('click', closeConfirmModal);
    document.getElementById('emsConfirmOkBtn')?.addEventListener('click', function() {
        const cb = activeConfirmCb;
        closeConfirmModal();
        if (cb) cb();
    });
    document.getElementById('emsConfirmModal')?.addEventListener('click', function(e) {
        if (e.target === this) closeConfirmModal();
    });

    document.getElementById('emsAlertOkBtn')?.addEventListener('click', closeAlertModal);
    document.getElementById('emsAlertCloseBtn')?.addEventListener('click', closeAlertModal);
    document.getElementById('emsAlertModal')?.addEventListener('click', function(e) {
        if (e.target === this) closeAlertModal();
    });

    // Mode embedded tablet (FiveM NUI iframe):
    // - Ubah link target="_blank" menjadi navigasi di frame yang sama agar tidak diblokir
    // - Gunakan modal alert in-page agar alert() tidak hilang diam-diam di CEF
    const inIframe = (function() {
        try { return window.self !== window.top; } catch (e) { return true; }
    })();

    if (inIframe) {
        window.alert = function(msg) {
            window.emsAlertDialog(msg, 'Pemberitahuan');
        };

        document.addEventListener('click', function(e) {
            const link = e.target && e.target.closest ? e.target.closest('a[target="_blank"]') : null;
            if (!link) return;
            const href = link.getAttribute('href') || '';
            if (!href || href.startsWith('#') || href.startsWith('javascript:')) return;
            e.preventDefault();
            if (window.emsAbortAllPolling) window.emsAbortAllPolling();
            window.location.href = link.href;
        });
    }
})();
</script>

</body>

</html>
