
-- ── 1. UTILISATEURS ─────────────────────────────────────────────────
--  Rôles : caissier | gestionnaire | directeur | admin
CREATE TABLE IF NOT EXISTS Utilisateur (
    id_user      SERIAL PRIMARY KEY,
    nom          VARCHAR(100) NOT NULL UNIQUE,
    role         VARCHAR(50)  NOT NULL
                     CHECK (role IN ('caissier','gestionnaire','directeur','admin')),
    mot_de_passe VARCHAR(255) NOT NULL,
    actif        BOOLEAN      DEFAULT TRUE,
    created_at   TIMESTAMP    DEFAULT NOW()
);

-- ── 2. FOURNISSEURS ──────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS Fournisseur (
    id_fournisseur  SERIAL PRIMARY KEY,
    nom             VARCHAR(100) NOT NULL,
    contact         VARCHAR(100),           -- nom du représentant
    telephone       VARCHAR(30),
    email           VARCHAR(150),
    adresse         TEXT,
    delai_livraison INT DEFAULT 7,          -- jours ouvrés
    conditions_achat TEXT                   -- ex: "remise 5% > 100k FCFA"
);

-- ── 3. PRODUITS ──────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS Produit (
    id_produit     SERIAL PRIMARY KEY,
    nom            VARCHAR(150) NOT NULL,
    code_barres    VARCHAR(50)  UNIQUE,
    prix_achat     NUMERIC(10,2) DEFAULT 0,
    prix_vente_ht  NUMERIC(10,2) DEFAULT 0,
    prix_vente_ttc NUMERIC(10,2) DEFAULT 0, -- calculé = prix_vente_ht * (1 + TVA/100)
    TVA            NUMERIC(5,2)  DEFAULT 18,
    stock_min      INT           DEFAULT 5,  -- seuil alerte rupture
    stock_max      INT           DEFAULT 500,
    rayon          VARCHAR(100),             -- ex: "Boulangerie", "Rayon A"
    id_fournisseur INT REFERENCES Fournisseur(id_fournisseur) ON DELETE SET NULL,
    est_perissable BOOLEAN       DEFAULT FALSE,
    vendu_au_poids BOOLEAN       DEFAULT FALSE,
    actif          BOOLEAN       DEFAULT TRUE,
    created_at     TIMESTAMP     DEFAULT NOW()
);

-- ── 4. LOTS & DATES DE PÉREMPTION ───────────────────────────────────
--  Module 3.2 - fonctionnalité critique pour produits frais
CREATE TABLE IF NOT EXISTS Lot (
    id_lot          SERIAL PRIMARY KEY,
    id_produit      INT NOT NULL REFERENCES Produit(id_produit) ON DELETE CASCADE,
    numero_lot      VARCHAR(80),
    quantite        INT     DEFAULT 0,
    date_reception  DATE    DEFAULT CURRENT_DATE,
    date_peremption DATE,                   -- NULL = pas de péremption
    alerte_envoyee  BOOLEAN DEFAULT FALSE   -- alerte 3 jours avant
);

-- ── 5. STOCKS ────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS Stock (
    id_stock    SERIAL PRIMARY KEY,
    id_produit  INT NOT NULL REFERENCES Produit(id_produit) ON DELETE CASCADE,
    quantite    NUMERIC(10,3) DEFAULT 0,
    emplacement VARCHAR(100)              -- ex: "Rayon C - Étagère 1"
);

-- ── 6. CLIENTS ───────────────────────────────────────────────────────
--  Module 3.4 - CRM & fidélité
CREATE TABLE IF NOT EXISTS Client (
    id_client       SERIAL PRIMARY KEY,
    nom             VARCHAR(100) NOT NULL,
    prenom          VARCHAR(100),
    date_naissance  DATE,
    telephone       VARCHAR(30),
    email           VARCHAR(150),
    points_fidelite INT     DEFAULT 0,
    carte_fidelite  VARCHAR(30) UNIQUE,   -- numéro carte physique ou QR
    created_at      TIMESTAMP DEFAULT NOW()
);

