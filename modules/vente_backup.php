<?php
// ============================================================
// SuperGest — Point de Vente PREMIUM
// ============================================================

require_once __DIR__ . '/../includes/auth.php';
requireLogin();
require_once __DIR__ . '/../includes/db.php';
$pdo = getDB();

// Gestion des requêtes AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_SERVER['HTTP_X_REQUESTED_WITH'])) {
  header('Content-Type: application/json');
  $body = json_decode(file_get_contents('php://input'), true);
  $action = $body['action'] ?? '';

  // Recherche produit
  if ($action === 'search_produit') {
    $q = $body['q'] ?? '';
    // On récupère aussi vendu_au_poids
    $stmt = $pdo->prepare("
            SELECT p.id_produit, p.nom, p.prix_vente_ttc as prix_vente, p.TVA, p.code_barres,
                   COALESCE(s.quantite,0) as quantite,
                   COALESCE(p.stock_min,5) as stock_min,
                   p.est_perissable, p.vendu_au_poids
            FROM Produit p LEFT JOIN Stock s ON s.id_produit = p.id_produit
            WHERE p.actif IS NOT FALSE
              AND (p.nom ILIKE :q OR p.code_barres = :exact)
            ORDER BY p.nom LIMIT 30
        ");
    $stmt->execute([':q' => "%$q%", ':exact' => $q]);
    echo json_encode($stmt->fetchAll());
    exit;
  }

  // Vérification carte cadeau
  if ($action === 'check_carte_cadeau') {
    $code = strtoupper(trim($body['code'] ?? ''));
    $stmt = $pdo->prepare("SELECT * FROM Carte_Cadeau WHERE code = :code AND active = true");
    $stmt->execute([':code' => $code]);
    $carte = $stmt->fetch();
    if (!$carte) {
      echo json_encode(['success' => false, 'message' => '❌ Carte invalide']);
      exit;
    }
    if ($carte['expire_le'] && $carte['expire_le'] < date('Y-m-d')) {
      echo json_encode(['success' => false, 'message' => '❌ Carte expirée']);
      exit;
    }
    if ($carte['solde'] <= 0) {
      echo json_encode(['success' => false, 'message' => '❌ Solde épuisé']);
      exit;
    }
    echo json_encode(['success' => true, 'carte' => $carte]);
    exit;
  }

  // Recherche clients
  if ($action === 'get_clients') {
    $q = $body['q'] ?? '';
    $stmt = $pdo->prepare("
            SELECT id_client, nom, COALESCE(prenom,'') as prenom,
                   COALESCE(telephone,'') as telephone,
                   COALESCE(carte_fidelite,'') as carte_fidelite,
                   points_fidelite
            FROM Client
            WHERE nom ILIKE :q OR prenom ILIKE :q OR telephone ILIKE :q OR carte_fidelite ILIKE :q
            LIMIT 5
        ");
    $stmt->execute([':q' => "%$q%"]);
    echo json_encode($stmt->fetchAll());
    exit;
  }

  // Enregistrement vente
  if ($action === 'enregistrer_vente') {
    $panier = $body['panier'] ?? [];
    $paiements = $body['paiements'] ?? [];
    $id_client = $body['id_client'] ?? null;
    $code_cc = strtoupper(trim($body['code_carte_cadeau'] ?? ''));

    if (empty($panier)) {
      echo json_encode(['success' => false, 'message' => '🛒 Panier vide']);
      exit;
    }

    $total_ttc = 0;
    $total_ht = 0;
    foreach ($panier as $item) {
      $item_sub = (float) $item['sous_total'];
      $item_tva = (float) ($item['TVA'] ?? 18);
      $total_ttc += $item_sub;
      $total_ht += $item_sub / (1 + ($item_tva / 100));
    }

    $pdo->beginTransaction();
    try {
      $stmt = $pdo->prepare("
                INSERT INTO Vente (date_vente, total_ht, total_ttc, total, id_client, id_user)
                VALUES (NOW(), :th, :tt, :t, :c, :u) RETURNING id_vente
            ");
      $stmt->execute([
        ':th' => round($total_ht, 2),
        ':tt' => round($total_ttc, 2),
        ':t' => round($total_ttc, 2),
        ':c' => ($id_client && $id_client !== 'null') ? $id_client : null,
        ':u' => $_SESSION['user_id']
      ]);
      $id_vente = $stmt->fetchColumn();

      foreach ($panier as $item) {
        // Carte cadeau: id_produit vient du JS comme 'SERVICE-GIFT' (string non numérique)
        $id_produit_raw = $item['id_produit'] ?? '';
        $is_gift = !is_numeric($id_produit_raw) || $id_produit_raw === 'SERVICE-GIFT';
        
        $pdo->prepare("
                    INSERT INTO Detail_Vente (id_vente, id_produit, quantite, prix_unitaire, TVA_appliquee)
                    VALUES (:v, :p, :q, :pu, :tva)
                ")->execute([
              ':v' => $id_vente,
              ':p' => $is_gift ? null : (int)$id_produit_raw,
              ':q' => $item['quantite'],
              ':pu' => $item['prix_vente'],
              ':tva' => (float)($item['TVA'] ?? 18)
            ]);

        if (!$is_gift) {
          $pdo->prepare("UPDATE Stock SET quantite = GREATEST(0, quantite - :q) WHERE id_produit = :p")
            ->execute([':q' => $item['quantite'], ':p' => (int)$id_produit_raw]);
        }

        // Gérer la vente de carte cadeau
        if ($is_gift) {
          $new_code = 'CC-' . strtoupper(substr(md5(uniqid()), 0, 8));
          $pdo->prepare("INSERT INTO Carte_Cadeau (code, montant_init, solde, active) VALUES (:c, :m, :m, true)")
            ->execute([':c' => $new_code, ':m' => $item['prix_vente']]);
          // On pourrait stocker ce code dans Detail_Vente si on avait une colonne, sinon on l'affiche juste au retour
          $panier[$item['id_produit']]['generated_code'] = $new_code; // Pour le ticket
        }
      }

      foreach ($paiements as $pay) {
        $mntP = (float) ($pay['montant'] ?? 0);
        if ($mntP > 0) {
          $id_carte_pay = null;
          if ($pay['type'] === 'Carte cadeau' && $code_cc) {
            $sc = $pdo->prepare("SELECT id_carte, solde FROM Carte_Cadeau WHERE code = :c AND active = true");
            $sc->execute([':c' => $code_cc]);
            $carte = $sc->fetch();
            if ($carte) {
              $debit = min($mntP, (float) $carte['solde']);
              $pdo->prepare("UPDATE Carte_Cadeau SET solde = solde - :d WHERE id_carte = :i")
                ->execute([':d' => $debit, ':i' => $carte['id_carte']]);
              $id_carte_pay = $carte['id_carte'];
            }
          }
          $pdo->prepare("INSERT INTO Paiement (id_vente, type_paiement, montant, id_carte) VALUES (:v, :t, :m, :c)")
            ->execute([':v' => $id_vente, ':t' => $pay['type'], ':m' => $mntP, ':c' => $id_carte_pay]);
        }
      }

      if ($id_client && $id_client !== 'null') {
        // Déduction points si utilisé
        $pts_utilises = intval($body['points_utilises'] ?? 0);
        if ($pts_utilises > 0) {
           $pdo->prepare("UPDATE Client SET points_fidelite = GREATEST(0, points_fidelite - :p) WHERE id_client = :i")
               ->execute([':p' => $pts_utilises, ':i' => $id_client]);
        }
        
        // Ajout points pour l'achat (basé sur le total TTC après remise ?)
        // On va rester sur le total TTC de la vente actuelle
        $pts_gagnes = floor(($total_ttc - ($pts_utilises * 10)) / 1000); 
        if ($pts_gagnes > 0) {
          $pdo->prepare("UPDATE Client SET points_fidelite = points_fidelite + :p WHERE id_client = :i")
            ->execute([':p' => $pts_gagnes, ':i' => $id_client]);
        }
      }

      $pdo->commit();
      echo json_encode([
        'success' => true,
        'id_vente' => $id_vente,
        'total' => $total_ttc,
        'points_gagnes' => floor($total_ttc / 1000),
        'message' => '✅ Vente enregistrée !'
      ]);
    } catch (Exception $e) {
      if ($pdo->inTransaction()) $pdo->rollBack();
      echo json_encode(['success' => false, 'message' => 'Erreur : ' . $e->getMessage()]);
    }
    exit;
  }
  // Réimprimer le dernier ticket
  if ($action === 'get_last_vente') {
    $stmt = $pdo->query("
      SELECT v.*, 
             json_agg(json_build_object(
               'nom', p.nom,
               'quantite', dv.quantite,
               'prix_vente', dv.prix_unitaire,
               'sous_total', dv.quantite * dv.prix_unitaire,
               'TVA', dv.TVA_appliquee,
               'poids', COALESCE(p.vendu_au_poids, false)
             )) as lignes,
             (SELECT type_paiement FROM Paiement WHERE id_vente=v.id_vente LIMIT 1) as mode_paiement
      FROM Vente v
      JOIN Detail_Vente dv ON dv.id_vente = v.id_vente
      LEFT JOIN Produit p ON p.id_produit = dv.id_produit
      WHERE v.id_user = " . $_SESSION['user_id'] . "
      GROUP BY v.id_vente
      ORDER BY v.date_vente DESC LIMIT 1
    ");
    $last = $stmt->fetch();
    if ($last) {
      $last['lignes'] = json_decode($last['lignes'], true);
      echo json_encode(['success' => true, 'vente' => $last]);
    } else {
      echo json_encode(['success' => false, 'message' => 'Aucune vente trouvée']);
    }
    exit;
  }
  exit;
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=no">
  <title>SuperGest — PDV Premium</title>
  <link rel="stylesheet" href="../assets/css/style.css">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <style>
    @media print {
      body * { visibility: hidden !important; }
      #ticket-content, #ticket-content * { visibility: visible !important; }
      #ticket-content {
        position: fixed !important;
        left: 0; top: 0;
        width: 80mm;
        font-family: monospace !important;
        font-size: 11pt !important;
        background: white !important;
      }
    }

    :root {
      --pos-bg: #f1f5f9;
      --pos-sidebar: 380px;
    }
    body { background: var(--pos-bg); height: 100vh; overflow: hidden; display: flex; flex-direction: column; }
    
    .pos-header {
      height: 60px; background: #fff; border-bottom: 1px solid var(--border);
      display: flex; align-items: center; justify-content: space-between; padding: 0 24px;
      flex-shrink: 0;
    }
    
    .pos-main { display: flex; flex: 1; overflow: hidden; }
    
    /* Zone Produits (Gauche) */
    .pos-catalog { flex: 1; display: flex; flex-direction: column; padding: 20px; gap: 20px; overflow: hidden; }
    .catalog-search { position: relative; }
    .catalog-search input { 
      padding-left: 44px; height: 54px; font-size: 16px; border-radius: 14px;
      box-shadow: var(--shadow-sm); border: 1px solid var(--border);
    }
    .catalog-search i { position: absolute; left: 16px; top: 16px; color: var(--muted); font-size: 20px; }
    
    .catalog-grid {
      display: grid; grid-template-columns: repeat(auto-fill, minmax(140px, 1fr));
      gap: 16px; overflow-y: auto; padding-bottom: 20px;
    }
    
    .prod-card {
      background: #fff; border-radius: 18px; padding: 15px; text-align: center;
      cursor: pointer; transition: all 0.2s; border: 1px solid var(--border);
      display: flex; flex-direction: column; justify-content: space-between; height: 160px;
    }
    .prod-card:hover { transform: translateY(-3px); box-shadow: var(--shadow-lg); border-color: var(--accent); }
    .prod-card .name { font-weight: 700; font-size: 13px; color: var(--text); line-height: 1.3; }
    .prod-card .price { font-size: 16px; font-weight: 800; color: var(--accent); margin-top: 8px; }
    .prod-card .stock { font-size: 10px; color: var(--muted); margin-top: 4px; }
    .prod-card.low-stock { border-left: 4px solid var(--red); }
    .prod-card.weight-item { border-right: 4px solid var(--violet); }

    /* Zone Panier (Droite) */
    .pos-side {
      width: var(--pos-sidebar); background: #fff; border-left: 1px solid var(--border);
      display: flex; flex-direction: column; box-shadow: -10px 0 30px rgba(0,0,0,0.02);
    }
    
    .side-section { padding: 20px; border-bottom: 1px solid var(--border); }
    .cart-list { flex: 1; overflow-y: auto; padding: 10px 20px; }
    .cart-item {
      display: flex; align-items: center; gap: 12px; padding: 12px 0; border-bottom: 1px solid #f1f5f9;
    }
    .cart-item-info { flex: 1; }
    .cart-item-name { font-size: 13px; font-weight: 600; }
    .cart-item-price { font-size: 12px; color: var(--muted); }
    .cart-item-qty { display: flex; align-items: center; gap: 8px; background: #f8fafc; padding: 4px; border-radius: 8px; }
    .qty-btn { width: 24px; height: 24px; border: none; background: #fff; border-radius: 6px; cursor: pointer; display: flex; align-items: center; justify-content: center; font-weight: bold; }
    .cart-item-total { font-weight: 700; font-size: 14px; color: var(--text); min-width: 60px; text-align: right; }

    .pos-summary { background: #f8fafc; padding: 24px; }
    .sum-row { display: flex; justify-content: space-between; margin-bottom: 8px; font-size: 14px; color: var(--muted); }
    .sum-total { display: flex; justify-content: space-between; margin-top: 10px; font-size: 22px; font-weight: 900; color: var(--text); }
    
    .btn-pay {
      width: 100%; height: 64px; border-radius: 16px; margin-top: 15px;
      background: var(--accent); color: #fff; font-size: 18px; font-weight: 800;
      border: none; cursor: pointer; box-shadow: 0 10px 20px -5px rgba(67, 97, 238, 0.4);
      transition: all 0.2s;
    }
    .btn-pay:hover { background: var(--accent-hov); transform: translateY(-2px); }

    /* Payment Grid */
    .pay-grid { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 8px; margin-top: 15px; }
    .pay-opt {
      padding: 12px; border: 1.5px solid var(--border); border-radius: 12px; text-align: center;
      cursor: pointer; font-size: 11px; font-weight: 700; color: var(--muted);
    }
    .pay-opt i { display: block; font-size: 20px; margin-bottom: 4px; }
    .pay-opt.active { border-color: var(--accent); background: var(--accent-lt); color: var(--accent); }

    /* Modal Weight */
    #modal-weight .modal { max-width: 360px; }
    .weight-input-wrap { text-align: center; padding: 20px 0; }
    .weight-input-wrap input { font-size: 42px; font-weight: 900; text-align: center; width: 200px; border: none; background: transparent; color: var(--accent); outline: none; }
    .weight-unit { font-size: 20px; font-weight: 700; color: var(--muted); margin-left: 8px; }

    /* Animations POS */
    .prod-card { animation: scaleIn 0.3s ease both; }
    .cart-item { animation: fadeUp 0.3s ease both; }

    @media print { 
      body { background: #fff; overflow: visible; }
      .pos-header, .pos-catalog, .pos-side, .modal-overlay:not(#ticket-modal), .modal-header, .modal-footer { display: none !important; }
      #ticket-modal { display: block !important; position: static; background: none; }
      #ticket-modal .modal { box-shadow: none; border: none; max-width: 100%; width: 80mm; padding: 0; margin: 0; }
      #ticket-content { border: none !important; padding: 0 !important; font-family: monospace; font-size: 12px; width: 80mm; }
      .ticket-header { text-align: center; margin-bottom: 5mm; }
      .ticket-divider { border-top: 1px dashed #000; margin: 3mm 0; }
      .ticket-row { display: flex; justify-content: space-between; }
    }
  </style>
</head>
  <body>

  <div class="pos-header">
    <div style="display:flex; align-items:center; gap:12px;">
      <div class="sidebar-logo-icon" style="width:32px; height:32px; font-size:14px; font-weight:800; color:#fff;">S</div>
      <h2 style="font-size:18px; font-weight:800;">SuperGest <span style="color:var(--accent);">POS</span></h2>
    </div>
    <div style="text-align:right;">
      <div style="font-weight:700; font-size:14px;" id="clock">--:--:--</div>
      <div style="font-size:11px; color:var(--muted);"><?= htmlspecialchars($_SESSION['nom'] ?? 'Caissier') ?></div>
    </div>
    <div>
      <button class="btn btn-ghost btn-sm" style="font-size:11px;" onclick="reprintLast()"><i class="bi bi-printer"></i> Réimprimer</button>
      <a href="dashboard.php" class="btn btn-ghost btn-sm" style="font-size:11px;"><i class="bi bi-arrow-left"></i> Retour</a>
    </div>
  </div>

  <div class="pos-main">
    <!-- Zone Catalogue -->
    <div class="pos-catalog">
      <div class="catalog-search">
        <i class="bi bi-search"></i>
        <input type="text" id="search-prod" class="form-control" placeholder="Scanner un produit ou taper son nom..." autofocus>
      </div>
      <div class="catalog-grid" id="products-grid">
        <!-- Produits injectés par JS -->
      </div>
    </div>

    <!-- Zone Panier -->
    <div class="pos-side">
      <div class="side-section" style="padding:15px; background:var(--accent-lt); border-bottom:none;">
        <div style="display:flex; justify-content:space-between; align-items:center;">
          <h3 style="font-size:14px; font-weight:800; color:var(--accent);">🛒 PANIER</h3>
          <span class="badge badge-blue" id="total-items">0 articles</span>
        </div>
      </div>
      
      <div class="cart-list" id="cart-items">
        <div style="text-align:center; padding-top:60px; color:var(--muted);">
          <i class="bi bi-cart3" style="font-size:40px; opacity:0.2; display:block; margin-bottom:10px;"></i>
          Panier vide
        </div>
      </div>

      <div class="pos-summary">
          <!-- Fidélité -->
          <div id="fidelite-section" style="display:none; background:var(--accent-lt); border-radius:12px; padding:12px; margin-bottom:15px; border:1px dashed var(--accent);">
             <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
                <span style="font-size:12px; font-weight:700; color:var(--accent);"><i class="bi bi-star-fill"></i> Points Disponibles</span>
                <span id="p-dispo" style="font-weight:900;">0</span>
             </div>
             <div style="display:flex; gap:8px;">
                <input type="number" id="p-utiliser" class="form-control form-control-sm" placeholder="Points à utiliser" oninput="updateSummary()">
                <button class="btn btn-primary btn-sm" onclick="utiliserTousLesPoints()">Max</button>
             </div>
             <div style="font-size:10px; color:var(--muted); margin-top:5px;">1 point = 10 F de remise</div>
          </div>

          <div class="summary-row">
            <span>Total Articles</span>
            <span id="total-articles">0 F</span>
          </div>
          <div class="summary-row" id="remise-row" style="display:none; color:var(--red);">
            <span>Remise Fidélité</span>
            <span id="total-remise">0 F</span>
          </div>
          <div class="summary-row total">
            <span>À PAYER</span>
            <span id="total-final">0 F</span>
          </div>
        
        <!-- Selection Paiement -->
        <div class="pay-grid">
          <div class="pay-opt active" data-pay="Espèces"><i class="bi bi-cash"></i> Cash</div>
          <div class="pay-opt" data-pay="Carte bancaire"><i class="bi bi-credit-card"></i> Carte</div>
          <div class="pay-opt" data-pay="Mobile Money"><i class="bi bi-phone"></i> Mobile</div>
          <div class="pay-opt" data-pay="Chèque"><i class="bi bi-journal-text"></i> Chèque</div>
          <div class="pay-opt" data-pay="Ticket restaurant"><i class="bi bi-ticket-perforated"></i> T.Resto</div>
          <div class="pay-opt" data-pay="Carte cadeau"><i class="bi bi-gift"></i> Cadeau</div>
        </div>

        <div id="cash-amount-div" style="margin-top:15px;">
           <label class="form-label" style="font-size:11px;">Montant Reçu (FCFA)</label>
           <input type="number" id="p-especes" class="form-control" style="height:50px; font-size:20px; font-weight:800; text-align:center;" value="0">
        </div>

        <div id="giftcard-div" style="display:none; margin-top:15px;">
           <div style="display:flex; gap:8px;">
             <input type="text" id="giftcard-code" class="form-control" placeholder="CODE CARTE">
             <button class="btn btn-primary" id="check-giftcard">Vérifier</button>
           </div>
           <div id="giftcard-info" style="font-size:10px; margin-top:5px;"></div>
        </div>

        <div id="change-div" style="display:none; margin-top:10px; padding:10px; background:#dcfce7; border-radius:10px; border:1px solid #86efac; text-align:center;">
           <div style="font-size:10px; color:#166534; font-weight:700;">RENDU MONNAIE</div>
           <div id="change-amount" style="font-size:24px; font-weight:900; color:#166534;">0 F</div>
        </div>

        <button class="btn-pay" id="validate-btn">TERMINER LA VENTE</button>
      </div>

      <!-- ══ MODAL VENTE CARTE ══ -->
<div class="modal-overlay" id="modal-service-gift">
  <div class="modal">
    <div class="modal-header">
      <h3 class="card-title">🎁 Vendre une Carte Cadeau</h3>
      <button class="btn btn-ghost btn-icon" onclick="closeModal('modal-service-gift')">×</button>
    </div>
    <div class="modal-body">
      <p style="font-size:12px; color:var(--muted); margin-bottom:15px;">La carte sera générée automatiquement après le paiement.</p>
      <div class="form-group">
         <label class="form-label">Montant de la carte (F)</label>
         <input type="number" id="gift-val" class="form-control" placeholder="5000">
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-outline" onclick="closeModal('modal-service-gift')">Annuler</button>
      <button class="btn btn-primary" onclick="ajouterCartePanier()">Ajouter au panier</button>
    </div>
  </div>
</div>
      <div class="side-section" style="padding:15px;">
        <input type="text" id="client-search" class="form-control form-control-sm" placeholder="👤 Associer un client (Nom/Tél)">
        <div id="client-results" style="margin-top:8px;"></div>
        <div id="client-info" style="display:none; background:var(--accent-lt); padding:8px; border-radius:10px; align-items:center; justify-content:space-between;">
           <div style="font-size:12px; font-weight:700; color:var(--accent);">👤 <span id="client-name"></span> (<span id="client-points"></span>)</div>
           <button onclick="clearClient()" style="border:none; background:transparent; font-size:16px; cursor:pointer;">×</button>
        </div>
      </div>
      <div class="pos-actions" style="display:grid; grid-template-columns:1fr 1fr; gap:10px; padding:15px;">
        <button class="btn btn-outline" onclick="openModal('modal-service-gift')"><i class="bi bi-gift" style="margin-right:8px;"></i> Vendre Carte</button>
        <button class="btn btn-outline" onclick="openModal('modal-weight')"><i class="bi bi-scale" style="margin-right:8px;"></i> Pesage Manuel</button>
        <button class="btn btn-outline" style="grid-column: span 2;" onclick="effacerPanier()"><i class="bi bi-trash" style="margin-right:8px;"></i> Vider le panier</button>
      </div>
    </div>
  </div>

  <!-- Modal Poids -->
  <div class="modal-overlay" id="modal-weight">
    <div class="modal">
      <div class="modal-header">
        <span class="modal-title">⚖️ Produit au kilo</span>
      </div>
      <div class="modal-body">
        <p id="weight-prod-name" style="text-align:center; font-weight:700; margin-bottom:10px;"></p>
        <div class="weight-input-wrap">
          <input type="number" id="weight-input" value="1.000" step="0.005" min="0.005">
          <span class="weight-unit">KG</span>
        </div>
        <div style="text-align:center; color:var(--muted); font-size:12px;">Saisissez le poids pesé sur la balance</div>
      </div>
      <div class="modal-footer">
        <button class="btn btn-outline" onclick="closeModalWeight()">Annuler</button>
        <button class="btn btn-primary" id="confirm-weight">Ajouter au panier</button>
      </div>
    </div>
  </div>

  <!-- Modal Ticket -->
  <div class="modal-overlay" id="ticket-modal">
    <div class="modal">
      <div class="modal-header">
        <span class="modal-title">✅ Vente Enregistrée</span>
        <button class="modal-close" onclick="newSale()">×</button>
      </div>
      <div class="modal-body">
        <div id="ticket-content" style="background:#f8fafc; padding:20px; border-radius:12px; font-family:monospace; font-size:12px; max-height:400px; overflow-y:auto; border:1px dashed var(--border);">
           <!-- Ticket injecté -->
        </div>
      </div>
      <div class="modal-footer" style="flex-direction:column; gap:8px; text-align:center;">
        <p style="font-size:11px; color:var(--muted); margin:0;">L'impression démarre automatiquement...</p>
        <div style="display:flex; gap:10px;">
          <button class="btn btn-outline" onclick="window.print()"><i class="bi bi-printer"></i> Réimprimer</button>
          <button class="btn btn-primary" onclick="newSale()"><i class="bi bi-cart-plus"></i> Nouvelle Vente</button>
        </div>
      </div>
    </div>
  </div>

  <script src="../assets/js/app.js"></script>
  <script>
    let panier = [];
    let selectedClient = null;
    let selectedPay = 'Espèces';
    let giftcardData = null;
    let pendingProduct = null;

    // Clock
    setInterval(() => {
      document.getElementById('clock').textContent = new Date().toLocaleTimeString('fr-FR');
    }, 1000);

    // API Wrapper
    const api = async (data) => {
      return await apiCall('vente.php', data.action, data, true);
    };

    // Load Prods
    async function loadProducts(q = '') {
      const prods = await api({ action: 'search_produit', q });
      const grid = document.getElementById('products-grid');
      if (!prods.length) {
        grid.innerHTML = '<div style="grid-column:1/-1; text-align:center; padding:100px; color:var(--muted); opacity:0.5;"><i class="bi bi-search" style="font-size:40px;"></i><br>Aucun résultat</div>';
        return;
      }
      grid.innerHTML = prods.map(p => {
        const isLow = p.quantite <= p.stock_min;
        const isWeight = p.vendu_au_poids;
        return `
          <div class="prod-card ${isLow ? 'low-stock':''} ${isWeight ? 'weight-item':''}" onclick="handleAddToCart(${JSON.stringify(p).replace(/'/g, "&#39;")})">
            <div class="name">${escapeHtml(p.nom)}</div>
            <div>
              <div class="price">${formatNumber(p.prix_vente)} F${isWeight ? '/kg':''}</div>
              <div class="stock">${isWeight ? 'Pesé': 'Dispo: '+p.quantite}</div>
            </div>
          </div>
        `;
      }).join('');
    }
    loadProducts();

    // Auto search + barcode scanner support
    let searchT;
    const searchInput = document.getElementById('search-prod');
    searchInput.addEventListener('input', e => {
      clearTimeout(searchT);
      searchT = setTimeout(() => loadProducts(e.target.value), 300);
    });
    // Barcode scanner: when Enter is pressed in the search field, search immediately
    searchInput.addEventListener('keydown', e => {
      if (e.key === 'Enter') {
        e.preventDefault();
        clearTimeout(searchT);
        loadProducts(searchInput.value);
      }
    });
    // Keep focus on search field for scanner
    document.addEventListener('keydown', e => {
      if (e.key !== 'Enter' && !e.ctrlKey && !e.altKey && e.target === document.body) {
        searchInput.focus();
      }
    });

    // Handle Add (Weight check)
    function handleAddToCart(p) {
      if (p.vendu_au_poids) {
        pendingProduct = p;
        document.getElementById('weight-prod-name').textContent = p.nom;
        document.getElementById('weight-input').value = "1.000";
        document.getElementById('modal-weight').classList.add('open');
        document.getElementById('weight-input').focus();
        document.getElementById('weight-input').select();
      } else {
        addToCart(p, 1);
      }
    }

    document.getElementById('confirm-weight').onclick = () => {
      const q = parseFloat(document.getElementById('weight-input').value);
      if (q > 0 && pendingProduct) {
        addToCart(pendingProduct, q);
        closeModalWeight();
      }
    };

    function closeModalWeight() {
      document.getElementById('modal-weight').classList.remove('open');
      pendingProduct = null;
    }

    // Add To Cart logic
    function addToCart(p, qte) {
      const existing = panier.find(x => x.id_produit === p.id_produit);
      if (existing && !p.vendu_au_poids) {
        existing.quantite += qte;
        existing.sous_total = existing.quantite * existing.prix_vente;
      } else {
        panier.push({
          id_produit: p.id_produit,
          code_barres: p.code_barres || '',
          nom: p.nom,
          prix_vente: parseFloat(p.prix_vente),
          quantite: qte,
          sous_total: qte * parseFloat(p.prix_vente),
          TVA: p.TVA || 18,
          poids: p.vendu_au_poids
        });
      }
      renderCart();
    }

    // Render Cart
    function ajouterCartePanier() {
      const montant = parseFloat(document.getElementById('gift-val').value);
      if (isNaN(montant) || montant <= 0) {
        showToast('Veuillez saisir un montant valide', 'error');
        return;
      }
      addToCart({
        id_produit: 'SERVICE-GIFT',
        nom: 'CARTE CADEAU',
        prix_vente: montant,
        code_barres: 'SERVICE-GIFT',
        vendu_au_poids: false
      }, 1);
      closeModal('modal-service-gift');
      document.getElementById('gift-val').value = '';
    }

    function renderCart() {
      const container = document.getElementById('cart-items');
      if (!panier.length) {
        container.innerHTML = '<div style="text-align:center; padding-top:60px; color:var(--muted);"><i class="bi bi-cart3" style="font-size:40px; opacity:0.2; display:block; margin-bottom:10px;"></i>Panier vide</div>';
      } else {
        container.innerHTML = panier.map((item, i) => `
          <div class="cart-item">
            <div class="cart-item-info">
              <div class="cart-item-name">${escapeHtml(item.nom)}</div>
              <div class="cart-item-price">${item.poids ? item.quantite + ' kg x ' : ''}${formatNumber(item.prix_vente)} F</div>
            </div>
            <div class="cart-item-qty">
              <button class="qty-btn" onclick="updateQty(${i}, ${item.poids ? -0.1 : -1})">-</button>
              <span style="font-weight:700; width:50px; text-align:center;">${item.poids ? item.quantite.toFixed(3) : item.quantite}</span>
              <button class="qty-btn" onclick="updateQty(${i}, ${item.poids ? 0.1 : 1})">+</button>
            </div>
            <div class="cart-item-total">${formatNumber(item.sous_total)} F</div>
          </div>
        `).join('');
      }

      document.getElementById('total-items').textContent = panier.length + ' ligne(s)';
      updateSummary();
    }

    function updateSummary() {
      const tot = panier.reduce((sum, item) => sum + item.sous_total, 0);
      document.getElementById('total-articles').textContent = tot.toLocaleString() + ' F';
      
      // Fidélité
      let remise = 0;
      const pInput = document.getElementById('p-utiliser');
      if (selectedClient && pInput.value > 0) {
         remise = parseInt(pInput.value) * 10;
         if (remise > tot) {
            remise = tot;
            pInput.value = Math.floor(tot / 10);
         }
         document.getElementById('remise-row').style.display = 'flex';
         document.getElementById('total-remise').textContent = '-' + remise.toLocaleString() + ' F';
      } else {
         document.getElementById('remise-row').style.display = 'none';
      }

      const final = Math.max(0, tot - remise);
      document.getElementById('total-final').textContent = final.toLocaleString() + ' F';
      document.getElementById('p-especes').value = final;
      
      if (selectedPay === 'Espèces') calculateChange();
    }

    function utiliserTousLesPoints() {
      if (!selectedClient) return;
      const st = panier.reduce((sum, item) => sum + item.sous_total, 0);
      const maxP = Math.min(selectedClient.points_fidelite, Math.floor(st / 10));
      document.getElementById('p-utiliser').value = maxP;
      updateSummary();
    }

    function updateQty(idx, d) {
      panier[idx].quantite += d;
      if (panier[idx].quantite <= 0) {
        panier.splice(idx, 1);
      } else {
        panier[idx].sous_total = panier[idx].quantite * panier[idx].prix_vente;
      }
      renderCart();
    }

    // Payment Selection
    document.querySelectorAll('.pay-opt').forEach(opt => {
      opt.onclick = () => {
        document.querySelectorAll('.pay-opt').forEach(x => x.classList.remove('active'));
        opt.classList.add('active');
        selectedPay = opt.dataset.pay;
        
        document.getElementById('cash-amount-div').style.display = selectedPay === 'Espèces' ? 'block' : 'none';
        document.getElementById('giftcard-div').style.display = selectedPay === 'Carte cadeau' ? 'block' : 'none';
        document.getElementById('change-div').style.display = 'none';
        
        if (selectedPay === 'Espèces') calculateChange();
      };
    });

    function calculateChange() {
      const total = parseFloat(document.getElementById('total-final').textContent.replace(/\D/g, ''));
      const recu = parseFloat(document.getElementById('p-especes').value) || 0;
      const rendu = recu - total;
      if (rendu >= 0 && recu > 0) {
        document.getElementById('change-amount').textContent = formatNumber(rendu) + ' F';
        document.getElementById('change-div').style.display = 'block';
      } else {
        document.getElementById('change-div').style.display = 'none';
      }
    }
    document.getElementById('p-especes').oninput = calculateChange;

    // Check Giftcard
    document.getElementById('check-giftcard').onclick = async () => {
      const code = document.getElementById('giftcard-code').value.toUpperCase();
      if (!code) return;
      const res = await api({ action: 'check_carte_cadeau', code });
      const info = document.getElementById('giftcard-info');
      if (res.success) {
        giftcardData = res.carte;
        info.innerHTML = `<span style="color:var(--green)">Vérifié - Solde: ${formatNumber(res.carte.solde)} F</span>`;
      } else {
        giftcardData = null;
        info.innerHTML = `<span style="color:var(--red)">${res.message}</span>`;
      }
    };

    // Client Logic
    let clientT;
    document.getElementById('client-search').oninput = e => {
      const q = e.target.value;
      if (q.length < 2) { document.getElementById('client-results').innerHTML = ''; return; }
      clearTimeout(clientT);
      clientT = setTimeout(async () => {
        const clients = await api({ action: 'get_clients', q });
        document.getElementById('client-results').innerHTML = clients.map(c => `
          <div style="padding:8px; background:#fff; border:1px solid var(--border); border-radius:8px; cursor:pointer; margin-bottom:5px;" onclick="selectClient(${JSON.stringify(c).replace(/'/g, "&#39;")})">
            ${escapeHtml(c.nom)} ${escapeHtml(c.prenom)} (${c.points_fidelite} pts)
          </div>
        `).join('');
      }, 300);
    };

    function selectClient(c) {
      selectedClient = c;
      document.getElementById('client-name').textContent = c.nom + ' ' + c.prenom;
      document.getElementById('client-points').textContent = c.points_fidelite + ' pts';
      document.getElementById('p-dispo').textContent = c.points_fidelite;
      document.getElementById('client-info').style.display = 'flex';
      document.getElementById('fidelite-section').style.display = 'block';
      document.getElementById('client-results').innerHTML = '';
      document.getElementById('client-search').style.display = 'none';
      updateSummary();
    }

    function clearClient() {
      selectedClient = null;
      document.getElementById('client-search').style.display = 'block';
      document.getElementById('client-search').value = '';
      document.getElementById('client-info').style.display = 'none';
      document.getElementById('fidelite-section').style.display = 'none';
      document.getElementById('p-utiliser').value = '';
      updateSummary();
    }

    // Finalize Sale
    document.getElementById('validate-btn').onclick = async () => {
      if (!panier.length) { showToast('Le panier est vide.', 'error'); return; }
      const total = parseFloat(document.getElementById('total-final').textContent.replace(/[^0-9]/g, ''));
      const cashRecu = parseFloat(document.getElementById('p-especes').value) || 0;
      
      // Vérification paiement espèces insuffisant
      if (selectedPay === 'Espèces' && cashRecu > 0 && cashRecu < total) {
        showToast(`Montant insuffisant. Il manque ${(total - cashRecu).toLocaleString()} F`, 'error');
        return;
      }
      let payments = [{ type: selectedPay, montant: total, montant_recu: cashRecu }];
      let ccCode = giftcardData?.code;

      const btn = document.getElementById('validate-btn');
      btn.disabled = true;
      btn.textContent = "Traitement...";

      const res = await api({
        action: 'enregistrer_vente',
        panier: panier,
        id_client: selectedClient ? selectedClient.id_client : null,
        points_utilises: document.getElementById('p-utiliser').value || 0,
        paiements: payments,
        code_carte_cadeau: ccCode
      });

      if (res.success) {
        showToast('✅ Vente enregistrée !', 'success');
        showTicket(res);
      } else {
        showToast(res.message || 'Erreur lors de la vente', 'error');
        btn.disabled = false;
        btn.textContent = "TERMINER LA VENTE";
      }
    };

    function showTicket(res) {
      const now = new Date().toLocaleString('fr-FR');
      const cashReceived = parseFloat(document.getElementById('p-especes')?.value || 0);
      const rendu = cashReceived > res.total ? cashReceived - res.total : 0;
      let t = `
        <div style="font-family:monospace; font-size:12px; max-width:300px; margin:0 auto;">
          <div style="text-align:center; margin-bottom:8px;">
            <div style="font-size:18px; font-weight:900;">SUPERGEST</div>
            <div style="font-size:10px;">Commerce Moderne</div>
            <div style="border-top:1px dashed #000; margin:6px 0;"></div>
          </div>
          <div style="font-size:10px; margin-bottom:6px;">
            Ticket N°: <strong>#${res.id_vente}</strong><br>
            Date: ${now}<br>
            Mode: ${selectedPay}
            ${selectedClient ? '<br>Client: ' + escapeHtml(selectedClient.nom + ' ' + selectedClient.prenom) : ''}
          </div>
          <div style="border-top:1px dashed #000; margin:6px 0;"></div>
          <table style="width:100%; border-collapse:collapse; font-size:11px;">
            <thead><tr>
              <th style="text-align:left;">Article</th>
              <th style="text-align:center;">Qté</th>
              <th style="text-align:right;">P.U</th>
              <th style="text-align:right;">Total</th>
            </tr></thead>
            <tbody>`;
      panier.forEach(p => {
        const qteStr = p.poids ? p.quantite.toFixed(3) + ' kg' : p.quantite;
        t += `<tr>
          <td>${escapeHtml(p.nom)}</td>
          <td style="text-align:center;">${qteStr}</td>
          <td style="text-align:right;">${formatNumber(p.prix_vente)} F</td>
          <td style="text-align:right;">${formatNumber(p.sous_total)} F</td>
        </tr>`;
      });
      t += `</tbody></table>
          <div style="border-top:1px dashed #000; margin:6px 0;"></div>
          <div style="display:flex; justify-content:space-between; font-weight:900; font-size:14px;">
            <span>TOTAL TTC</span><span>${formatNumber(res.total)} F</span>
          </div>`;
      if (selectedPay === 'Espèces' && rendu > 0) {
        t += `<div style="display:flex; justify-content:space-between; font-size:12px; color:#166534;">
          <span>Reçu</span><span>${formatNumber(cashReceived)} F</span>
        </div>
        <div style="display:flex; justify-content:space-between; font-size:12px; color:#166534; font-weight:700;">
          <span>Rendu</span><span>${formatNumber(rendu)} F</span>
        </div>`;
      }
      if (selectedClient) {
        t += `<div style="border-top:1px dashed #000; margin:6px 0;"></div>
          <div style="font-size:10px;">🌟 Points gagnés : +${res.points_gagnes} pts</div>`;
      }
      t += `
          <div style="border-top:1px dashed #000; margin:6px 0;"></div>
          <div style="text-align:center; font-size:10px;">Merci de votre visite !<br>À bientôt chez SuperGest</div>
        </div>`;

      document.getElementById('ticket-content').innerHTML = t;
      document.getElementById('ticket-modal').classList.add('open');

      // Impression dans une fenêtre dédiée (plus fiable que window.print() sur la page principale)
      printTicket(t);
    }

    function printTicket(ticketHtml) {
      const pw = window.open('', '_blank', 'width=380,height=650,scrollbars=no,toolbar=no,menubar=no');
      if (!pw) {
        // Popup bloqué — fallback sur window.print()
        showToast("Autorisez les popups pour imprimer automatiquement.", 'error');
        return;
      }
      pw.document.write(`
        <!DOCTYPE html>
        <html lang="fr">
        <head>
          <meta charset="UTF-8">
          <title>Ticket de Caisse — SuperGest</title>
          <style>
            * { box-sizing: border-box; margin: 0; padding: 0; }
            body {
              font-family: 'Courier New', monospace;
              font-size: 12px;
              width: 80mm;
              padding: 10px;
              color: #000;
              background: #fff;
            }
            table { width: 100%; border-collapse: collapse; }
            th, td { padding: 2px 0; font-size: 11px; }
            th { font-weight: 700; border-bottom: 1px solid #000; }
            .center { text-align: center; }
            .right { text-align: right; }
            .bold { font-weight: 700; }
            .dashed { border-top: 1px dashed #000; margin: 6px 0; }
            @media print {
              @page { margin: 0; size: 80mm auto; }
              body { padding: 5px; }
            }
          </style>
        </head>
        <body>
          ${ticketHtml}
          <script>
            window.onload = function() {
              setTimeout(function() {
                window.print();
                setTimeout(function() { window.close(); }, 800);
              }, 300);
            };
          <\/script>
        </body>
        </html>
      `);
      pw.document.close();

      // Réinitialiser la vente après impression
      setTimeout(() => newSale(), 1200);
    }


    function newSale() {
      panier = [];
      selectedClient = null;
      giftcardData = null;
      renderCart();
      clearClient();
      document.getElementById('ticket-modal').classList.remove('open');
      document.getElementById('validate-btn').disabled = false;
      document.getElementById('validate-btn').textContent = "TERMINER LA VENTE";
      document.getElementById('p-especes').value = 0;
      document.getElementById('giftcard-code').value = '';
      document.getElementById('giftcard-info').innerHTML = '';
      document.getElementById('change-div').style.display = 'none';
      // Redonner le focus au champ de scan
      document.getElementById('search-prod').focus();
    }

    async function reprintLast() {
      const res = await api({ action: 'get_last_vente' });
      if (!res.success) { showToast(res.message || 'Aucune vente à réimprimer', 'error'); return; }
      const v = res.vente;
      // Reconstruct panier temporaire pour la fonction showTicket
      const savedPanier = panier;
      const savedPay = selectedPay;
      const savedClient = selectedClient;
      panier = v.lignes;
      selectedPay = v.mode_paiement || 'Espèces';
      selectedClient = null;
      const fakeRes = {
        id_vente: v.id_vente,
        total: v.total,
        points_gagnes: 0
      };
      showTicket(fakeRes);
      // Restaurer l'état après
      setTimeout(() => {
        panier = savedPanier;
        selectedPay = savedPay;
        selectedClient = savedClient;
      }, 500);
    }

    function formatNumber(n) { return new Intl.NumberFormat('fr-FR').format(Math.round(n)); }
    function escapeHtml(s) { return s ? s.replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":"&#39;"}[m])) : ''; }
  </script>
  <style>
    .spinner {
      display: inline-block;
      width: 18px;
      height: 18px;
      border: 2px solid white;
      border-top-color: transparent;
      border-radius: 50%;
      animation: spin 0.6s linear infinite;
      margin-right: 8px;
    }
    @keyframes spin { to { transform: rotate(360deg); } }
  </style>
</body>
</html>