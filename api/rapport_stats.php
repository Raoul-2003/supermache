<?php
/**
 * NexStore — API endpoint: Données des Rapports
 * Accepte ?periode=semaine|mois|trimestre|annee
 */
session_start();
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/db.php';

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Non autorisé']);
    exit;
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

try {
    $pdo = getDB();

    $periode = $_GET['periode'] ?? 'mois';
    $dateFrom = match($periode) {
        'semaine'   => "NOW() - INTERVAL '7 days'",
        'mois'      => "DATE_TRUNC('month', NOW())",
        'trimestre' => "NOW() - INTERVAL '3 months'",
        'annee'     => "DATE_TRUNC('year', NOW())",
        default     => "DATE_TRUNC('month', NOW())"
    };

    $ca      = (float)$pdo->query("SELECT COALESCE(SUM(total),0) FROM Vente WHERE date_vente >= $dateFrom")->fetchColumn();
    $tickets = (int)$pdo->query("SELECT COUNT(*) FROM Vente WHERE date_vente >= $dateFrom")->fetchColumn();
    $panier  = $tickets > 0 ? round($ca / $tickets) : 0;
    $clients = (int)$pdo->query("SELECT COUNT(*) FROM Client")->fetchColumn();

    // Ventes par jour
    $ventes_jours = $pdo->query("
        SELECT TO_CHAR(date_vente,'DD/MM') as jour,
               SUM(total) as total, COUNT(*) as nb
        FROM Vente WHERE date_vente >= $dateFrom
        GROUP BY jour ORDER BY MIN(date_vente)
    ")->fetchAll(PDO::FETCH_ASSOC);

    // Top 10 produits
    $top_prods = $pdo->query("
        SELECT p.nom, SUM(dv.quantite) as qte,
               SUM(dv.quantite*dv.prix_unitaire) as ca
        FROM Detail_Vente dv
        JOIN Produit p ON p.id_produit=dv.id_produit
        JOIN Vente v ON v.id_vente=dv.id_vente
        WHERE v.date_vente >= $dateFrom
        GROUP BY p.nom ORDER BY ca DESC LIMIT 10
    ")->fetchAll(PDO::FETCH_ASSOC);

    // Flop produits
    $flop_prods = $pdo->query("
        SELECT p.nom, COALESCE(SUM(dv.quantite),0) as qte
        FROM Produit p
        LEFT JOIN Detail_Vente dv ON dv.id_produit=p.id_produit
        LEFT JOIN Vente v ON v.id_vente=dv.id_vente AND v.date_vente >= $dateFrom
        GROUP BY p.nom ORDER BY qte ASC LIMIT 5
    ")->fetchAll(PDO::FETCH_ASSOC);

    // Paiements
    $paiements = $pdo->query("
        SELECT pa.type_paiement, COUNT(*) as nb, SUM(pa.montant) as total
        FROM Paiement pa JOIN Vente v ON v.id_vente=pa.id_vente
        WHERE v.date_vente >= $dateFrom
        GROUP BY pa.type_paiement ORDER BY total DESC
    ")->fetchAll(PDO::FETCH_ASSOC);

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
        GROUP BY p.nom ORDER BY marge DESC LIMIT 10
    ")->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'success'     => true,
        'periode'     => $periode,
        'timestamp'   => date('H:i:s'),
        'kpis' => [
            'ca'      => $ca,
            'tickets' => $tickets,
            'panier'  => $panier,
            'clients' => $clients,
        ],
        'charts' => [
            'ventes_jours' => $ventes_jours,
            'paiements'    => $paiements,
            'top_prods'    => $top_prods,
        ],
        'tables' => [
            'top_prods'  => $top_prods,
            'flop_prods' => $flop_prods,
            'paiements'  => $paiements,
            'marges'     => $marges,
        ],
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