-- ── 7. CARTES CADEAU ─────────────────────────────────────────────────
--  Module 3.4 - Carte cadeau
CREATE TABLE IF NOT EXISTS Carte_Cadeau (
    id_carte     SERIAL PRIMARY KEY,
    code         VARCHAR(30) NOT NULL UNIQUE,
    montant_init NUMERIC(10,2) NOT NULL,
    solde        NUMERIC(10,2) NOT NULL,
    expire_le    DATE,
    active       BOOLEAN   DEFAULT TRUE,
    created_at   TIMESTAMP DEFAULT NOW()
);

-- ── 8. VENTES ────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS Vente (
    id_vente   SERIAL PRIMARY KEY,
    date_vente TIMESTAMP DEFAULT NOW(),
    total_ht   NUMERIC(10,2) DEFAULT 0,
    total_ttc  NUMERIC(10,2) DEFAULT 0,
    total      NUMERIC(10,2) DEFAULT 0,   -- alias total_ttc (compat existant)
    remise     NUMERIC(10,2) DEFAULT 0,   -- remise fidélité ou manuelle
    id_client  INT REFERENCES Client(id_client)     ON DELETE SET NULL,
    id_user    INT REFERENCES Utilisateur(id_user)  ON DELETE SET NULL
);

-- ── 9. DÉTAIL VENTE ──────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS Detail_Vente (
    id_detail     SERIAL PRIMARY KEY,
    id_vente      INT NOT NULL REFERENCES Vente(id_vente)     ON DELETE CASCADE,
    id_produit    INT          REFERENCES Produit(id_produit) ON DELETE SET NULL,
    quantite      NUMERIC(10,3) DEFAULT 1,
    prix_unitaire NUMERIC(10,2),           -- prix TTC au moment de la vente
    TVA_appliquee NUMERIC(5,2)             -- TVA snapshotée
);

-- ── 10. PAIEMENTS ────────────────────────────────────────────────────
--  Modes : Espèces | Carte bancaire | Mobile Money | Chèque | Carte cadeau | Ticket restaurant
CREATE TABLE IF NOT EXISTS Paiement (
    id_paiement   SERIAL PRIMARY KEY,
    id_vente      INT NOT NULL REFERENCES Vente(id_vente) ON DELETE CASCADE,
    type_paiement VARCHAR(50)   DEFAULT 'Espèces'
                      CHECK (type_paiement IN (
                          'Espèces','Carte bancaire','Mobile Money',
                          'Chèque','Ticket restaurant','Carte cadeau'
                      )),
    montant       NUMERIC(10,2),
    id_carte      INT REFERENCES Carte_Cadeau(id_carte) ON DELETE SET NULL  -- si règlement par carte cadeau
);

-- ── 11. FERMETURE DE CAISSE ──────────────────────────────────────────
--  Module 3.1 - Rapport fin de journée
CREATE TABLE IF NOT EXISTS Fermeture_Caisse (
    id_fermeture      SERIAL PRIMARY KEY,
    id_user           INT REFERENCES Utilisateur(id_user) ON DELETE SET NULL,
    date_fermeture    TIMESTAMP DEFAULT NOW(),
    nb_tickets        INT           DEFAULT 0,
    ca_especes        NUMERIC(10,2) DEFAULT 0,
    ca_carte          NUMERIC(10,2) DEFAULT 0,
    ca_mobile         NUMERIC(10,2) DEFAULT 0,
    ca_cheque         NUMERIC(10,2) DEFAULT 0,
    ca_ticket_resto   NUMERIC(10,2) DEFAULT 0,
    ca_carte_cadeau   NUMERIC(10,2) DEFAULT 0,
    total_ca          NUMERIC(10,2) DEFAULT 0,
    panier_moyen      NUMERIC(10,2) DEFAULT 0,
    ecart_caisse      NUMERIC(10,2) DEFAULT 0,    -- écart constaté vs théorique
    notes             TEXT
);

