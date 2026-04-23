<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
canAccess('gestionnaire') or die('Accès refusé');
require_once __DIR__ . '/../includes/db.php';
$pdo = getDB();

// ── AJAX ──────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_SERVER['HTTP_X_REQUESTED_WITH'])) {
    ini_set('display_errors', 0);
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'create') {
            $f = intval($_POST['id_fournisseur'] ?? 0);
            if (!$f) { echo json_encode(['success' => false, 'message' => 'Sélectionnez un fournisseur']); exit; }
            $stmt = $pdo->prepare("
                INSERT INTO Commande (id_fournisseur, date_commande, statut, id_user)
                VALUES (:f, NOW(), 'En attente', :u) RETURNING id_commande
            ");
            $stmt->execute([':f' => $f, ':u' => $_SESSION['user_id']]);
            $id = $stmt->fetchColumn();
            echo json_encode(['success' => true, 'message' => 'Commande créée avec succès', 'id' => $id]);
            exit;
        } elseif ($action === 'update_statut') {
            $pdo->prepare("UPDATE Commande SET statut=:s WHERE id_commande=:id")
                ->execute([':s' => $_POST['statut'], ':id' => intval($_POST['id'])]);
            echo json_encode(['success' => true, 'message' => 'Statut mis à jour']);
            exit;
        } elseif ($action === 'get_details') {
            $id = intval($_POST['id_commande']);
            $stmt = $pdo->prepare("
                SELECT dc.*, p.nom as produit_nom, p.prix_achat
                FROM Detail_Commande dc
                JOIN Produit p ON p.id_produit = dc.id_produit
                WHERE dc.id_commande = :id
            ");
            $stmt->execute([':id' => $id]);
            echo json_encode(['success' => true, 'details' => $stmt->fetchAll()]);
            exit;
        } elseif ($action === 'add_item') {
            $id_cmd = intval($_POST['id_commande']);
            $id_prd = intval($_POST['id_produit']);
            $qte    = floatval($_POST['quantite']);
            $pdo->prepare("INSERT INTO Detail_Commande (id_commande, id_produit, quantite_commandee) VALUES (:c, :p, :q)")
                ->execute([':c' => $id_cmd, ':p' => $id_prd, ':q' => $qte]);
            echo json_encode(['success' => true, 'message' => 'Produit ajouté']);
            exit;
        } elseif ($action === 'recevoir_commande') {
            $id_cmd = intval($_POST['id_commande']);
            $items_recus = json_decode($_POST['items_recus'], true); // Array of {id_produit, qte_recue}
            
            if (empty($items_recus)) { echo json_encode(['success' => false, 'message' => 'Aucun produit reçu renseigné']); exit; }
            
            $pdo->beginTransaction();
            try {
                foreach ($items_recus as $item) {
                    $pid = (int)$item['id_produit'];
                    $qte = (float)$item['qte_recue'];
                    
                    if ($qte <= 0) continue;

                    $sa = (float)$pdo->query("SELECT COALESCE(quantite,0) FROM Stock WHERE id_produit=$pid")->fetchColumn();
                    $pdo->prepare("UPDATE Stock SET quantite=quantite+:q WHERE id_produit=:p")->execute([':q'=>$qte,':p'=>$pid]);
                    
                    $sb = $sa + $qte;
                    $pdo->prepare("INSERT INTO Mouvement_Stock(id_produit,type_mouvement,quantite,stock_avant,stock_apres,reference,id_user) VALUES(:p,'Entrée',:q,:av,:ap,:r,:u)")
                        ->execute([':p'=>$pid,':q'=>$qte,':av'=>$sa,':ap'=>$sb,':r'=>"Reception #$id_cmd",':u'=>$_SESSION['user_id']]);
                    
                    $pdo->prepare("UPDATE Detail_Commande SET quantite_recue=:qr WHERE id_commande=:c AND id_produit=:p")
                        ->execute([':qr' => $qte, ':c' => $id_cmd, ':p' => $pid]);
                }
                $pdo->prepare("UPDATE Commande SET statut='Livré' WHERE id_commande=:id")->execute([':id'=>$id_cmd]);
                $pdo->commit();
                echo json_encode(['success' => true, 'message' => 'Réception validée avec mise à jour des stocks !']);
                exit;
            } catch (Exception $e) {
                $pdo->rollBack();
                echo json_encode(['success' => false, 'message' => 'Erreur : '.$e->getMessage()]);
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
$stmt = $pdo->prepare("
    SELECT c.*, f.nom as fournisseur_nom,
           (SELECT COUNT(*) FROM Detail_Commande dc WHERE dc.id_commande=c.id_commande) as nb_produit,
           (SELECT SUM(p.prix_achat * dc.quantite_commandee) FROM Detail_Commande dc JOIN Produit p ON p.id_produit=dc.id_produit WHERE dc.id_commande=c.id_commande) as montant_total
    FROM Commande c
    JOIN Fournisseur f ON f.id_fournisseur=c.id_fournisseur
    ORDER BY c.date_commande DESC LIMIT 50
");
$stmt->execute();
$commandes = $stmt->fetchAll();

$fournisseurs = $pdo->query("SELECT id_fournisseur, nom FROM Fournisseur ORDER BY nom")->fetchAll();
$statutColors = ['En attente' => 'yellow', 'Envoyée' => 'blue', 'Livré' => 'green', 'Partiellement livré' => 'cyan', 'Annulée' => 'red'];

// ── Page HTML ─────────────────────────────────────────────────────────
$pageTitle = 'Commandes Fournisseurs';
$pageIcon  = '';

ob_start();
?>

<div class="page-content">

  <div class="page-header">
    <div class="page-header-left">
      <h1 class="page-header-title">Commandes Fournisseurs</h1>
      <p class="page-header-sub">Gestion des bons de commande et suivi des livraisons.</p>
    </div>
    <div class="page-header-actions">
      <a href="fournisseurs.php" class="btn btn-outline"><i class="bi bi-truck"></i> Fournisseurs</a>
      <button class="btn btn-primary" onclick="openModal('modal-add')"><i class="bi bi-file-earmark-plus"></i> Nouvelle Commande</button>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <span class="card-title">Historique des Bons de Commande</span>
      <span class="badge badge-blue">Derniers mouvements</span>
    </div>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Référence / Date</th>
            <th>Fournisseur</th>
            <th style="text-align:center;">Détails</th>
            <th style="text-align:right;">Montant Est.</th>
            <th style="text-align:center;">Statut</th>
            <th style="text-align:right;">Actions / Suivi</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($commandes)): ?>
          <tr><td colspan="6" style="text-align:center;padding:60px;color:var(--muted);">
            <div style="font-size:3rem;margin-bottom:15px;opacity:0.3;"></div>
            <strong style="font-size:16px;">Aucune commande en cours</strong>
          </td></tr>
          <?php else: foreach($commandes as $c): 
             $sc = $statutColors[$c['statut']] ?? 'gray';
          ?>
          <tr>
            <td>
              <div style="font-weight:800; color:var(--accent);">#CMD-<?= $c['id_commande'] ?></div>
              <div style="font-size:11px; color:var(--muted);"><?= date('d/m/Y H:i', strtotime($c['date_commande'])) ?></div>
            </td>
            <td><div style="font-weight:700; color:var(--text);"><?= htmlspecialchars($c['fournisseur_nom']) ?></div></td>
            <td style="text-align:center;"><span class="badge badge-blue"><?= $c['nb_produit'] ?> réf.</span></td>
            <td style="text-align:right;"><strong style="color:var(--text);"><?= number_format($c['montant_total']??0, 0, ',', ' ') ?> F</strong></td>
            <td style="text-align:center;"><span class="badge badge-<?= $sc ?>"><?= $c['statut'] ?></span></td>
            <td style="text-align:right;">
                <div style="display:flex; justify-content:flex-end; gap:8px; align-items:center;">
                    <?php if ($c['statut'] !== 'Livré'): ?>
                        <button class="btn btn-ghost btn-sm" style="color:var(--accent); font-weight:700;" onclick="gererProduits(<?= $c['id_commande'] ?>, '<?= addslashes($c['fournisseur_nom']) ?>')">
                           🛍️ Produits
                        </button>
                    <?php endif; ?>
                    <?php if ($c['statut'] !== 'Livré' && $c['nb_produit'] > 0): ?>
                        <button class="btn btn-ghost btn-sm" style="color:var(--green); font-weight:700;" onclick="verifierReception(<?= $c['id_commande'] ?>, '<?= addslashes($c['fournisseur_nom']) ?>')">
                            Recevoir
                        </button>
                    <?php endif; ?>
                    <select onchange="updateStatut(<?= $c['id_commande'] ?>, this.value)" class="form-control" style="width:120px; font-size:11px; height:30px; padding:2px 8px;">
                        <option value="En attente" <?= $c['statut']=='En attente'?'selected':'' ?>>En attente</option>
                        <option value="Envoyée" <?= $c['statut']=='Envoyée'?'selected':'' ?>>Envoyée</option>
                        <option value="Livré" <?= $c['statut']=='Livré'?'selected':'' ?>>Livré</option>
                        <option value="Annulée" <?= $c['statut']=='Annulée'?'selected':'' ?>>Annulée</option>
                    </select>
                </div>
            </td>
          </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>

</div>

<!-- ══ MODAL ADD COMMANDE ══ -->
<div class="modal-overlay" id="modal-add">
  <div class="modal">
    <div class="modal-header">
      <h3 class="card-title">📝 Nouveau Bon de Commande</h3>
      <button class="btn btn-ghost btn-icon" onclick="closeModal('modal-add')">×</button>
    </div>
    <div class="modal-body">
      <div class="form-group mb-3">
        <label class="form-label">Sélectionner un Fournisseur</label>
        <select id="a-fourn" class="form-control">
          <option value="">-- Choisir un fournisseur --</option>
          <?php foreach($fournisseurs as $f): ?>
            <option value="<?= $f['id_fournisseur'] ?>"><?= htmlspecialchars($f['nom']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <p style="font-size: 0.8rem; color: var(--muted);">Une fois créé, vous pourrez ajouter les produits au bon de commande.</p>
    </div>
    <div class="modal-footer">
      <button class="btn btn-outline" onclick="closeModal('modal-add')">Annuler</button>
      <button class="btn btn-primary" onclick="createCommande()">Créer le bon</button>
    </div>
  </div>
</div>

<!-- ══ MODAL PRODUCTS ══ -->
<div class="modal-overlay" id="modal-details">
  <div class="modal modal-lg">
    <div class="modal-header">
      <h3 class="card-title">🛍️ Articles du Bon #<span id="det-id"></span></h3>
      <button class="btn btn-ghost btn-icon" onclick="closeModal('modal-details')">×</button>
    </div>
    <div class="modal-body">
      <div id="det-form" style="background:#f8fafc; padding:15px; border-radius:12px; margin-bottom:20px; display:flex; gap:10px; align-items:flex-end;">
         <div style="flex:1;">
           <label class="form-label">Ajouter un produit</label>
           <select id="det-add-prod" class="form-control">
             <option value="">-- Sélectionner --</option>
             <?php 
               $prods = $pdo->query("SELECT id_produit, nom, prix_achat FROM Produit ORDER BY nom")->fetchAll();
               foreach($prods as $p): ?>
                 <option value="<?= $p['id_produit'] ?>"><?= htmlspecialchars($p['nom']) ?> (PA: <?= $p['prix_achat'] ?> F)</option>
               <?php endforeach; ?>
           </select>
         </div>
         <div style="width:100px;">
           <label class="form-label">Quantité</label>
           <input type="number" id="det-add-qte" class="form-control" value="1">
         </div>
         <button class="btn btn-primary" onclick="ajouterItem()">Ajouter</button>
      </div>
      <div class="table-wrap">
        <table class="sg-table">
          <thead><tr><th>Produit</th><th style="text-align:center;">Qté Commandée</th><th style="text-align:right;">Total HT</th></tr></thead>
          <tbody id="det-table-body"></tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<!-- ══ MODAL RECEPTION ══ -->
<div class="modal-overlay" id="modal-reception">
  <div class="modal modal-lg">
    <div class="modal-header">
      <h3 class="card-title"> Vérification de Livraison #<span id="rec-id"></span></h3>
      <button class="btn btn-ghost btn-icon" onclick="closeModal('modal-reception')">×</button>
    </div>
    <div class="modal-body">
      <p style="font-size:12px; color:var(--muted); margin-bottom:20px;">Vérifiez la conformité entre les quantités commandées et celles réellement livrées.</p>
      <div class="table-wrap">
        <table class="sg-table">
          <thead>
            <tr><th>Produit</th><th style="text-align:center;">Commandé</th><th style="text-align:center; background:#f0f9ff;">Reçu réellement</th><th style="text-align:center;">Conformité</th></tr>
          </thead>
          <tbody id="rec-table-body"></tbody>
        </table>
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-outline" onclick="closeModal('modal-reception')">Annuler</button>
      <button class="btn btn-primary" onclick="sauvegarderReception()"> Confirmer la livraison</button>
    </div>
  </div>
</div>

<script>
async function apiPost(action, data = {}) {
  return await apiCall('commandes.php', action, data);
}

async function createCommande() {
  const f = document.getElementById('a-fourn').value;
  if (!f) { showToast('Veuillez choisir un fournisseur', 'error'); return; }
  const d = await apiPost('create', { id_fournisseur: f });
  if (d.success) { 
    showToast(d.message, 'success'); 
    closeModal('modal-add');
    setTimeout(() => location.reload(), 800); 
  }
}

async function updateStatut(id, statut) {
  const d = await apiPost('update_statut', { id, statut });
  if (d.success) showToast(d.message, 'success');
}

let activeCmdId = null;

async function gererProduits(id, f) {
  activeCmdId = id;
  document.getElementById('det-id').textContent = id;
  const d = await apiPost('get_details', { id_commande: id });
  if (d.success) {
    const body = document.getElementById('det-table-body');
    body.innerHTML = d.details.map(i => `
      <tr>
        <td><div style="font-weight:700;">${i.produit_nom}</div></td>
        <td style="text-align:center;">${i.quantite_commandee}</td>
        <td style="text-align:right;">${formatNum(i.quantite_commandee * i.prix_achat)} F</td>
      </tr>
    `).join('');
    openModal('modal-details');
  }
}

async function ajouterItem() {
  const pid = document.getElementById('det-add-prod').value;
  const qte = document.getElementById('det-add-qte').value;
  if (!pid || qte <= 0) { showToast('Quantité invalide', 'error'); return; }
  const d = await apiPost('add_item', { id_commande: activeCmdId, id_produit: pid, quantite: qte });
  if (d.success) {
    showToast(d.message, 'success');
    gererProduits(activeCmdId); // Recharge
  }
}

async function verifierReception(id, f) {
  activeCmdId = id;
  document.getElementById('rec-id').textContent = id;
  const d = await apiPost('get_details', { id_commande: id });
  if (d.success) {
    const body = document.getElementById('rec-table-body');
    body.innerHTML = d.details.map(i => `
      <tr data-pid="${i.id_produit}">
        <td><div style="font-weight:700;">${i.produit_nom}</div></td>
        <td style="text-align:center;"><span class="badge badge-blue">${i.quantite_commandee}</span></td>
        <td style="text-align:center; background:#f0f9ff;">
           <input type="number" class="form-control form-control-sm qte-recue" style="width:80px; text-align:center; margin:0 auto;" value="${i.quantite_commandee}" min="0" oninput="updateEcart(this, ${i.quantite_commandee})">
        </td>
        <td style="text-align:center;" class="ecart-cell">
          <span class="badge badge-green">✔ Conforme</span>
        </td>
      </tr>
    `).join('');
    openModal('modal-reception');
  }
}

function updateEcart(input, qteCmd) {
  const qteRecue = parseFloat(input.value) || 0;
  const ecartCell = input.closest('tr').querySelector('.ecart-cell');
  if (qteRecue == qteCmd) {
    ecartCell.innerHTML = '<span class="badge badge-green">✔ Conforme</span>';
  } else if (qteRecue < qteCmd && qteRecue > 0) {
    const ecart = qteCmd - qteRecue;
    ecartCell.innerHTML = `<span class="badge badge-yellow">⚠ Partiel (-${ecart})</span>`;
  } else if (qteRecue === 0) {
    ecartCell.innerHTML = '<span class="badge badge-red">✘ Non reçu</span>';
  } else {
    const surplus = qteRecue - qteCmd;
    ecartCell.innerHTML = `<span class="badge badge-blue">+ Surplus (+${surplus})</span>`;
  }
}


async function sauvegarderReception() {
  const rows = document.querySelectorAll('#rec-table-body tr');
  const items = [];
  rows.forEach(r => {
    items.push({
      id_produit: r.dataset.pid,
      qte_recue: r.querySelector('.qte-recue').value
    });
  });
  
  if (!confirm("Valider la réception de ces quantités ? Le stock sera mis à jour.")) return;
  
  const d = await apiPost('recevoir_commande', { 
    id_commande: activeCmdId, 
    items_recus: JSON.stringify(items) 
  });
  
  if (d.success) {
    showToast(d.message, 'success');
    closeModal('modal-reception');
    setTimeout(() => location.reload(), 1000);
  }
}
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../includes/layout.php';
?>
