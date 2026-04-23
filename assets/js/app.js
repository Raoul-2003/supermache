
(function () {
  const sidebar = document.querySelector('.sidebar');
  const toggle = document.querySelector('.sidebar-toggle');
  if (!sidebar || !toggle) return;

  const KEY = 'sg_sidebar_collapsed';
  const isCollapsed = localStorage.getItem(KEY) === '1';

  if (isCollapsed) {
    sidebar.classList.add('collapsed');
    document.body.classList.add('sidebar-collapsed');
  }

  toggle.addEventListener('click', () => {
    const collapsed = sidebar.classList.toggle('collapsed');
    document.body.classList.toggle('sidebar-collapsed', collapsed);
    localStorage.setItem(KEY, collapsed ? '1' : '0');
  });

  // Mobile hamburger
  const ham = document.querySelector('.hamburger-btn');
  if (ham) {
    ham.addEventListener('click', () => {
      sidebar.classList.toggle('mobile-open');
    });
  }
})();

// ---- Toast System (Bootstrap 5) ----
window.showToast = function (message, type = 'info', duration = 4000) {
  let container = document.querySelector('.sg-toast-container');
  if (!container) {
    container = document.createElement('div');
    container.className = 'sg-toast-container';
    document.body.appendChild(container);
  }
  const iconMap = { success: 'bi-check-circle-fill', error: 'bi-x-circle-fill', warning: 'bi-exclamation-triangle-fill', info: 'bi-info-circle-fill' };
  const colorMap = { success: '#22c55e', error: '#ef4444', warning: '#f59e0b', info: '#38bdf8' };
  const icon = iconMap[type] || iconMap.info;
  const color = colorMap[type] || colorMap.info;

  const t = document.createElement('div');
  t.className = 'sg-toast ' + (type === 'error' ? 'error' : type === 'warning' ? 'warning' : type === 'success' ? 'success' : '');
  t.innerHTML = `<i class="bi ${icon}" style="color:${color}; font-size:16px; flex-shrink:0;"></i><span>${message}</span>`;
  container.appendChild(t);
  setTimeout(() => { t.style.opacity='0'; t.style.transform='translateX(30px)'; t.style.transition='all .3s'; setTimeout(()=>t.remove(),300); }, duration);
};

// ---- Modal helpers ----
window.openModal = function (id) {
  const m = document.getElementById(id);
  if (m) {
    m.classList.add('open');
    document.body.style.overflow = 'hidden';
  }
};

window.closeModal = function (id) {
  const m = document.getElementById(id);
  if (m) {
    m.classList.remove('open');
    document.body.style.overflow = '';
  }
};

// Close modal on backdrop click
document.addEventListener('click', function (e) {
  if (e.target.classList.contains('modal-overlay')) {
    e.target.classList.remove('open');
    document.body.style.overflow = '';
  }
});

// Close modal on Escape key
document.addEventListener('keydown', function (e) {
  if (e.key === 'Escape') {
    document.querySelectorAll('.modal-overlay.open').forEach(m => {
      m.classList.remove('open');
      document.body.style.overflow = '';
    });
  }
});

// ---- Search / filter utility ----
window.filterTable = function (inputId, tableId) {
  const input = document.getElementById(inputId);
  const table = document.getElementById(tableId);
  if (!input || !table) return;

  input.addEventListener('input', function () {
    const q = this.value.toLowerCase().trim();
    table.querySelectorAll('tbody tr').forEach(row => {
      const text = row.textContent.toLowerCase();
      row.style.display = text.includes(q) ? '' : 'none';
    });
  });
};

// ---- Confirm dialog ----
window.confirmAction = function (message, callback) {
  if (confirm(message)) callback();
};

// ---- Number format ----
window.formatNum = function (n, decimals = 0) {
  return new Intl.NumberFormat('fr-FR', {
    minimumFractionDigits: decimals,
    maximumFractionDigits: decimals
  }).format(n);
};

// ---- Animate KPI counters ----
document.addEventListener('DOMContentLoaded', function () {
  document.querySelectorAll('[data-count]').forEach(el => {
    const target = parseFloat(el.dataset.count);
    const decimals = el.dataset.decimals ? parseInt(el.dataset.decimals) : 0;
    const suffix = el.dataset.suffix || '';
    const start = Date.now();
    const duration = 1200;

    const tick = () => {
      const elapsed = Date.now() - start;
      const progress = Math.min(elapsed / duration, 1);
      const ease = 1 - Math.pow(1 - progress, 3);
      el.textContent = formatNum(target * ease, decimals) + suffix;
      if (progress < 1) requestAnimationFrame(tick);
    };

    requestAnimationFrame(tick);
  });
});

// ---- Global API Call ----
window.apiCall = async function (url, action, data = {}, asJson = false) {
  let body, headers = { 'X-Requested-With': 'XMLHttpRequest' };

  if (asJson) {
    headers['Content-Type'] = 'application/json';
    body = JSON.stringify({ action, ...data });
  } else {
    body = new FormData();
    body.append('action', action);
    Object.entries(data).forEach(([k, v]) => {
      if (v !== undefined && v !== null) {
        if (typeof v === 'object' && !(v instanceof File)) body.append(k, JSON.stringify(v));
        else body.append(k, v);
      }
    });
  }

  try {
    const r = await fetch(url, { method: 'POST', headers, body });
    if (!r.ok) throw new Error(`Erreur HTTP: ${r.status}`);
    const json = await r.json();
    if (!json.success && json.message) showToast(json.message, 'error');
    return json;
  } catch (e) {
    console.error('API Error:', e);
    showToast("Erreur de connexion au serveur", 'error');
    return { success: false, message: e.message };
  }
};

// ---- apiPost global fallback (used by stocks.php, etc. that have no local apiPost) ----
// Only installs if the current module hasn't defined its own apiPost already.
if (typeof window.apiPost !== 'function') {
  window.apiPost = async function (arg1, arg2) {
    let action, data;
    if (typeof arg1 === 'string') {
      action = arg1;
      data = arg2 || {};
    } else {
      data = arg1 || {};
      action = data.action;
    }

    const formData = new FormData();
    if (action) formData.append('action', action);
    Object.entries(data).forEach(([k, v]) => {
      if (k !== 'action' && v !== undefined && v !== null) formData.append(k, v);
    });

    try {
      const r = await fetch(window.location.pathname, {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: formData,
      });
      if (!r.ok) throw new Error('HTTP ' + r.status);
      const json = await r.json();
      if (!json.success && json.message) showToast(json.message, 'error');
      return json;
    } catch (e) {
      console.error('apiPost error:', e);
      showToast('Erreur de connexion au serveur', 'error');
      return { success: false, message: e.message };
    }
  };
}