-- ── 12. COMMANDES FOURNISSEURS ───────────────────────────────────────
--  Module 3.3 - Bons de commande (BC)
CREATE TABLE IF NOT EXISTS Commande (
    id_commande    SERIAL PRIMARY KEY,
    id_fournisseur INT REFERENCES Fournisseur(id_fournisseur) ON DELETE CASCADE,
    date_commande  TIMESTAMP DEFAULT NOW(),
    date_livraison_prevue DATE,
    statut         VARCHAR(30) DEFAULT 'En attente'
                       CHECK (statut IN ('En attente','Envoyée','Livré','Partiellement livré','Annulée')),
    notes          TEXT,
    id_user        INT REFERENCES Utilisateur(id_user) ON DELETE SET NULL  -- qui a créé le BC
);

-- ── 13. DÉTAIL COMMANDE ──────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS Detail_Commande (
    id_detail_commande SERIAL PRIMARY KEY,
    id_commande        INT NOT NULL REFERENCES Commande(id_commande) ON DELETE CASCADE,
    id_produit         INT REFERENCES Produit(id_produit) ON DELETE SET NULL,
    quantite_commandee NUMERIC(10,3) DEFAULT 1,
    quantite_recue     NUMERIC(10,3) DEFAULT 0,      -- renseigné lors de la réception
    prix_unitaire_achat NUMERIC(10,2)      -- prix négocié pour cette commande
);

-- ── 14. MOUVEMENTS DE STOCK ──────────────────────────────────────────
--  Traçabilité : réceptions, ventes, inventaires, écarts (casse, vol, erreur)
CREATE TABLE IF NOT EXISTS Mouvement_Stock (
    id_mouvement SERIAL PRIMARY KEY,
    id_produit   INT NOT NULL REFERENCES Produit(id_produit) ON DELETE CASCADE,
    type_mouvement VARCHAR(30) NOT NULL
                       CHECK (type_mouvement IN (
                           'Entrée','Sortie vente','Inventaire',
                           'Casse','Vol','Erreur','Retour fournisseur'
                       )),
    quantite     NUMERIC(10,3) NOT NULL,             -- positif = entrée, négatif = sortie
    stock_avant  INT,
    stock_apres  INT,
    reference    VARCHAR(100),             -- ex: "Vente #45", "Commande #12"
    id_user      INT REFERENCES Utilisateur(id_user) ON DELETE SET NULL,
    created_at   TIMESTAMP DEFAULT NOW()
);

-- =====================================================================
--  INDEX utiles pour les performances
-- =====================================================================
CREATE INDEX IF NOT EXISTS idx_produit_code    ON Produit(code_barres);
CREATE INDEX IF NOT EXISTS idx_stock_produit   ON Stock(id_produit);
CREATE INDEX IF NOT EXISTS idx_vente_date      ON Vente(date_vente);
CREATE INDEX IF NOT EXISTS idx_vente_client    ON Vente(id_client);
CREATE INDEX IF NOT EXISTS idx_detail_vente    ON Detail_Vente(id_vente);
CREATE INDEX IF NOT EXISTS idx_lot_peremption  ON Lot(date_peremption);
CREATE INDEX IF NOT EXISTS idx_mouvement_prod  ON Mouvement_Stock(id_produit);

-- =====================================================================
--  DONNÉES DE DÉMONSTRATION
-- =====================================================================

-- Utilisateurs — mot de passe : "Raoul2003" pour tous
INSERT INTO Utilisateur (nom, role, mot_de_passe) VALUES
  ('admin',      'admin',        '$2y$10$aiNQrdMzBqeFVuSK3opsVullIavK52MxphDlC2u98FT.oaAYv38am'),
  ('directeur',  'directeur',    '$2y$10$aiNQrdMzBqeFVuSK3opsVullIavK52MxphDlC2u98FT.oaAYv38am'),
  ('Marie Koné', 'caissier',     '$2y$10$aiNQrdMzBqeFVuSK3opsVullIavK52MxphDlC2u98FT.oaAYv38am'),
  ('Pierre Aka', 'gestionnaire', '$2y$10$aiNQrdMzBqeFVuSK3opsVullIavK52MxphDlC2u98FT.oaAYv38am')
