<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
canAccess('directeur') or die('Accès refusé');
require_once __DIR__ . '/../includes/db.php';
$pdo = getDB();

// ── AJAX ──────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_SERVER['HTTP_X_REQUESTED_WITH'])) {
    ini_set('display_errors', 0);
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'add') {
            $mdp = $_POST['mot_de_passe'] ?? '';
            if (strlen($mdp) < 6) {
                echo json_encode(['success' => false, 'message' => 'Mot de passe trop court (min 6 caractères)']);
                exit;
            }
            $pdo->prepare("INSERT INTO Utilisateur (nom, role, mot_de_passe) VALUES (:nom,:role,:mdp)")
                ->execute([
                    ':nom'  => trim($_POST['nom']),
                    ':role' => $_POST['role'],
                    ':mdp'  => password_hash($mdp, PASSWORD_DEFAULT),
                ]);
            echo json_encode(['success' => true, 'message' => 'Utilisateur créé avec succès']);
        } elseif ($action === 'edit') {
            $pdo->prepare("UPDATE Utilisateur SET nom=:nom, role=:role WHERE id_user=:id")
                ->execute([
                    ':nom'  => trim($_POST['nom']),
                    ':role' => $_POST['role'],
                    ':id'   => intval($_POST['id']),
                ]);
            echo json_encode(['success' => true, 'message' => 'Utilisateur modifié']);
        } elseif ($action === 'reset_password') {
            $mdp = $_POST['mot_de_passe'] ?? '';
            if (strlen($mdp) < 6) {
                echo json_encode(['success' => false, 'message' => 'Mot de passe trop court (min 6 caractères)']);
                exit;
            }
            $pdo->prepare("UPDATE Utilisateur SET mot_de_passe=:mdp WHERE id_user=:id")
                ->execute([':mdp' => password_hash($mdp, PASSWORD_DEFAULT), ':id' => intval($_POST['id'])]);
            echo json_encode(['success' => true, 'message' => 'Mot de passe réinitialisé']);
        } elseif ($action === 'delete') {
            $pdo->prepare("DELETE FROM Utilisateur WHERE id_user=:id")
                ->execute([':id' => intval($_POST['id'])]);
            echo json_encode(['success' => true, 'message' => 'Utilisateur supprimé']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Action inconnue']);
        }
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Erreur BDD : ' . $e->getMessage()]);
    }
    exit;
}

