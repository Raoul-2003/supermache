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
            $code    = strtoupper(trim($_POST['code'] ?? ''));
            $montant = floatval($_POST['montant'] ?? 0);
            $expire  = trim($_POST['expire'] ?? '') ?: null;
            if (empty($code)) { echo json_encode(['success'=>false,'message'=>'Code obligatoire']); exit; }
            if ($montant <= 0) { echo json_encode(['success'=>false,'message'=>'Montant invalide']); exit; }
            $pdo->prepare("INSERT INTO Carte_Cadeau (code, montant_init, solde, expire_le, active)
                           VALUES (:code, :m, :m, :exp, true)")
                ->execute([':code'=>$code,':m'=>$montant,':exp'=>$expire]);
            echo json_encode(['success'=>true,'message'=>"Carte cadeau $code créée ($montant FCFA)"]);

        } elseif ($action === 'check') {
            $code = strtoupper(trim($_POST['code'] ?? ''));
            $stmt = $pdo->prepare("SELECT * FROM Carte_Cadeau WHERE code=:code");
            $stmt->execute([':code'=>$code]);
            $carte = $stmt->fetch();
            if (!$carte) { echo json_encode(['success'=>false,'message'=>'Code introuvable']); exit; }
            echo json_encode(['success'=>true,'carte'=>$carte]);

        } elseif ($action === 'toggle') {
            $id = intval($_POST['id']);
            $pdo->prepare("UPDATE Carte_Cadeau SET active = NOT active WHERE id_carte=:id")->execute([':id'=>$id]);
            echo json_encode(['success'=>true,'message'=>'Statut modifié']);

        } elseif ($action === 'recharger') {
            $id      = intval($_POST['id']);
            $montant = floatval($_POST['montant'] ?? 0);
            if ($montant <= 0) { echo json_encode(['success'=>false,'message'=>'Montant invalide']); exit; }
            $pdo->prepare("UPDATE Carte_Cadeau SET solde=solde+:m, montant_init=montant_init+:m WHERE id_carte=:id")
                ->execute([':m'=>$montant,':id'=>$id]);
            echo json_encode(['success'=>true,'message'=>"Carte rechargée de $montant FCFA"]);

        } elseif ($action === 'delete') {
            $id = intval($_POST['id']);
            $pdo->prepare("DELETE FROM Carte_Cadeau WHERE id_carte=:id")->execute([':id'=>$id]);
            echo json_encode(['success'=>true,'message'=>'Carte supprimée']);

        } else {
            echo json_encode(['success'=>false,'message'=>'Action inconnue']);
        }
    } catch (PDOException $e) {
        echo json_encode(['success'=>false,'message'=>'Erreur BDD : '.$e->getMessage()]);
    }
    exit;
}

