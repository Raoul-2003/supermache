<?php
require_once __DIR__ . '/includes/db.php';
$pdo = getDB();

try {
    $pdo->beginTransaction();
    // 1. Clear Sales Data
    $pdo->exec("TRUNCATE TABLE Detail_Vente RESTART IDENTITY CASCADE");
    $pdo->exec("TRUNCATE TABLE Paiement RESTART IDENTITY CASCADE");
    $pdo->exec("TRUNCATE TABLE Vente RESTART IDENTITY CASCADE");

    // Clear stock movements matching sales potentially? 
    // TRUNCATE TABLE Mouvement_Stock RESTART IDENTITY CASCADE might be good, but let's stick to sales as requested.
    $pdo->exec("DELETE FROM Mouvement_Stock WHERE type_mouvement IN ('Sortie vente')");

    // 2. Add Ivorian Suppliers
    $suppliers = [
        ['Prosuma', 'Jean Marc', '+225 27 21 00 00 01', 'contact@prosuma.ci', 2],
        ['CDCI', 'Ali Diallo', '+225 27 21 00 00 02', 'info@cdci.ci', 3],
        ['Solibra', 'Yves Koné', '+225 27 21 00 00 03', 'ventes@solibra.ci', 1],
        ["Carré d'Or", 'Hassan K.', '+225 27 21 00 00 04', 'contact@carredor.ci', 4]
    ];
    $stmtCheck = $pdo->prepare("SELECT COUNT(*) FROM Fournisseur WHERE nom = ?");
    $stmtIns = $pdo->prepare("INSERT INTO Fournisseur (nom, contact, telephone, email, delai_livraison) VALUES (?, ?, ?, ?, ?)");
    foreach($suppliers as $s) {
        $stmtCheck->execute([$s[0]]);
        if ($stmtCheck->fetchColumn() == 0) {
            $stmtIns->execute($s);
        }
    }
    
    $pdo->commit();
    echo "SUCCESS: Ventes reinitialisees et fournisseurs ivoiriens ajoutes.\n";
} catch(Exception $e) {
    if($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo "ERROR: " . $e->getMessage() . "\n";
}
