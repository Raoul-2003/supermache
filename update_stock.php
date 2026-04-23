<?php
require_once __DIR__ . '/includes/db.php';
$pdo = getDB();

try {
    $pdo->beginTransaction();

    // 1. Insert stock rows for products that don't have them
    $pdo->exec("
        INSERT INTO Stock (id_produit, quantite, emplacement)
        SELECT id_produit, 50, 'Réserve'
        FROM Produit p
        WHERE NOT EXISTS (SELECT 1 FROM Stock s WHERE s.id_produit = p.id_produit)
    ");

    // 2. Update stock for all products that are currently out of stock or low
    $pdo->exec("
        UPDATE Stock
        SET quantite = 50
        WHERE quantite <= 0
    ");

    $pdo->commit();
    echo "SUCCESS: Stocks mis à jour.";
} catch(Exception $e) {
    if($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo "ERROR: " . $e->getMessage();
}
