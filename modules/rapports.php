<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin(); 
canAccess('directeur') or die('Accès refusé');
require_once __DIR__ . '/../includes/db.php';
$pdo = getDB();

$periode = $_GET['periode'] ?? 'mois';
$dateFrom = match($periode) {
    'semaine'   => "NOW() - INTERVAL '7 days'",
    'mois'      => "DATE_TRUNC('month', NOW())",
    'trimestre' => "NOW() - INTERVAL '3 months'",
    'annee'     => "DATE_TRUNC('year', NOW())",
    default     => "DATE_TRUNC('month', NOW())"
};

// KPIs
$ca       = (float)$pdo->query("SELECT COALESCE(SUM(total),0) FROM Vente WHERE date_vente >= $dateFrom")->fetchColumn();
$tickets  = (int)$pdo->query("SELECT COUNT(*) FROM Vente WHERE date_vente >= $dateFrom")->fetchColumn();
$panier   = $tickets > 0 ? $ca/$tickets : 0;
$nb_clients = (int)$pdo->query("SELECT COUNT(*) FROM Client")->fetchColumn();

// Ventes par jour pour le graphique
$ventes_jours = $pdo->query("
  SELECT TO_CHAR(date_vente,'DD/MM') as jour, SUM(total) as total
  FROM Vente WHERE date_vente >= $dateFrom
  GROUP BY TO_CHAR(date_vente,'DD/MM'), DATE_TRUNC('day', date_vente)
  ORDER BY DATE_TRUNC('day', date_vente)
")->fetchAll();

// Top produits
$top_prods = $pdo->query("
  SELECT p.nom, SUM(dv.quantite) as qte, SUM(dv.quantite*dv.prix_unitaire) as ca
  FROM Detail_Vente dv
  JOIN Produit p ON p.id_produit=dv.id_produit
  JOIN Vente v ON v.id_vente=dv.id_vente
  WHERE v.date_vente >= $dateFrom
  GROUP BY p.nom ORDER BY ca DESC LIMIT 8
")->fetchAll();

// Paiements
$paiements = $pdo->query("
  SELECT type_paiement, SUM(montant) as total
  FROM Paiement pa JOIN Vente v ON v.id_vente=pa.id_vente
  WHERE v.date_vente >= $dateFrom
  GROUP BY type_paiement ORDER BY total DESC
")->fetchAll();

// Marges
$marges = $pdo->query("
  SELECT p.nom,
    SUM(dv.quantite*dv.prix_unitaire) as ca_vente,
    SUM(dv.quantite*p.prix_achat) as ca_achat,
    SUM(dv.quantite*(dv.prix_unitaire-p.prix_achat)) as marge
  FROM Detail_Vente dv
  JOIN Produit p ON p.id_produit=dv.id_produit
  JOIN Vente v ON v.id_vente=dv.id_vente
  WHERE v.date_vente >= $dateFrom
  GROUP BY p.nom ORDER BY marge DESC LIMIT 8
")->fetchAll();

$pageTitle = 'Rapports & Statistiques';
$pageIcon  = '';

ob_start();
?>

<div class="page-content">

  <div class="page-header">
    <div class="page-header-left">
      <h1 class="page-header-title">Rapports de Performance</h1>
      <p class="page-header-sub">Analyse détaillée de votre activité, rentabilité et tendances.</p>
    </div>
    <div class="page-header-actions">
        <div class="d-flex gap-2 flex-wrap">
          <?php foreach(['semaine'=>'7 jours','mois'=>'Mois','trimestre'=>'Trimestre','annee'=>'Année'] as $k=>$v): ?>
          <a href="?periode=<?=$k?>" class="btn btn-sm <?=$periode==$k?'btn-primary':'btn-outline-secondary'?>"><?=$v?></a>
          <?php endforeach; ?>
        </div>
    </div>
  </div>

  <!-- KPIs -->
  <div class="stats-grid mb-4">
    <div class="stat-card">
      <div class="stat-icon blue"><i class="bi bi-cash-stack"></i></div>
      <div class="stat-data">
        <div class="stat-label">Chiffre d'Affaires</div>
        <div class="stat-value"><?= number_format($ca,0,',',' ') ?> F</div>
        <div class="stat-label" style="font-size: 10px; opacity: 0.6;">Sur la période sélectionnée</div>
      </div>
    </div>
    <div class="stat-card">
      <div class="stat-icon purple"><i class="bi bi-receipt-cutoff"></i></div>
      <div class="stat-data">
        <div class="stat-label">Volume de Tickets</div>
        <div class="stat-value"><?= $tickets ?></div>
        <div class="stat-label" style="font-size: 10px; opacity: 0.6;">Transactions totales</div>
      </div>
    </div>
    <div class="stat-card">
      <div class="stat-icon green"><i class="bi bi-cart-check"></i></div>
      <div class="stat-data">
        <div class="stat-label">Panier Moyen</div>
        <div class="stat-value"><?= number_format($panier,0,',',' ') ?> F</div>
        <div class="stat-label" style="font-size: 10px; opacity: 0.6;">Dépense moyenne / client</div>
      </div>
    </div>
    <div class="stat-card">
      <div class="stat-icon yellow"><i class="bi bi-people-fill"></i></div>
      <div class="stat-data">
        <div class="stat-label">Base Clients</div>
        <div class="stat-value"><?= $nb_clients ?></div>
        <div class="stat-label" style="font-size: 10px; opacity: 0.6;">Inscrits au programme</div>
      </div>
    </div>
  </div>

  <div class="row g-4 mb-4">
    <div class="col-md-8">
      <div class="card h-100">
        <div class="card-header"><span class="card-title"> Évolution de l'Activité</span></div>
        <div class="card-body">
            <div style="height: 300px; position: relative;">
                <canvas id="chart-activity"></canvas>
            </div>
        </div>
      </div>
    </div>
    <div class="col-md-4">
      <div class="card h-100">
        <div class="card-header"><span class="card-title"> Répartition Paiements</span></div>
        <div class="card-body d-flex align-items-center">
            <canvas id="chart-pay-mix"></canvas>
        </div>
      </div>
    </div>
  </div>

  <div class="row g-4">
    <div class="col-md-6">
        <div class="card h-100">
          <div class="card-header">
            <span class="card-title">🏆 Top Produits (CA)</span>
            <span class="badge badge-green">Performance</span>
          </div>
          <div class="table-wrap">
            <table>
              <thead><tr><th>Produit</th><th style="text-align:center;">Qté</th><th style="text-align:right;">Chiffre</th></tr></thead>
              <tbody>
                <?php foreach($top_prods as $p): ?>
                <tr>
                    <td><div style="font-weight:700; color:var(--text);"><?= htmlspecialchars($p['nom']) ?></div></td>
                    <td style="text-align:center;"><span class="badge badge-blue"><?= $p['qte'] ?></span></td>
                    <td style="text-align:right;"><strong style="color:var(--accent);"><?= number_format($p['ca'],0,',',' ') ?> F</strong></td>
                </tr>
                <?php endforeach; ?>
                <?php if(empty($top_prods)): ?><tr><td colspan="3" style="text-align:center; padding:30px; color:var(--muted);">Aucune donnée disponible</td></tr><?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card h-100">
          <div class="card-header">
            <span class="card-title">💰 Analyse des Marges</span>
            <span class="badge badge-purple">Rentabilité</span>
          </div>
          <div class="table-wrap">
            <table>
              <thead><tr><th>Produit</th><th style="text-align:right;">Marge Brute</th><th style="text-align:right;">%</th></tr></thead>
              <tbody>
                <?php foreach($marges as $m): 
                    $pct = $m['ca_vente'] > 0 ? round($m['marge']/$m['ca_vente']*100,1) : 0;
                    $sc = $pct > 25 ? 'green' : ($pct > 10 ? 'yellow' : 'red');
                ?>
                <tr>
                    <td><div style="font-weight:700; color:var(--text);"><?= htmlspecialchars($m['nom']) ?></div></td>
                    <td style="text-align:right;"><strong><?= number_format($m['marge'],0,',',' ') ?> F</strong></td>
                    <td style="text-align:right;"><span class="badge badge-<?=$sc?>"><?= $pct ?>%</span></td>
                </tr>
                <?php endforeach; ?>
                <?php if(empty($marges)): ?><tr><td colspan="3" style="text-align:center; padding:30px; color:var(--muted);">Aucune donnée disponible</td></tr><?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>
    </div>
  </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
Chart.defaults.color = '#64748b';
Chart.defaults.font.family = "'Outfit', sans-serif";

document.addEventListener('DOMContentLoaded', () => {
    // Chart Activité
    const ctxAct = document.getElementById('chart-activity').getContext('2d');
    new Chart(ctxAct, {
        type: 'line',
        data: {
            labels: <?= json_encode(array_column($ventes_jours, 'jour')) ?>,
            datasets: [{
                label: "Chiffre d'Affaires (F)",
                data: <?= json_encode(array_column($ventes_jours, 'total')) ?>,
                borderColor: '#4361ee',
                backgroundColor: 'rgba(67, 97, 238, 0.1)',
                fill: true,
                tension: 0.4,
                borderWidth: 3,
                pointRadius: 4,
                pointBackgroundColor: '#4361ee'
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
                y: { beginAtZero: true, grid: { color: '#f1f5f9' }, ticks: { callback: v => v >= 1000 ? v/1000 + 'k' : v } },
                x: { grid: { display: false } }
            }
        }
    });

    // Chart Paiements
    const ctxPay = document.getElementById('chart-pay-mix').getContext('2d');
    new Chart(ctxPay, {
        type: 'doughnut',
        data: {
            labels: <?= json_encode(array_column($paiements, 'type_paiement')) ?>,
            datasets: [{
                data: <?= json_encode(array_column($paiements, 'total')) ?>,
                backgroundColor: ['#4361ee', '#7209b7', '#06d6a0', '#ef476f', '#ffd166'],
                borderWidth: 0
            }]
        },
        options: {
            responsive: true,
            cutout: '75%',
            plugins: {
                legend: { position: 'bottom', labels: { boxWidth: 10, padding: 15, usePointStyle: true } }
            }
        }
    });
});
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../includes/layout.php';
?>
