<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
canAccess('caissier') or die('Accès refusé');
require_once __DIR__ . '/../includes/db.php';
$pdo = getDB();

// ── AJAX : valider la clôture ──────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_SERVER['HTTP_X_REQUESTED_WITH'])) {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'valider_cloture') {
            $date = $_POST['date'] ?? date('Y-m-d');
            $stmt = $pdo->prepare("
                SELECT pa.type_paiement, COALESCE(SUM(pa.montant),0) as total
                FROM Paiement pa
                JOIN Vente v ON v.id_vente = pa.id_vente
                WHERE DATE(v.date_vente) = :d
                GROUP BY pa.type_paiement
            ");
            $stmt->execute([':d' => $date]);
            $paiements = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

            $stmtV = $pdo->prepare("SELECT COUNT(*) as nb, COALESCE(SUM(total),0) as ca FROM Vente WHERE DATE(date_vente)=:d");
            $stmtV->execute([':d'=>$date]);
            $row = $stmtV->fetch();
            $nb  = (int)$row['nb'];
            $ca  = (float)$row['ca'];

            $pdo->prepare("
                INSERT INTO Fermeture_Caisse 
                    (id_user, date_fermeture, nb_tickets, ca_especes, ca_carte, ca_mobile,
                     ca_cheque, ca_ticket_resto, ca_carte_cadeau, total_ca, panier_moyen, ecart_caisse, notes)
                VALUES (:u, NOW(), :nb, :esp, :carte, :mob, :cheq, :tick, :cc, :ca, :pm, :ec, :notes)
            ")->execute([
                ':u'     => $_SESSION['user_id'],
                ':nb'    => $nb,
                ':esp'   => $paiements['Espèces']         ?? 0,
                ':carte' => $paiements['Carte bancaire']  ?? 0,
                ':mob'   => $paiements['Mobile Money']    ?? 0,
                ':cheq'  => $paiements['Chèque']          ?? 0,
                ':tick'  => $paiements['Ticket restaurant']?? 0,
                ':cc'    => $paiements['Carte cadeau']    ?? 0,
                ':ca'    => $ca,
                ':pm'    => $nb > 0 ? round($ca/$nb) : 0,
                ':ec'    => floatval($_POST['ecart'] ?? 0),
                ':notes' => trim($_POST['notes'] ?? ''),
            ]);
            echo json_encode(['success' => true, 'message' => 'Clôture enregistrée avec succès !']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Action inconnue']);
        }
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Erreur : ' . $e->getMessage()]);
    }
    exit;
}

// ── Données ────────────────────────────────────────────────────────────
$today = date('Y-m-d');
$stmtDay = $pdo->prepare("SELECT COUNT(*) as nb, COALESCE(SUM(total),0) as ca FROM Vente WHERE DATE(date_vente)=:d");
$stmtDay->execute([':d' => $today]);
$dayData = $stmtDay->fetch();
$ca_today = (float)$dayData['ca'];
$nb_today = (int)$dayData['nb'];
$pm_today = $nb_today > 0 ? round($ca_today / $nb_today) : 0;

