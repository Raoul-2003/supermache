<?php
require_once __DIR__ . '/auth.php';
$user = getCurrentUser();
$initials = strtoupper(substr($user['nom'], 0, 2));
$currentPage = basename($_SERVER['PHP_SELF']);

$roleLabels = [
  'admin'        => 'Administrateur',
  'directeur'    => 'Directeur',
  'gestionnaire' => 'Gestionnaire',
  'caissier'     => 'Caissier',
];
$roleLabel = $roleLabels[$user['role']] ?? ucfirst($user['role']);
$pageTitle = $pageTitle ?? 'SuperGest';
$pageIcon  = $pageIcon  ?? '📋';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SuperGest — <?= htmlspecialchars($pageTitle) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        /* ═══ CENTRONIK-STYLE SIDEBAR LAYOUT ═══ */
        :root {
            --teal:      #59afb3;
            --teal-hov:  #52a1a5;
            --teal-deep: #3b7476;
            --sidebar-bg:#1e2d31;
            --border:    #e8eff0;
        }
        * { box-sizing: border-box; }
        body { font-family: 'Inter', sans-serif; background: #f0f4f5; }

        /* ── SIDEBAR ── */
        .sidebar {
            width: 260px;
            height: 100vh;
            position: fixed; top: 0; left: 0;
            background: var(--sidebar-bg);
            border-right: none;
            box-shadow: 2px 0 20px rgba(0,0,0,0.12);
            z-index: 1040;
            overflow-y: auto;
            transition: transform 0.3s ease;
            display: flex; flex-direction: column;
        }
        .sidebar::-webkit-scrollbar { width: 3px; }
        .sidebar::-webkit-scrollbar-thumb { background: rgba(255,255,255,0.1); border-radius: 2px; }

        /* Top accent bar */
        .sidebar::before {
            content: '';
            display: block;
            height: 4px;
            background: linear-gradient(90deg, var(--teal), var(--teal-deep));
            flex-shrink: 0;
        }

        .main-content {
            margin-left: 260px;
            min-height: 100vh;
            display: flex; flex-direction: column;
            transition: margin-left 0.3s ease;
        }

        /* ── SIDEBAR LOGO ── */
        .sg-logo-wrap {
            padding: 18px 20px 16px;
            display: flex; align-items: center; gap: 12px;
            border-bottom: 1px solid rgba(255,255,255,0.07);
        }
        .sg-logo-icon {
            width: 40px; height: 40px;
            background: var(--teal);
            border-radius: 10px;
            display: flex; align-items: center; justify-content: center;
            flex-shrink: 0;
            box-shadow: 0 4px 12px rgba(89,175,179,0.4);
        }
        .sg-logo-icon i { color: #fff; font-size: 1.2rem; }
        .sg-brand { font-size: 1.12rem; font-weight: 800; color: #fff; letter-spacing: -0.3px; }
        .sg-brand span { color: var(--teal); }
        .sg-brand-sub { font-size: 0.65rem; color: rgba(255,255,255,0.35); text-transform: uppercase; letter-spacing: 1px; }

        /* ── SIDEBAR USER ── */
        .sg-user-card {
            margin: 14px 14px 4px;
            padding: 12px;
            background: rgba(89,175,179,0.1);
            border: 1px solid rgba(89,175,179,0.2);
            border-radius: 10px;
            display: flex; align-items: center; gap: 10px;
        }
        .sg-avatar {
            width: 36px; height: 36px;
            background: var(--teal);
            border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            color: #fff; font-size: 0.75rem; font-weight: 700; flex-shrink: 0;
        }
        .sg-uname { font-size: 0.82rem; font-weight: 600; color: #fff; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .sg-urole { display: inline-block; font-size: 0.6rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; padding: 2px 6px; border-radius: 20px; background: rgba(89,175,179,0.25); color: var(--teal); }

        /* ── NAV LINKS ── */
        .nav-title {
            font-size: 0.6rem; font-weight: 700; text-transform: uppercase;
            letter-spacing: 1.2px; color: rgba(255,255,255,0.3);
            padding: 14px 14px 5px; margin: 0;
        }
        .nav-link {
            color: rgba(255,255,255,0.6);
            border-radius: 8px;
            margin: 0 0 2px;
            font-weight: 500;
            display: flex; align-items: center; gap: 10px;
            padding: 9px 14px;
            transition: all 0.2s;
            font-size: 0.85rem;
            border-left: 3px solid transparent;
            text-decoration: none;
        }
        .nav-link:hover { background: rgba(255,255,255,0.06); color: rgba(255,255,255,0.9); }
        .nav-link.active {
            background: rgba(89,175,179,0.15);
            color: var(--teal);
            font-weight: 600;
            border-left-color: var(--teal);
        }
        .nav-link i { font-size: 1rem; opacity: 0.9; width: 20px; text-align: center; }

        /* ── SIDEBAR NAV BODY ── */
        .sg-nav-body { flex: 1; padding: 4px 10px 12px; overflow-y: auto; }
        .sg-nav-body::-webkit-scrollbar { width: 3px; }
        .sg-nav-body::-webkit-scrollbar-thumb { background: rgba(255,255,255,0.08); border-radius: 2px; }

        /* ── SIDEBAR FOOTER ── */
        .sg-sidebar-footer {
            padding: 14px;
            border-top: 1px solid rgba(255,255,255,0.07);
        }
        .sg-logout-btn {
            display: flex; align-items: center; gap: 10px;
            padding: 10px 14px; border-radius: 8px;
            color: #f87171; text-decoration: none; font-size: 0.83rem; font-weight: 600;
            border: 1px solid rgba(248,113,113,0.2);
            transition: background 0.2s;
        }
        .sg-logout-btn:hover { background: rgba(248,113,113,0.1); color: #f87171; }

        /* ── TOPBAR ── */
        .topbar {
            background: #ffffff;
            border-bottom: 1px solid var(--border);
            box-shadow: 0 2px 8px rgba(0,0,0,0.04);
            height: 64px;
            display: flex; align-items: center; justify-content: space-between;
            padding: 0 24px;
            position: sticky; top: 0; z-index: 100;
        }
        .topbar-badge {
            display: flex; align-items: center; gap: 8px;
            padding: 6px 14px; border-radius: 8px;
            background: rgba(89,175,179,0.1);
            border: 1px solid rgba(89,175,179,0.2);
        }
        .topbar-badge .page-title-text { font-weight: 700; font-size: 0.9rem; color: var(--teal-deep); }
        .topbar-crumb { font-size: 0.72rem; color: #94a3b8; margin-top: 2px; }
        .topbar-crumb span { color: var(--teal); font-weight: 600; }

        .topbar-date {
            display: flex; align-items: center; gap: 6px;
            font-size: 0.8rem; color: #64748b; font-weight: 500;
            padding: 6px 12px; background: #f8fafc;
            border-radius: 20px; border: 1px solid #e2e8f0;
        }
        .topbar-date i { color: var(--teal); }

        /* ── CONTENT ── */
        .content-area { padding: 24px 28px; flex-grow: 1; }

        /* ── CARDS ── */
        .sg-carte { background: #fff; border-radius: 12px; border: 1px solid var(--border); box-shadow: 0 2px 8px rgba(0,0,0,0.04); margin-bottom: 1rem; overflow: hidden; }
        .sg-carte-entete { padding: 16px 20px; border-bottom: 1px solid var(--border); display: flex; align-items: center; justify-content: space-between; background: rgba(248,252,252,0.8); }
        .sg-carte-titre { font-weight: 700; font-size: 0.95rem; color: #1e293b; margin: 0; }
        .sg-carte-corps { padding: 20px; }

        /* ── STATS ── */
        .sg-stat { background: #fff; border-radius: 12px; border: 1px solid var(--border); padding: 20px; display: flex; flex-direction: column; height: 100%; box-shadow: 0 2px 8px rgba(0,0,0,0.04); transition: all 0.2s; }
        .sg-stat:hover { transform: translateY(-2px); box-shadow: 0 8px 20px rgba(89,175,179,0.12); border-color: var(--teal); }
        .sg-stat-ico { width: 46px; height: 46px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 1.3rem; margin-bottom: 12px; }
        .sg-stat-ico.teal   { background: rgba(89,175,179,0.12); color: var(--teal); }
        .sg-stat-ico.green  { background: rgba(22,163,74,0.1);   color: #16a34a; }
        .sg-stat-ico.red    { background: rgba(220,38,38,0.1);   color: #dc2626; }
        .sg-stat-ico.yellow { background: rgba(217,119,6,0.1);   color: #d97706; }
        .sg-stat-ico.purple { background: rgba(124,58,237,0.1);  color: #7c3aed; }
        .sg-stat-ico.blue   { background: rgba(37,99,235,0.1);   color: #2563eb; }
        .sg-stat-val { font-size: 1.65rem; font-weight: 800; color: #1e293b; margin-bottom: 3px; line-height: 1.1; }
        .sg-stat-lbl { font-size: 0.75rem; color: #64748b; font-weight: 500; text-transform: uppercase; letter-spacing: 0.5px; }

        /* ── TABLE ── */
        .sg-table { width: 100%; border-collapse: collapse; }
        .sg-table th { background: #f8fafc; font-size: 0.7rem; text-transform: uppercase; color: #64748b; padding: 12px 16px; border-bottom: 1px solid var(--border); font-weight: 700; letter-spacing: 0.06em; }
        .sg-table td { padding: 13px 16px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; font-size: 0.86rem; color: #374151; }
        .sg-table tbody tr:last-child td { border-bottom: none; }
        .sg-table tbody tr:hover { background: rgba(89,175,179,0.04); }

        /* ── BADGES ── */
        .sg-badge { display: inline-flex; align-items: center; gap: 4px; padding: 3px 10px; border-radius: 99px; font-size: 0.72rem; font-weight: 600; }
        .sg-badge-teal   { background: rgba(89,175,179,0.12);  color: var(--teal-deep); }
        .sg-badge-blue   { background: rgba(37,99,235,0.1);    color: #1d4ed8; }
        .sg-badge-green  { background: rgba(22,163,74,0.1);    color: #15803d; }
        .sg-badge-red    { background: rgba(220,38,38,0.1);    color: #b91c1c; }
        .sg-badge-yellow { background: rgba(217,119,6,0.1);    color: #b45309; }
        .sg-badge-purple { background: rgba(124,58,237,0.1);   color: #6d28d9; }
        .sg-badge-gray   { background: rgba(107,114,128,0.1);  color: #374151; }

        /* ── FORM ── */
        .sg-form-label { display: block; font-size: 0.8rem; font-weight: 600; color: #374151; margin-bottom: 5px; }
        .sg-form-control { width: 100%; padding: 9px 13px; border: 1.5px solid #d1d5db; border-radius: 8px; font-size: 0.87rem; font-family: 'Inter', sans-serif; color: #111827; background: #fff; outline: none; transition: all 0.2s; }
        .sg-form-control:focus { border-color: var(--teal); box-shadow: 0 0 0 3px rgba(89,175,179,0.15); }
        .sg-form-control::placeholder { color: #9ca3af; }

        /* ── BUTTONS ── */
        .sg-btn { display: inline-flex; align-items: center; gap: 7px; padding: 9px 18px; border-radius: 8px; font-size: 0.83rem; font-weight: 600; cursor: pointer; transition: all 0.2s; border: none; font-family: 'Inter', sans-serif; text-decoration: none; }
        .sg-btn-primary { background: var(--teal); color: #fff; box-shadow: 0 4px 10px rgba(89,175,179,0.3); }
        .sg-btn-primary:hover { background: var(--teal-hov); transform: translateY(-1px); box-shadow: 0 6px 14px rgba(89,175,179,0.4); color: #fff; }
        .sg-btn-outline { background: #fff; color: var(--teal); border: 1.5px solid var(--teal); }
        .sg-btn-outline:hover { background: rgba(89,175,179,0.08); }
        .sg-btn-danger { background: #ef4444; color: #fff; }
        .sg-btn-danger:hover { background: #dc2626; }

        /* ── MODAL ── */
        .modal-content { border-radius: 14px; border: none; box-shadow: 0 20px 60px rgba(0,0,0,0.15); }
        .modal-header { border-bottom: 1px solid var(--border); padding: 16px 20px; background: #f8fafc; }
        .modal-body { padding: 20px; }
        .modal-footer { border-top: 1px solid var(--border); padding: 14px 20px; }

        /* ── TOAST ── */
        .sg-toast-container { position: fixed; bottom: 24px; right: 24px; z-index: 9999; display: flex; flex-direction: column; gap: 8px; }
        .sg-toast { padding: 12px 18px; border-radius: 10px; color: #fff; font-size: 0.85rem; font-weight: 500; box-shadow: 0 8px 24px rgba(0,0,0,0.15); display: flex; align-items: center; gap: 10px; min-width: 250px; animation: toastIn 0.3s ease; }
        .sg-toast.success { background: var(--teal); }
        .sg-toast.error   { background: #dc2626; }
        .sg-toast.info    { background: #2563eb; }
        @keyframes toastIn { from { opacity:0; transform: translateX(30px); } to { opacity:1; transform: translateX(0); } }

        /* ── PAGINATION ── */
        .sg-page-btn { width: 34px; height: 34px; border-radius: 8px; border: 1.5px solid var(--border); background: #fff; color: #374151; font-size: 0.85rem; font-weight: 600; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; transition: all 0.15s; text-decoration: none; }
        .sg-page-btn:hover, .sg-page-btn.active { background: var(--teal); color: #fff; border-color: var(--teal); }

        /* ── EMPTY STATE ── */
        .sg-empty { text-align: center; padding: 50px 20px; color: #9ca3af; }
        .sg-empty .ico { font-size: 3rem; margin-bottom: 10px; opacity: 0.5; }
        .sg-empty h6 { font-size: 0.95rem; font-weight: 600; color: #374151; margin-bottom: 4px; }

        /* breadcrumb */
        .sg-ariane { display: flex; align-items: center; gap: 0.5rem; font-size: 0.8rem; margin-bottom: 1.2rem; color: #64748b; }
        .sg-ariane .actuel { color: var(--teal); font-weight: 600; }

        /* ── RESPONSIVE ── */
        @media (max-width: 991.98px) {
            .sidebar { transform: translateX(-100%); }
            .sidebar.show { transform: translateX(0); }
            .main-content { margin-left: 0; }
        }
    </style>
</head>
<body>

<div class="offcanvas-backdrop fade show d-none" id="sidebarOverlay" style="z-index:1030;"></div>

<!-- ══ SIDEBAR ══ -->
<div class="sidebar" id="sidebar">

    <!-- Logo -->
    <div class="sg-logo-wrap text-center justify-content-center">
        <img src="/supert/assets/logo.png" alt="SuperGest" style="max-height: 50px;">
    </div>

    <!-- User -->
    <div class="sg-user-card">
        <div class="sg-avatar"><?= htmlspecialchars($initials) ?></div>
        <div style="min-width:0;">
            <div class="sg-uname"><?= htmlspecialchars($user['nom']) ?></div>
            <span class="sg-urole"><?= $roleLabel ?></span>
        </div>
    </div>

    <!-- Navigation -->
    <div class="sg-nav-body">
        <nav class="nav flex-column">

            <div class="nav-title">Principal</div>
            <a href="/supert/modules/dashboard.php"
               class="nav-link <?= $currentPage == 'dashboard.php' ? 'active' : '' ?>">
                <i class="bi bi-grid-1x2-fill"></i>
                <span>Tableau de bord</span>
            </a>

            <?php if (canAccess('caissier')): ?>
              <div class="nav-title">Ventes</div>
              <a href="/supert/modules/vente.php"
                 class="nav-link <?= $currentPage == 'vente.php' ? 'active' : '' ?>">
                  <i class="bi bi-cart-check-fill"></i>
                  <span>Point de Vente</span>
              </a>
              <a href="/supert/modules/fermeture.php"
                 class="nav-link <?= $currentPage == 'fermeture.php' ? 'active' : '' ?>">
                  <i class="bi bi-lock-fill"></i>
                  <span>Clôture de Caisse</span>
              </a>
            <?php endif; ?>

            <?php if (canAccess('gestionnaire')): ?>
              <div class="nav-title">Gestion</div>
              <a href="/supert/modules/stocks.php"
                 class="nav-link <?= $currentPage == 'stocks.php' ? 'active' : '' ?>">
                  <i class="bi bi-boxes"></i>
                  <span>Stocks & Produits</span>
              </a>
              <a href="/supert/modules/fournisseurs.php"
                 class="nav-link <?= $currentPage == 'fournisseurs.php' ? 'active' : '' ?>">
                  <i class="bi bi-truck"></i>
                  <span>Fournisseurs</span>
              </a>
              <a href="/supert/modules/commandes.php"
                 class="nav-link <?= $currentPage == 'commandes.php' ? 'active' : '' ?>">
                  <i class="bi bi-clipboard-check"></i>
                  <span>Commandes</span>
              </a>
              <a href="/supert/modules/cartes_cadeaux.php"
                 class="nav-link <?= $currentPage == 'cartes_cadeaux.php' ? 'active' : '' ?>">
                   <i class="bi bi-gift-fill"></i>
                   <span>Cartes Cadeaux</span>
              </a>
            <?php endif; ?>

            <div class="nav-title">CRM</div>
            <a href="/supert/modules/clients.php"
               class="nav-link <?= $currentPage == 'clients.php' ? 'active' : '' ?>">
                <i class="bi bi-people-fill"></i>
                <span>Clients</span>
            </a>

            <?php if (canAccess('directeur')): ?>
              <div class="nav-title">Analyse</div>
              <a href="/supert/modules/rapports.php"
                 class="nav-link <?= $currentPage == 'rapports.php' ? 'active' : '' ?>">
                  <i class="bi bi-bar-chart-line-fill"></i>
                  <span>Rapports & Stats</span>
              </a>

              <div class="nav-title">Administration</div>
              <a href="/supert/modules/utilisateurs.php"
                 class="nav-link <?= $currentPage == 'utilisateurs.php' ? 'active' : '' ?>">
                  <i class="bi bi-person-gear"></i>
                  <span>Utilisateurs</span>
              </a>
            <?php endif; ?>

        </nav>
    </div>

    <!-- Déconnexion -->
    <div class="sg-sidebar-footer">
        <a href="/supert/logout.php" class="sg-logout-btn">
            <i class="bi bi-box-arrow-left"></i> Déconnexion
        </a>
    </div>
</div>

<!-- ══ MAIN CONTENT ══ -->
<div class="main-content">

    <!-- TOPBAR -->
    <header class="topbar">
        <div class="d-flex align-items-center gap-3">
            <button class="btn btn-light d-lg-none d-flex align-items-center justify-content-center border"
                    id="btn-menu" style="width:38px;height:38px;">
                <i class="bi bi-list fs-5"></i>
            </button>
            <div>
                <div class="topbar-badge">
                    <span><?= $pageIcon ?></span>
                    <span class="page-title-text"><?= htmlspecialchars($pageTitle) ?></span>
                </div>
                <div class="topbar-crumb">SuperGest → <span><?= htmlspecialchars($pageTitle) ?></span></div>
            </div>
        </div>

        <div class="d-flex align-items-center gap-3">
            <!-- Search bar -->
            <div class="d-none d-sm-flex align-items-center" style="max-width:320px;">
                <div class="input-group input-group-sm">
                    <span class="input-group-text" style="background:#f8fafc; border-color:#e2e8f0; border-right:none;">
                        <i class="bi bi-search" style="color:var(--teal);"></i>
                    </span>
                    <input type="search" id="global-search" class="form-control"
                           style="border-color:#e2e8f0; border-left:none; font-size:0.82rem;"
                           placeholder="Rechercher...">
                </div>
            </div>
            <!-- Date -->
            <div class="topbar-date d-none d-sm-flex">
                <i class="bi bi-calendar3"></i>
                <span><?= date('d/m/Y') ?></span>
            </div>
            <!-- Mobile logout -->
            <a href="/supert/logout.php"
               class="btn btn-outline-danger btn-sm rounded-circle d-flex align-items-center justify-content-center d-md-none"
               style="width:34px;height:34px;" title="Déconnexion">
                <i class="bi bi-power"></i>
            </a>
        </div>
    </header>

    <!-- PAGE CONTENT injecté ici -->
    <main class="content-area">