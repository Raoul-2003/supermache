</main><!-- /content-area -->
</div><!-- /main-content -->

<!-- Toast container -->
<div class="sg-toast-container" id="toast-container"></div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="/supert/assets/js/app.js"></script>
<script>
    // ── Sidebar mobile toggle
    const btnMenu  = document.getElementById('btn-menu');
    const sidebar  = document.getElementById('sidebar');
    const overlay  = document.getElementById('sidebarOverlay');

    if (btnMenu) {
        btnMenu.addEventListener('click', () => {
            sidebar.classList.add('show');
            overlay.classList.remove('d-none');
        });
    }
    if (overlay) {
        overlay.addEventListener('click', () => {
            sidebar.classList.remove('show');
            overlay.classList.add('d-none');
        });
    }

    // ── Global table search
    const searchInput = document.getElementById('global-search');
    if (searchInput) {
        searchInput.addEventListener('input', function () {
            const val = this.value.toLowerCase().trim();
            document.querySelectorAll('.sg-table tbody tr').forEach(tr => {
                tr.style.display = tr.innerText.toLowerCase().includes(val) ? '' : 'none';
            });
        });
    }

    // ── Confirm dialogs
    document.querySelectorAll('[data-confirm]').forEach(el => {
        el.addEventListener('click', function (e) {
            if (!confirm(this.dataset.confirm)) e.preventDefault();
        });
    });

    // ── Toast utility
    window.showToast = function(msg, type = 'success') {
        const wrap = document.getElementById('toast-container');
        if (!wrap) return;
        const t = document.createElement('div');
        t.className = 'sg-toast ' + type;
        const icon = type === 'success' ? '✅' : type === 'error' ? '❌' : 'ℹ️';
        t.innerHTML = `<span>${icon}</span><span>${msg}</span>`;
        wrap.appendChild(t);
        setTimeout(() => t.remove(), 4000);
    };
</script>
</body>
</html>