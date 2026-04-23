<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
canAccess('directeur') or die('Accès refusé');
require_once __DIR__ . '/../includes/db.php';

try {
    $pdo = getDB();
    $dbname = 'supert'; // Adjust if dynamic
    $filename = 'backup_supert_' . date('Y-m-d_H-i-s') . '.sql';
    
    header('Content-Type: application/sql');
    header('Content-Disposition: attachment; filename="' . $filename . '"');

    // Basic PG Dump logic (simplified for PHP environment without shell access)
    // In a real production environment, use pg_dump shell command.
    // Here we'll just export tables content in a readable format as a proxy.
    
    echo "-- SuperGest SQL Backup\n";
    echo "-- Date: " . date('Y-m-d H:i:s') . "\n\n";

    $tables = ['Utilisateur', 'Client', 'Fournisseur', 'Produit', 'Stock', 'Commande', 'Detail_Commande', 'Vente', 'Detail_Vente', 'Paiement', 'Carte_Cadeau', 'Fermeture_Caisse', 'Mouvement_Stock', 'Lot'];

    foreach ($tables as $table) {
        $stmt = $pdo->query("SELECT * FROM $table");
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo "-- Table: $table\n";
        if (empty($rows)) {
            echo "-- No data\n\n";
            continue;
        }

        foreach ($rows as $row) {
            $cols = array_keys($row);
            $vals = array_map(function($v) use ($pdo) {
                if ($v === null) return 'NULL';
                return $pdo->quote($v);
            }, array_values($row));
            
            echo "INSERT INTO $table (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $vals) . ");\n";
        }
        echo "\n";
    }

} catch (Exception $e) {
    die("Erreur lors de la sauvegarde : " . $e->getMessage());
}