ON CONFLICT DO NOTHING;

-- Fournisseurs
INSERT INTO Fournisseur (nom, contact, telephone, email, delai_livraison) VALUES
  ('Nestlé Côte d''Ivoire', 'Jean Dupont',     '+225 27 21 00 01 01', 'commercial@nestle.ci',  5),
  ('Unilever CI',            'Amara Diallo',    '+225 27 21 00 02 02', 'ventes@unilever.ci',    7),
  ('SIFCA Group',            'Kouamé Assi',     '+225 27 21 00 03 03', 'contact@sifca.ci',      3),
  ('Marché Central CI',      'Fatou Traoré',    '+225 07 00 00 00 00', NULL,                    1)
ON CONFLICT DO NOTHING;

-- Produits
INSERT INTO Produit (nom, code_barres, prix_achat, prix_vente_ht, prix_vente_ttc, TVA, stock_min, stock_max, rayon, est_periссable) VALUES
  ('Lait entier 1L',       '3017620001', 450,  551,  650,  18,  10, 200, 'Rayon A - Frais',      TRUE),
  ('Pain baguette',        '3017620002', 100,  142,  150,  5.5,  5, 100, 'Boulangerie',          TRUE),
  ('Huile de palme 1L',    '3017620003', 800,  932,  1100, 18,   5, 150, 'Rayon B - Épicerie',   FALSE),
  ('Riz parfumé 5kg',      '3017620004', 3500, 3814, 4500, 18,   3,  50, 'Rayon C - Céréales',   FALSE),
  ('Savon Omo 500g',       '3017620005', 700,  805,  950,  18,   5, 100, 'Rayon D - Entretien',  FALSE),
  ('Sucre 1kg',            '3017620006', 500,  593,  700,  18,   5, 120, 'Rayon C - Épicerie',   FALSE),
  ('Eau minérale 1.5L',    '3017620007', 200,  350,  350,  0,   10, 300, 'Rayon E - Boissons',   FALSE),
  ('Tomates 1kg',          '3017620008', 400,  600,  600,  0,    3,  50, 'Fruits & Légumes',     TRUE),
  ('Poulet entier 1kg',    '3017620009', 2000, 2373, 2800, 18,   2,  30, 'Boucherie',            TRUE),
  ('Farine de blé 1kg',    '3017620010', 550,  636,  750,  18,   5,  80, 'Rayon C - Céréales',   FALSE)
ON CONFLICT DO NOTHING;

-- Stocks initiaux
INSERT INTO Stock (id_produit, quantite, emplacement)
SELECT p.id_produit,
  CASE p.nom
    WHEN 'Lait entier 1L'    THEN 45
    WHEN 'Pain baguette'     THEN 80
    WHEN 'Huile de palme 1L' THEN 30
    WHEN 'Riz parfumé 5kg'   THEN 20
    WHEN 'Savon Omo 500g'    THEN 55
    WHEN 'Sucre 1kg'         THEN 0      -- rupture (pour test alerte)
    WHEN 'Eau minérale 1.5L' THEN 120
    WHEN 'Tomates 1kg'       THEN 3
    WHEN 'Poulet entier 1kg' THEN 15
    WHEN 'Farine de blé 1kg' THEN 2      -- sous stock_min (pour test alerte)
  END,
  CASE p.nom
    WHEN 'Lait entier 1L'    THEN 'Rayon A - Étagère 1'
    WHEN 'Pain baguette'     THEN 'Boulangerie'
    WHEN 'Huile de palme 1L' THEN 'Rayon B - Étagère 2'
    WHEN 'Riz parfumé 5kg'   THEN 'Rayon C - Étagère 1'
    WHEN 'Savon Omo 500g'    THEN 'Rayon D - Étagère 3'
    WHEN 'Sucre 1kg'         THEN 'Rayon C - Étagère 2'
    WHEN 'Eau minérale 1.5L' THEN 'Rayon E - Réfrigérateur'
    WHEN 'Tomates 1kg'       THEN 'Fruits & Légumes'
    WHEN 'Poulet entier 1kg' THEN 'Boucherie'
    WHEN 'Farine de blé 1kg' THEN 'Rayon C - Étagère 3'
  END