// ── Données ───────────────────────────────────────────────────────────
$utilisateurs = $pdo->query("
    SELECT u.*, (SELECT COUNT(*) FROM Vente v WHERE v.id_user=u.id_user) as nb_ventes
    FROM Utilisateur u ORDER BY u.nom
")->fetchAll();

$roles       = ['caissier', 'gestionnaire', 'directeur', 'admin'];
$roleLabels  = ['caissier' => 'Caissier', 'gestionnaire' => 'Gestionnaire', 'directeur' => 'Directeur', 'admin' => 'Admin'];
$roleColors  = ['caissier' => 'blue', 'gestionnaire' => 'yellow', 'directeur' => 'green', 'admin' => 'red'];
$roleDesc    = ['caissier' => ' Ventes uniquement', 'gestionnaire' => ' Stocks + Ventes', 'directeur' => ' Accès complet', 'admin' => ' Configuration'];

// ── Page HTML ─────────────────────────────────────────────────────────
$pageTitle = 'Utilisateurs';
$pageIcon  = '';

ob_start();
?>

<div class="page-content">

  <div class="page-header">
    <div class="page-header-left">
      <h1 class="page-header-title">Gestion des Utilisateurs</h1>
      <p class="page-header-sub">Administration des comptes et gestion des droits d'accès.</p>
    </div>
    <div class="page-header-actions">
        <button class="btn btn-primary" onclick="openModal('modal-add')"><i class="bi bi-person-plus-fill"></i> Nouvel Utilisateur</button>
    </div>
  </div>

  <!-- Rôles info -->
  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:20px;margin-bottom:32px;">
    <?php foreach ($roleDesc as $r => $d): ?>
    <div class="card stat-card" style="padding:20px; flex-direction:column; align-items:flex-start; gap:8px;">
      <span class="badge badge-<?= $roleColors[$r] ?>"><?= $roleLabels[$r] ?></span>
      <div style="font-size:12px; font-weight:500; color:var(--muted); line-height:1.4;"><?= $d ?></div>
    </div>
    <?php endforeach; ?>
  </div>

  <div class="card">
    <div class="card-header">
      <span class="card-title">Membres de l'Équipe</span>
      <span class="badge badge-blue"><?= count($utilisateurs) ?> utilisateur(s)</span>
    </div>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Collaborateur</th>
            <th>Rôle / Permissions</th>
            <th style="text-align:center;">Activité (Ventes)</th>
            <th style="text-align:right;">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($utilisateurs)): ?>
          <tr><td colspan="4" style="text-align:center;padding:60px;color:var(--muted);">
            <div style="font-size:3rem;margin-bottom:15px;opacity:0.3;"></div>
            <strong>Aucun utilisateur</strong>
          </td></tr>
          <?php else: foreach ($utilisateurs as $u):
            $sc    = $roleColors[$u['role']] ?? 'gray';
            $label = $roleLabels[$u['role']] ?? $u['role'];
          ?>
          <tr>
            <td>
              <div style="display:flex;align-items:center;gap:14px;">
                <div class="user-avatar" style="width:40px;height:40px;font-size:14px;background:var(--accent-lt);color:var(--accent);font-weight:800;">
                  <?= strtoupper(substr($u['nom'], 0, 2)) ?>
                </div>
                <div style="font-weight:800; color:var(--text);"><?= htmlspecialchars($u['nom']) ?></div>
              </div>
            </td>
            <td><span class="badge badge-<?= $sc ?>"><?= $label ?></span></td>
            <td style="text-align:center;"><span class="badge badge-blue"><?= $u['nb_ventes'] ?> ventes</span></td>
            <td style="text-align:right;">
              <div style="display:flex;justify-content:flex-end;gap:8px;">
                <button class="btn btn-ghost btn-icon" title="Réinitialiser MDP" onclick="resetPwd(<?= $u['id_user'] ?>,'<?= addslashes($u['nom']) ?>')"><i class="bi bi-key-fill"></i></button>
                <button class="btn btn-ghost btn-icon" title="Modifier" onclick="editUser(<?= htmlspecialchars(json_encode($u)) ?>)"><i class="bi bi-pencil-square"></i></button>
                <?php if ($u['id_user'] != $_SESSION['user_id']): ?>
                <button class="btn btn-ghost btn-icon" style="color:var(--red);" title="Supprimer" onclick="deleteUser(<?= $u['id_user'] ?>,'<?= addslashes($u['nom']) ?>')"><i class="bi bi-trash3"></i></button>
                <?php endif; ?>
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
  <div class="modal">
    <div class="modal-header">
      <span class="modal-title"> Nouvel Utilisateur</span>
      <button class="modal-close" onclick="closeModal('modal-add')">×</button>
    </div>
    <div class="modal-body">
      <div class="form-group">
        <label class="form-label">Nom *</label>
        <input type="text" id="a-nom" class="form-control" placeholder="Ex: Marie Kouassi">
      </div>
      <div class="form-group">
        <label class="form-label">Rôle *</label>
        <select id="a-role" class="form-control">
          <?php foreach ($roles as $r): ?>
          <option value="<?= $r ?>"><?= $roleLabels[$r] ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label class="form-label">Mot de passe * (min 6 caractères)</label>
        <input type="password" id="a-mdp" class="form-control" placeholder="Minimum 6 caractères">
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-outline" onclick="closeModal('modal-add')">Annuler</button>
      <button class="btn btn-primary" onclick="saveUser()">💾 Créer</button>
    </div>
  </div>
</div>

