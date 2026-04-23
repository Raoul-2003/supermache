<?php
/**
 * SuperGest — Seeding des produits
 * Visitez : http://localhost/supert/seed_products.php
 */
require_once __DIR__ . '/includes/db.php';
$pdo = getDB();
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$products = [
  // [nom, rayon, pa, pvht, tva, qte, smin]
  ['Riz (1 kg)',             'Alimentaire',     400,  700, 18, 100, 10],
  ['Sucre (1 kg)',           'Alimentaire',     500,  700, 18, 100, 10],
  ['Huile végétale (1 L)',   'Alimentaire',    1000, 1600, 18,  80,  5],
  ['Sel (1 kg)',             'Alimentaire',     180,  300,  0, 150, 10],
  ['Pâtes alimentaires',     'Alimentaire',     350,  600, 18,  80, 10],
  ['Farine (1 kg)',          'Alimentaire',     500,  800, 18, 100, 10],
  ['Poulet',                 'Produits frais', 2200, 3500, 18,  30,  5],
  ['Viande bœuf (1 kg)',     'Produits frais', 2800, 4000, 18,  20,  5],
  ['Poisson',                'Produits frais', 1200, 2500, 18,  40,  5],
  ['Oeufs (plateau 30)',     'Produits frais', 1800, 2750, 18,  20,  5],
  ['Tomates (1 kg)',         'Fruits & Légumes', 400,  750,  0,  60, 10],
  ['Oignons (1 kg)',         'Fruits & Légumes', 400,  700,  0,  60, 10],
  ['Pomme de terre (1 kg)',  'Fruits & Légumes', 600,  950,  0,  50, 10],
  ['Banane (unité)',         'Fruits & Légumes',  80,  200,  0, 200, 20],
  ['Orange',                 'Fruits & Légumes',  80,  150,  0, 150, 20],
  ['Eau minérale (1,5 L)',   'Boissons',         250,  450, 18, 200, 20],
  ['Jus de fruits',          'Boissons',         400,  750, 18, 100, 10],
  ['Soda (33 cl)',           'Boissons',         350,  600, 18, 150, 15],
  ['Lait (1 L)',             'Boissons',         600, 1100, 18,  80, 10],
  ['Biscuits',               'Snacks',           250,  650, 18,  80, 10],
  ['Chocolat',               'Snacks',           400, 1000, 18,  60, 10],
  ['Chips',                  'Snacks',           400,  850, 18,  60, 10],
  ['Savon de toilette',      'Hygiène',          250,  650, 18,  80, 10],
  ['Dentifrice',             'Hygiène',          400, 1000, 18,  60, 10],
  ['Shampooing',             'Hygiène',          800, 2000, 18,  50,  5],
  ['Papier toilette (4 roul)','Hygiène',         400, 1000, 18,  60, 10],
  ['Détergent (poudre)',     'Entretien',        800, 2000, 18,  50,  5],
  ['Eau de javel',           'Entretien',        350,  750, 18,  80, 10],
  ['Liquide vaisselle',      'Entretien',        400, 1000, 18,  60, 10],
  ['Lait infantile',         'Bébé',            4500,10000, 18,  20,  3],
  ['Couches (paquet)',       'Bébé',            4500, 8500, 18,  15,  3],
];

$ok = 0; $skip = 0; $errors = [];

foreach ($products as [$nom, $rayon, $pa, $pvht, $tva, $qte, $smin]) {
    try {
        // Skip if already exists
        $ex = $pdo->prepare("SELECT id_produit FROM Produit WHERE nom = :n");
        $ex->execute([':n' => $nom]);
        if ($ex->fetchColumn()) { $skip++; continue; }

        $pvttc = intval(round($pvht * (1 + $tva / 100)));

        // Insert product
        $s1 = $pdo->prepare("INSERT INTO Produit (nom, rayon, prix_achat, prix_vente_ht, prix_vente_ttc, TVA, stock_min) VALUES (:nom,:rayon,:pa,:pvht,:pvttc,:tva,:smin) RETURNING id_produit");
        $s1->execute([':nom'=>$nom,':rayon'=>$rayon,':pa'=>$pa,':pvht'=>$pvht,':pvttc'=>$pvttc,':tva'=>$tva,':smin'=>$smin]);
        $id = intval($s1->fetchColumn());
        if (!$id) { $errors[] = "No ID for $nom"; continue; }

        // Insert initial stock
        $s2 = $pdo->prepare("INSERT INTO Stock (id_produit, quantite, emplacement) VALUES (:id, :q, :emp) ON CONFLICT (id_produit) DO UPDATE SET quantite = Stock.quantite + EXCLUDED.quantite");
        $s2->execute([':id'=>$id, ':q'=>$qte, ':emp'=>$rayon]);

        // Insert mouvement
        $s3 = $pdo->prepare("INSERT INTO Mouvement_Stock(id_produit, type_mouvement, quantite, stock_avant, stock_apres, reference) VALUES (:p, 'Entr" . chr(233) . "e', :q, 0, :ap, 'Stock initial')");
        $s3->execute([':p'=>$id, ':q'=>floatval($qte), ':ap'=>intval($qte)]);

        $ok++;
    } catch (Exception $e) {
        $errors[] = "$nom : " . $e->getMessage();
    }
}

echo "<!DOCTYPE html><html><head><meta charset='utf-8'><title>Seeding</title>";
echo "<style>body{font-family:Arial;padding:30px;} .ok{color:green;} .err{color:red;}</style></head><body>";
echo "<h2>Seeding SuperGest Produits</h2>";
echo "<p class='ok'>✅ <strong>$ok</strong> produits insérés avec succès !</p>";
if ($skip) echo "<p>⏭ <strong>$skip</strong> produits ignorés (déjà existants)</p>";
if ($errors) {
    echo "<p class='err'>❌ Erreurs :</p><ul>";
    foreach ($errors as $e) echo "<li class='err'>$e</li>";
    echo "</ul>";
}
echo "<p><strong>Supprimez ce fichier seed_products.php après utilisation !</strong></p>";
echo "<a href='/supert/modules/stocks.php'>→ Aller aux Stocks</a>";
echo "</body></html>";
