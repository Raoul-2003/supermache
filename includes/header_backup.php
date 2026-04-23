<?php
// ── Requires : auth.php + db.php already loaded by the calling module
// ── Requires : $pageTitle (string) and optionally $pageIcon (emoji/string)
require_once __DIR__ . '/auth.php';
$user      = getCurrentUser();
$initials  = strtoupper(substr($user['nom'], 0, 2));
$curPage   = basename($_SERVER['PHP_SELF']);
$pageTitle = $pageTitle ?? 'SuperGest';
$pageIcon  = $pageIcon  ?? '📋';

$roleLabels = [
    'admin'        => 'Administrateur',
    'directeur'    => 'Directeur',
    'gestionnaire' => 'Gestionnaire',
    'caissier'     => 'Caissier',
];
$roleLabel = $roleLabels[$user['role']] ?? ucfirst($user['role']);

$roleColors = [
    'admin'        => '#e74c3c',
    'directeur'    => '#9b59b6',
    'gestionnaire' => '#f39c12',
    'caissier'     => '#59afb3',
];
$roleColor = $roleColors[$user['role']] ?? '#59afb3';

function navLink(string $href, string $icon, string $label, bool $active): string {
    $cls = $active ? 'nav-link active' : 'nav-link';
    return "<a href=\"$href\" class=\"$cls\">
      <div class=\"nav-icon-wrap\">$icon</div>
      <span class=\"nav-link-text\">$label</span>
    </a>";
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>SuperGest — <?= htmlspecialchars($pageTitle) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

  <style>
    /* ═══ CENTRONIK-STYLE INTERNAL LAYOUT ═══ */
    :root {
      --teal:      #59afb3;
      --teal-hov:  #52a1a5;
      --teal-deep: #3b7476;
      --sidebar-bg:#1e2d31;
      --sidebar-w: 260px;
      --topbar-h:  64px;
    }

    * { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: 'Inter', sans-serif; background: #f0f4f5; min-height: 100vh; overflow-x: hidden; }

    /* ── SIDEBAR ── */
    .sidebar {
      width: var(--sidebar-w);
      height: 100vh;
      position: fixed; top: 0; left: 0;
      background: var(--sidebar-bg);
      display: flex; flex-direction: column;
      z-index: 500;
      transition: transform 0.3s ease;
      overflow: hidden;
    }

    /* Top bar de la sidebar — teal accent */
    .sidebar-top-bar {
      height: 5px;
      background: linear-gradient(90deg, var(--teal), var(--teal-deep));
      flex-shrink: 0;
    }

    /* Logo */
    .sidebar-logo {
      padding: 18px 20px 16px;
      display: flex; align-items: center; gap: 12px;
      border-bottom: 1px solid rgba(255,255,255,0.07);
      flex-shrink: 0;
    }
    .sidebar-logo-icon {
      width: 40px; height: 40px;
      background: var(--teal);
      border-radius: 10px;
      display: flex; align-items: center; justify-content: center;
      flex-shrink: 0;
      box-shadow: 0 4px 12px rgba(89,175,179,0.4);
    }
    .sidebar-logo-icon i { color: #fff; font-size: 1.2rem; }
    .brand-name { font-size: 1.15rem; font-weight: 800; color: #fff; letter-spacing: -0.3px; }
    .brand-name span { color: var(--teal); }
    .brand-sub { font-size: 0.68rem; color: rgba(255,255,255,0.4); text-transform: uppercase; letter-spacing: 1px; }

    /* User card in sidebar */
    .sidebar-user {
      margin: 14px 16px;
      padding: 12px;
      background: rgba(89,175,179,0.1);
      border: 1px solid rgba(89,175,179,0.2);
      border-radius: 10px;
      display: flex; align-items: center; gap: 10px;
      flex-shrink: 0;
    }
    .user-avatar-circle {
      width: 36px; height: 36px;
      background: var(--teal);
      border-radius: 50%;
      display: flex; align-items: center; justify-content: center;
      color: #fff; font-size: 0.75rem; font-weight: 700;
      flex-shrink: 0;
    }
    .user-name-text { font-size: 0.82rem; font-weight: 600; color: #fff; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .user-role-badge {
      display: inline-block;
      font-size: 0.6rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px;
      padding: 2px 7px; border-radius: 20px;
      background: rgba(89,175,179,0.25); color: var(--teal);
    }

    /* Nav */
    .sidebar-nav { flex: 1; padding: 8px 12px 16px; overflow-y: auto; }
    .sidebar-nav::-webkit-scrollbar { width: 3px; }
    .sidebar-nav::-webkit-scrollbar-thumb { background: rgba(255,255,255,0.1); border-radius: 2px; }

    .nav-section-label {
      font-size: 0.6rem; font-weight: 700; color: rgba(255,255,255,0.3);
      text-transform: uppercase; letter-spacing: 1.2px;
      padding: 14px 10px 6px;
    }
    .nav-link {
      display: flex; align-items: center; gap: 11px;
      padding: 9px 12px; border-radius: 8px;
      color: rgba(255,255,255,0.6);
      text-decoration: none; font-size: 0.85rem; font-weight: 500;
      transition: all 0.2s; margin-bottom: 2px;
      border-left: 3px solid transparent;
      white-space: nowrap;
    }
    .nav-link:hover { background: rgba(255,255,255,0.06); color: rgba(255,255,255,0.9); }
    .nav-link.active {
      background: rgba(89,175,179,0.15);
      color: var(--teal);
      border-left-color: var(--teal);
      font-weight: 600;
    }
    .nav-icon-wrap { width: 20px; display: flex; justify-content: center; font-size: 1rem; opacity: 0.9; }

    /* Sidebar footer (logout) */
    .sidebar-footer {
      padding: 14px 16px;
      border-top: 1px solid rgba(255,255,255,0.07);
      flex-shrink: 0;
    }
    .logout-btn {
      display: flex; align-items: center; gap: 10px;
      padding: 10px 14px; border-radius: 8px;
      color: #f87171; text-decoration: none; font-size: 0.83rem; font-weight: 600;
      transition: background 0.2s;
      border: 1px solid rgba(248,113,113,0.2);
    }
    .logout-btn:hover { background: rgba(248,113,113,0.12); color: #f87171; }

    /* Sidebar toggle button (desktop) */
    .sidebar-toggle {
      position: fixed;
      left: calc(var(--sidebar-w) - 14px);
      top: 22px;
      width: 28px; height: 28px;
      background: var(--teal);
      border-radius: 50%;
      display: flex; align-items: center; justify-content: center;
      cursor: pointer; z-index: 600;
      box-shadow: 0 2px 8px rgba(89,175,179,0.4);
      transition: left 0.3s, transform 0.3s;
      border: none; color: #fff; font-size: 0.8rem;
    }

    /* ── MAIN AREA ── */
    .main-wrap {
      margin-left: var(--sidebar-w);
      min-height: 100vh;
      display: flex; flex-direction: column;
      transition: margin-left 0.3s;
    }

    /* ── TOPBAR ── */
    .topbar {
      height: var(--topbar-h);
      background: #fff;
      border-bottom: 1px solid #e8eff0;
      display: flex; align-items: center; justify-content: space-between;
      padding: 0 28px;
      position: sticky; top: 0; z-index: 400;
      box-shadow: 0 2px 8px rgba(0,0,0,0.04);
    }
    .topbar-left { display: flex; align-items: center; gap: 16px; }
    .topbar-page-badge {
      display: flex; align-items: center; gap: 8px;
      padding: 6px 14px; border-radius: 8px;
      background: rgba(89,175,179,0.1);
      border: 1px solid rgba(89,175,179,0.2);
    }
    .topbar-page-badge .page-emoji { font-size: 1.1rem; }
    .topbar-page-badge .page-name { font-weight: 700; font-size: 0.9rem; color: var(--teal-deep); }
    .topbar-breadcrumb { font-size: 0.75rem; color: #94a3b8; }
    .topbar-breadcrumb span { color: var(--teal); font-weight: 600; }

    .topbar-right { display: flex; align-items: center; gap: 14px; }
    .topbar-date {
      display: flex; align-items: center; gap: 6px;
      font-size: 0.8rem; color: #64748b; font-weight: 500;
      padding: 6px 12px; background: #f8fafc; border-radius: 20px;
      border: 1px solid #e2e8f0;
    }
    .topbar-date i { color: var(--teal); }

    .hamburger-btn {
      display: none; background: transparent; border: none;
      font-size: 1.4rem; color: #334155; cursor: pointer;
    }

    /* ── PAGE CONTENT AREA ── */
    .page-content { padding: 28px 32px; flex: 1; }

    /* ── SIDEBAR OVERLAY (mobile) ── */
    #sidebar-overlay {
      display: none; position: fixed; inset: 0;
      background: rgba(0,0,0,0.4); z-index: 450;
    }
    #sidebar-overlay.show { display: block; }

    /* ── RESPONSIVE ── */
    @media (max-width: 1024px) {
      .sidebar { transform: translateX(-100%); }
      .sidebar.mobile-open { transform: translateX(0); }
      .main-wrap { margin-left: 0 !important; }
      .hamburger-btn { display: block; }
      .sidebar-toggle { display: none; }
      .page-content { padding: 20px 18px; }
    }
    @media (max-width: 576px) {
      .topbar-page-badge .page-name { display: none; }
    }
  </style>
</head>
<body>

<div id="sidebar-overlay" onclick="closeSidebar()"></div>

<div class="layout" style="display:flex; min-height:100vh;">

  <!-- ══ SIDEBAR ══ -->
  <aside class="sidebar" id="sidebar">

    <div class="sidebar-top-bar"></div>

    <!-- Logo -->
    <div class="sidebar-logo">
      <div class="sidebar-logo-icon"><i class="bi bi-shop"></i></div>
      <div>
        <div class="brand-name">Super<span>Gest</span></div>
        <div class="brand-sub">Gestion Supermarché</div>
      </div>
    </div>

    <!-- User card -->
    <div class="sidebar-user">
      <div class="user-avatar-circle"><?= htmlspecialchars($initials) ?></div>
      <div style="min-width:0;">
        <div class="user-name-text"><?= htmlspecialchars($user['nom']) ?></div>
        <span class="user-role-badge"><?= htmlspecialchars($roleLabel) ?></span>
      </div>
    </div>

    <!-- Navigation -->
    <nav class="sidebar-nav">

      <div class="nav-section-label">Principal</div>
      <?= navLink('/supert/modules/dashboard.php',
          '<i class="bi bi-grid-1x2-fill"></i>', 'Tableau de bord', $curPage==='dashboard.php') ?>

      <?php if (canAccess('caissier')): ?>
      <div class="nav-section-label">Ventes</div>
      <?= navLink('/supert/modules/vente.php',
          '<i class="bi bi-cart-check-fill"></i>', 'Point de Vente', $curPage==='vente.php') ?>
      <?= navLink('/supert/modules/fermeture.php',
          '<i class="bi bi-lock-fill"></i>', 'Clôture Caisse', $curPage==='fermeture.php') ?>
      <?php endif; ?>

      <?php if (canAccess('gestionnaire')): ?>
      <div class="nav-section-label">Gestion</div>
      <?= navLink('/supert/modules/stocks.php',
          '<i class="bi bi-boxes"></i>', 'Stocks & Produits', $curPage==='stocks.php') ?>
      <?= navLink('/supert/modules/fournisseurs.php',
          '<i class="bi bi-truck"></i>', 'Fournisseurs', $curPage==='fournisseurs.php') ?>
      <?= navLink('/supert/modules/commandes.php',
          '<i class="bi bi-clipboard-check"></i>', 'Commandes', $curPage==='commandes.php') ?>
      <?= navLink('/supert/modules/cartes_cadeaux.php',
          '<i class="bi bi-gift-fill"></i>', 'Cartes Cadeaux', $curPage==='cartes_cadeaux.php') ?>
      <?php endif; ?>

      <div class="nav-section-label">CRM</div>
      <?= navLink('/supert/modules/clients.php',
          '<i class="bi bi-people-fill"></i>', 'Clients', $curPage==='clients.php') ?>

      <?php if (canAccess('directeur')): ?>
      <div class="nav-section-label">Analyse</div>
      <?= navLink('/supert/modules/rapports.php',
          '<i class="bi bi-bar-chart-line-fill"></i>', 'Rapports & Stats', $curPage==='rapports.php') ?>

      <div class="nav-section-label">Administration</div>
      <?= navLink('/supert/modules/utilisateurs.php',
          '<i class="bi bi-person-gear"></i>', 'Utilisateurs', $curPage==='utilisateurs.php') ?>
      <?php endif; ?>

    </nav>

    <!-- Logout footer -->
    <div class="sidebar-footer">
      <a href="/supert/logout.php" class="logout-btn">
        <i class="bi bi-box-arrow-left"></i> Déconnexion
      </a>
    </div>

  </aside>

  <!-- ══ MAIN AREA ══ -->
  <script>
    window.addEventListener('online',  () => updateOnlineStatus(true));
    window.addEventListener('offline', () => updateOnlineStatus(false));
    function updateOnlineStatus(online) {
      const banner = document.getElementById('offline-banner');
      if (!online) {
        banner.style.display = 'flex';
        showToast('Connexion perdue. Mode lecture seule activé.', 'error');
      } else {
        banner.style.display = 'none';
        showToast('Connexion rétablie !', 'success');
      }
    }
  </script>

  <div id="offline-banner" style="display:none; position:fixed; top:0; left:0; right:0; background:#ef4444; color:white; padding:10px; z-index:9999; justify-content:center; align-items:center; font-weight:700; gap:10px;">
    <i class="bi bi-wifi-off"></i> MODE HORS-LIGNE : Vos modifications pourraient ne pas être sauvegardées.
  </div>

  <div class="main-wrap" id="main-wrap">

    <!-- Topbar -->
    <div class="topbar">
      <div class="topbar-left">
        <button class="hamburger-btn" id="hamburger-btn" onclick="openSidebar()">
          <i class="bi bi-list"></i>
        </button>
        <div>
          <div class="topbar-page-badge">
            <span class="page-emoji"><?= $pageIcon ?></span>
            <span class="page-name"><?= htmlspecialchars($pageTitle) ?></span>
          </div>
          <div class="topbar-breadcrumb">Accueil / <span><?= htmlspecialchars($pageTitle) ?></span></div>
        </div>
      </div>
      <div class="topbar-right">
        <div class="topbar-date">
          <i class="bi bi-calendar3"></i>
          <?= date('d/m/Y') ?>
        </div>
        <a href="/supert/logout.php" class="d-none d-md-flex align-items-center gap-2"
           style="font-size:0.8rem; color:#ef4444; text-decoration:none; padding:6px 12px; border-radius:8px; border:1px solid rgba(239,68,68,0.25); transition:background 0.2s;"
           onmouseover="this.style.background='rgba(239,68,68,0.07)'" onmouseout="this.style.background='transparent'">
          <i class="bi bi-power"></i> Quitter
        </a>
      </div>
    </div>

    <!-- Page content injected by calling module below -->
    <div class="page-content">
