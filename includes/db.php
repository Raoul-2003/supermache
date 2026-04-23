<?php
// ══════════════════════════════════════════════════════════
//  SuperGest — Configuration base de données PostgreSQL
// ══════════════════════════════════════════════════════════

define('DB_HOST', 'localhost');
define('DB_PORT', '5432');
define('DB_NAME', 'supermache');   // ← Nom de ta base PostgreSQL
define('DB_USER', 'postgres');       // ← Utilisateur PostgreSQL
define('DB_PASS', 'Raoul2003');       // ← ⚠️ Mets ici ton mot de passe PostgreSQL

function getDB(): PDO
{
    static $pdo = null;
    if ($pdo !== null)
        return $pdo;

    // Vérifier que le driver PDO PostgreSQL est disponible
    if (!in_array('pgsql', PDO::getAvailableDrivers())) {
        dbError(
            "Extension PHP manquante",
            "Le driver PDO PostgreSQL (pdo_pgsql) n'est pas activé dans XAMPP.<br><br>" .
            "<strong>Solution :</strong> Ouvre <code>C:/xampp/php/php.ini</code>, " .
            "trouve la ligne <code>;extension=pdo_pgsql</code> et retire le <code>;</code>. " .
            "Redémarre Apache ensuite."
        );
    }

    try {
        $dsn = "pgsql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME;
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    } catch (PDOException $e) {
        $msg = $e->getMessage();

        $hint = '';
        if (str_contains($msg, 'password authentication failed') || str_contains($msg, 'no password supplied')) {
            $hint = "<br><br><strong>💡 Mauvais mot de passe PostgreSQL.</strong><br>" .
                "Modifie <code>DB_PASS</code> dans <code>includes/db.php</code> " .
                "avec le mot de passe que tu as défini lors de l'installation de PostgreSQL.";
        } elseif (str_contains($msg, 'database') && str_contains($msg, 'does not exist')) {
            $hint = "<br><br><strong>💡 La base <code>" . DB_NAME . "</code> n'existe pas.</strong><br>" .
                "Ouvre <strong>pgAdmin</strong> ou <strong>psql</strong>, crée une base nommée " .
                "<code>" . DB_NAME . "</code>, puis exécute le fichier <code>setup.sql</code>.";
        } elseif (str_contains($msg, 'Connection refused') || str_contains($msg, '[2002]')) {
            $hint = "<br><br><strong>💡 PostgreSQL n'est pas démarré.</strong><br>" .
                "Ouvre le panneau XAMPP et clique <strong>Start</strong> à côté de <strong>PostgreSQL</strong>, " .
                "ou démarre le service <em>postgresql</em> dans les Services Windows.";
        }

        dbError(
            "Connexion à la base de données impossible",
            "Erreur : <code>" . htmlspecialchars($msg) . "</code>" . $hint . "<br><br>" .
            "<strong>Vérifications :</strong><br>" .
            "• PostgreSQL est-il démarré ?<br>" .
            "• Base : <strong>" . DB_NAME . "</strong> — Utilisateur : <strong>" . DB_USER . "</strong><br>" .
            "• Mot de passe dans <code>includes/db.php</code> (DB_PASS)"
        );
    }

    return $pdo;
}

function dbError(string $title, string $detail): never
{
    http_response_code(500);
    echo '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8">
    <title>Erreur — SuperGest</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
      *{box-sizing:border-box;margin:0;padding:0}
      body{font-family:Poppins,sans-serif;background:#E3DDDC;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:20px}
      .err-box{background:#fff;border:1px solid #fecaca;border-top:4px solid #dc2626;border-radius:20px;padding:40px;max-width:680px;width:100%;box-shadow:0 20px 60px rgba(0,0,0,.1)}
      .err-icon{font-size:48px;margin-bottom:20px}
      h1{font-size:20px;font-weight:700;color:#991b1b;margin-bottom:12px}
      p{font-size:14px;color:#334155;line-height:1.8;margin-bottom:16px}
      code{background:#fef2f2;padding:2px 8px;border-radius:5px;font-family:monospace;font-size:13px;color:#dc2626;border:1px solid #fecaca}
      strong{color:#0f172a}
      .back{display:inline-block;margin-top:20px;padding:10px 22px;background:linear-gradient(135deg,#1a56db,#1d4ed8);color:#fff;border-radius:10px;text-decoration:none;font-weight:600;font-size:14px}
    </style></head><body>
    <div class="err-box">
      <div class="err-icon">🔴</div>
      <h1>' . $title . '</h1>
      <p>' . $detail . '</p>
      <a href="/supert/" class="back">← Retour à l\'accueil</a>
    </div></body></html>';
    exit;
}
?>