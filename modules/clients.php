<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
require_once __DIR__ . '/../includes/db.php';
$pdo = getDB();

// ── AJAX ──────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_SERVER['HTTP_X_REQUESTED_WITH'])) {
    ini_set('display_errors', 0);
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'add') {
            $dob = trim($_POST['date_naissance'] ?? '') ?: null;
            $pdo->prepare("
                INSERT INTO Client (nom, prenom, telephone, email, date_naissance, points_fidelite)
                VALUES (:nom, :prenom, :tel, :email, :dob, 0)
            ")->execute([
                ':nom'    => trim($_POST['nom']    ?? ''),
                ':prenom' => trim($_POST['prenom'] ?? ''),
                ':tel'    => trim($_POST['tel']    ?? ''),
                ':email'  => trim($_POST['email']  ?? '') ?: null,
                ':dob'    => $dob,
            ]);
            echo json_encode(['success' => true, 'message' => 'Client ajouté avec succès !']);
        } elseif ($action === 'edit') {
            $dob = trim($_POST['date_naissance'] ?? '') ?: null;
            $pdo->prepare("
                UPDATE Client SET nom=:nom, prenom=:prenom, telephone=:tel, email=:email, date_naissance=:dob
                WHERE id_client=:id
            ")->execute([
                ':nom'    => trim($_POST['nom']    ?? ''),
                ':prenom' => trim($_POST['prenom'] ?? ''),
                ':tel'    => trim($_POST['tel']    ?? ''),
                ':email'  => trim($_POST['email']  ?? '') ?: null,
                ':dob'    => $dob,
                ':id'     => intval($_POST['id']),
            ]);
            echo json_encode(['success' => true, 'message' => 'Client mis à jour']);
        } elseif ($action === 'delete') {
            $pdo->prepare("DELETE FROM Client WHERE id_client=:id")
                ->execute([':id' => intval($_POST['id'])]);
            echo json_encode(['success' => true, 'message' => 'Client supprimé']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Action inconnue']);
        }
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Erreur BDD : ' . $e->getMessage()]);
    }
    exit;
}

// ── Données ──────────────────────────────────────────────────────────
$search = trim($_GET['q'] ?? '');
$page   = max(1, (int)($_GET['page'] ?? 1));
$limit  = 15;
$offset = ($page - 1) * $limit;
$where  = $search ? "WHERE (c.nom ILIKE :q OR c.prenom ILIKE :q OR c.email ILIKE :q)" : "";
$params = $search ? [':q' => "%$search%"] : [];

$total = $pdo->prepare("SELECT COUNT(*) FROM Client c $where");
$total->execute($params);
$total = (int)$total->fetchColumn();
$pages = $total > 0 ? ceil($total / $limit) : 1;

