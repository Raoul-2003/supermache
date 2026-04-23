<?php
/**
 * NexStore — API endpoint: Statistiques du Tableau de bord
 * Retourne les KPIs et données des graphiques en JSON.
 * Appelé par AJAX depuis dashboard.php pour rafraîchissement dynamique.
 */
session_start();
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/db.php';

// Auth check
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Non autorisé']);
    exit;
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

try {
    $pdo = getDB();

    // ── KPIs ──────────────────────────────────────────────────────
    $ca_today       = (float)$pdo->query("SELECT COALESCE(SUM(total),0) FROM Vente WHERE DATE(date_vente) = CURRENT_DATE")->fetchColumn();
    $tickets_today  = (int)$pdo->query("SELECT COUNT(*) FROM Vente WHERE DATE(date_vente) = CURRENT_DATE")->fetchColumn();
    $panier_moyen   = $tickets_today > 0 ? round($ca_today / $tickets_today) : 0;
    $ruptures       = (int)$pdo->query("SELECT COUNT(*) FROM Stock WHERE quantite = 0")->fetchColumn();
    $stock_faible   = (int)$pdo->query("SELECT COUNT(*) FROM Stock WHERE quantite > 0 AND quantite < 5")->fetchColumn();
    $nb_clients     = (int)$pdo->query("SELECT COUNT(*) FROM Client")->fetchColumn();
    $nb_produits    = (int)$pdo->query("SELECT COUNT(*) FROM Produit")->fetchColumn();
    $ca_mois        = (float)$pdo->query("SELECT COALESCE(SUM(total),0) FROM Vente WHERE DATE_TRUNC('month',date_vente)=DATE_TRUNC('month',NOW())")->fetchColumn();

    // ── Ventes 7 derniers jours (bar chart) ──────────────────────
    $ventes7j = $pdo->query("
        SELECT TO_CHAR(date_vente,'DD/MM') as jour, SUM(total) as total
        FROM Vente WHERE date_vente >= NOW() - INTERVAL '7 days'
        GROUP BY jour ORDER BY MIN(date_vente)
    ")->fetchAll(PDO::FETCH_ASSOC);

    // ── Top produits du mois (bar chart horizontal) ───────────────
    $top_produits = $pdo->query("
        SELECT p.nom, SUM(dv.quantite) as qte
        FROM Detail_Vente dv
        JOIN Produit p ON p.id_produit = dv.id_produit
        JOIN Vente v ON v.id_vente = dv.id_vente
        WHERE v.date_vente >= DATE_TRUNC('month', NOW())
        GROUP BY p.nom ORDER BY qte DESC LIMIT 6
    ")->fetchAll(PDO::FETCH_ASSOC);

    // ── Modes de paiement du mois (doughnut chart) ────────────────
    $paiements = $pdo->query("
        SELECT pa.type_paiement, SUM(pa.montant) as total
        FROM Paiement pa
        JOIN Vente v ON v.id_vente = pa.id_vente
        WHERE v.date_vente >= DATE_TRUNC('month', NOW())
        GROUP BY pa.type_paiement
    ")->fetchAll(PDO::FETCH_ASSOC);

    // ── Ventes 12 derniers mois (line chart) ─────────────────────
    $ventes12m = $pdo->query("
        SELECT TO_CHAR(date_vente,'Mon') as mois, SUM(total) as total
        FROM Vente WHERE date_vente >= NOW() - INTERVAL '12 months'
        GROUP BY TO_CHAR(date_vente,'Mon'), DATE_TRUNC('month',date_vente)
        ORDER BY DATE_TRUNC('month',date_vente)
    ")->fetchAll(PDO::FETCH_ASSOC);

    // ── Dernières ventes ─────────────────────────────────────────
    $last_ventes = $pdo->query("
        SELECT v.id_vente, TO_CHAR(v.date_vente,'DD/MM HH24:MI') as date_fmt,
               v.total, u.nom as caissier,
               COALESCE(c.nom,'—') as client,
               COALESCE(pa.type_paiement,'—') as paiement
        FROM Vente v
        JOIN Utilisateur u ON u.id_user = v.id_user
        LEFT JOIN Client c ON c.id_client = v.id_client
        LEFT JOIN Paiement pa ON pa.id_vente = v.id_vente
        ORDER BY v.date_vente DESC LIMIT 8
    ")->fetchAll(PDO::FETCH_ASSOC);

    // ── Alertes stock ────────────────────────────────────────────
    $alertes_stock = $pdo->query("
        SELECT p.nom, s.quantite, COALESCE(s.emplacement,'—') as emplacement
        FROM Stock s JOIN Produit p ON p.id_produit=s.id_produit
        WHERE s.quantite <= 4
        ORDER BY s.quantite ASC LIMIT 6
    ")->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'success'        => true,
        'timestamp'      => date('H:i:s'),
        'kpis' => [
            'ca_today'      => $ca_today,
            'tickets_today' => $tickets_today,
            'panier_moyen'  => $panier_moyen,
            'ruptures'      => $ruptures,
            'stock_faible'  => $stock_faible,
            'nb_clients'    => $nb_clients,
            'nb_produits'   => $nb_produits,
            'ca_mois'       => $ca_mois,
        ],
        'charts' => [
            'ventes7j'    => $ventes7j,
            'top_produits'=> $top_produits,
            'paiements'   => $paiements,
            'ventes12m'   => $ventes12m,
        ],
        'tables' => [
            'last_ventes'   => $last_ventes,
            'alertes_stock' => $alertes_stock,
        ],
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Erreur serveur: ' . $e->getMessage()]);
}
