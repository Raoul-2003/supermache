<?php
/**
 * SuperGest — Script de maintenance
 * RÉINITIALISATION DES DONNÉES (HORS UTILISATEURS)
 */
if (php_sapi_name() !== 'cli') {
    require_once __DIR__ . '/../includes/auth.php';
    requireLogin();
    canAccess('admin') or die('Accès refusé. Seul un administrateur peut réinitialiser le système.');
}

require_once __DIR__ . '/../includes/db.php';
$pdo = getDB();

$tablesToTruncate = [
    'Detail_Vente',
    'Paiement',
    'Vente',
    'Mouvement_Stock',
    'Stock',
    'Lot',
    'Detail_Commande',
    'Commande',
    'Produit',
    'Client',
    'Fournisseur',
    'Carte_Cadeau',
    'Fermeture_Caisse'
];

try {
    $pdo->beginTransaction();
    
    // Désactiver temporairement les contraintes pour vider proprement
    $pdo->exec("SET session_replication_role = 'replica';");
    
    foreach ($tablesToTruncate as $table) {
        $pdo->exec("TRUNCATE TABLE $table CASCADE;");
        $pdo->exec("ALTER SEQUENCE IF EXISTS {$table}_id_seq RESTART WITH 1;");
    }

    // Réactiver les contraintes
    $pdo->exec("SET session_replication_role = 'origin';");
    
    $pdo->commit();
    echo "<h1> Système réinitialisé avec succès !</h1>";
    echo "<p>Toutes les données (Ventes, Produits, Clients, etc.) ont été effacées.</p>";
    echo "<p>Les comptes utilisateurs ont été préservés.</p>";
    echo "<p><a href='/supert/modules/dashboard.php'>Retour au tableau de bord</a></p>";

} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo "<h1> Erreur lors de la réinitialisation</h1>";
    echo "<p>" . $e->getMessage() . "</p>";
}
