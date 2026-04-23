<?php
// ============================================================
// SuperGest — Tableau de Bord SIMPLIFIÉ
// Vue d'ensemble claire pour les directeurs
// ============================================================

require_once __DIR__ . '/../includes/auth.php';
requireLogin();
require_once __DIR__ . '/../includes/db.php';

$pdo = getDB();

// KPIs du jour
$ca_today = (float) $pdo->query("SELECT COALESCE(SUM(total),0) FROM Vente WHERE DATE(date_vente) = CURRENT_DATE")->fetchColumn();
$tickets_today = (int) $pdo->query("SELECT COUNT(*) FROM Vente WHERE DATE(date_vente) = CURRENT_DATE")->fetchColumn();
$panier_moyen = $tickets_today > 0 ? round($ca_today / $tickets_today) : 0;
$ruptures = (int) $pdo->query("SELECT COUNT(*) FROM Stock WHERE quantite = 0")->fetchColumn();
$stock_faible = (int) $pdo->query("SELECT COUNT(*) FROM Stock s JOIN Produit p ON p.id_produit=s.id_produit WHERE s.quantite > 0 AND s.quantite <= p.stock_min")->fetchColumn();
$ca_mois = (float) $pdo->query("SELECT COALESCE(SUM(total),0) FROM Vente WHERE DATE_TRUNC('month',date_vente)=DATE_TRUNC('month',NOW())")->fetchColumn();