$stmtPay = $pdo->prepare("
    SELECT pa.type_paiement, COUNT(*) as nb, COALESCE(SUM(pa.montant),0) as total
    FROM Paiement pa
    JOIN Vente v ON v.id_vente=pa.id_vente
    WHERE DATE(v.date_vente)=:d
    GROUP BY pa.type_paiement ORDER BY total DESC
");
$stmtPay->execute([':d' => $today]);
$paiements_jour = $stmtPay->fetchAll();

$historique = $pdo->query("
    SELECT fc.*, u.nom as user_nom
    FROM Fermeture_Caisse fc
    LEFT JOIN Utilisateur u ON u.id_user=fc.id_user
    ORDER BY fc.date_fermeture DESC LIMIT 10
")->fetchAll();

$stmtCheck = $pdo->prepare("SELECT COUNT(*) FROM Fermeture_Caisse WHERE DATE(date_fermeture)=:d");
$stmtCheck->execute([':d' => $today]);
$cloture_faite = (int)$stmtCheck->fetchColumn() > 0;

// ── Page HTML ─────────────────────────────────────────────────────────
$pageTitle = 'Fermeture de Caisse';
$pageIcon  = '🔒';

ob_start();
?>

<div class="page-content">

  <div class="page-header">
    <div class="page-header-left">
      <h1 class="page-header-title">🔒 Clôture de Session</h1>
      <p class="page-header-sub">Récapitulatif financier de la journée et validation de fin de service.</p>
    </div>
  </div>

  <?php if ($cloture_faite): ?>
    <div class="card mb-4" style="background: var(--green-lt); border: 1px solid var(--green);">
        <div class="card-body d-flex align-items-center gap-4">
            <div class="stat-icon green">
                <i class="bi bi-check-all"></i>
            </div>
            <div>
                <h3 style="font-size:16px; font-weight:800; color:var(--text); margin-bottom:4px;">Caisse clôturée avec succès.</h3>
                <p style="font-size:12px; color:var(--muted); margin:0;">Le rapport de fin de journée a été archivé. Rendez-vous demain !</p>
            </div>
        </div>
    </div>
  <?php endif; ?>

  <div class="stats-grid">
    <div class="stat-card">
      <div class="stat-icon blue"><i class="bi bi-currency-exchange"></i></div>
      <div class="stat-data">
        <div class="stat-label">CA du Jour</div>
        <div class="stat-value" data-count="<?= $ca_today ?>" data-suffix=" F">0 F</div>
        <div class="stat-label" style="font-size:10px; opacity:0.6;">Ventes brutes théoriques</div>
      </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon purple"><i class="bi bi-stickies"></i></div>
        <div class="stat-data">
            <div class="stat-label">Volume Tickets</div>
            <div class="stat-value" data-count="<?= $nb_today ?>">0</div>
            <div class="stat-label" style="font-size:10px; opacity:0.6;">Transactions totales</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon cyan"><i class="bi bi-basket3"></i></div>
        <div class="stat-data">
            <div class="stat-label">Panier Moyen</div>
            <div class="stat-value" data-count="<?= $pm_today ?>" data-suffix=" F">0 F</div>
            <div class="stat-label" style="font-size:10px; opacity:0.6;">Valeur moyenne / ticket</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon yellow"><i class="bi bi-calendar3"></i></div>
        <div class="stat-data">
            <div class="stat-label">Session du</div>
            <div class="stat-value" style="font-size:20px;"><?= date('d F Y') ?></div>
            <div class="stat-label" style="font-size:10px; opacity:0.6;">Journal de caisse</div>
        </div>
    </div>
  </div>

  <div class="row g-4">
    <div class="col-md-5">
        <div class="card">
            <div class="card-header">
                <span class="card-title">Répartition par Mode</span>
                <span class="badge badge-blue">Audit</span>
            </div>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Mode de Paiement</th><th style="text-align:center;">Tickets</th><th style="text-align:right;">Montant</th></tr></thead>
                    <tbody>
                        <?php foreach($paiements_jour as $p): ?>
                        <tr>
                            <td><div style="font-weight:700; color:var(--text);"><?= htmlspecialchars($p['type_paiement']) ?></div></td>
                            <td style="text-align:center;"><span class="badge badge-gray"><?= $p['nb'] ?></span></td>
                            <td style="text-align:right;"><strong style="color:var(--text);"><?= number_format($p['total'], 0, ',', ' ') ?> F</strong></td>
                        </tr>
                        <?php endforeach; ?>
                        <tr style="background: var(--surface-2);">
                            <td colspan="2" style="font-weight:800; color:var(--text);">TOTAL THÉORIQUE</td>
                            <td style="text-align:right;"><strong style="font-weight:900; color:var(--accent); font-size:16px;"><?= number_format($ca_today, 0, ',', ' ') ?> F</strong></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <?php if (!$cloture_faite): ?>
        <div class="card mt-4" style="border: 1px solid var(--accent-lt);">
            <div class="card-header"><span class="card-title">Valider la clôture</span></div>
            <div class="card-body">
                <div class="form-group mb-3">
                    <label class="form-label">Écart constaté (FCFA)</label>
                    <input type="number" id="ecart" class="form-control" value="0" placeholder="0 si conforme">
                </div>
                <div class="form-group mb-4">
                    <label class="form-label">Notes de session</label>
                    <textarea id="notes" class="form-control" style="height:80px;" placeholder="Ex: Problème terminal CB à 15h..."></textarea>
                </div>
                <button class="btn btn-primary w-100 py-3" style="font-weight:800; font-size:14px; letter-spacing:0.5px;" onclick="confirmerCloture()">
                    <i class="bi bi-shield-lock-fill me-2"></i> VALIDER LA FERMETURE DÉFINITIVE
                </button>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <div class="col-md-7">
        <div class="card">
            <div class="card-header">
                <span class="card-title">Historique des Clôtures</span>
                <span class="badge badge-gray">Dernières sessions</span>
            </div>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Date & Heure</th>
                            <th>Agent</th>
                            <th style="text-align:right;">CA Total</th>
                            <th style="text-align:center;">Écart</th>
                            <th style="text-align:center;">Tkt</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($historique)): ?>
                        <tr><td colspan="5" style="text-align:center; padding:40px; color:var(--muted);">Aucun historique disponible</td></tr>
                        <?php else: foreach($historique as $h): 
                            $e = (float)$h['ecart_caisse'];
                            $ec = $e == 0 ? 'gray' : ($e > 0 ? 'green' : 'red');
                        ?>
                        <tr>
                            <td>
                                <div style="font-weight:800; color:var(--text);"><?= date('d/m/Y', strtotime($h['date_fermeture'])) ?></div>
                                <div style="font-size:11px; color:var(--muted);"><?= date('H:i', strtotime($h['date_fermeture'])) ?></div>
                            </td>
                            <td><div style="font-size:13px; font-weight:600;"><?= htmlspecialchars($h['user_nom'] ?? 'Système') ?></div></td>
                            <td style="text-align:right;"><strong style="color:var(--accent);"><?= number_format($h['total_ca'], 0, ',', ' ') ?> F</strong></td>
                            <td style="text-align:center;"><span class="badge badge-<?= $ec ?>"><?= ($e>0?'+':'').$e ?> F</span></td>
                            <td style="text-align:center;"><span class="badge badge-blue"><?= $h['nb_tickets'] ?></span></td>
                        </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
  </div>

</div>

<script>
async function confirmerCloture() {
    if (!confirm("Voulez-vous vraiment clôturer la caisse ? Cette action enregistrera les totaux et ne pourra être annulée.")) return;
    
    const ecart = document.getElementById('ecart').value;
    const notes = document.getElementById('notes').value;
    
    const fd = new FormData();
    fd.append('action', 'valider_cloture');
    fd.append('ecart', ecart);
    fd.append('notes', notes);
    fd.append('date', '<?= $today ?>');
    
    const r = await fetch('fermeture.php', { method: 'POST', headers: { 'X-Requested-With': 'XMLHttpRequest' }, body: fd });
    const d = await r.json();
    
    if (d.success) {
        showToast(d.message, 'success');
        setTimeout(() => location.reload(), 1000);
    } else {
        showToast(d.message || 'Erreur lors de la clôture', 'error');
    }
}
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../includes/layout.php';
?>