// ── Données ───────────────────────────────────────────────────────────
$cartes = $pdo->query("
    SELECT cc.*,
           (SELECT SUM(pa.montant) FROM Paiement pa WHERE pa.id_carte=cc.id_carte) as total_utilise
    FROM Carte_Cadeau cc
    ORDER BY cc.created_at DESC
")->fetchAll();

// Stats
$total_cartes  = count($cartes);
$actives       = array_filter($cartes, fn($c) => $c['active'] && (!$c['expire_le'] || $c['expire_le'] >= date('Y-m-d')));
$solde_total   = array_sum(array_column($cartes, 'solde'));
$utilise_total = array_sum(array_column($cartes, 'total_utilise'));

// ── Page HTML ─────────────────────────────────────────────────────────
$pageTitle = 'Cartes Cadeaux';
$pageIcon  = '';

ob_start();
?>

<div class="page-content">

  <div class="page-header">
    <div class="page-header-left">
      <h1 class="page-header-title"> Cartes Cadeaux</h1>
      <p class="page-header-sub">Créez et suivez les titres de paiement prépayés pour vos clients fidèles.</p>
    </div>
    <div class="page-header-actions">
      <button class="btn btn-outline" onclick="verifierCartePrompt()">
        <i class="bi bi-search"></i> Vérifier un code
      </button>
      <button class="btn btn-primary" onclick="openModal('modal-add')">
        <i class="bi bi-gift-fill"></i> Nouvelle Carte
      </button>
    </div>
  </div>

  <!-- KPI Cards -->
  <div class="stats-grid">
    <div class="stat-card">
      <div class="stat-icon blue"><i class="bi bi-card-checklist"></i></div>
      <div class="stat-data">
        <div class="stat-label">Cartes Émises</div>
        <div class="stat-value" data-count="<?= $total_cartes ?>">0</div>
        <div class="stat-label" style="font-size:10px; opacity:0.6;">Total historique</div>
      </div>
    </div>
    <div class="stat-card">
      <div class="stat-icon green"><i class="bi bi-check-circle"></i></div>
      <div class="stat-data">
        <div class="stat-label">Cartes Actives</div>
        <div class="stat-value" data-count="<?= count($actives) ?>">0</div>
        <div class="stat-label" style="font-size:10px; color:var(--green);">Prêtes à l'emploi</div>
      </div>
    </div>
    <div class="stat-card">
      <div class="stat-icon yellow"><i class="bi bi-piggy-bank"></i></div>
      <div class="stat-data">
        <div class="stat-label">Solde Circulant</div>
        <div class="stat-value" data-count="<?= $solde_total ?>" data-suffix=" F">0 F</div>
        <div class="stat-label" style="font-size:10px; opacity:0.6;">Dette client totale</div>
      </div>
    </div>
    <div class="stat-card">
      <div class="stat-icon purple"><i class="bi bi-cart-check"></i></div>
      <div class="stat-data">
        <div class="stat-label">Total Consommé</div>
        <div class="stat-value" data-count="<?= $utilise_total ?>" data-suffix=" F">0 F</div>
        <div class="stat-label" style="font-size:10px; opacity:0.6;">Chiffre encaissé</div>
      </div>
    </div>
  </div>

  <!-- Tableau Cartes -->
  <div class="card">
    <div class="card-header">
      <span class="card-title">Inventaire des Titres</span>
      <span class="badge badge-blue">Sécurisé</span>
    </div>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Code Carte / Création</th>
            <th>Solde Actuel</th>
            <th style="width:180px;">Consommation</th>
            <th>Expiration</th>
            <th style="text-align:center;">Statut</th>
            <th style="text-align:right;">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($cartes)): ?>
          <tr><td colspan="6" style="text-align:center;padding:60px;color:var(--muted);">
            <div style="font-size:3rem;margin-bottom:15px;opacity:0.3;"></div>
            <strong>Aucune carte émise</strong>
          </td></tr>
          <?php else: foreach ($cartes as $c): 
              $is_expired = $c['expire_le'] && $c['expire_le'] < date('Y-m-d');
              $active = $c['active'] && !$is_expired;
              $pct = $c['montant_init'] > 0 ? round(($c['solde'] / $c['montant_init']) * 100) : 0;
              $bc = $active ? 'green' : ($is_expired ? 'red' : 'gray');
              $bl = $active ? 'VALIDE' : ($is_expired ? 'EXPIRÉ' : 'OFF');
          ?>
          <tr>
            <td>
              <div style="font-family:monospace; font-weight:800; font-size:15px; color:var(--accent);"><?= htmlspecialchars($c['code']) ?></div>
              <div style="font-size:11px; color:var(--muted);"><?= date('d/m/Y', strtotime($c['created_at'])) ?></div>
            </td>
            <td>
              <div style="font-weight:700; color:var(--text);"><?= number_format($c['solde'], 0, ',', ' ') ?> F</div>
              <div style="font-size:11px; color:var(--muted);">Initial: <?= number_format($c['montant_init'], 0, ',', ' ') ?> F</div>
            </td>
            <td>
              <div class="d-flex align-items-center gap-2">
                <div style="flex:1; height:6px; background:var(--surface-3); border-radius:10px; overflow:hidden; border:1px solid var(--border);">
                  <div style="width:<?= $pct ?>%; height:100%; background:var(--accent); border-radius:10px;"></div>
                </div>
                <span style="font-size:11px; font-weight:700; color:var(--muted);"><?= $pct ?>%</span>
              </div>
            </td>
            <td>
              <?php if ($c['expire_le']): ?>
                <div style="font-weight:600; font-size:13px; color:<?= $is_expired ? 'var(--red)' : 'var(--text-2)' ?>;">
                  <?= date('d/m/Y', strtotime($c['expire_le'])) ?>
                </div>
              <?php else: ?>
                <span style="font-size:11px; color:var(--muted); font-style:italic;">Sans limite</span>
              <?php endif; ?>
            </td>
            <td style="text-align:center;"><span class="badge badge-<?= $bc ?>"><?= $bl ?></span></td>
            <td style="text-align:right;">
              <div style="display:flex; justify-content:flex-end; gap:8px;">
                <button class="btn btn-ghost btn-icon" onclick="rechargerCarte(<?= $c['id_carte'] ?>, '<?= $c['code'] ?>')" title="Recharger"><i class="bi bi-plus-circle-fill"></i></button>
                <button class="btn btn-ghost btn-icon" onclick="toggleCarte(<?= $c['id_carte'] ?>)" title="On/Off"><i class="bi bi-power"></i></button>
                <button class="btn btn-ghost btn-icon" style="color:var(--red);" onclick="deleteCarte(<?= $c['id_carte'] ?>, '<?= $c['code'] ?>')" title="Supprimer"><i class="bi bi-trash3"></i></button>
              </div>
            </td>
          </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>

