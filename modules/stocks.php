<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
canAccess('gestionnaire') or die('Accès refusé');
require_once __DIR__ . '/../includes/db.php';
$pdo = getDB();

// ── AJAX ──────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_SERVER['HTTP_X_REQUESTED_WITH'])) {
    ini_set('display_errors', 0); // Prevent PHP notices from corrupting JSON output
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'add') {
            $tva   = floatval($_POST['tva'] ?? 18);
            $pvht  = floatval($_POST['prix_vente'] ?? 0);
            $pvttc = round($pvht * (1 + $tva / 100));
            $poids = ($_POST['poids'] ?? '') === 'true' ? 'true' : 'false';
            $stmt = $pdo->prepare("
                INSERT INTO Produit (nom, code_barres, prix_achat, prix_vente_ht, prix_vente_ttc, TVA, stock_min, rayon, id_fournisseur, vendu_au_poids)
                VALUES (:nom, :cb, :pa, :pvht, :pvttc, :tva, :smin, :rayon, :idf, :p)
                RETURNING id_produit
            ");
            $stmt->execute([
                ':nom'   => trim($_POST['nom']),
                ':cb'    => trim($_POST['code_barres'] ?? '') ?: null,
                ':pa'    => floatval($_POST['prix_achat'] ?? 0),
                ':pvht'  => $pvht,
                ':pvttc' => $pvttc,
                ':tva'   => $tva,
                ':smin'  => floatval($_POST['stock_min'] ?? 5),
                ':rayon' => trim($_POST['rayon'] ?? '') ?: null,
                ':idf'   => intval($_POST['id_fournisseur'] ?? 0) ?: null,
                ':p'     => ($_POST['poids'] ?? '') === 'true' ? 1 : 0
            ]);
            $id = $stmt->fetchColumn();
            // Entrée stock
            $pdo->prepare("INSERT INTO Stock (id_produit, quantite, emplacement) VALUES (:id, :q, :e)")
                ->execute([':id' => $id, ':q' => floatval($_POST['quantite'] ?? 0), ':e' => trim($_POST['emplacement'] ?? '')]);
            
            // Mouvement initial de stock
            if (floatval($_POST['quantite'] ?? 0) > 0) {
              $qte_initial = floatval($_POST['quantite']);
              $pdo->prepare("
                INSERT INTO Mouvement_Stock(id_produit, type_mouvement, quantite, stock_avant, stock_apres, reference, id_user, created_at)
                VALUES(:p, 'Entrée', :q, 0, :ap, 'Initialisation produit', :u, NOW())
              ")->execute([':p'=>$id, ':q'=>$qte_initial, ':ap'=>intval($qte_initial), ':u'=>$_SESSION['user_id']]);
            }
            echo json_encode(['success' => true, 'message' => 'Produit ajouté !']);
            exit;

        } elseif ($action === 'edit') {
            $tva   = floatval($_POST['tva'] ?? 18);
            $pvht  = floatval($_POST['prix_vente'] ?? 0);
            $pvttc = round($pvht * (1 + $tva / 100));
            $poids = ($_POST['vendu_au_poids'] ?? '') === 'true' ? 'true' : 'false';
            $pdo->prepare("
                UPDATE Produit SET nom=:nom, code_barres=:cb, prix_achat=:pa, 
                    prix_vente_ht=:pvht, prix_vente_ttc=:pvttc, TVA=:tva, stock_min=:smin, rayon=:rayon, id_fournisseur=:idf, vendu_au_poids=:p
                WHERE id_produit=:id
            ")->execute([
                ':nom'   => trim($_POST['nom']),
                ':cb'    => trim($_POST['code_barres'] ?? '') ?: null,
                ':pa'    => floatval($_POST['prix_achat'] ?? 0),
                ':pvht'  => $pvht,
                ':pvttc' => $pvttc,
                ':tva'   => $tva,
                ':smin'  => floatval($_POST['stock_min'] ?? 5),
                ':rayon' => trim($_POST['rayon'] ?? '') ?: null,
                ':idf'   => intval($_POST['id_fournisseur'] ?? 0) ?: null,
                ':p'     => ($_POST['vendu_au_poids'] ?? '') === 'true' ? 1 : 0,
                ':id'    => intval($_POST['id']),
            ]);
            // Upsert stock
            $pdo->prepare("UPDATE Stock SET quantite=:q, emplacement=:e WHERE id_produit=:id")
                ->execute([':q' => floatval($_POST['quantite']), ':e' => trim($_POST['emplacement'] ?? ''), ':id' => intval($_POST['id'])]);
            echo json_encode(['success' => true, 'message' => 'Produit modifié']);
            exit;

        } elseif ($action === 'delete') {
            $pid = intval($_POST['id']);
            $pdo->prepare("DELETE FROM Lot WHERE id_produit=:id")->execute([':id' => $pid]);
            $pdo->prepare("DELETE FROM Stock WHERE id_produit=:id")->execute([':id' => $pid]);
            $pdo->prepare("DELETE FROM Detail_Vente WHERE id_produit=:id")->execute([':id' => $pid]);
            $pdo->prepare("DELETE FROM Produit WHERE id_produit=:id")->execute([':id' => $pid]);
            echo json_encode(['success' => true, 'message' => 'Produit supprimé']);
            exit;

        } elseif ($action === 'ajustement') {
            $pid      = intval($_POST['id_produit']);
            $type_mv  = $_POST['type_mouvement'] ?? 'Inventaire';
            $qte_new  = floatval($_POST['quantite_nouvelle']);
            $motif    = trim($_POST['motif'] ?? '');

            $sa = (float)$pdo->query("SELECT COALESCE(quantite,0) FROM Stock WHERE id_produit=$pid")->fetchColumn();
            $diff = $qte_new - $sa;

            // Upsert Stock
            $st = $pdo->prepare("SELECT 1 FROM Stock WHERE id_produit = :p");
            $st->execute([':p' => $pid]);
            if ($st->fetch()) {
              $pdo->prepare("UPDATE Stock SET quantite=:q WHERE id_produit=:p")->execute([':q'=>$qte_new,':p'=>$pid]);
            } else {
              $pdo->prepare("INSERT INTO Stock (id_produit, quantite) VALUES (:p, :q)")->execute([':p'=>$pid, ':q'=>$qte_new]);
            }
            
            $pdo->prepare("INSERT INTO Mouvement_Stock(id_produit,type_mouvement,quantite,stock_avant,stock_apres,reference,id_user,created_at) 
                           VALUES(:p,:t,:q,:av,:ap,:r,:u, NOW())")
                ->execute([
                    ':p'  => $pid,
                    ':t'  => $type_mv,
                    ':q'  => abs($diff),
                    ':av' => intval($sa),
                    ':ap' => intval($qte_new),
                    ':r'  => $motif ?: "Ajustement manuel",
                    ':u'  => $_SESSION['user_id'],
                ]);
            echo json_encode(['success' => true, 'message' => "Stock ajusté"]);
            exit;

        } elseif ($action === 'add_lot') {
            $pid   = intval($_POST['id_produit']);
            $num   = trim($_POST['numero_lot'] ?? '');
            $qte   = floatval($_POST['quantite'] ?? 0);
            $exp   = trim($_POST['date_peremption'] ?? '') ?: null;
            if (!$pid || $qte <= 0) { echo json_encode(['success'=>false,'message'=>'Produit et quantité obligatoires']); exit; }
            
            // Insérer le lot
            $pdo->prepare("INSERT INTO Lot (id_produit, numero_lot, quantite, date_reception, date_peremption) VALUES (:p, :n, :q, CURRENT_DATE, :exp)")
                ->execute([':p'=>$pid, ':n'=>$num?:null, ':q'=>$qte, ':exp'=>$exp]);
            
            // Augmenter le stock
            $st = $pdo->prepare("SELECT COALESCE(quantite,0) FROM Stock WHERE id_produit=:p"); $st->execute([':p'=>$pid]); $sa = (float)$st->fetchColumn();
            $pdo->prepare("INSERT INTO Stock(id_produit,quantite) VALUES(:p,:q) ON CONFLICT(id_produit) DO UPDATE SET quantite=Stock.quantite+:q")
                ->execute([':p'=>$pid, ':q'=>$qte]);
            $pdo->prepare("INSERT INTO Mouvement_Stock(id_produit,type_mouvement,quantite,stock_avant,stock_apres,reference,id_user,created_at) VALUES(:p,'Entrée',:q,:av,:ap,:r,:u,NOW())")
                ->execute([':p'=>$pid,':q'=>$qte,':av'=>intval($sa),':ap'=>intval($sa+$qte),':r'=>'Lot '.($num?:'').' enregistré',':u'=>$_SESSION['user_id']]);
            echo json_encode(['success'=>true,'message'=>"Lot enregistré (+$qte en stock)"]);
            exit;

        } elseif ($action === 'auto_restock') {
            // 1. Trouver les produits en alerte stock ayant un fournisseur
            $stmt = $pdo->query("
                SELECT p.id_produit, p.id_fournisseur, p.stock_min, s.quantite
                FROM Produit p
                JOIN Stock s ON s.id_produit = p.id_produit
                WHERE s.quantite <= p.stock_min AND p.id_fournisseur IS NOT NULL
            ");
            $alerts = $stmt->fetchAll(PDO::FETCH_GROUP|PDO::FETCH_ASSOC); // Groupé par id_fournisseur

            if (empty($alerts)) {
                echo json_encode(['success' => false, 'message' => 'Aucun article ne nécessite de réapprovisionnement pour le moment.']);
                exit;
            }

            $pdo->beginTransaction();
            $count_cmd = 0;
            try {
                foreach ($alerts as $id_fourn => $items) {
                    // Créer la commande
                    $stmtC = $pdo->prepare("INSERT INTO Commande (id_fournisseur, date_commande, statut, id_user) VALUES (:f, NOW(), 'En attente', :u) RETURNING id_commande");
                    $stmtC->execute([':f' => $id_fourn, ':u' => $_SESSION['user_id']]);
                    $id_cmd = $stmtC->fetchColumn();
                    $count_cmd++;

                    foreach ($items as $item) {
                        $qte_a_commander = max(10, $item['stock_min'] * 2); // Stratégie simple
                        $pdo->prepare("INSERT INTO Detail_Commande (id_commande, id_produit, quantite_commandee) VALUES (:c, :p, :q)")
                            ->execute([':c' => $id_cmd, ':p' => $item['id_produit'], ':q' => $qte_a_commander]);
                    }
                }
                $pdo->commit();
                echo json_encode(['success' => true, 'message' => "$count_cmd bon(s) de commande généré(s) ! Consultez le module Approvisionnements."]);
                exit;
            } catch (Exception $e) {
                $pdo->rollBack();
                echo json_encode(['success' => false, 'message' => 'Erreur : ' . $e->getMessage()]);
            }
            exit;

        } else {
            echo json_encode(['success' => false, 'message' => 'Action inconnue']);
        }
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Erreur BDD : ' . $e->getMessage()]);
    }
    exit;
}

// ── Données ───────────────────────────────────────────────────────────
$search = trim($_GET['q'] ?? '');
$page   = max(1, (int)($_GET['page'] ?? 1));
$limit  = 12;
$offset = ($page - 1) * $limit;
$where  = $search ? "WHERE p.nom ILIKE :q OR p.code_barres ILIKE :q" : "";
$params = $search ? [':q' => "%$search%"] : [];

$total = $pdo->prepare("SELECT COUNT(*) FROM Produit p $where");
$total->execute($params);
$total = (int)$total->fetchColumn();
$pages = max(1, ceil($total / $limit));

$stmt = $pdo->prepare("
    SELECT p.*, s.quantite, s.emplacement,
           f.nom as fournisseur_nom
    FROM Produit p
    LEFT JOIN Stock s ON s.id_produit = p.id_produit
    LEFT JOIN Fournisseur f ON f.id_fournisseur = p.id_fournisseur
    $where ORDER BY p.nom LIMIT $limit OFFSET $offset
");
$stmt->execute($params);
$produits = $stmt->fetchAll();

$fournisseurs = $pdo->query("SELECT id_fournisseur, nom FROM Fournisseur ORDER BY nom")->fetchAll();

$lots_perimsion = $pdo->query("
    SELECT l.*, p.nom as produit_nom, 
           (l.date_peremption - CURRENT_DATE) as jours_restants
    FROM Lot l
    JOIN Produit p ON p.id_produit = l.id_produit
    WHERE l.date_peremption IS NOT NULL
      AND l.date_peremption <= CURRENT_DATE + INTERVAL '7 days'
    ORDER BY l.date_peremption ASC
    LIMIT 20
")->fetchAll();

// Stats globales
$val_stock = (float)$pdo->query("SELECT SUM(p.prix_achat * s.quantite) FROM Stock s JOIN Produit p ON p.id_produit=s.id_produit")->fetchColumn();
$ruptures  = (int)$pdo->query("SELECT COUNT(*) FROM Stock WHERE quantite <= 0")->fetchColumn();
$faibles   = (int)$pdo->query("SELECT COUNT(*) FROM Stock s JOIN Produit p ON p.id_produit=s.id_produit WHERE s.quantite > 0 AND s.quantite <= p.stock_min")->fetchColumn();

// Mouvements récents
$mouvements = $pdo->query("
    SELECT m.*, p.nom as produit_nom, u.nom as user_nom 
    FROM Mouvement_Stock m 
    JOIN Produit p ON p.id_produit = m.id_produit
    JOIN Utilisateur u ON u.id_user = m.id_user
    ORDER BY m.created_at DESC LIMIT 15
")->fetchAll();

// ── Page HTML ─────────────────────────────────────────────────────────
$pageTitle = 'Gestion des Stocks';
$pageIcon  = '';

ob_start();
?>

<div class="page-content">

  <div class="page-header">
    <div class="page-header-left">
      <h1 class="page-header-title">Gestion des Stocks</h1>
      <p class="page-header-sub">Suivi de l'inventaire, des lots et des mouvements de marchandises.</p>
    </div>
    <div class="page-header-actions">
      <button class="btn btn-outline" onclick="autoRestock()" title="Générer des commandes pour les stocks bas">
        <i class="bi bi-magic"></i> Réappro. Auto
      </button>
      <button class="btn btn-outline" onclick="openModal('modal-ajust')">
        <svg viewBox="0 0 24 24"><path d="M16 4h2a2 2 0 012 2v14a2 2 0 01-2 2H6a2 2 0 01-2-2V6a2 2 0 012-2h2"/><rect x="8" y="2" width="8" height="4" rx="1" ry="1"/><path d="M9 14l2 2 4-4"/></svg>
        Inventaire
      </button>
      <button class="btn btn-outline" onclick="openModal('modal-lot')">
        <i class="bi bi-box-arrow-in-down"></i> Enregistrer un Lot
      </button>
      <button class="btn btn-primary" onclick="openModal('modal-add')">
        <svg viewBox="0 0 24 24"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
        Nouveau Produit
      </button>
    </div>
  </div>

  <?php if (!empty($lots_perimsion)): ?>
  <div class="card mb-4" style="background: var(--yellow-lt); border-color: var(--yellow);">
    <div class="card-body d-flex align-items-center gap-4">
      <div class="stat-icon yellow">
        <i class="bi bi-exclamation-triangle-fill"></i>
      </div>
      <div style="flex:1;">
        <h3 style="font-size:16px; font-weight:800; color:var(--text); margin-bottom:4px;">Attention : <?= count($lots_perimsion) ?> lots proches de la péremption !</h3>
        <div class="d-flex flex-wrap gap-2 mt-2">
          <?php foreach ($lots_perimsion as $lot): 
              $jr = (int)$lot['jours_restants'];
              $cls = $jr <= 0 ? 'red' : ($jr <= 3 ? 'yellow' : 'blue');
          ?>
            <span class="badge badge-<?= $cls ?>">
              <?= htmlspecialchars($lot['produit_nom']) ?> (<?= $jr <= 0 ? 'EXPIRÉ' : "J-$jr" ?>)
            </span>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </div>
  <?php endif; ?>

  <!-- KPI Cards -->
  <div class="stats-grid">
    <div class="stat-card">
      <div class="stat-icon blue"><i class="bi bi-wallet2"></i></div>
      <div class="stat-data">
        <div class="stat-label">Valeur (Achat)</div>
        <div class="stat-value"><?= number_format($val_stock, 0, ',', ' ') ?> F</div>
      </div>
    </div>
    <div class="stat-card">
      <div class="stat-icon purple"><i class="bi bi-box-seam"></i></div>
      <div class="stat-data">
        <div class="stat-label">Produits</div>
        <div class="stat-value"><?= $total ?></div>
      </div>
    </div>
    <div class="stat-card">
      <div class="stat-icon red"><i class="bi bi-x-circle"></i></div>
      <div class="stat-data">
        <div class="stat-label">Ruptures</div>
        <div class="stat-value"><?= $ruptures ?></div>
      </div>
    </div>
    <div class="stat-card">
      <div class="stat-icon yellow"><i class="bi bi-activity"></i></div>
      <div class="stat-data">
        <div class="stat-label">Alerte Stock</div>
        <div class="stat-value"><?= $faibles ?></div>
      </div>
    </div>
  </div>

  <!-- Navigation par Onglets -->
  <div class="tabs-nav" style="margin-top:30px; display:flex; gap:30px; border-bottom:1px solid var(--border);">
    <button class="tab-btn active" onclick="switchTab('tab-inv', this)">Inventaire Principal</button>
    <button class="tab-btn" onclick="switchTab('tab-lots', this)">Alertes & Lots</button>
    <button class="tab-btn" onclick="switchTab('tab-mv', this)">Mouvements Récents</button>
  </div>

  <div class="tab-content active" id="tab-inv" style="padding-top:24px;">
    <div class="card">
      <div class="card-header">
        <h3 class="card-title">Catalogue des Articles</h3>
        <form method="GET" style="display:flex; gap:10px;">
           <input type="text" name="q" value="<?= htmlspecialchars($search) ?>" class="form-control form-control-sm" style="width:240px; border-radius:10px;" placeholder="🔍 Rechercher...">
        </form>
      </div>
      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>Produit</th>
              <th>Rayon</th>
              <th>Prix Unitaire</th>
              <th>Stock</th>
              <th>Status</th>
              <th style="text-align:right;">Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($produits as $p): 
                $qte = (float)($p['quantite'] ?? 0);
                $smin = (float)($p['stock_min'] ?? 5);
                $isWeight = $p['vendu_au_poids'];
                if ($qte <= 0) { $bc = 'red'; $bl = 'Rupture'; }
                elseif ($qte <= $smin) { $bc = 'yellow'; $bl = 'Alerte'; }
                else { $bc = 'green'; $bl = 'En stock'; }
            ?>
            <tr class="fade-in">
              <td>
                <div style="font-weight:700; color:var(--text);"><?= htmlspecialchars($p['nom']) ?></div>
                <div style="font-size:10px; color:var(--muted);"><?= htmlspecialchars($p['code_barres'] ?? '') ?></div>
                <?php if($isWeight): ?><span class="badge badge-purple" style="font-size:9px; padding:1px 4px;">Poids</span><?php endif; ?>
              </td>
              <td style="font-size:13px; color:var(--text-2);"><?= htmlspecialchars($p['rayon'] ?? '—') ?></td>
              <td style="font-weight:700; color:var(--accent);"><?= number_format($p['prix_vente_ttc'], 0, ',', ' ') ?> F</td>
              <td>
                <div style="font-size:15px; font-weight:800;"><?= $isWeight ? number_format($qte, 3, ',', ' ') : (int)$qte ?></div>
                <div style="font-size:10px; color:var(--muted);">Seuil: <?= $isWeight ? number_format($smin, 3, ',', ' ') : (int)$smin ?></div>
              </td>
              <td><span class="badge badge-<?= $bc ?>"><?= $bl ?></span></td>
              <td style="text-align:right;">
                <div style="display:flex; justify-content:flex-end; gap:6px;">
                  <button class="btn btn-ghost btn-icon" onclick='editProduit(<?= json_encode($p) ?>)'><i class="bi bi-pencil-square"></i></button>
                  <button class="btn btn-ghost btn-icon" style="color:var(--red);" onclick="deleteProduit(<?= $p['id_produit'] ?>,'<?= addslashes($p['nom']) ?>')"><i class="bi bi-trash"></i></button>
                </div>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php if ($pages > 1): ?>
      <div style="padding:15px; border-top:1px solid var(--border); display:flex; justify-content:center; gap:8px;">
        <?php for($i=1; $i<=$pages; $i++): ?>
          <a href="?page=<?= $i ?>&q=<?= urlencode($search) ?>" class="btn <?= $i===$page ? 'btn-primary' : 'btn-outline' ?> btn-sm"><?= $i ?></a>
        <?php endfor; ?>
      </div>
      <?php endif; ?>
    </div>
  </div>

  <div class="tab-content" id="tab-lots" style="padding-top:24px;">
    <div class="card">
      <div class="card-header"><h3 class="card-title">Lots proches de péremption (7 jours)</h3></div>
      <div class="table-wrap">
        <table>
          <thead>
            <tr><th>Lot #</th><th>Produit</th><th>Date Péremption</th><th>Jours Restants</th></tr>
          </thead>
          <tbody>
            <?php foreach($lots_perimsion as $lot): 
                $jr = (int)$lot['jours_restants'];
                $cls = $jr <= 0 ? 'red' : ($jr <= 3 ? 'yellow' : 'blue');
            ?>
            <tr>
              <td><?= htmlspecialchars($lot['numero_lot']) ?></td>
              <td style="font-weight:700;"><?= htmlspecialchars($lot['produit_nom']) ?></td>
              <td><?= date('d/m/Y', strtotime($lot['date_peremption'])) ?></td>
              <td><span class="badge badge-<?= $cls ?>"><?= $jr <= 0 ? 'EXPIRÉ' : "J-$jr" ?></span></td>
            </tr>
            <?php endforeach; ?>
            <?php if(empty($lots_perimsion)): ?><tr><td colspan="4" style="text-align:center; padding:30px; color:var(--muted);">Aucune alerte pour le moment</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="tab-content" id="tab-mv" style="padding-top:24px;">
    <div class="card">
      <div class="card-header"><h3 class="card-title">Mouvements de stock récents</h3></div>
      <div class="table-wrap">
        <table>
          <thead>
            <tr><th>Date</th><th>Produit</th><th>Type</th><th>Quantité</th><th>Stock Final</th><th>Opérateur</th></tr>
          </thead>
          <tbody>
            <?php foreach($mouvements as $m): ?>
            <tr>
              <td style="font-size:12px;"><?= date('d/m/Y H:i', strtotime($m['created_at'])) ?></td>
              <td style="font-weight:700;"><?= htmlspecialchars($m['produit_nom']) ?></td>
              <td><span class="badge <?= strpos($m['type_mouvement'],'Entrée')!==false ? 'badge-green' : 'badge-yellow' ?>"><?= $m['type_mouvement'] ?></span></td>
              <td style="font-weight:800;"><?= $m['quantite'] ?></td>
              <td><?= $m['stock_apres'] ?></td>
              <td style="font-size:12px; opacity:0.8;"><?= htmlspecialchars($m['user_nom']) ?></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

</div>

</div><!-- /page-content -->

<!-- ══ MODAL ADD ══ -->
<div class="modal-overlay" id="modal-add">
  <div class="modal modal-lg">
    <div class="modal-header">
      <h3 class="card-title"> Nouveau Produit</h3>
      <button class="btn btn-ghost btn-icon" onclick="closeModal('modal-add')"><i class="bi bi-x-lg"></i></button>
    </div>
    <div class="modal-body">
      <div class="form-row">
        <div class="form-group">
          <label class="form-label">Nom de l'article *</label>
          <input type="text" id="a-nom" class="form-control" placeholder="Désignation complète">
        </div>
        <div class="form-group">
          <label class="form-label">Mode de vente</label>
          <select id="a-poids" class="form-control">
            <option value="false">À l'unité (Pièce)</option>
            <option value="true">Au poids (Balance/KG)</option>
          </select>
        </div>
      </div>
      <div class="form-row">
        <div class="form-group">
          <label class="form-label">Code-barres / SKU</label>
          <input type="text" id="a-cb" class="form-control">
        </div>
        <div class="form-group">
          <label class="form-label">Fournisseur</label>
          <select id="a-fourn" class="form-control">
             <option value="">-- Sélectionneur --</option>
             <?php foreach($fournisseurs as $f): ?><option value="<?= $f['id_fournisseur'] ?>"><?= htmlspecialchars($f['nom']) ?></option><?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="form-row-3">
        <div class="form-group"><label class="form-label">Prix Achat</label><input type="number" id="a-pa" class="form-control" value="0"></div>
        <div class="form-group"><label class="form-label">Prix Vente</label><input type="number" id="a-pv" class="form-control" value="0"></div>
        <div class="form-group">
          <label class="form-label">TVA (%)</label>
          <select id="a-tva" class="form-control"><option value="0">0%</option><option value="18" selected>18%</option></select>
        </div>
      </div>
      <div class="form-row-3">
        <div class="form-group"><label class="form-label">Stock Initial</label><input type="number" id="a-qte" class="form-control" value="0" step="0.001"></div>
        <div class="form-group"><label class="form-label">Alerte Stock</label><input type="number" id="a-smin" class="form-control" value="5" step="0.001"></div>
        <div class="form-group"><label class="form-label">Rayon</label><input type="text" id="a-rayon" class="form-control"></div>
      </div>
      <div class="form-group"><label class="form-label">Emplacement (Rayon/Allée)</label><input type="text" id="a-emp" class="form-control"></div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-outline" onclick="closeModal('modal-add')">Annuler</button>
      <button class="btn btn-primary" onclick="saveProduit()">Confirmer l'ajout</button>
    </div>
  </div>
</div>

<!-- ══ MODAL EDIT ══ -->
<div class="modal-overlay" id="modal-edit">
  <div class="modal modal-lg">
    <div class="modal-header">
      <h3 class="card-title"> Édition Article</h3>
      <button class="btn btn-ghost btn-icon" onclick="closeModal('modal-edit')"><i class="bi bi-x-lg"></i></button>
    </div>
    <div class="modal-body">
      <input type="hidden" id="e-id">
      <div class="form-row">
        <div class="form-group"><label class="form-label">Désignation *</label><input type="text" id="e-nom" class="form-control"></div>
        <div class="form-group">
          <label class="form-label">Mode de vente</label>
          <select id="e-poids" class="form-control">
            <option value="false">Pièce</option>
            <option value="true">Poids</option>
          </select>
        </div>
      </div>
      <div class="form-row">
        <div class="form-group"><label class="form-label">Code-barres</label><input type="text" id="e-cb" class="form-control"></div>
        <div class="form-group">
          <label class="form-label">Fournisseur</label>
          <select id="e-fourn" class="form-control">
             <?php foreach($fournisseurs as $f): ?><option value="<?= $f['id_fournisseur'] ?>"><?= htmlspecialchars($f['nom']) ?></option><?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="form-row-3">
        <div class="form-group"><label class="form-label">Prix Achat</label><input type="number" id="e-pa" class="form-control"></div>
        <div class="form-group"><label class="form-label">Prix Vente</label><input type="number" id="e-pv" class="form-control"></div>
        <div class="form-group">
          <label class="form-label">TVA (%)</label>
          <select id="e-tva" class="form-control"><option value="0">0%</option><option value="18">18%</option></select>
        </div>
      </div>
      <div class="form-row-3">
        <div class="form-group"><label class="form-label">Stock</label><input type="number" id="e-qte" class="form-control" step="0.001"></div>
        <div class="form-group"><label class="form-label">Seuil</label><input type="number" id="e-smin" class="form-control" step="0.001"></div>
        <div class="form-group"><label class="form-label">Rayon</label><input type="text" id="e-rayon" class="form-control"></div>
      </div>
      <div class="form-group"><label class="form-label">Emplacement</label><input type="text" id="e-emp" class="form-control"></div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-outline" onclick="closeModal('modal-edit')">Annuler</button>
      <button class="btn btn-primary" onclick="updateProduit()">Mettre à jour</button>
    </div>
  </div>
</div>

<!-- ══ MODAL AJUSTEMENT ══ -->
<div class="modal-overlay" id="modal-ajust">
  <div class="modal">
    <div class="modal-header">
      <h3 class="card-title"> Ajustement de Stock</h3>
      <button class="btn btn-ghost btn-icon" onclick="closeModal('modal-ajust')"><svg viewBox="0 0 24 24"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg></button>
    </div>
    <div class="modal-body">
      <div class="form-group">
        <label class="form-label">Produit *</label>
        <select id="aj-produit" class="form-control">
          <option value="">-- Sélectionnez un produit --</option>
          <?php 
          $tous = $pdo->query("SELECT p.id_produit, p.nom, COALESCE(s.quantite,0) as qte FROM Produit p LEFT JOIN Stock s ON s.id_produit=p.id_produit ORDER BY p.nom")->fetchAll();
          foreach($tous as $tp): ?>
            <option value="<?= $tp['id_produit'] ?>" data-qte="<?= $tp['qte'] ?>"><?= htmlspecialchars($tp['nom']) ?> (Stock: <?= $tp['qte'] ?>)</option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label class="form-label">Type d'opération *</label>
        <select id="aj-type" class="form-control">
          <option value="Inventaire"> Inventaire (Correction)</option>
          <option value="Casse"> Casse / Perte</option>
          <option value="Vol"> Vol</option>
          <option value="Erreur"> Don / Échantillon / Erreur</option>
        </select>
      </div>
      <div class="form-group">
        <label class="form-label">Nouvelle Quantité *</label>
        <input type="number" id="aj-qte" class="form-control" placeholder="Saisissez le nouveau stock réel">
      </div>
      <div class="form-group">
        <label class="form-label">Commentaire / Justification</label>
        <textarea id="aj-motif" class="form-control" style="height:80px; resize:none;"></textarea>
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-outline" onclick="closeModal('modal-ajust')">Annuler</button>
      <button class="btn btn-primary" onclick="sauvegarderAjustement()">Valider l'ajustement</button>
    </div>
  </div>
</div>

<!-- ══ MODAL LOT ══ -->
<div class="modal-overlay" id="modal-lot">
  <div class="modal">
    <div class="modal-header">
      <h3 class="card-title">Enregistrement d'un Lot</h3>
      <button class="btn btn-ghost btn-icon" onclick="closeModal('modal-lot')"><i class="bi bi-x-lg"></i></button>
    </div>
    <div class="modal-body">
      <p style="font-size:12px; color:var(--muted); margin-bottom:16px;">Enregistrez une réception de marchandise avec date de péremption. Le stock sera mis à jour automatiquement.</p>
      <div class="form-group">
        <label class="form-label">Produit *</label>
        <select id="lot-produit" class="form-control">
          <option value="">-- Sélectionnez un produit --</option>
          <?php foreach($tous as $tp): ?>
            <option value="<?= $tp['id_produit'] ?>"><?= htmlspecialchars($tp['nom']) ?> (Stock actuel : <?= $tp['qte'] ?>)</option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-row">
        <div class="form-group">
          <label class="form-label">Numéro de Lot</label>
          <input type="text" id="lot-num" class="form-control" placeholder="Ex: LOT-2024-001">
        </div>
        <div class="form-group">
          <label class="form-label">Quantité Reçue *</label>
          <input type="number" id="lot-qte" class="form-control" value="1" min="0.001" step="0.001">
        </div>
      </div>
      <div class="form-group">
        <label class="form-label">Date de Péremption <span style="color:var(--muted); font-size:11px;">(laisser vide si sans péremption)</span></label>
        <input type="date" id="lot-exp" class="form-control">
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-outline" onclick="closeModal('modal-lot')">Annuler</button>
      <button class="btn btn-primary" onclick="saveLot()">Enregistrer le Lot</button>
    </div>
  </div>
</div>

<script>
function switchTab(id, btn) {
  document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
  document.querySelectorAll('.tab-content').forEach(c => c.classList.remove('active'));
  btn.classList.add('active');
  document.getElementById(id).classList.add('active');
}

async function apiPost(data) {
  return await apiCall('stocks.php', data.action, data);
}

async function saveProduit() {
  const nom = document.getElementById('a-nom').value.trim();
  if (!nom) { showToast('Le nom est obligatoire', 'error'); return; }
  const d = await apiPost({
    action: 'add', nom,
    poids:          document.getElementById('a-poids').value,
    code_barres:    document.getElementById('a-cb').value,
    prix_achat:     document.getElementById('a-pa').value || 0,
    prix_vente:     document.getElementById('a-pv').value || 0,
    tva:            document.getElementById('a-tva').value,
    id_fournisseur: document.getElementById('a-fourn').value || 0,
    rayon:          document.getElementById('a-rayon').value,
    stock_min:      document.getElementById('a-smin').value || 5,
    quantite:       document.getElementById('a-qte').value || 0,
    emplacement:    document.getElementById('a-emp').value,
  });
  if (d.success) { 
    showToast(d.message, 'success'); 
    closeModal('modal-add');
    setTimeout(() => location.reload(), 800); 
  }
  else { showToast(d.message, 'error'); }
}

function editProduit(p) {
  document.getElementById('e-id').value    = p.id_produit;
  document.getElementById('e-nom').value   = p.nom;
  document.getElementById('e-poids').value = p.vendu_au_poids ? 'true' : 'false';
  document.getElementById('e-cb').value    = p.code_barres || '';
  document.getElementById('e-pa').value    = p.prix_achat;
  document.getElementById('e-pv').value    = p.prix_vente_ht || 0;
  document.getElementById('e-tva').value   = p.TVA || 18;
  document.getElementById('e-fourn').value = p.id_fournisseur || '';
  document.getElementById('e-rayon').value = p.rayon || '';
  document.getElementById('e-smin').value  = p.stock_min || 5;
  document.getElementById('e-qte').value   = p.quantite || 0;
  document.getElementById('e-emp').value   = p.emplacement || '';
  openModal('modal-edit');
}

async function updateProduit() {
  const nom = document.getElementById('e-nom').value.trim();
  if (!nom) { showToast('Le nom est obligatoire', 'error'); return; }
  const d = await apiPost({
    action: 'edit', id: document.getElementById('e-id').value, nom,
    vendu_au_poids: document.getElementById('e-poids').value,
    code_barres:    document.getElementById('e-cb').value,
    prix_achat:     document.getElementById('e-pa').value,
    prix_vente:     document.getElementById('e-pv').value,
    tva:            document.getElementById('e-tva').value,
    id_fournisseur: document.getElementById('e-fourn').value || 0,
    rayon:          document.getElementById('e-rayon').value,
    stock_min:      document.getElementById('e-smin').value,
    quantite:       document.getElementById('e-qte').value,
    emplacement:    document.getElementById('e-emp').value,
  });
  if (d.success) { 
    showToast(d.message, 'success'); 
    closeModal('modal-edit');
    setTimeout(() => location.reload(), 800); 
  }
  else { showToast(d.message, 'error'); }
}

async function deleteProduit(id, nom) {
  if (!confirm(`Souhaitez-vous vraiment supprimer "${nom}" ?`)) return;
  const d = await apiPost({ action: 'delete', id });
  if (d.success) { showToast(d.message, 'success'); setTimeout(() => location.reload(), 800); }
  else { showToast(d.message, 'error'); }
}

async function sauvegarderAjustement() {
  const pid  = document.getElementById('aj-produit').value;
  const qte  = document.getElementById('aj-qte').value;
  const type = document.getElementById('aj-type').value;
  if (!pid || qte === '') { showToast('Veuillez remplir les champs obligatoires', 'error'); return; }
  const d = await apiPost({
    action: 'ajustement',
    id_produit: pid,
    type_mouvement: type,
    quantite_nouvelle: qte,
    motif: document.getElementById('aj-motif').value,
  });
  if (d.success) { 
    showToast(d.message, 'success'); 
    closeModal('modal-ajust');
    setTimeout(() => location.reload(), 800); 
  }
  else { showToast(d.message, 'error'); }
}
async function autoRestock() {
  if (!confirm("Générer automatiquement des bons de commande pour tous les articles en alerte stock ?")) return;
  const d = await apiPost({ action: 'auto_restock' });
  if (d.success) { showToast(d.message, 'success'); }
  else { showToast(d.message, 'error'); }
}

async function saveLot() {
  const pid = document.getElementById('lot-produit').value;
  const qte = document.getElementById('lot-qte').value;
  const num = document.getElementById('lot-num').value;
  const exp = document.getElementById('lot-exp').value;
  if (!pid || !qte || parseFloat(qte) <= 0) { showToast('Produit et quantité sont obligatoires', 'error'); return; }
  const d = await apiPost({ action: 'add_lot', id_produit: pid, quantite: qte, numero_lot: num, date_peremption: exp });
  if (d.success) {
    showToast(d.message, 'success');
    closeModal('modal-lot');
    document.getElementById('lot-produit').value = '';
    document.getElementById('lot-qte').value = 1;
    document.getElementById('lot-num').value = '';
    document.getElementById('lot-exp').value = '';
    setTimeout(() => location.reload(), 900);
  } else {
    showToast(d.message, 'error');
  }
}
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../includes/layout.php';
?>
