<?php
require_once __DIR__ . '/auth.php';
$user      = getCurrentUser();
$initials  = strtoupper(substr($user['nom'], 0, 2));
$curPage   = basename($_SERVER['PHP_SELF']);
$pageTitle = $pageTitle ?? 'SuperGest';
$pageIcon  = $pageIcon  ?? '';

$roleLabels = ['admin'=>'Administrateur','directeur'=>'Directeur','gestionnaire'=>'Gestionnaire','caissier'=>'Caissier'];
$roleLabel  = $roleLabels[$user['role']] ?? ucfirst($user['role']);

$roleColors = ['admin'=>'danger','directeur'=>'purple','gestionnaire'=>'warning','caissier'=>'info'];
$roleColor  = $roleColors[$user['role']] ?? 'secondary';

function navItem($href, $icon, $label, $active) {
  $cls = $active ? 'nav-link active' : 'nav-link text-white-50';
  $bg  = $active ? ' style="background:rgba(56,189,248,.15); color:#38bdf8!important;"' : '';
  return "<a href=\"$href\" class=\"$cls d-flex align-items-center gap-3 px-3 py-2 rounded-3 mb-1 text-decoration-none\"$bg>
    <i class=\"bi $icon\" style=\"font-size:16px;\"></i>
    <span style=\"font-size:13px; font-weight:".($active?'700':'500').";\">$label</span>
  </a>";
}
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
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
  <style>
    body { font-family:'Inter',sans-serif; background:#f0f4f8; }

    /* ── SIDEBAR ── */
    .sg-sidebar {
      width: 260px; min-height: 100vh; background: #0f172a;
      position: fixed; top: 0; left: 0; bottom: 0;
      display: flex; flex-direction: column; z-index: 1000;
      transition: transform .3s ease;
    }
    .sg-sidebar-logo {
      padding: 20px 16px 16px; border-bottom: 1px solid rgba(255,255,255,.06);
      display: flex; align-items: center; gap: 12px;
    }
    .sg-logo-icon {
      width: 40px; height: 40px; border-radius: 12px;
      background: linear-gradient(135deg,#38bdf8,#0284c7);
      display: flex; align-items: center; justify-content: center;
      box-shadow: 0 4px 14px rgba(56,189,248,.35);
    }
    .sg-logo-icon i { color:#fff; font-size:18px; }
    .sg-brand-name { font-size:17px; font-weight:800; color:#fff; }
    .sg-brand-name span { color:#38bdf8; }
    .sg-brand-sub { font-size:10px; color:rgba(255,255,255,.35); text-transform:uppercase; letter-spacing:1px; }

    .sg-user-card {
      padding: 14px 16px; border-bottom: 1px solid rgba(255,255,255,.06);
      display: flex; align-items: center; gap: 10px;
    }
    .sg-avatar {
      width: 36px; height: 36px; border-radius: 10px;
      background: linear-gradient(135deg,#38bdf8,#7c3aed);
      display: flex; align-items: center; justify-content: center;
      font-weight: 800; color: #fff; font-size: 13px; flex-shrink: 0;
    }
    .sg-user-name { font-size:13px; font-weight:600; color:#f1f5f9; }
    .sg-user-role { font-size:10px; color:rgba(255,255,255,.4); }

    .sg-nav { padding: 12px 10px; flex: 1; overflow-y: auto; }
    .sg-nav-label {
      font-size: 9px; font-weight: 700; text-transform: uppercase;
      letter-spacing: 1.5px; color: rgba(255,255,255,.25);
      padding: 8px 12px 4px; margin-top: 4px;
    }
    .sg-nav .nav-link { 
      color: rgba(255,255,255,.5) !important; transition: all .18s; border-radius: 10px;
    }
    .sg-nav .nav-link:hover { 
      background: rgba(255,255,255,.06) !important; color: #fff !important;
    }
    .sg-nav .nav-link.active {
      background: rgba(56,189,248,.15) !important; color: #38bdf8 !important;
    }

    .sg-sidebar-footer {
      padding: 14px 16px; border-top: 1px solid rgba(255,255,255,.06);
    }
    .sg-logout {
      display: flex; align-items: center; gap: 10px; padding: 8px 12px;
      border-radius: 10px; color: rgba(255,255,255,.4); text-decoration: none;
      font-size: 13px; transition: all .2s;
    }
    .sg-logout:hover { background: rgba(239,68,68,.12); color: #ef4444; }

    /* ── MAIN WRAP ── */
    .sg-main { margin-left: 260px; min-height: 100vh; }

    /* ── TOPBAR ── */
    .sg-topbar {
      background: #fff; border-bottom: 1px solid #e8edf2;
      padding: 0 24px; height: 60px; display: flex;
      align-items: center; justify-content: space-between;
      position: sticky; top: 0; z-index: 900; box-shadow: 0 1px 4px rgba(0,0,0,.05);
    }
    .sg-breadcrumb { font-size: 13px; color: #94a3b8; }
    .sg-breadcrumb span { color: #1e293b; font-weight: 700; }
    .sg-page-title { font-size: 16px; font-weight: 800; color: #1e293b; }

    /* ── CONTENT ── */
    .sg-content { padding: 24px; }

    /* ── PAGE HEADER ── */
    .page-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 24px; flex-wrap: wrap; gap: 12px; }
    .page-header-title { font-size: 22px; font-weight: 800; color: #1e293b; margin: 0; }
    .page-header-sub { font-size: 13px; color: #64748b; margin: 3px 0 0; }
    .page-header-actions { display: flex; gap: 10px; flex-wrap: wrap; }

    /* ── STAT CARDS ── */
    .stats-grid { display: grid; grid-template-columns: repeat(auto-fit,minmax(200px,1fr)); gap: 16px; margin-bottom: 24px; }
    .stat-card {
      background: #fff; border-radius: 14px; padding: 20px;
      display: flex; align-items: center; gap: 16px;
      border: 1px solid #e8edf2; box-shadow: 0 2px 8px rgba(0,0,0,.04);
      transition: all .2s;
    }
    .stat-card:hover { transform:translateY(-2px); box-shadow:0 8px 20px rgba(14,165,233,.1); }
    .stat-icon {
      width: 52px; height: 52px; border-radius: 14px;
      display: flex; align-items: center; justify-content: center; font-size: 22px; flex-shrink: 0;
    }
    .stat-icon.blue   { background:rgba(14,165,233,.1); color:#0ea5e9; }
    .stat-icon.green  { background:rgba(22,163,74,.1);  color:#16a34a; }
    .stat-icon.purple { background:rgba(124,58,237,.1); color:#7c3aed; }
    .stat-icon.red    { background:rgba(239,68,68,.1);  color:#ef4444; }
    .stat-icon.yellow { background:rgba(245,158,11,.1); color:#f59e0b; }
    .stat-icon.indigo { background:rgba(79,70,229,.1);  color:#4f46e5; }
    .stat-data {}
    .stat-label { font-size:11px; font-weight:600; color:#94a3b8; text-transform:uppercase; letter-spacing:.5px; }
    .stat-value { font-size:24px; font-weight:800; color:#1e293b; }
    .stat-sub   { font-size:11px; color:#64748b; }

    /* ── CARDS ── */
    .card { border:1px solid #e8edf2 !important; border-radius:14px !important; box-shadow:0 2px 8px rgba(0,0,0,.04) !important; }
    .card-header { background:rgba(248,250,252,.8) !important; border-bottom:1px solid #e8edf2 !important; border-radius:14px 14px 0 0 !important; padding:14px 20px !important; }
    .card-title  { font-size:14px; font-weight:700; color:#1e293b; margin:0; }

    /* ── TABLES ── */
    .table-wrap { overflow-x: auto; }
    .sg-table { width:100%; border-collapse:collapse; }
    .sg-table thead th { background:#f8fafc; font-size:11px; font-weight:700; text-transform:uppercase; color:#64748b; padding:10px 14px; border-bottom:2px solid #e8edf2; white-space:nowrap; }
    .sg-table tbody td { padding:12px 14px; border-bottom:1px solid #f1f5f9; font-size:13px; vertical-align:middle; }
    .sg-table tbody tr:last-child td { border-bottom:none; }
    .sg-table tbody tr:hover td { background:#f8fafc; }

    /* ── FORMS ── */
    .form-label { font-size:12px; font-weight:600; color:#374151; margin-bottom:4px; }
    .form-control, .form-select { border-radius:10px; border:1.5px solid #e2e8f0; font-size:13px; padding:9px 12px; transition:border-color .2s; }
    .form-control:focus, .form-select:focus { border-color:#38bdf8; box-shadow:0 0 0 3px rgba(56,189,248,.15); }
    .form-row   { display:grid; grid-template-columns:1fr 1fr; gap:14px; margin-bottom:14px; }
    .form-row-3 { display:grid; grid-template-columns:1fr 1fr 1fr; gap:14px; margin-bottom:14px; }
    .form-group { margin-bottom:14px; }

    /* ── BADGES ── */
    .badge-blue   { background:rgba(14,165,233,.12); color:#0369a1; padding:3px 10px; border-radius:99px; font-size:11px; font-weight:700; }
    .badge-green  { background:rgba(22,163,74,.12);  color:#15803d; padding:3px 10px; border-radius:99px; font-size:11px; font-weight:700; }
    .badge-red    { background:rgba(239,68,68,.12);  color:#dc2626; padding:3px 10px; border-radius:99px; font-size:11px; font-weight:700; }
    .badge-yellow { background:rgba(245,158,11,.12); color:#b45309; padding:3px 10px; border-radius:99px; font-size:11px; font-weight:700; }
    .badge-purple { background:rgba(124,58,237,.12); color:#7c3aed; padding:3px 10px; border-radius:99px; font-size:11px; font-weight:700; }

    /* ── BUTTONS ── */
    .btn-primary { background:linear-gradient(135deg,#0ea5e9,#0284c7) !important; border:none !important; border-radius:10px !important; font-weight:600 !important; }
    .btn-outline  { display:inline-flex; align-items:center; gap:6px; padding:8px 16px; border-radius:10px; border:1.5px solid #e2e8f0; background:white; font-size:13px; font-weight:600; cursor:pointer; transition:all .2s; color:#374151; }
    .btn-outline:hover { border-color:#0ea5e9; color:#0ea5e9; }
    .btn { border-radius:10px !important; font-weight:600 !important; font-size:13px !important; }

    /* ── MODALS ── */
    .modal-content { border:none !important; border-radius:16px !important; box-shadow:0 20px 60px rgba(0,0,0,.15) !important; }
    .modal-header { border-bottom:1px solid #f1f5f9 !important; padding:18px 22px !important; }
    .modal-body   { padding:22px !important; }
    .modal-footer { border-top:1px solid #f1f5f9 !important; padding:14px 22px !important; }

    /* ── TABS ── */
    .tab-btn {
      padding: 8px 18px; border-radius: 10px; border: none; background: transparent;
      font-size: 13px; font-weight: 600; color: #64748b; cursor: pointer; transition: all .2s;
    }
    .tab-btn.active { background: #0ea5e9; color: #fff; }
    .tab-content { display: none; }
    .tab-content.active { display: block; }

    /* ── ALERTS ── */
    .alert-rupture { 
      background:#fef2f2; border:1px solid #fecaca; border-radius:10px;
      padding:10px 14px; font-size:12px; color:#991b1b; margin-bottom:8px;
    }
    .alert-expire {
      background:#fffbeb; border:1px solid #fde68a; border-radius:10px;
      padding:10px 14px; font-size:12px; color:#92400e; margin-bottom:8px;
    }

    /* ── RESPONSIVE ── */
    @media (max-width:992px) {
      .sg-sidebar { transform: translateX(-260px); }
      .sg-sidebar.open { transform: translateX(0); }
      .sg-main { margin-left: 0; }
    }

    /* ── OFFLINE BANNER ── */
    #offline-banner {
      display:none; position:fixed; top:0; left:0; right:0;
      background:#ef4444; color:white; padding:10px; z-index:9999;
      text-align:center; font-weight:700; font-size:13px;
    }

    /* ── TOAST ── */
    .sg-toast-container { position:fixed; bottom:20px; right:20px; z-index:9999; display:flex; flex-direction:column; gap:8px; }
    .sg-toast {
      background:#1e293b; color:white; padding:12px 18px; border-radius:12px;
      font-size:13px; font-weight:500; box-shadow:0 8px 24px rgba(0,0,0,.2);
      display:flex; align-items:center; gap:10px; min-width:260px; max-width:360px;
      animation: slideIn .3s ease;
    }
    .sg-toast.success { border-left:4px solid #22c55e; }
    .sg-toast.error   { border-left:4px solid #ef4444; }
    .sg-toast.warning { border-left:4px solid #f59e0b; }
    @keyframes slideIn { from{opacity:0;transform:translateX(30px)} to{opacity:1;transform:translateX(0)} }

    /* ── MODAL (compat) ── */
    .modal-overlay { display:none; position:fixed; inset:0; background:rgba(0,0,0,.5); z-index:1055; align-items:center; justify-content:center; padding:16px; }
    .modal-overlay.open { display:flex; }
    .modal-overlay .modal { background:#fff; border-radius:16px; overflow:hidden; max-height:90vh; display:flex; flex-direction:column; box-shadow:0 20px 60px rgba(0,0,0,.25); width:min(600px,95vw); }
    .modal-overlay .modal.modal-lg { width:min(720px,95vw); }
    .modal-overlay .modal.modal-sm { width:min(440px,95vw); }
    .modal-overlay .modal-header { padding:18px 22px; border-bottom:1px solid #f1f5f9; display:flex; align-items:center; justify-content:space-between; flex-shrink:0; }
    .modal-overlay .modal-body { padding:22px; overflow-y:auto; flex:1; }
    .modal-overlay .modal-footer { padding:14px 22px; border-top:1px solid #f1f5f9; display:flex; justify-content:flex-end; gap:10px; flex-shrink:0; }
  </style>
</head>
<body>

<div id="offline-banner"><i class="bi bi-wifi-off me-2"></i>HORS-LIGNE — Vos modifications pourraient ne pas être sauvegardées.</div>

<!-- ── SIDEBAR ── -->
<aside class="sg-sidebar" id="sg-sidebar">
  <div class="sg-sidebar-logo justify-content-center">
    <img src="/supert/assets/logo.png" alt="SuperGest" style="max-height: 45px;">
  </div>

  <div class="sg-user-card">
    <div class="sg-avatar"><?= $initials ?></div>
    <div>
      <div class="sg-user-name"><?= htmlspecialchars($user['nom']) ?></div>
      <div class="sg-user-role"><?= $roleLabel ?></div>
    </div>
  </div>

  <nav class="sg-nav">
    <div class="sg-nav-label">Principal</div>
    <?= navItem(BASE_URL.'/modules/dashboard.php', 'bi-speedometer2', 'Tableau de bord', $curPage==='dashboard.php') ?>

    <?php if (canAccess('caissier')): ?>
    <div class="sg-nav-label">Ventes</div>
    <?= navItem(BASE_URL.'/modules/vente.php', 'bi-cart3', 'Point de Vente', $curPage==='vente.php') ?>
    <?= navItem(BASE_URL.'/modules/fermeture.php', 'bi-lock', 'Clôture de Caisse', $curPage==='fermeture.php') ?>
    <?php endif; ?>

    <?php if (canAccess('gestionnaire')): ?>
    <div class="sg-nav-label">Inventaire</div>
    <?= navItem(BASE_URL.'/modules/stocks.php', 'bi-box-seam', 'Stocks & Produits', $curPage==='stocks.php') ?>
    <?= navItem(BASE_URL.'/modules/fournisseurs.php', 'bi-truck', 'Fournisseurs', $curPage==='fournisseurs.php') ?>
    <?= navItem(BASE_URL.'/modules/commandes.php', 'bi-clipboard-check', 'Commandes', $curPage==='commandes.php') ?>
    <?= navItem(BASE_URL.'/modules/cartes_cadeaux.php', 'bi-gift', 'Cartes Cadeaux', $curPage==='cartes_cadeaux.php') ?>

    <div class="sg-nav-label">CRM</div>
    <?= navItem(BASE_URL.'/modules/clients.php', 'bi-people', 'Clients', $curPage==='clients.php') ?>
    <?php endif; ?>

    <?php if (canAccess('directeur')): ?>
    <div class="sg-nav-label">Direction</div>
    <?= navItem(BASE_URL.'/modules/rapports.php', 'bi-bar-chart-line', 'Rapports & Stats', $curPage==='rapports.php') ?>
    <?= navItem(BASE_URL.'/modules/utilisateurs.php', 'bi-person-gear', 'Utilisateurs', $curPage==='utilisateurs.php') ?>
    <?php endif; ?>
  </nav>

  <div class="sg-sidebar-footer">
    <a href="<?= BASE_URL ?>/logout.php" class="sg-logout">
      <i class="bi bi-box-arrow-left"></i> Déconnexion
    </a>
  </div>
</aside>

<!-- ── MAIN ── -->
<div class="sg-main" id="sg-main">

  <!-- TOPBAR -->
  <div class="sg-topbar">
    <div class="d-flex align-items-center gap-3">
      <button class="btn btn-sm btn-light d-lg-none" onclick="toggleSidebar()"><i class="bi bi-list fs-5"></i></button>
      <div>
        <div class="sg-breadcrumb">Accueil / <span><?= htmlspecialchars($pageTitle) ?></span></div>
      </div>
    </div>
    <div class="d-flex align-items-center gap-3">
      <span class="text-muted" style="font-size:12px;"><i class="bi bi-calendar3 me-1"></i><?= date('d/m/Y') ?></span>
      <span class="badge bg-light text-dark border" style="font-size:11px;"><?= $roleLabel ?></span>
      <a href="<?= BASE_URL ?>/logout.php" class="btn btn-sm btn-outline-danger"><i class="bi bi-power"></i></a>
    </div>
  </div>

  <!-- CONTENT -->
  <div class="sg-content">