// Top produits
$top_produits = $pdo->query("
    SELECT p.nom, SUM(dv.quantite) as qte, SUM(dv.quantite * dv.prix_unitaire) as ca
    FROM Detail_Vente dv
    JOIN Produit p ON p.id_produit = dv.id_produit
    JOIN Vente v ON v.id_vente = dv.id_vente
    WHERE v.date_vente >= DATE_TRUNC('month', NOW())
    GROUP BY p.nom ORDER BY ca DESC LIMIT 5
")->fetchAll();

// Dernières ventes
$last_ventes = $pdo->query("
    SELECT v.id_vente, TO_CHAR(v.date_vente, 'DD/MM HH24:MI') as date_fmt,
           v.total, u.nom as caissier,
           COALESCE(c.nom || ' ' || COALESCE(c.prenom,''), 'Client libre') as client
    FROM Vente v
    JOIN Utilisateur u ON u.id_user = v.id_user
    LEFT JOIN Client c ON c.id_client = v.id_client
    ORDER BY v.date_vente DESC LIMIT 5
")->fetchAll();

$pageTitle = 'Tableau de bord';
$pageIcon = '';

ob_start();
?>



  <style>
    .dashboard-container { max-width: 1400px; margin: 0 auto; }
    .greeting { margin-bottom: 32px; }
    .greeting h1 { font-size: 28px; font-weight: 800; color: #1e293b; letter-spacing: -0.5px; }
    .greeting h1 span { color: #59afb3; }
    .greeting p { color: #64748b; font-size: 15px; margin-top: 4px; }
    .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap: 20px; margin-bottom: 32px; }
    .two-columns { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 32px; }
    @media(max-width:768px){.two-columns{grid-template-columns:1fr;}}
    .product-row { display:flex; align-items:center; justify-content:space-between; padding:11px 14px; background:#fff; border:1px solid #e8eff0; border-radius:10px; margin-bottom:8px; transition:all 0.2s; }
    .product-row:hover { border-color:#59afb3; transform:translateX(4px); }
    .quick-actions { display:grid; grid-template-columns:repeat(auto-fit,minmax(190px,1fr)); gap:14px; margin-top:32px; }
    .action-card { background:#fff; padding:18px; border-radius:14px; display:flex; align-items:center; gap:14px; border:1px solid #e8eff0; transition:all 0.3s; text-decoration:none; }
    .action-card:hover { transform:translateY(-3px); box-shadow:0 12px 28px rgba(89,175,179,0.12); border-color:#59afb3; }
    .action-icon { width:42px; height:42px; border-radius:10px; display:flex; align-items:center; justify-content:center; font-size:18px; }
    .stat-card { background:#fff; border:1px solid #e8eff0; border-radius:14px; padding:20px; display:flex; align-items:center; gap:16px; box-shadow:0 2px 8px rgba(0,0,0,0.04); transition:all 0.2s; }
    .stat-card:hover { transform:translateY(-2px); box-shadow:0 8px 20px rgba(89,175,179,0.12); border-color:#59afb3; }
    .stat-icon { width:50px; height:50px; border-radius:12px; display:flex; align-items:center; justify-content:center; font-size:22px; flex-shrink:0; }
    .stat-icon.blue   { background:rgba(89,175,179,0.12); color:#59afb3; }
    .stat-icon.green  { background:rgba(22,163,74,0.1);   color:#16a34a; }
    .stat-icon.purple { background:rgba(124,58,237,0.1);  color:#7c3aed; }
    .stat-icon.indigo { background:rgba(79,70,229,0.1);   color:#4f46e5; }
    .stat-icon.red    { background:rgba(220,38,38,0.1);   color:#dc2626; }
    .stat-data { display:flex; flex-direction:column; }
    .stat-label { font-size:11px; font-weight:600; color:#64748b; text-transform:uppercase; letter-spacing:0.5px; }
    .stat-value { font-size:24px; font-weight:800; color:#1e293b; margin:2px 0; }
    .card { background:#fff; border:1px solid #e8eff0; border-radius:14px; box-shadow:0 2px 8px rgba(0,0,0,0.04); margin-bottom:20px; overflow:hidden; }
    .card-header { padding:16px 20px; border-bottom:1px solid #e8eff0; display:flex; align-items:center; justify-content:space-between; background:rgba(248,252,252,0.8); }
    .card-title { font-size:14px; font-weight:700; color:#1e293b; }
    .card-body { padding:20px; }
    .badge-blue { background:rgba(89,175,179,0.12); color:#3b7476; padding:3px 9px; border-radius:99px; font-size:11px; font-weight:700; }
  </style>

  <div class="dashboard-container">
    <div class="greeting">
      <h1>Bienvenue, <span><?= htmlspecialchars($_SESSION['nom'] ?? 'Utilisateur') ?></span></h1>
      <p>Tableau de bord — Vue consolidée des indicateurs du jour.</p>
    </div>

    <!-- KPIs Premium -->
    <div class="stats-grid">
      <div class="stat-card">
        <div class="stat-icon blue"><i class="bi bi-cash-stack"></i></div>
        <div class="stat-data">
           <div class="stat-label">Ventes du jour</div>
           <div class="stat-value"><?= number_format($ca_today, 0, ',', ' ') ?> F</div>
        </div>
      </div>
      <div class="stat-card">
        <div class="stat-icon purple"><i class="bi bi-ticket-perforated"></i></div>
        <div class="stat-data">
           <div class="stat-label">Fréquentation</div>
           <div class="stat-value"><?= $tickets_today ?> <small style="font-size:12px; font-weight:400; opacity:0.6;">tickets</small></div>
        </div>
      </div>
      <div class="stat-card">
        <div class="stat-icon indigo"><i class="bi bi-cart-check"></i></div>
        <div class="stat-data">
           <div class="stat-label">Panier Moyen</div>
           <div class="stat-value"><?= number_format($panier_moyen, 0, ',', ' ') ?> F</div>
        </div>
      </div>
      <div class="stat-card">
        <div class="stat-icon <?= ($ruptures > 0) ? 'red' : 'green' ?>"><i class="bi bi-exclamation-octagon"></i></div>
        <div class="stat-data">
           <div class="stat-label">Alertes Stock</div>
           <div class="stat-value"><?= $ruptures + $stock_faible ?></div>
        </div>
      </div>
    </div>

    <div class="two-columns">
      <!-- Top Ventes -->
      <div class="card">
        <div class="card-header"><h3 class="card-title">🏆 Top Produits (Ce mois)</h3></div>
        <div class="card-body">
          <?php if (empty($top_produits)): ?>
            <p style="text-align:center; padding:40px; color:var(--muted);">Pas encore de statistiques</p>
          <?php else: ?>
            <?php foreach ($top_produits as $p): ?>
              <div class="product-row">
                <span style="font-weight:700; color:var(--text);"><?= htmlspecialchars($p['nom']) ?></span>
                <span class="badge badge-blue"><?= $p['qte'] ?> vendus</span>
              </div>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </div>

      <!-- Flux Transactions -->
      <div class="card">
        <div class="card-header"><h3 class="card-title">🕐 Flux de caisse récent</h3></div>
        <div class="card-body">
          <?php foreach ($last_ventes as $v): ?>
            <div style="display:flex; justify-content:space-between; align-items:center; padding:12px 0; border-bottom:1px solid var(--border);">
               <div>
                 <div style="font-weight:800; font-size:14px; color:var(--accent);">#<?= $v['id_vente'] ?></div>
                 <div style="font-size:11px; color:var(--muted);"><?= $v['date_fmt'] ?> • <?= htmlspecialchars($v['caissier']) ?></div>
               </div>
               <div style="font-weight:900;"><?= number_format($v['total'], 0, ',', ' ') ?> F</div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>

    <!-- Actions Rapides -->
    <h3 style="font-size:18px; font-weight:800; margin-bottom:20px;">Raccourcis Opérationnels</h3>
    <div class="quick-actions">
       <a href="vente.php" class="action-card" style="text-decoration:none;">
          <div class="action-icon" style="background:var(--accent-lt); color:var(--accent);"><i class="bi bi-cart-plus"></i></div>
          <div style="color:var(--text); font-weight:700;">Nouvelle Vente</div>
       </a>
       <a href="stocks.php" class="action-card" style="text-decoration:none;">
          <div class="action-icon" style="background:#fef3c7; color:#d97706;"><i class="bi bi-box-seam"></i></div>
          <div style="color:var(--text); font-weight:700;">Stocks / Inventaire</div>
       </a>
       <a href="clients.php" class="action-card" style="text-decoration:none;">
          <div class="action-icon" style="background:#e0f2fe; color:#0284c7;"><i class="bi bi-people"></i></div>
          <div style="color:var(--text); font-weight:700;">Base Clients</div>
       </a>
       <?php if (canAccess('directeur')): ?>
       <a href="rapports.php" class="action-card" style="text-decoration:none;">
          <div class="action-icon" style="background:#f0fdf4; color:#16a34a;"><i class="bi bi-file-earmark-bar-graph"></i></div>
          <div style="color:var(--text); font-weight:700;">Rapports Avancés</div>
       </a>
       <?php endif; ?>
    </div>
  </div>

      </div>
  </div><!-- /dashboard-container -->

  <script>
    // Rafraîchissement automatique toutes les 30 secondes
    setTimeout(() => location.reload(), 30000);
  </script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../includes/layout.php';
?>