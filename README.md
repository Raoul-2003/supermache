# SuperGest — Système de Gestion Supermarché

## Stack Technique
- **Frontend** : HTML5, CSS3, JavaScript (Vanilla)
- **Backend**  : PHP 8+
- **Base de données** : PostgreSQL
- **Serveur web** : Apache (XAMPP)

---

## 📁 Structure du Projet

```
supergest/
├── index.php                  ← Page de connexion
├── logout.php                 ← Déconnexion
├── setup.sql                  ← Script SQL à exécuter dans pgAdmin
├── includes/
│   ├── db.php                 ← Connexion PostgreSQL (PDO)
│   ├── auth.php               ← Gestion sessions et rôles
│   └── sidebar.php            ← Menu latéral
├── modules/
│   ├── dashboard.php          ← Tableau de bord principal
│   ├── vente.php              ← Point de Vente (PDV)
│   ├── stocks.php             ← Gestion stocks & produits
│   ├── clients.php            ← Gestion clients & fidélité
│   ├── fournisseurs.php       ← Gestion fournisseurs
│   ├── commandes.php          ← Bons de commande
│   ├── rapports.php           ← Rapports & statistiques
│   └── utilisateurs.php       ← Gestion utilisateurs
└── assets/
    ├── css/style.css          ← Feuille de style globale
    └── js/app.js              ← Fonctions JavaScript globales
```

---

## ⚙️ Installation

### Étape 1 — PostgreSQL
1. Ouvrir **pgAdmin 4**
2. Créer une base de données nommée `supermarche`
3. Ouvrir l'éditeur SQL (Query Tool)
4. Copier-coller le contenu de `setup.sql` et exécuter

### Étape 2 — PHP (XAMPP)
1. Ouvrir le fichier `php.ini` (XAMPP > Apache > Config > php.ini)
2. Rechercher `pdo_pgsql` et retirer le `;` devant :
   ```
   extension=pdo_pgsql
   extension=pgsql
   ```
3. Redémarrer Apache dans XAMPP

### Étape 3 — Copier le projet
1. Copier le dossier `supergest` dans `C:/xampp/htdocs/`
2. Le projet sera accessible sur : `http://localhost/supergest/`

### Étape 4 — Configurer la BDD
Ouvrir `includes/db.php` et modifier :
```php
define('DB_USER', 'postgres');        // votre utilisateur PostgreSQL
define('DB_PASS', 'votre_mot_de_passe'); // votre mot de passe
```

---

## 🔐 Comptes de Démonstration

| Utilisateur | Rôle         | Mot de passe |
|-------------|--------------|--------------|
| admin       | Admin        | password     |
| directeur   | Directeur    | password     |
| Marie Koné  | Caissier     | password     |
| Pierre Aka  | Gestionnaire | password     |

> ⚠️ Changer les mots de passe en production !

---

## 👥 Droits d'Accès par Rôle

| Module            | Caissier | Gestionnaire | Directeur | Admin |
|-------------------|----------|--------------|-----------|-------|
| Point de Vente    | ✅       | ✅           | ✅        | ✅   |
| Stocks            | ❌       | ✅           | ✅        | ✅   |
| Fournisseurs      | ❌       | ✅           | ✅        | ✅   |
| Commandes         | ❌       | ✅           | ✅        | ✅   |
| Clients           | ✅       | ✅           | ✅        | ✅   |
| Rapports          | ❌       | ❌           | ✅        | ✅   |
| Utilisateurs      | ❌       | ❌           | ✅        | ✅   |

---

## 🚀 Fonctionnalités

### Point de Vente
- Recherche produit par nom ou code-barres
- Ajout au panier, modification des quantités
- Paiement multiple (Espèces, Carte, Fidélité, Chèque)
- Impression du ticket de caisse
- Attribution de points fidélité automatique

### Stocks & Produits
- Catalogue complet avec prix achat/vente et TVA
- Gestion des quantités et emplacements
- Alertes rupture de stock (rouge) et stock faible (jaune)
- Ajout, modification, suppression de produits

### Rapports
- CA, tickets, panier moyen par période
- Graphique d'évolution des ventes
- Top 10 / Flop 5 produits
- Analyse des marges par produit
- Répartition des modes de paiement
"# supermache" 