$stmt = $pdo->prepare("
    SELECT c.*,
           (SELECT COUNT(*) FROM Vente v WHERE v.id_client=c.id_client) as nb_achats,
           (SELECT COALESCE(SUM(v.total),0) FROM Vente v WHERE v.id_client=c.id_client) as total_achats
    FROM Client c $where ORDER BY c.nom, c.prenom LIMIT $limit OFFSET $offset
");
$stmt->execute($params);
$clients = $stmt->fetchAll();

// ── Page HTML ─────────────────────────────────────────────────────────
$pageTitle = 'Gestion Clients';
$pageIcon  = '';

ob_start();
?>

<div class="page-content">

  <div class="page-header">
    <div class="page-header-left">
      <h1 class="page-header-title">Gestion des Clients</h1>
      <p class="page-header-sub">Base de données clients et programme de fidélité.</p>
    </div>
    <div class="page-header-actions">
        <form method="GET" style="display:flex;gap:10px;">
          <input type="text" name="q" value="<?= htmlspecialchars($search) ?>" class="form-control" placeholder="🔍 Rechercher..." style="width:240px;">
          <button type="submit" class="btn btn-outline">Filtrer</button>
        </form>
        <button class="btn btn-primary" onclick="openModal('modal-add')"><i class="bi bi-person-plus-fill"></i> Nouveau Client</button>
    </div>
  </div>

  <!-- Statistiques Rapides CRM -->
  <div class="stats-grid">
    <div class="stat-card">
      <div class="stat-icon purple"><i class="bi bi-people"></i></div>
      <div class="stat-data">
        <div class="stat-label">Total Clients</div>
        <div class="stat-value"><?= $total ?></div>
      </div>
    </div>
    <div class="stat-card">
      <div class="stat-icon yellow"><i class="bi bi-star-fill"></i></div>
      <div class="stat-data">
        <div class="stat-label">Points Distribués</div>
        <div class="stat-value">
          <?php 
            $pts_total = (int)$pdo->query("SELECT SUM(points_fidelite) FROM Client")->fetchColumn();
            echo number_format($pts_total, 0, ',', ' ');
          ?>
        </div>
      </div>
    </div>
    <div class="stat-card">
      <div class="stat-icon blue"><i class="bi bi-cart-check"></i></div>
      <div class="stat-data">
        <div class="stat-label">Meilleur Client</div>
        <div class="stat-value" style="font-size:16px;">
          <?php 
            $best = $pdo->query("SELECT nom FROM Client ORDER BY points_fidelite DESC LIMIT 1")->fetchColumn();
            echo htmlspecialchars($best ?: '—');
          ?>
        </div>
      </div>
    </div>
  </div>

  <div class="card" style="margin-top:25px;">
    <div class="card-header">
      <h3 class="card-title">Base de Données Fidélité</h3>
    </div>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Client</th>
            <th>Contact</th>
            <th>Fidélité</th>
            <th style="text-align:center;">Panier Total</th>
            <th style="text-align:right;">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($clients)): ?>
          <tr><td colspan="5" style="text-align:center;padding:60px;color:var(--muted);">Aucun client trouvé</td></tr>
          <?php else: foreach ($clients as $c): ?>
          <tr class="fade-in">
            <td>
              <div style="font-weight:700; color:var(--text);"><?= htmlspecialchars($c['nom']) ?> <?= htmlspecialchars($c['prenom'] ?? '') ?></div>
              <div style="font-size:10px; color:var(--muted);"><?= htmlspecialchars($c['email'] ?? '') ?></div>
            </td>
            <td style="font-size:13px; font-weight:600;"><?= htmlspecialchars($c['telephone'] ?? '—') ?></td>
            <td><span class="badge badge-yellow">⭐ <?= $c['points_fidelite'] ?> pts</span></td>
            <td style="text-align:center;">
              <div style="font-weight:800; color:var(--accent);"><?= number_format($c['total_achats'], 0, ',', ' ') ?> F</div>
              <div style="font-size:9px; opacity:0.6;"><?= $c['nb_achats'] ?> tickets</div>
            </td>
            <td style="text-align:right;">
              <div style="display:flex;justify-content:flex-end;gap:6px;">
                <button class="btn btn-ghost btn-icon" onclick="editClient(<?= htmlspecialchars(json_encode($c)) ?>)"><i class="bi bi-pencil"></i></button>
                <button class="btn btn-ghost btn-icon" style="color:var(--red);" onclick="deleteClient(<?= $c['id_client'] ?>,'<?= addslashes($c['nom']) ?>')"><i class="bi bi-trash"></i></button>
              </div>
            </td>
          </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
    <?php if ($pages > 1): ?>
    <div style="padding:15px; border-top:1px solid var(--border); display:flex; justify-content:center; gap:8px;">
      <?php for ($i = 1; $i <= $pages; $i++): ?>
      <a href="?page=<?= $i ?>&q=<?= urlencode($search) ?>" class="btn btn-sm <?= $i == $page ? 'btn-primary' : 'btn-outline' ?>"><?= $i ?></a>
      <?php endfor; ?>
    </div>
    <?php endif; ?>
  </div>

</div><!-- /page-content -->