FROM Produit p
WHERE p.nom IN (
  'Lait entier 1L','Pain baguette','Huile de palme 1L','Riz parfumé 5kg',
  'Savon Omo 500g','Sucre 1kg','Eau minérale 1.5L','Tomates 1kg',
  'Poulet entier 1kg','Farine de blé 1kg'
)
ON CONFLICT DO NOTHING;

-- Lots (produits périssables) avec dates de péremption
INSERT INTO Lot (id_produit, numero_lot, quantite, date_reception, date_peremption)
SELECT p.id_produit, 'LOT-2024-001', 45, CURRENT_DATE - 2, CURRENT_DATE + 5
FROM Produit p WHERE p.nom = 'Lait entier 1L'
ON CONFLICT DO NOTHING;

INSERT INTO Lot (id_produit, numero_lot, quantite, date_reception, date_peremption)
SELECT p.id_produit, 'LOT-2024-002', 3, CURRENT_DATE - 3, CURRENT_DATE + 2
FROM Produit p WHERE p.nom = 'Tomates 1kg'        -- expire dans 2 jours → alerte !
ON CONFLICT DO NOTHING;

INSERT INTO Lot (id_produit, numero_lot, quantite, date_reception, date_peremption)
SELECT p.id_produit, 'LOT-2024-003', 15, CURRENT_DATE - 1, CURRENT_DATE + 10
FROM Produit p WHERE p.nom = 'Poulet entier 1kg'
ON CONFLICT DO NOTHING;

-- Clients
INSERT INTO Client (nom, prenom, telephone, email, points_fidelite, carte_fidelite) VALUES
  ('Kouassi',   'Jean',      '+225 07 11 11 11', 'jean.kouassi@email.com',    150, 'FID-0001'),
  ('Diallo',    'Aminata',   '+225 07 22 22 22', 'aminata.d@email.com',       320, 'FID-0002'),
  ('Mensah',    'Kofi',      '+225 07 33 33 33', 'kofi.m@email.com',           75, 'FID-0003'),
  ('Traoré',    'Fatou',     '+225 07 44 44 44', 'fatou.t@email.com',         200, 'FID-0004')
ON CONFLICT DO NOTHING;

-- Carte cadeau de démo
INSERT INTO Carte_Cadeau (code, montant_init, solde, expire_le) VALUES
  ('CC-DEMO-2024', 5000.00, 5000.00, CURRENT_DATE + 90)
ON CONFLICT DO NOTHING;

-- Vente de démonstration
DO $$
DECLARE
    v_id INT;
    u_id INT;
    c_id INT;
    p1   INT;
    p2   INT;
BEGIN
    SELECT id_user FROM Utilisateur WHERE nom = 'Marie Koné' INTO u_id;
    SELECT id_client FROM Client WHERE carte_fidelite = 'FID-0001' INTO c_id;
    SELECT id_produit FROM Produit WHERE nom = 'Lait entier 1L' INTO p1;
    SELECT id_produit FROM Produit WHERE nom = 'Pain baguette' INTO p2;

    INSERT INTO Vente (total_ht, total_ttc, total, id_client, id_user)
    VALUES (1382, 1550, 1550, c_id, u_id)
    RETURNING id_vente INTO v_id;

    INSERT INTO Detail_Vente (id_vente, id_produit, quantite, prix_unitaire, TVA_appliquee)
    VALUES (v_id, p1, 2, 650, 18), (v_id, p2, 1, 150, 5.5);

    INSERT INTO Paiement (id_vente, type_paiement, montant)
    VALUES (v_id, 'Espèces', 1550);
END $$;