<!-- ══ MODAL MODIFICATION ══ -->
<div class="modal-overlay" id="modal-edit">
  <div class="modal">
    <div class="modal-header">
      <span class="modal-title"> Modifier Utilisateur</span>
      <button class="modal-close" onclick="closeModal('modal-edit')">×</button>
    </div>
    <div class="modal-body">
      <input type="hidden" id="e-id">
      <div class="form-group">
        <label class="form-label">Nom *</label>
        <input type="text" id="e-nom" class="form-control">
      </div>
      <div class="form-group">
        <label class="form-label">Rôle *</label>
        <select id="e-role" class="form-control">
          <?php foreach ($roles as $r): ?>
          <option value="<?= $r ?>"><?= $roleLabels[$r] ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-outline" onclick="closeModal('modal-edit')">Annuler</button>
      <button class="btn btn-primary" onclick="updateUser()">💾 Mettre à jour</button>
    </div>
  </div>
</div>

<!-- ══ MODAL RESET MDP ══ -->
<div class="modal-overlay" id="modal-pwd">
  <div class="modal">
    <div class="modal-header">
      <span class="modal-title"> Réinitialiser MDP</span>
      <button class="modal-close" onclick="closeModal('modal-pwd')">×</button>
    </div>
    <div class="modal-body">
      <input type="hidden" id="p-id">
      <p style="color:var(--text-2);margin-bottom:14px;" id="p-name"></p>
      <div class="form-group">
        <label class="form-label">Nouveau mot de passe *</label>
        <input type="password" id="p-mdp" class="form-control" placeholder="Minimum 6 caractères">
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-outline" onclick="closeModal('modal-pwd')">Annuler</button>
      <button class="btn btn-primary" onclick="doResetPwd()"> Réinitialiser</button>
    </div>
  </div>
</div>

<script>
async function post(action, data) {
  return await apiCall('utilisateurs.php', action, data);
}

async function saveUser() {
  const nom = document.getElementById('a-nom').value.trim();
  const mdp = document.getElementById('a-mdp').value;
  if (!nom || !mdp) { showToast('Nom et mot de passe obligatoires', 'error'); return; }
  if (mdp.length < 6) { showToast('Mot de passe trop court (min 6)', 'error'); return; }
  const d = await post('add', { nom, role: document.getElementById('a-role').value, mot_de_passe: mdp });
  if (d.success) { showToast(d.message, 'success'); closeModal('modal-add'); setTimeout(() => location.reload(), 900); }
}

function editUser(u) {
  document.getElementById('e-id').value   = u.id_user;
  document.getElementById('e-nom').value  = u.nom;
  document.getElementById('e-role').value = u.role;
  openModal('modal-edit');
}

async function updateUser() {
  const nom = document.getElementById('e-nom').value.trim();
  if (!nom) { showToast('Nom obligatoire', 'error'); return; }
  const d = await post('edit', { id: document.getElementById('e-id').value, nom, role: document.getElementById('e-role').value });
  if (d.success) { showToast(d.message, 'success'); closeModal('modal-edit'); setTimeout(() => location.reload(), 900); }
}

function resetPwd(id, nom) {
  document.getElementById('p-id').value  = id;
  document.getElementById('p-name').textContent = 'Utilisateur : ' + nom;
  document.getElementById('p-mdp').value = '';
  openModal('modal-pwd');
}

async function doResetPwd() {
  const mdp = document.getElementById('p-mdp').value;
  if (mdp.length < 6) { showToast('Min 6 caractères', 'error'); return; }
  const d = await post('reset_password', { id: document.getElementById('p-id').value, mot_de_passe: mdp });
  if (d.success) { showToast(d.message, 'success'); closeModal('modal-pwd'); }
}

async function deleteUser(id, nom) {
  confirmAction(`Supprimer l'utilisateur "${nom}" ?`, async () => {
    const d = await post('delete', { id });
    if (d.success) { showToast(d.message, 'success'); setTimeout(() => location.reload(), 900); }
  });
}
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../includes/layout.php';
?>