<!-- ══ MODAL AJOUT ══ -->
<div class="modal-overlay" id="modal-add">
  <div class="modal">
    <div class="modal-header">
      <span class="modal-title"> Nouveau Client</span>
      <button class="modal-close" onclick="closeModal('modal-add')">×</button>
    </div>
    <div class="modal-body">
      <div class="form-row">
        <div class="form-group">
          <label class="form-label">Nom *</label>
          <input type="text" id="a-nom" class="form-control" placeholder="Ex: Kouassi">
        </div>
        <div class="form-group">
          <label class="form-label">Prénom</label>
          <input type="text" id="a-prenom" class="form-control" placeholder="Ex: Jean">
        </div>
      </div>
      <div class="form-row">
        <div class="form-group">
          <label class="form-label">Téléphone</label>
          <input type="text" id="a-tel" class="form-control" placeholder="Ex: +225 07 00 00 00">
        </div>
        <div class="form-group">
          <label class="form-label">Email</label>
          <input type="email" id="a-email" class="form-control" placeholder="Ex: jean@email.com">
        </div>
      </div>
      <div class="form-group">
        <label class="form-label">Date de naissance</label>
        <input type="date" id="a-dob" class="form-control">
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-outline" onclick="closeModal('modal-add')">Annuler</button>
      <button class="btn btn-primary" onclick="saveClient()">💾 Enregistrer</button>
    </div>
  </div>
</div>

<!-- ══ MODAL MODIFICATION ══ -->
<div class="modal-overlay" id="modal-edit">
  <div class="modal">
    <div class="modal-header">
      <span class="modal-title"> Modifier Client</span>
      <button class="modal-close" onclick="closeModal('modal-edit')">×</button>
    </div>
    <div class="modal-body">
      <input type="hidden" id="e-id">
      <div class="form-row">
        <div class="form-group">
          <label class="form-label">Nom *</label>
          <input type="text" id="e-nom" class="form-control">
        </div>
        <div class="form-group">
          <label class="form-label">Prénom</label>
          <input type="text" id="e-prenom" class="form-control">
        </div>
      </div>
      <div class="form-row">
        <div class="form-group">
          <label class="form-label">Téléphone</label>
          <input type="text" id="e-tel" class="form-control">
        </div>
        <div class="form-group">
          <label class="form-label">Email</label>
          <input type="email" id="e-email" class="form-control">
        </div>
      </div>
      <div class="form-group">
        <label class="form-label">Date de naissance</label>
        <input type="date" id="e-dob" class="form-control">
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-outline" onclick="closeModal('modal-edit')">Annuler</button>
      <button class="btn btn-primary" onclick="updateClient()">💾 Mettre à jour</button>
    </div>
  </div>
</div>

<script>
async function post(action, data) {
  return await apiCall('clients.php', action, data);
}

async function saveClient() {
  const nom = document.getElementById('a-nom').value.trim();
  if (!nom) { showToast('Le nom est obligatoire', 'error'); return; }
  const d = await post('add', {
    nom,
    prenom:          document.getElementById('a-prenom').value,
    tel:             document.getElementById('a-tel').value,
    email:           document.getElementById('a-email').value,
    date_naissance:  document.getElementById('a-dob').value,
  });
  if (d.success) {
    showToast(d.message, 'success');
    closeModal('modal-add');
    setTimeout(() => location.reload(), 900);
  }
}

function editClient(c) {
  document.getElementById('e-id').value     = c.id_client;
  document.getElementById('e-nom').value    = c.nom;
  document.getElementById('e-prenom').value = c.prenom  || '';
  document.getElementById('e-tel').value    = c.telephone || '';
  document.getElementById('e-email').value  = c.email   || '';
  document.getElementById('e-dob').value    = c.date_naissance ? c.date_naissance.split('T')[0] : '';
  openModal('modal-edit');
}

async function updateClient() {
  const nom = document.getElementById('e-nom').value.trim();
  if (!nom) { showToast('Le nom est obligatoire', 'error'); return; }
  const d = await post('edit', {
    id:              document.getElementById('e-id').value,
    nom,
    prenom:          document.getElementById('e-prenom').value,
    tel:             document.getElementById('e-tel').value,
    email:           document.getElementById('e-email').value,
    date_naissance:  document.getElementById('e-dob').value,
  });
  if (d.success) {
    showToast(d.message, 'success');
    closeModal('modal-edit');
    setTimeout(() => location.reload(), 900);
  }
}

async function deleteClient(id, nom) {
  confirmAction(`Supprimer le client "${nom}" ?`, async () => {
    const d = await post('delete', { id });
    if (d.success) { showToast(d.message, 'success'); setTimeout(() => location.reload(), 900); }
  });
}
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../includes/layout.php';
?>
