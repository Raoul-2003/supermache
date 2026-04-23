<?php
session_start();
if (isset($_SESSION['user_id'])) {
    header('Location: /supert/modules/dashboard.php');
    exit;
}

$error   = '';
$success = '';

// CSRF
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

// Available roles
$roles_disponibles = [
    'etudiant'    => ['label' => 'Étudiant',     'icon' => '🎓'],
    'professeur'  => ['label' => 'Professeur',    'icon' => '👨‍🏫'],
    'rup'         => ['label' => 'RUP',           'icon' => '🧑‍💼'],
    'super_admin' => ['label' => 'Super Admin',   'icon' => '🛡️'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'] ?? '')) {
        $error = 'Requête invalide. Veuillez réessayer.';
    } else {
        require_once __DIR__ . '/includes/db.php';

        $nom        = trim($_POST['nom']        ?? '');
        $prenom     = trim($_POST['prenom']     ?? '');
        $matricule  = trim($_POST['matricule']  ?? '');
        $email      = trim($_POST['email']      ?? '');
        $role       = trim($_POST['role']       ?? '');
        $mdp        = trim($_POST['mot_de_passe']         ?? '');
        $mdp_conf   = trim($_POST['mot_de_passe_confirm'] ?? '');

        // Validations
        if (!$nom || !$prenom || !$matricule || !$email || !$role || !$mdp) {
            $error = 'Veuillez remplir tous les champs obligatoires.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Adresse email invalide.';
        } elseif (!array_key_exists($role, $roles_disponibles)) {
            $error = 'Rôle sélectionné invalide.';
        } elseif (strlen($mdp) < 8) {
            $error = 'Le mot de passe doit contenir au moins 8 caractères.';
        } elseif ($mdp !== $mdp_conf) {
            $error = 'Les mots de passe ne correspondent pas.';
        } else {
            try {
                $pdo = getDB();

                // Check for existing matricule or email
                $check = $pdo->prepare(
                    "SELECT id_user FROM Utilisateur
                     WHERE matricule = :mat OR email = :email
                     LIMIT 1"
                );
                $check->execute([':mat' => $matricule, ':email' => $email]);
                if ($check->fetch()) {
                    $error = 'Ce matricule ou cet email est déjà utilisé.';
                } else {
                    $hash = password_hash($mdp, PASSWORD_BCRYPT);
                    $ins  = $pdo->prepare(
                        "INSERT INTO Utilisateur (nom, prenom, matricule, email, role, mot_de_passe, created_at)
                         VALUES (:nom, :prenom, :mat, :email, :role, :mdp, NOW())"
                    );
                    $ins->execute([
                        ':nom'    => $nom,
                        ':prenom' => $prenom,
                        ':mat'    => $matricule,
                        ':email'  => $email,
                        ':role'   => $role,
                        ':mdp'    => $hash,
                    ]);
                    $success = 'Compte créé avec succès ! Vous pouvez maintenant vous connecter.';
                }
            } catch (Exception $e) {
                $error = 'Erreur lors de la création du compte. Vérifiez que le serveur de base de données est démarré.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inscription — GestionNotes INP-HB</title>
    <meta name="description" content="Créez votre compte sur GestionNotes, la plateforme de gestion des notes de l'INP-HB.">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&family=Playfair+Display:wght@700;900&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary:   #1a56db;
            --primary-d: #1649c2;
            --secondary: #0e9f6e;
            --dark:      #0f172a;
            --dark2:     #1e293b;
            --text:      #334155;
            --muted:     #64748b;
            --border:    #d0c8c7;
            --light:     #E3DDDC;
        }
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        html { scroll-behavior: smooth; }

        body {
            font-family: 'Poppins', sans-serif;
            min-height: 100vh;
            display: flex; flex-direction: column;
            background: var(--light); color: var(--text);
        }

        .gn-nav {
            background: rgba(227,221,220,.97);
            border-bottom: 1px solid var(--border);
            box-shadow: 0 2px 20px rgba(0,0,0,.06);
        }
        .gn-nav .navbar-brand {
            font-family: 'Playfair Display', serif;
            font-size: 1.3rem; font-weight: 700; color: var(--dark) !important;
            display: flex; align-items: center; gap: 10px;
        }

        .auth-wrapper {
            flex: 1; display: flex; align-items: flex-start; justify-content: center;
            padding: 50px 20px 60px;
            background:
                radial-gradient(ellipse 80% 60% at 20% 50%, rgba(26,86,219,.07) 0%, transparent 70%),
                radial-gradient(ellipse 60% 80% at 80% 20%, rgba(14,159,110,.05) 0%, transparent 70%),
                #E3DDDC;
        }

        .signup-card {
            width: 100%; max-width: 660px;
            background: #fff;
            border-radius: 22px;
            box-shadow: 0 20px 70px rgba(0,0,0,.1), 0 0 0 1px rgba(0,0,0,.05);
            overflow: hidden;
            animation: cardIn .5s cubic-bezier(.22,1,.36,1);
        }
        @keyframes cardIn {
            from { opacity: 0; transform: translateY(24px) scale(.98); }
            to   { opacity: 1; transform: none; }
        }

        .signup-top {
            background: linear-gradient(135deg, var(--dark), var(--dark2));
            padding: 32px 40px;
            position: relative; overflow: hidden;
        }
        .signup-top::before {
            content: ''; position: absolute; width: 400px; height: 400px; border-radius: 50%;
            background: radial-gradient(circle, rgba(26,86,219,.2) 0%, transparent 70%);
            top: -150px; left: -100px;
        }
        .signup-top-inner { position: relative; z-index: 1; display: flex; align-items: center; gap: 16px; }
        .signup-top img { height: 48px; width: 48px; object-fit: cover; border-radius: 50%; box-shadow: 0 4px 14px rgba(26,86,219,.4); }
        .signup-top-brand  { font-family: 'Playfair Display', serif; font-size: 1.4rem; font-weight: 700; color: #fff; }
        .signup-top-sub    { font-size: .7rem; color: rgba(255,255,255,.4); letter-spacing: .1em; text-transform: uppercase; }
        .signup-top-title  { font-family: 'Playfair Display', serif; font-size: 1.5rem; font-weight: 700; color: #fff; margin-top: 20px; }
        .signup-top-desc   { font-size: .84rem; color: rgba(255,255,255,.5); margin-top: 6px; }

        .signup-body { padding: 36px 40px; }

        .form-label-gn {
            display: block; font-size: .72rem; font-weight: 700;
            color: var(--muted); text-transform: uppercase; letter-spacing: .08em; margin-bottom: 7px;
        }
        .input-gn-wrap { position: relative; }
        .input-gn-icon { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: var(--muted); font-size: 15px; }
        .input-gn {
            width: 100%; padding: 11px 14px 11px 40px;
            border: 1.5px solid var(--border); border-radius: 10px;
            font-size: .88rem; font-family: 'Poppins', sans-serif;
            color: var(--dark2); background: #faf9f9; outline: none; transition: all .2s;
        }
        .input-gn:focus { border-color: var(--primary); background: #fff; box-shadow: 0 0 0 3px rgba(26,86,219,.12); }
        .input-gn::placeholder { color: #b4b0af; }

        .select-gn {
            width: 100%; padding: 11px 14px 11px 40px;
            border: 1.5px solid var(--border); border-radius: 10px;
            font-size: .88rem; font-family: 'Poppins', sans-serif;
            color: var(--dark2); background: #faf9f9; outline: none; transition: all .2s;
            appearance: none; cursor: pointer;
        }
        .select-gn:focus { border-color: var(--primary); background: #fff; box-shadow: 0 0 0 3px rgba(26,86,219,.12); }

        .pw-toggle-gn {
            position: absolute; right: 12px; top: 50%; transform: translateY(-50%);
            color: var(--muted); background: none; border: none; cursor: pointer;
            font-size: 15px; padding: 2px; transition: color .2s;
        }
        .pw-toggle-gn:hover { color: var(--primary); }

        .btn-gn {
            width: 100%; padding: 13px; border: none; border-radius: 10px;
            background: linear-gradient(135deg, var(--primary), #1d4ed8);
            color: #fff; font-size: .95rem; font-weight: 700;
            font-family: 'Poppins', sans-serif; cursor: pointer;
            box-shadow: 0 4px 18px rgba(26,86,219,.35);
            transition: all .2s; position: relative; overflow: hidden;
        }
        .btn-gn::before {
            content: ''; position: absolute; top: 0; left: -100%; width: 100%; height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,.1), transparent);
            transition: left .5s;
        }
        .btn-gn:hover { transform: translateY(-2px); box-shadow: 0 8px 28px rgba(26,86,219,.45); }
        .btn-gn:hover::before { left: 100%; }
        .btn-gn:disabled { opacity: .7; cursor: not-allowed; transform: none; }

        .alert-gn-error {
            background: #fef2f2; border: 1px solid #fecaca; border-left: 4px solid #dc2626;
            color: #991b1b; border-radius: 10px; padding: 12px 16px;
            font-size: .84rem; margin-bottom: 20px;
            display: flex; align-items: center; gap: 10px;
            animation: shake .35s ease;
        }
        .alert-gn-success {
            background: #f0fdf4; border: 1px solid #bbf7d0; border-left: 4px solid #16a34a;
            color: #166534; border-radius: 10px; padding: 12px 16px;
            font-size: .84rem; margin-bottom: 20px;
            display: flex; align-items: center; gap: 10px;
        }
        @keyframes shake { 0%,100%{transform:translateX(0)} 20%,60%{transform:translateX(-5px)} 40%,80%{transform:translateX(5px)} }

        .pw-strength { margin-top: 6px; height: 4px; border-radius: 2px; background: #e2e8f0; overflow: hidden; }
        .pw-strength-bar { height: 100%; border-radius: 2px; transition: all .3s; width: 0; }

        .auth-link-row { text-align: center; font-size: .84rem; color: var(--muted); margin-top: 20px; }
        .auth-link-row a { color: var(--primary); font-weight: 600; text-decoration: none; }
        .auth-link-row a:hover { text-decoration: underline; }

        footer {
            background: var(--dark); text-align: center; padding: 16px;
            font-size: .78rem; color: rgba(255,255,255,.3);
        }

        @media (max-width: 480px) {
            .signup-body { padding: 28px 24px; }
            .signup-top  { padding: 28px 24px; }
        }
    </style>
</head>
<body>

<!-- NAV -->
<nav class="gn-nav navbar py-2 px-3 px-lg-0">
    <div class="container">
        <a class="navbar-brand" href="index.php">
            <img src="assets/r.png" alt="Logo" style="height:40px;width:40px;object-fit:cover;border-radius:50%;">
            <span class="ms-2">GestionNotes</span>
        </a>
        <a href="index.php" class="btn btn-sm" style="font-size:.83rem;color:var(--muted);text-decoration:none">
            <i class="bi bi-arrow-left me-1"></i> Retour à l'accueil
        </a>
    </div>
</nav>

<!-- MAIN -->
<div class="auth-wrapper">
    <div class="signup-card">
        <!-- TOP -->
        <div class="signup-top">
            <div class="signup-top-inner">
                <img src="assets/r.png" alt="Logo">
                <div>
                    <div class="signup-top-brand">GestionNotes</div>
                    <div class="signup-top-sub">INP-HB — EIT</div>
                </div>
            </div>
            <div class="signup-top-title">Créer un compte ✍️</div>
            <div class="signup-top-desc">Rejoignez la plateforme et accédez à votre espace en quelques minutes.</div>
        </div>

        <!-- BODY -->
        <div class="signup-body">
            <?php if ($error): ?>
            <div class="alert-gn-error">
                <i class="bi bi-exclamation-circle-fill"></i>
                <?= htmlspecialchars($error) ?>
            </div>
            <?php endif; ?>

            <?php if ($success): ?>
            <div class="alert-gn-success">
                <i class="bi bi-check-circle-fill"></i>
                <?= htmlspecialchars($success) ?>
                &nbsp;<a href="connexion.php" style="color:#166534;font-weight:600">Se connecter →</a>
            </div>
            <?php else: ?>

            <form method="POST" action="" id="signup-form" novalidate>
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">

                <div class="row g-3 mb-3">
                    <div class="col-sm-6">
                        <label class="form-label-gn" for="nom">Nom *</label>
                        <div class="input-gn-wrap">
                            <i class="bi bi-person-fill input-gn-icon"></i>
                            <input type="text" id="nom" name="nom" class="input-gn"
                                   placeholder="Ex: KONÉ" required
                                   value="<?= htmlspecialchars($_POST['nom'] ?? '') ?>">
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label-gn" for="prenom">Prénom *</label>
                        <div class="input-gn-wrap">
                            <i class="bi bi-person input-gn-icon"></i>
                            <input type="text" id="prenom" name="prenom" class="input-gn"
                                   placeholder="Ex: Hamed" required
                                   value="<?= htmlspecialchars($_POST['prenom'] ?? '') ?>">
                        </div>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label-gn" for="matricule">Matricule *</label>
                    <div class="input-gn-wrap">
                        <i class="bi bi-card-text input-gn-icon"></i>
                        <input type="text" id="matricule" name="matricule" class="input-gn"
                               placeholder="Ex: EIT-2024-001" required
                               value="<?= htmlspecialchars($_POST['matricule'] ?? '') ?>">
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label-gn" for="email">Email *</label>
                    <div class="input-gn-wrap">
                        <i class="bi bi-envelope-fill input-gn-icon"></i>
                        <input type="email" id="email" name="email" class="input-gn"
                               placeholder="Ex: prenom.nom@inphb.ci" required
                               value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label-gn" for="role">Rôle *</label>
                    <div class="input-gn-wrap">
                        <i class="bi bi-shield-fill input-gn-icon"></i>
                        <select id="role" name="role" class="select-gn" required>
                            <option value="" disabled <?= empty($_POST['role']) ? 'selected' : '' ?>>— Choisir un rôle —</option>
                            <?php foreach ($roles_disponibles as $val => $r): ?>
                            <option value="<?= $val ?>" <?= ($_POST['role'] ?? '') === $val ? 'selected' : '' ?>>
                                <?= $r['icon'] ?> <?= $r['label'] ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="row g-3 mb-4">
                    <div class="col-sm-6">
                        <label class="form-label-gn" for="mot_de_passe">Mot de passe *</label>
                        <div class="input-gn-wrap">
                            <i class="bi bi-lock-fill input-gn-icon"></i>
                            <input type="password" id="mot_de_passe" name="mot_de_passe"
                                   class="input-gn" placeholder="Min. 8 caractères" required
                                   oninput="checkStrength(this.value)">
                            <button type="button" class="pw-toggle-gn" onclick="togglePw('mot_de_passe','eye1')" title="Afficher / masquer">
                                <i class="bi bi-eye" id="eye1"></i>
                            </button>
                        </div>
                        <div class="pw-strength mt-1">
                            <div class="pw-strength-bar" id="pw-bar"></div>
                        </div>
                        <div id="pw-hint" style="font-size:.69rem;color:var(--muted);margin-top:4px"></div>
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label-gn" for="mot_de_passe_confirm">Confirmer *</label>
                        <div class="input-gn-wrap">
                            <i class="bi bi-lock input-gn-icon"></i>
                            <input type="password" id="mot_de_passe_confirm" name="mot_de_passe_confirm"
                                   class="input-gn" placeholder="Répétez le mot de passe" required>
                            <button type="button" class="pw-toggle-gn" onclick="togglePw('mot_de_passe_confirm','eye2')" title="Afficher / masquer">
                                <i class="bi bi-eye" id="eye2"></i>
                            </button>
                        </div>
                    </div>
                </div>

                <button type="submit" class="btn-gn" id="btn-submit">
                    <i class="bi bi-person-plus-fill me-2"></i>Créer mon compte
                </button>
            </form>

            <?php endif; ?>

            <div class="auth-link-row">
                Déjà un compte ? <a href="connexion.php">Se connecter</a>
            </div>
        </div>
    </div>
</div>

<footer>
    © <?= date('Y') ?> GestionNotes — EIT INP-HB. Tous droits réservés.
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    function togglePw(inputId, iconId) {
        const inp  = document.getElementById(inputId);
        const icon = document.getElementById(iconId);
        if (inp.type === 'password') {
            inp.type = 'text';
            icon.className = 'bi bi-eye-slash';
        } else {
            inp.type = 'password';
            icon.className = 'bi bi-eye';
        }
    }

    function checkStrength(pw) {
        const bar  = document.getElementById('pw-bar');
        const hint = document.getElementById('pw-hint');
        let score = 0;
        if (pw.length >= 8)  score++;
        if (/[A-Z]/.test(pw)) score++;
        if (/[0-9]/.test(pw)) score++;
        if (/[^A-Za-z0-9]/.test(pw)) score++;

        const levels = [
            { w: '0%',   bg: '',          txt: '' },
            { w: '25%',  bg: '#ef4444',   txt: 'Très faible' },
            { w: '50%',  bg: '#f59e0b',   txt: 'Faible' },
            { w: '75%',  bg: '#3b82f6',   txt: 'Moyen' },
            { w: '100%', bg: '#10b981',   txt: 'Fort' },
        ];
        const l = levels[score];
        bar.style.width = l.w;
        bar.style.background = l.bg;
        hint.textContent = l.txt;
        hint.style.color = l.bg;
    }

    // Loading state on submit
    document.getElementById('signup-form')?.addEventListener('submit', function () {
        const btn = document.getElementById('btn-submit');
        if (btn) {
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status"></span>Création…';
            btn.disabled = true;
        }
    });
</script>
</body>
</html>
