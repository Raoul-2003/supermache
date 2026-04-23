<?php
require_once __DIR__ . '/includes/auth.php';
if (isset($_SESSION['user_id'])) {
    header('Location: ' . BASE_URL . '/modules/dashboard.php');
    exit;
}
$stats = ['produits' => '—', 'ventes' => '—', 'clients' => '—'];
try {
    require_once __DIR__ . '/includes/db.php';
    $pdo = getDB();
    $stats['produits'] = number_format($pdo->query("SELECT COUNT(*) FROM Produit")->fetchColumn(), 0, ',', ' ');
    $stats['clients']  = number_format($pdo->query("SELECT COUNT(*) FROM Client")->fetchColumn(), 0, ',', ' ');
    $stats['ventes']   = number_format($pdo->query("SELECT COUNT(*) FROM Vente")->fetchColumn(), 0, ',', ' ');
} catch (Exception $e) {}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>SuperGest — Système de Gestion de Supermarché</title>
  <meta name="description" content="SuperGest : la plateforme complète pour gérer ventes, stocks, fournisseurs et fidélité client.">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
  <style>
    *{box-sizing:border-box;margin:0;padding:0;}
    html{scroll-behavior:smooth;}
    body{
      font-family:'Inter',sans-serif;
      background:url('<?= BASE_URL ?>/assets/hero.jpg') center/cover no-repeat fixed;
      min-height:100vh; color:#fff; overflow-x:hidden;
    }
    body::before{
      content:'';position:fixed;inset:0;
      background:rgba(0,0,0,.58);
      pointer-events:none;z-index:0;
    }
    *{position:relative;z-index:1;}

    /* ── NAV ── */
    .topnav{
      position:fixed;top:0;left:0;right:0;z-index:100;
      display:flex;align-items:center;justify-content:space-between;
      padding:0 48px;height:66px;
      background:rgba(0,0,0,.35);
      backdrop-filter:blur(14px);
      border-bottom:1px solid rgba(255,255,255,.1);
    }
    .nav-brand{display:flex;align-items:center;gap:12px;}
    .nav-brand-icon{
      width:40px;height:40px;border-radius:10px;
      background:linear-gradient(135deg,#e05e1e,#c94e14);
      display:flex;align-items:center;justify-content:center;
      box-shadow:0 4px 14px rgba(224,94,30,.45);
    }
    .nav-brand-icon i{color:#fff;font-size:18px;}
    .nav-brand-name{font-size:1.25rem;font-weight:800;color:#fff;letter-spacing:-.3px;}
    .nav-brand-name span{color:#fb923c;}
    .nav-links{display:flex;align-items:center;gap:6px;}
    .nav-lnk{
      padding:7px 16px;border-radius:8px;color:rgba(255,255,255,.7);
      font-size:13px;font-weight:600;text-decoration:none;transition:all .2s;
    }
    .nav-lnk:hover{background:rgba(255,255,255,.12);color:#fff;}
    .btn-nav-cnx{
      padding:9px 22px;border-radius:8px;
      background:linear-gradient(135deg,#e05e1e,#c94e14);
      color:#fff;font-size:13px;font-weight:700;text-decoration:none;
      box-shadow:0 4px 14px rgba(224,94,30,.4);transition:all .2s;
    }
    .btn-nav-cnx:hover{transform:translateY(-1px);box-shadow:0 8px 20px rgba(224,94,30,.5);color:#fff;}

    /* ── HERO ── */
    .hero-sec{
      min-height:100vh;display:flex;flex-direction:column;
      justify-content:center;padding:100px 64px 80px;
    }
    .hero-badge{
      display:inline-flex;align-items:center;gap:8px;
      background:rgba(224,94,30,.2);border:1px solid rgba(224,94,30,.4);
      color:#fb923c;padding:6px 16px;border-radius:99px;
      font-size:11px;font-weight:700;letter-spacing:1px;text-transform:uppercase;
      margin-bottom:22px;width:fit-content;
    }
    .hero-sec h1{
      font-size:clamp(2.5rem,5.5vw,4.5rem);font-weight:900;color:#fff;
      line-height:1.1;margin-bottom:20px;max-width:700px;
    }
    .hero-sec h1 span{color:#fb923c;}
    .hero-sec p{
      font-size:1.05rem;color:rgba(255,255,255,.6);
      max-width:520px;line-height:1.8;margin-bottom:40px;
    }
    .hero-btns{display:flex;gap:14px;flex-wrap:wrap;margin-bottom:64px;}
    .btn-hero-main{
      display:inline-flex;align-items:center;gap:10px;
      background:linear-gradient(135deg,#e05e1e,#c94e14);
      color:#fff;padding:14px 32px;border-radius:10px;
      font-weight:800;font-size:14px;text-decoration:none;
      box-shadow:0 8px 24px rgba(224,94,30,.45);transition:all .25s;
    }
    .btn-hero-main:hover{transform:translateY(-2px);box-shadow:0 12px 32px rgba(224,94,30,.55);color:#fff;}
    .btn-hero-sec{
      display:inline-flex;align-items:center;gap:10px;
      background:rgba(255,255,255,.1);border:1.5px solid rgba(255,255,255,.25);
      color:#fff;padding:14px 28px;border-radius:10px;
      font-weight:600;font-size:14px;text-decoration:none;
      backdrop-filter:blur(6px);transition:all .25s;
    }
    .btn-hero-sec:hover{background:rgba(255,255,255,.18);color:#fff;}

    /* Stats row */
    .stats-row{display:flex;gap:2px;flex-wrap:wrap;}
    .stat-box{
      background:rgba(0,0,0,.4);backdrop-filter:blur(12px);
      border:1px solid rgba(255,255,255,.12);
      padding:20px 36px;border-radius:12px;text-align:center;
      flex:1;min-width:140px;
    }
    .stat-box:first-child{border-radius:12px 0 0 12px;}
    .stat-box:last-child{border-radius:0 12px 12px 0;}
    .stat-box .n{font-size:2rem;font-weight:900;color:#fb923c;}
    .stat-box .l{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:1px;color:rgba(255,255,255,.45);margin-top:4px;}

    /* ── FEATURES SECTION ── */
    .feat-sec{padding:80px 64px;}
    .sec-title{text-align:center;margin-bottom:52px;}
    .sec-title h2{font-size:2.1rem;font-weight:800;color:#fff;margin-bottom:10px;}
    .sec-title h2 span{color:#fb923c;}
    .sec-title p{color:rgba(255,255,255,.5);font-size:15px;}

    .feat-card{
      background:rgba(0,0,0,.4);backdrop-filter:blur(14px);
      border:1px solid rgba(255,255,255,.1);border-radius:16px;
      padding:28px;height:100%;transition:all .3s;
    }
    .feat-card:hover{background:rgba(0,0,0,.55);border-color:rgba(224,94,30,.4);transform:translateY(-5px);}
    .feat-icon{
      width:52px;height:52px;border-radius:12px;
      background:rgba(224,94,30,.18);border:1px solid rgba(224,94,30,.3);
      display:flex;align-items:center;justify-content:center;
      font-size:1.5rem;color:#fb923c;margin-bottom:18px;
    }
    .feat-card h3{font-size:1rem;font-weight:700;color:#fff;margin-bottom:10px;}
    .feat-card p{font-size:.875rem;color:rgba(255,255,255,.5);line-height:1.7;margin:0;}

    /* ── ROLES ── */
    .roles-sec{padding:60px 64px;display:flex;gap:20px;flex-wrap:wrap;}
    .role-card{
      flex:1;min-width:200px;
      background:rgba(0,0,0,.38);backdrop-filter:blur(12px);
      border:1px solid rgba(255,255,255,.1);border-radius:14px;
      padding:24px;transition:all .2s;
    }
    .role-card:hover{border-color:rgba(224,94,30,.4);transform:translateY(-3px);}
    .role-icon{font-size:1.8rem;margin-bottom:12px;}
    .role-card h4{font-size:.95rem;font-weight:700;color:#fff;margin-bottom:8px;}
    .role-card ul{padding-left:16px;color:rgba(255,255,255,.45);font-size:12px;line-height:1.9;margin:0;}
    .role-color{display:block;width:32px;height:3px;border-radius:2px;margin-bottom:14px;}

    /* ── CTA ── */
    .cta-sec{
      margin:0 64px 64px;
      background:rgba(224,94,30,.15);backdrop-filter:blur(14px);
      border:1px solid rgba(224,94,30,.25);border-radius:20px;
      padding:56px 48px;text-align:center;
    }
    .cta-sec h2{font-size:1.9rem;font-weight:800;color:#fff;margin-bottom:12px;}
    .cta-sec p{color:rgba(255,255,255,.55);font-size:15px;margin-bottom:32px;max-width:480px;margin-left:auto;margin-right:auto;}

    /* ── FOOTER ── */
    .foot{
      background:rgba(0,0,0,.45);backdrop-filter:blur(10px);
      border-top:1px solid rgba(255,255,255,.08);
      padding:24px 64px;display:flex;align-items:center;justify-content:space-between;
      font-size:12px;color:rgba(255,255,255,.35);flex-wrap:wrap;gap:12px;
    }
    .foot a{color:rgba(255,255,255,.5);text-decoration:none;}
    .foot a:hover{color:#fff;}

    @media(max-width:768px){
      .hero-sec,.feat-sec,.roles-sec{padding-left:24px;padding-right:24px;}
      .cta-sec{margin:0 24px 48px;}
      .topnav{padding:0 20px;}
      .stat-box{border-radius:12px!important;}
      .foot{padding:20px 24px;}
      .nav-links .nav-lnk{display:none;}
    }
  </style>
</head>
<body>

<!-- NAV -->
<nav class="topnav">
  <div class="nav-brand">
    <div class="nav-brand-icon"><i class="bi bi-shop"></i></div>
    <div class="nav-brand-name">Super<span>Gest</span></div>
  </div>
  <div class="nav-links">
    <a href="#features" class="nav-lnk">Fonctionnalités</a>
    <a href="#roles" class="nav-lnk">Modules</a>
    <a href="connexion.php" class="btn-nav-cnx ms-2"><i class="bi bi-box-arrow-in-right me-1"></i>Connexion</a>
  </div>
</nav>

<!-- HERO -->
<section class="hero-sec">
  <div class="hero-badge"><i class="bi bi-patch-check-fill"></i> Plateforme professionnelle</div>
  <h1>Pilotez votre supermarché<br>avec <span>précision</span>.</h1>
  <p>SuperGest centralise la gestion de vos ventes, stocks, fournisseurs et clients dans un système fluide et moderne.</p>
  <div class="hero-btns">
    <a href="connexion.php" class="btn-hero-main"><i class="bi bi-box-arrow-in-right"></i>Accéder à l'application</a>
    <a href="#features" class="btn-hero-sec"><i class="bi bi-play-circle"></i>Voir les fonctionnalités</a>
  </div>
  <div class="stats-row">
    <div class="stat-box"><div class="n"><?= $stats['produits'] ?></div><div class="l">Produits</div></div>
    <div class="stat-box"><div class="n"><?= $stats['ventes'] ?></div><div class="l">Ventes</div></div>
    <div class="stat-box"><div class="n"><?= $stats['clients'] ?></div><div class="l">Clients</div></div>
    <div class="stat-box"><div class="n">6</div><div class="l">Modules</div></div>
  </div>
</section>

<!-- FEATURES -->
<section class="feat-sec" id="features">
  <div class="sec-title">
    <h2>Tout ce dont vous <span>avez besoin</span></h2>
    <p>Des outils puissants pour chaque aspect de la gestion quotidienne.</p>
  </div>
  <div class="row g-4">
    <div class="col-md-6 col-lg-4">
      <div class="feat-card">
        <div class="feat-icon"><i class="bi bi-cart-check"></i></div>
        <h3>Point de Vente (POS)</h3>
        <p>Encaissez rapidement avec scan code-barres, grille produits intuitive et multi-modes de paiement (espèces, carte, mobile, cadeaux).</p>
      </div>
    </div>
    <div class="col-md-6 col-lg-4">
      <div class="feat-card">
        <div class="feat-icon"><i class="bi bi-box-seam"></i></div>
        <h3>Gestion des Stocks</h3>
        <p>Suivi en temps réel, alertes rupture, lots avec péremptions et gestion des sorties (casse, vol, don).</p>
      </div>
    </div>
    <div class="col-md-6 col-lg-4">
      <div class="feat-card">
        <div class="feat-icon"><i class="bi bi-truck"></i></div>
        <h3>Fournisseurs & Commandes</h3>
        <p>Bons de commande, suivi livraisons et réception. Stock mis à jour automatiquement à la réception.</p>
      </div>
    </div>
    <div class="col-md-6 col-lg-4">
      <div class="feat-card">
        <div class="feat-icon"><i class="bi bi-people"></i></div>
        <h3>CRM & Fidélité</h3>
        <p>Gestion clients, points fidélité, cartes cadeaux et historique d'achat pour des offres ciblées.</p>
      </div>
    </div>
    <div class="col-md-6 col-lg-4">
      <div class="feat-card">
        <div class="feat-icon"><i class="bi bi-bar-chart-line"></i></div>
        <h3>Rapports & Statistiques</h3>
        <p>CA, marges, produits phares et répartition paiements — filtres semaine, mois, trimestre, année.</p>
      </div>
    </div>
    <div class="col-md-6 col-lg-4">
      <div class="feat-card">
        <div class="feat-icon"><i class="bi bi-shield-lock"></i></div>
        <h3>Gestion des Accès</h3>
        <p>Contrôle par rôle : caissier, gestionnaire, directeur et admin avec permissions granulaires.</p>
      </div>
    </div>
  </div>
</section>

<!-- ROLES -->
<section id="roles">
  <div class="roles-sec">
    <div class="role-card">
      <span class="role-color" style="background:#6366f1;"></span>
      <div class="role-icon" style="color:#a5b4fc;"><i class="bi bi-person-gear"></i></div>
      <h4>Administrateur</h4>
      <ul><li>Configuration système</li><li>Gestion utilisateurs</li><li>Accès complet</li></ul>
    </div>
    <div class="role-card">
      <span class="role-color" style="background:#8b5cf6;"></span>
      <div class="role-icon" style="color:#c4b5fd;"><i class="bi bi-graph-up-arrow"></i></div>
      <h4>Directeur</h4>
      <ul><li>Rapports & analyses</li><li>Vue globale</li><li>Validation opérations</li></ul>
    </div>
    <div class="role-card">
      <span class="role-color" style="background:#f59e0b;"></span>
      <div class="role-icon" style="color:#fcd34d;"><i class="bi bi-boxes"></i></div>
      <h4>Gestionnaire</h4>
      <ul><li>Stocks & lots</li><li>Commandes</li><li>Fournisseurs</li></ul>
    </div>
    <div class="role-card">
      <span class="role-color" style="background:#10b981;"></span>
      <div class="role-icon" style="color:#6ee7b7;"><i class="bi bi-cash-register"></i></div>
      <h4>Caissier</h4>
      <ul><li>Point de vente</li><li>Encaissement</li><li>Clôture de caisse</li></ul>
    </div>
  </div>
</section>

<!-- CTA -->
<div class="cta-sec">
  <h2>Prêt à optimiser votre gestion ?</h2>
  <p>Connectez-vous et accédez à toutes les fonctionnalités de SuperGest dès maintenant.</p>
  <a href="connexion.php" class="btn-hero-main"><i class="bi bi-box-arrow-in-right"></i>Accéder à l'espace de gestion</a>
</div>

<!-- FOOTER -->
<footer class="foot">
  <div>© <?= date('Y') ?> <strong style="color:rgba(255,255,255,.65);">SuperGest</strong> — Tous droits réservés.</div>
  <div><a href="connexion.php">Connexion</a></div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>