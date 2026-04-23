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
        if ($action === 'add') {
            $pdo->prepare("INSERT INTO Fournisseur (nom, contact, telephone, email, adresse, delai_livraison, conditions_achat) VALUES (:nom,:contact,:tel,:email,:adresse,:delai,:conditions)")
                ->execute([
                    ':nom'        => trim($_POST['nom'] ?? ''),
                    ':contact'    => trim($_POST['contact'] ?? '') ?: null,
                    ':tel'        => trim($_POST['telephone'] ?? '') ?: null,
                    ':email'      => trim($_POST['email'] ?? '') ?: null,
                    ':adresse'    => trim($_POST['adresse'] ?? '') ?: null,
                    ':delai'      => intval($_POST['delai'] ?? 7),
                    ':conditions' => trim($_POST['conditions'] ?? '') ?: null,
                ]);
            echo json_encode(['success' => true, 'message' => 'Fournisseur ajouté !']);
        } elseif ($action === 'edit') {
            $pdo->prepare("UPDATE Fournisseur SET nom=:nom, contact=:contact, telephone=:tel, email=:email, adresse=:adresse, delai_livraison=:delai, conditions_achat=:conditions WHERE id_fournisseur=:id")
                ->execute([
                    ':nom'        => trim($_POST['nom'] ?? ''),
                    ':contact'    => trim($_POST['contact'] ?? '') ?: null,
                    ':tel'        => trim($_POST['telephone'] ?? '') ?: null,
                    ':email'      => trim($_POST['email'] ?? '') ?: null,
                    ':adresse'    => trim($_POST['adresse'] ?? '') ?: null,
                    ':delai'      => intval($_POST['delai'] ?? 7),
                    ':conditions' => trim($_POST['conditions'] ?? '') ?: null,
                    ':id'         => intval($_POST['id']),
                ]);
            echo json_encode(['success' => true, 'message' => 'Fournisseur modifié']);
        } elseif ($action === 'delete') {
            $pdo->prepare("DELETE FROM Fournisseur WHERE id_fournisseur=:id")->execute([':id' => intval($_POST['id'])]);
            echo json_encode(['success' => true, 'message' => 'Fournisseur supprimé']);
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
$where  = $search ? "WHERE f.nom ILIKE :q OR f.contact ILIKE :q OR f.email ILIKE :q" : "";
$params = $search ? [':q' => "%$search%"] : [];

$stmt = $pdo->prepare("
    SELECT f.*,
           (SELECT COUNT(*) FROM Commande c WHERE c.id_fournisseur=f.id_fournisseur) as nb_commandes
    FROM Fournisseur f $where ORDER BY f.nom
");
$stmt->execute($params);
$fournisseurs = $stmt->fetchAll();

// ── Page HTML ─────────────────────────────────────────────────────────
$pageTitle = 'Fournisseurs';
$pageIcon  = '';

ob_start();
?>

<div class="page-content">

  <div class="page-header">
    <div class="page-header-left">
      <h1 class="page-header-title">Gestion des Fournisseurs</h1>
      <p class="page-header-sub">Répertoire des fournisseurs et conditions d'approvisionnement.</p>
    </div>
    <div class="page-header-actions">
        <form method="GET" style="display:flex;gap:10px;">
          <input type="text" name="q" value="<?= htmlspecialchars($search) ?>" class="form-control" placeholder="Rechercher un fournisseur..." style="width:240px;">
          <button type="submit" class="btn btn-outline">Filtrer</button>
        </form>
        <button class="btn btn-primary" onclick="openModal('modal-add')"><i class="bi bi-patch-plus"></i> Nouveau Fournisseur</button>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <span class="card-title">Partenaires Commerciaux</span>
      <span class="badge badge-blue"><?= count($fournisseurs) ?> fournisseur(s)</span>
    </div>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Fournisseur / Contact</th>
            <th>Coordonnées</th>
            <th>Logistique</th>
            <th style="text-align:center;">Commandes</th>
            <th style="text-align:right;">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($fournisseurs)): ?>
          <tr><td colspan="5" style="text-align:center;padding:60px;color:var(--muted);">
            <div style="font-size:3rem;margin-bottom:15px;opacity:0.3;"></div>
            <strong style="font-size:16px;">Aucun fournisseur enregistré</strong>
          </td></tr>
          <?php else: foreach ($fournisseurs as $f): ?>
          <tr>
            <td>
              <div style="font-weight:800; color:var(--text); font-size:14px;"><?= htmlspecialchars($f['nom']) ?></div>
              <div style="font-size:11px; color:var(--muted);"><?= htmlspecialchars($f['contact'] ?? 'Pas de contact direct') ?></div>
            </td>
            <td>
              <div style="font-weight:600; font-size:12px; color:var(--text-2);"><?= htmlspecialchars($f['telephone'] ?? '—') ?></div>
              <div style="font-size:11px; color:var(--muted);"><?= htmlspecialchars($f['email'] ?? '') ?></div>
            </td>
            <td>
              <div style="font-size:12px; font-weight:700;"><span class="badge badge-blue">⏱ <?= $f['delai_livraison'] ?> jours</span></div>
              <div style="font-size:10px; color:var(--muted); margin-top:2px;"><?= htmlspecialchars($f['adresse'] ?? '') ?></div>
            </td>
            <td style="text-align:center;"><span class="badge badge-purple"><?= $f['nb_commandes'] ?> bons</span></td>
            <td style="text-align:right;">
              <div style="display:flex;justify-content:flex-end;gap:8px;">
                <a href="commandes.php?fournisseur=<?= $f['id_fournisseur'] ?>" class="btn btn-ghost btn-icon" title="Historique Commandes"><i class="bi bi-journal-text"></i></a>
                <button class="btn btn-ghost btn-icon" title="Modifier" onclick="editF(<?= htmlspecialchars(json_encode($f)) ?>)"><i class="bi bi-pencil-square"></i></button>
                <button class="btn btn-ghost btn-icon" style="color:var(--red);" title="Supprimer" onclick="deleteF(<?= $f['id_fournisseur'] ?>,'<?= addslashes($f['nom']) ?>')"><i class="bi bi-trash3"></i></button>
              </div>
            </td>
          </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>

</div><!-- /page-content -->

<!-- ══ MODAL AJOUT ══ -->
<div class="modal-overlay" id="modal-add">
  <div class="modal modal-lg">
    <div class="modal-header">
      <span class="modal-title"> Nouveau Fournisseur</span>
      <button class="modal-close" onclick="closeModal('modal-add')">×</button>
    </div>
    <div class="modal-body">
      <div class="form-row">
        <div class="form-group"><label class="form-label">Nom *</label><input type="text" id="a-nom" class="form-control" placeholder="Ex: Nestlé Côte d'Ivoire"></div>
        <div class="form-group"><label class="form-label">Contact (représentant)</label><input type="text" id="a-contact" class="form-control" placeholder="Ex: Jean Dupont"></div>
      </div>
      <div class="form-row">
        <div class="form-group"><label class="form-label">Téléphone</label><input type="text" id="a-tel" class="form-control" placeholder="Ex: +225 27 21 00 00 00"></div>
        <div class="form-group"><label class="form-label">Email</label><input type="email" id="a-email" class="form-control" placeholder="Ex: commercial@nestle.ci"></div>
      </div>
      <div class="form-group"><label class="form-label">Adresse</label><input type="text" id="a-adresse" class="form-control" placeholder="Ex: Abidjan, Plateau"></div>
      <div class="form-row">
        <div class="form-group"><label class="form-label">Délai livraison (jours)</label><input type="number" id="a-delai" class="form-control" value="7" min="1"></div>
        <div class="form-group"><label class="form-label">Conditions d'achat</label><input type="text" id="a-conditions" class="form-control" placeholder="Ex: Remise 5% > 100k FCFA"></div>
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-outline" onclick="closeModal('modal-add')">Annuler</button>
      <button class="btn btn-primary" onclick="saveF()">💾 Enregistrer</button>
    </div>
  </div>
</div>

<!-- ══ MODAL MODIFICATION ══ -->
<div class="modal-overlay" id="modal-edit">
  <div class="modal modal-lg">
    <div class="modal-header">
      <span class="modal-title"> Modifier Fournisseur</span>
      <button class="modal-close" onclick="closeModal('modal-edit')">×</button>
    </div>
    <div class="modal-body">
      <input type="hidden" id="e-id">
      <div class="form-row">
        <div class="form-group"><label class="form-label">Nom *</label><input type="text" id="e-nom" class="form-control"></div>
        <div class="form-group"><label class="form-label">Contact</label><input type="text" id="e-contact" class="form-control"></div>
      </div>
      <div class="form-row">
        <div class="form-group"><label class="form-label">Téléphone</label><input type="text" id="e-tel" class="form-control"></div>
        <div class="form-group"><label class="form-label">Email</label><input type="email" id="e-email" class="form-control"></div>
      </div>
      <div class="form-group"><label class="form-label">Adresse</label><input type="text" id="e-adresse" class="form-control"></div>
      <div class="form-row">
        <div class="form-group"><label class="form-label">Délai livraison (jours)</label><input type="number" id="e-delai" class="form-control" min="1"></div>
        <div class="form-group"><label class="form-label">Conditions d'achat</label><input type="text" id="e-conditions" class="form-control"></div>
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-outline" onclick="closeModal('modal-edit')">Annuler</button>
      <button class="btn btn-primary" onclick="updateF()">💾 Mettre à jour</button>
    </div>
  </div>
</div>

<script>
async function post(action, data) {
  return await apiCall('fournisseurs.php', action, data);
}
async function saveF() {
  const nom = document.getElementById('a-nom').value.trim();
  if (!nom) { showToast('Nom obligatoire', 'error'); return; }
  const d = await post('add', {
    nom, contact: document.getElementById('a-contact').value, telephone: document.getElementById('a-tel').value,
    email: document.getElementById('a-email').value, adresse: document.getElementById('a-adresse').value,
    delai: document.getElementById('a-delai').value, conditions: document.getElementById('a-conditions').value,
  });
  if (d.success) { showToast(d.message, 'success'); closeModal('modal-add'); setTimeout(() => location.reload(), 900); }
}
function editF(f) {
  document.getElementById('e-id').value         = f.id_fournisseur;
  document.getElementById('e-nom').value        = f.nom;
  document.getElementById('e-contact').value    = f.contact || '';
  document.getElementById('e-tel').value        = f.telephone || '';
  document.getElementById('e-email').value      = f.email || '';
  document.getElementById('e-adresse').value    = f.adresse || '';
  document.getElementById('e-delai').value      = f.delai_livraison;
  document.getElementById('e-conditions').value = f.conditions_achat || '';
  openModal('modal-edit');
}
async function updateF() {
  const nom = document.getElementById('e-nom').value.trim();
  if (!nom) { showToast('Nom obligatoire', 'error'); return; }
  const d = await post('edit', {
    id: document.getElementById('e-id').value, nom,
    contact: document.getElementById('e-contact').value, telephone: document.getElementById('e-tel').value,
    email: document.getElementById('e-email').value, adresse: document.getElementById('e-adresse').value,
    delai: document.getElementById('e-delai').value, conditions: document.getElementById('e-conditions').value,
  });
  if (d.success) { showToast(d.message, 'success'); closeModal('modal-edit'); setTimeout(() => location.reload(), 900); }
}
async function deleteF(id, nom) {
  confirmAction(`Supprimer le fournisseur "${nom}" ?`, async () => {
    const d = await post('delete', { id });
    if (d.success) { showToast(d.message, 'success'); setTimeout(() => location.reload(), 900); }
  });
}
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../includes/layout.php';
?>
