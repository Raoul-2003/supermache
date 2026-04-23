<?php
require_once __DIR__ . '/includes/auth.php';
if (isset($_SESSION['user_id'])) {
    header('Location: ' . BASE_URL . '/modules/dashboard.php');
    exit;
}
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
$csrf_token = $_SESSION['csrf_token'];
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'] ?? '')) {
        $error = 'Requête invalide.';
    } else {
        require_once __DIR__ . '/includes/db.php';
        $nom = trim($_POST['nom'] ?? '');
        $mdp = trim($_POST['mot_de_passe'] ?? '');
        if ($nom && $mdp) {
            try {
                $pdo = getDB();
                $stmt = $pdo->prepare("SELECT * FROM Utilisateur WHERE nom = :nom LIMIT 1");
                $stmt->execute([':nom' => $nom]);
                $user = $stmt->fetch();
                if ($user && password_verify($mdp, $user['mot_de_passe'])) {
                    $_SESSION['user_id'] = $user['id_user'];
                    $_SESSION['nom']     = $user['nom'];
                    $_SESSION['role']    = $user['role'];
                    session_regenerate_id(true);
                    header('Location: ' . BASE_URL . '/modules/dashboard.php');
                    exit;
                } else { $error = 'Identifiant ou mot de passe incorrect.'; }
            } catch (Exception $e) { $error = 'Erreur de connexion à la base de données.'; }
        } else { $error = 'Veuillez remplir tous les champs.'; }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Connexion — SuperGest</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
  <style>
    *{box-sizing:border-box;margin:0;padding:0;}
    html,body{height:100%;font-family:'Inter',sans-serif;}

    .page{
      min-height:100vh;
      background:url('<?= BASE_URL ?>/assets/hero.jpg') center/cover no-repeat fixed;
      display:flex;
      position:relative;
    }
    /* Overall dark tint */
    .page::before{
      content:'';position:absolute;inset:0;
      background:rgba(0,0,0,.52);
    }

    /* ── LEFT ── */
    .left{
      flex:1;display:flex;flex-direction:column;justify-content:flex-end;
      padding:60px 56px;position:relative;z-index:1;
    }
    .left h1{
      font-size:clamp(2.8rem,5vw,4.2rem);font-weight:900;color:#fff;
      line-height:1.1;margin-bottom:18px;
    }
    .left p{
      font-size:.93rem;color:rgba(255,255,255,.6);
      max-width:340px;line-height:1.75;margin-bottom:30px;
    }
    .left-icons{display:flex;gap:14px;}
    .left-icon{
      width:36px;height:36px;border-radius:50%;
      border:1.5px solid rgba(255,255,255,.35);
      display:flex;align-items:center;justify-content:center;
      color:rgba(255,255,255,.7);font-size:15px;
      transition:all .2s;cursor:pointer;
    }
    .left-icon:hover{background:rgba(255,255,255,.15);color:#fff;border-color:rgba(255,255,255,.7);}

    /* ── RIGHT ── */
    .right{
      width:420px;flex-shrink:0;
      background:rgba(0,0,0,.55);
      backdrop-filter:blur(14px);
      -webkit-backdrop-filter:blur(14px);
      display:flex;flex-direction:column;justify-content:center;
      padding:56px 48px;position:relative;z-index:1;
    }

    .right h2{
      font-size:1.55rem;font-weight:800;color:#fff;
      margin-bottom:28px;letter-spacing:-.3px;
    }

    /* Error */
    .err{
      background:rgba(239,68,68,.2);border:1px solid rgba(239,68,68,.4);
      color:#fca5a5;border-radius:8px;padding:10px 14px;
      font-size:13px;font-weight:600;
      display:flex;align-items:center;gap:8px;margin-bottom:18px;
      animation:shake .3s ease;
    }
    @keyframes shake{0%,100%{transform:translateX(0)}25%{transform:translateX(-5px)}75%{transform:translateX(5px)}}

    /* Input */
    .f-label{font-size:11px;font-weight:600;color:rgba(255,255,255,.6);text-transform:uppercase;letter-spacing:1px;margin-bottom:6px;display:block;}
    .f-input{
      width:100%;background:rgba(255,255,255,.12);border:1px solid rgba(255,255,255,.2);
      border-radius:6px;padding:12px 14px;font-size:14px;
      color:#fff;font-family:'Inter',sans-serif;outline:none;
      transition:all .2s;
    }
    .f-input::placeholder{color:rgba(255,255,255,.35);}
    .f-input:focus{background:rgba(255,255,255,.18);border-color:rgba(255,255,255,.5);box-shadow:0 0 0 3px rgba(255,255,255,.08);}

    .pw-row{position:relative;}
    .pw-row .f-input{padding-right:40px;}
    .pw-eye{position:absolute;right:13px;bottom:13px;background:none;border:none;color:rgba(255,255,255,.45);cursor:pointer;font-size:14px;padding:0;transition:color .15s;}
    .pw-eye:hover{color:#fff;}

    .check-row{
      display:flex;align-items:center;gap:8px;
      font-size:12px;color:rgba(255,255,255,.6);margin:16px 0 22px;cursor:pointer;
    }
    .check-row input[type=checkbox]{
      width:15px;height:15px;accent-color:#e05e1e;cursor:pointer;
    }

    .btn-cnx{
      width:100%;padding:13px;border-radius:6px;
      background:linear-gradient(135deg,#e05e1e,#c94e14);
      border:none;color:#fff;font-size:14px;font-weight:800;
      font-family:'Inter',sans-serif;cursor:pointer;
      letter-spacing:.4px;transition:all .2s;
      box-shadow:0 6px 20px rgba(224,94,30,.5);
    }
    .btn-cnx:hover:not(:disabled){transform:translateY(-1px);box-shadow:0 10px 28px rgba(224,94,30,.6);}
    .btn-cnx:disabled{opacity:.7;cursor:not-allowed;}

    .lost-pwd{
      display:block;text-align:center;margin-top:14px;
      font-size:12px;color:rgba(255,255,255,.45);
      text-decoration:none;transition:color .15s;
    }
    .lost-pwd:hover{color:#fff;}

    .terms{
      text-align:center;font-size:11px;color:rgba(255,255,255,.3);
      margin-top:22px;line-height:1.6;
    }
    .terms a{color:rgba(255,255,255,.5);text-decoration:underline;}
    .terms a:hover{color:#fff;}

    /* Demo accounts */
    .demo-wrap{margin-top:26px;padding-top:22px;border-top:1px solid rgba(255,255,255,.12);}
    .demo-title{font-size:10px;font-weight:700;color:rgba(255,255,255,.3);text-transform:uppercase;letter-spacing:1.5px;margin-bottom:10px;}
    .demo-pills{display:flex;flex-wrap:wrap;gap:7px;}
    .demo-pill{
      display:inline-flex;align-items:center;gap:6px;
      background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.15);
      color:rgba(255,255,255,.7);font-size:11px;font-weight:600;
      padding:4px 11px;border-radius:99px;cursor:pointer;transition:all .18s;
    }
    .demo-pill:hover{background:rgba(224,94,30,.25);border-color:rgba(224,94,30,.5);color:#fff;}
    .demo-dot{width:7px;height:7px;border-radius:50%;}

    /* Back link */
    .back{
      position:fixed;top:20px;left:20px;z-index:10;
      display:inline-flex;align-items:center;gap:7px;
      background:rgba(0,0,0,.3);border:1px solid rgba(255,255,255,.15);
      backdrop-filter:blur(6px);color:rgba(255,255,255,.75);
      font-size:12px;font-weight:600;text-decoration:none;
      padding:7px 14px;border-radius:99px;transition:all .2s;
    }
    .back:hover{background:rgba(0,0,0,.5);color:#fff;}

    @media(max-width:768px){.left{display:none;}.right{width:100%;padding:48px 28px;}}
  </style>
</head>
<body>
  <a href="<?= BASE_URL ?>/index.php" class="back"><i class="bi bi-arrow-left"></i>Accueil</a>

  <div class="page">

    <!-- LEFT — Welcome -->
    <div class="left">
      <h1>Bienvenue<br>dans SuperGest.</h1>
      <p>Gérez vos ventes, stocks et clients efficacement grâce à une plateforme conçue pour les professionnels du commerce.</p>
      <div class="left-icons">
        <div class="left-icon" title="Point de Vente"><i class="bi bi-cart-check"></i></div>
        <div class="left-icon" title="Stocks"><i class="bi bi-box-seam"></i></div>
        <div class="left-icon" title="Clients"><i class="bi bi-people"></i></div>
        <div class="left-icon" title="Rapports"><i class="bi bi-bar-chart-line"></i></div>
      </div>
    </div>

    <!-- RIGHT — Form -->
    <div class="right">
      <h2>Connexion</h2>

      <?php if ($error): ?>
      <div class="err"><i class="bi bi-exclamation-circle-fill"></i><?= htmlspecialchars($error) ?></div>
      <?php endif; ?>

      <form method="POST" id="form-cnx">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">

        <div style="margin-bottom:16px;">
          <label class="f-label">Nom d'utilisateur</label>
          <input type="text" name="nom" id="inp-nom" class="f-input"
            placeholder="Votre identifiant" required autofocus
            value="<?= htmlspecialchars($_POST['nom'] ?? '') ?>">
        </div>

        <div>
          <label class="f-label">Mot de passe</label>
          <div class="pw-row">
            <input type="password" name="mot_de_passe" id="inp-mdp"
              class="f-input" placeholder="••••••••" required>
            <button type="button" class="pw-eye" onclick="togglePwd()">
              <i class="bi bi-eye" id="eye-icon"></i>
            </button>
          </div>
        </div>

        <label class="check-row">
          <input type="checkbox" name="souvenir"> Se souvenir de moi
        </label>

        <button type="submit" class="btn-cnx" id="btn-sub">
          <span id="txt-n">Se connecter</span>
          <span id="txt-l" style="display:none;"><span class="spinner-border spinner-border-sm me-1"></span>Connexion...</span>
        </button>

        <a href="#" class="lost-pwd">Mot de passe oublié ?</a>

        <div class="terms">
          En vous connectant, vous acceptez les<br>
          <a href="#">Conditions d'utilisation</a> | <a href="#">Politique de confidentialité</a>
        </div>
      </form>

      <!-- Demo accounts -->
      <div class="demo-wrap">
        <div class="demo-title">Accès rapide — comptes démo</div>
        <div class="demo-pills">
          <span class="demo-pill" onclick="remplir('admin','Raoul2003')"><span class="demo-dot" style="background:#6366f1;"></span>Admin</span>
          <span class="demo-pill" onclick="remplir('directeur','Raoul2003')"><span class="demo-dot" style="background:#8b5cf6;"></span>Directeur</span>
          <span class="demo-pill" onclick="remplir('Marie Koné','Raoul2003')"><span class="demo-dot" style="background:#10b981;"></span>Caissier</span>
          <span class="demo-pill" onclick="remplir('Pierre Aka','Raoul2003')"><span class="demo-dot" style="background:#f59e0b;"></span>Gestionnaire</span>
        </div>
      </div>

    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    function remplir(nom, mdp) {
      document.getElementById('inp-nom').value = nom;
      document.getElementById('inp-mdp').value = mdp;
    }
    function togglePwd() {
      const inp = document.getElementById('inp-mdp');
      const ico = document.getElementById('eye-icon');
      inp.type = inp.type === 'password' ? 'text' : 'password';
      ico.className = inp.type === 'text' ? 'bi bi-eye-slash' : 'bi bi-eye';
    }
    document.getElementById('form-cnx').addEventListener('submit', function() {
      document.getElementById('txt-n').style.display = 'none';
      document.getElementById('txt-l').style.display = 'inline-flex';
      document.getElementById('btn-sub').disabled = true;
    });
  </script>
</body>
</html>