</div><!-- /page-content -->

<!-- ══ MODAL ADD ══ -->
<div class="modal-overlay" id="modal-add">
  <div class="modal">
    <div class="modal-header">
      <h3 class="card-title"> Nouvelle Carte Cadeau</h3>
      <button class="btn btn-ghost btn-icon" onclick="closeModal('modal-add')"><svg viewBox="0 0 24 24"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg></button>
    </div>
    <div class="modal-body">
      <div class="form-group">
        <label class="form-label">Code de la Carte *</label>
        <div style="display:flex; gap:8px;">
          <input type="text" id="a-code" class="form-control" placeholder="Ex: NOEL-2025-XXXX" style="text-transform:uppercase;">
          <button class="btn btn-outline btn-sm" onclick="genCode()">Auto</button>
        </div>
      </div>
      <div class="form-group">
        <label class="form-label">Montant (FCFA) *</label>
        <input type="number" id="a-montant" class="form-control" placeholder="5000">
      </div>
      <div class="form-group">
        <label class="form-label">Date d'Expiration (Optionnel)</label>
        <input type="date" id="a-expire" class="form-control">
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-outline" onclick="closeModal('modal-add')">Annuler</button>
      <button class="btn btn-primary" onclick="createCarte()">Créer la carte</button>
    </div>
  </div>
</div>

<!-- ══ MODAL RECHARGE ══ -->
<div class="modal-overlay" id="modal-recharge">
  <div class="modal">
    <div class="modal-header">
      <h3 class="card-title"> Recharger une Carte</h3>
      <button class="btn btn-ghost btn-icon" onclick="closeModal('modal-recharge')"><svg viewBox="0 0 24 24"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg></button>
    </div>
    <div class="modal-body">
      <input type="hidden" id="r-id">
      <h4 id="r-code-display" style="text-align:center; font-family:monospace; margin-bottom:20px; color:var(--accent);"></h4>
      <div class="form-group">
        <label class="form-label">Montant à Ajouter (FCFA) *</label>
        <input type="number" id="r-montant" class="form-control" placeholder="2000">
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-outline" onclick="closeModal('modal-recharge')">Annuler</button>
      <button class="btn btn-primary" onclick="doRecharge()">Confirmer la recharge</button>
    </div>
  </div>
</div>

<script>
async function apiPost(action, data = {}) {
  return await apiCall('cartes_cadeaux.php', action, data);
}

function genCode() {
  const c = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
  let res = 'CC-';
  for(let i=0; i<8; i++) res += c.charAt(Math.floor(Math.random() * c.length));
  document.getElementById('a-code').value = res;
}

async function createCarte() {
  const code = document.getElementById('a-code').value.trim();
  const m = document.getElementById('a-montant').value;
  const e = document.getElementById('a-expire').value;
  if(!code || !m) { showToast('Champs obligatoires manquants', 'error'); return; }
  const d = await apiPost('create', { code, montant: m, expire: e });
  if (d.success) { 
    showToast(d.message, 'success'); 
    closeModal('modal-add');
    setTimeout(() => location.reload(), 800); 
  }
}

function rechargerCarte(id, code) {
  document.getElementById('r-id').value = id;
  document.getElementById('r-code-display').textContent = code;
  document.getElementById('r-montant').value = '';
  openModal('modal-recharge');
}

async function doRecharge() {
  const id = document.getElementById('r-id').value;
  const m = document.getElementById('r-montant').value;
  if(!m) { showToast('Saisissez un montant', 'error'); return; }
  const d = await apiPost('recharger', { id, montant: m });
  if (d.success) { 
    showToast(d.message, 'success'); 
    closeModal('modal-recharge');
    setTimeout(() => location.reload(), 800); 
  }
}

async function toggleCarte(id) {
  const d = await apiPost('toggle', { id });
  if (d.success) { showToast(d.message, 'success'); setTimeout(() => location.reload(), 600); }
}

async function deleteCarte(id, code) {
  if (!confirm(`Supprimer définitivement la carte ${code} ?`)) return;
  const d = await apiPost('delete', { id });
  if (d.success) { showToast(d.message, 'success'); setTimeout(() => location.reload(), 600); }
}

async function verifierCartePrompt() {
  const c = prompt('Code de la carte :');
  if(!c) return;
  const d = await apiPost('check', { code: c });
  if(d.success) {
    alert(`Carte: ${d.carte.code}\nSolde: ${Number(d.carte.solde).toLocaleString()} F\nStatut: ${d.carte.active ? 'Active':'Inactive'}`);
  }
}
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../includes/layout.php';
?>
