<?php
// p.php  -- Single file app (Auth + Patients + Historique) - Medical theme
// Put this file in your XAMPP htdocs and open http://localhost/p.php
ob_start();
session_start();

// ---------------- CONFIG ----------------
$dbHost = 'localhost';
$dbUser = 'root';
$dbPass = '';
$dbName = 'contacts_app_med'; // database name (auto-created)

// ---------------- CONNECT & AUTO-DB ----------------
try {
    // connect without db to allow creating it if missing
    $pdo = new PDO("mysql:host=$dbHost;charset=utf8", $dbUser, $dbPass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
    ]);
    // create DB if not exists and use it
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `$dbName` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
    $pdo->exec("USE `$dbName`");

    // create users table
    $pdo->exec("CREATE TABLE IF NOT EXISTS users (
        id INT PRIMARY KEY AUTO_INCREMENT,
        username VARCHAR(100) NOT NULL,
        email VARCHAR(150) NOT NULL UNIQUE,
        password VARCHAR(255) NOT NULL,
        role VARCHAR(50) DEFAULT 'secretary',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // create contacts (patients) table
    $pdo->exec("CREATE TABLE IF NOT EXISTS contacts (
        id INT PRIMARY KEY AUTO_INCREMENT,
        name VARCHAR(150) NOT NULL,
        email VARCHAR(150),
        phone VARCHAR(30),
        address TEXT,
        dob DATE NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // create historique table
    $pdo->exec("CREATE TABLE IF NOT EXISTS historique (
        id INT PRIMARY KEY AUTO_INCREMENT,
        contact_id INT NOT NULL,
        titre VARCHAR(200) NOT NULL,
        description TEXT,
        date_event DATE NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (contact_id) REFERENCES contacts(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

} catch (PDOException $e) {
    // fatal DB error -> show message and stop
    echo "<h2>DB Error:</h2><pre>" . htmlspecialchars($e->getMessage()) . "</pre>";
    exit;
}

// ---------------- HELPERS ----------------
function is_logged() {
    return isset($_SESSION['user_id']);
}
function require_login() {
    if (!is_logged()) {
        header('Location: p.php?page=login');
        exit;
    }
}
function flash_set($msg, $type='success') {
    $_SESSION['flash'] = ['msg'=>$msg, 'type'=>$type];
}
function flash_get() {
    if (isset($_SESSION['flash'])) {
        $f = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $f;
    }
    return null;
}

// ---------------- AUTH: REGISTER / LOGIN / LOGOUT ----------------
$page = $_GET['page'] ?? 'home';
$action = $_GET['action'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // REGISTER
    if (isset($_POST['do_register'])) {
        $username = trim($_POST['username'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $password2 = $_POST['password2'] ?? '';

        if (!$username || !$email || !$password) {
            flash_set('Tous les champs obligatoires.', 'error');
            header('Location: p.php?page=register'); exit;
        }
        if ($password !== $password2) {
            flash_set('Les mots de passe ne correspondent pas.', 'error');
            header('Location: p.php?page=register'); exit;
        }

        // check email
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            flash_set('Email déjà utilisé.', 'error');
            header('Location: p.php?page=register'); exit;
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("INSERT INTO users (username,email,password) VALUES (?,?,?)");
        $stmt->execute([$username, $email, $hash]);
        $_SESSION['user_id'] = $pdo->lastInsertId();
        $_SESSION['username'] = $username;
        flash_set('Compte créé et connecté.', 'success');
        header('Location: p.php'); exit;
    }

    // LOGIN
    if (isset($_POST['do_login'])) {
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        if (!$email || !$password) {
            flash_set('Tous les champs obligatoires.', 'error');
            header('Location: p.php?page=login'); exit;
        }
        $stmt = $pdo->prepare("SELECT id, username, password FROM users WHERE email = ? LIMIT 1");
        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($user && password_verify($password, $user['password'])) {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            flash_set('Bienvenue, ' . htmlspecialchars($user['username']) . ' !', 'success');
            header('Location: p.php'); exit;
        } else {
            flash_set('Email ou mot de passe incorrect.', 'error');
            header('Location: p.php?page=login'); exit;
        }
    }

    // ADD / EDIT CONTACT
    if (isset($_POST['save_contact'])) {
        require_login();
        $id = intval($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $dob = $_POST['dob'] ?? null;
        if ($dob === '') $dob = null;

        if ($id) {
            $stmt = $pdo->prepare("UPDATE contacts SET name=?, email=?, phone=?, address=?, dob=? WHERE id=?");
            $stmt->execute([$name,$email,$phone,$address,$dob,$id]);
            flash_set('Patient modifié.', 'success');
            header('Location: p.php'); exit;
        } else {
            $stmt = $pdo->prepare("INSERT INTO contacts (name,email,phone,address,dob) VALUES (?,?,?,?,?)");
            $stmt->execute([$name,$email,$phone,$address,$dob]);
            flash_set('Patient ajouté.', 'success');
            header('Location: p.php'); exit;
        }
    }

    // DELETE CONTACT
    if (isset($_POST['delete_contact'])) {
        require_login();
        $id = intval($_POST['id'] ?? 0);
        if ($id) {
            $stmt = $pdo->prepare("DELETE FROM contacts WHERE id=?");
            $stmt->execute([$id]);
            flash_set('Patient supprimé.', 'success');
        }
        header('Location: p.php'); exit;
    }

    // ADD HISTORIQUE EVENT
    if (isset($_POST['save_event'])) {
        require_login();
        $contact_id = intval($_POST['contact_id'] ?? 0);
        $titre = trim($_POST['titre'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $date_event = $_POST['date_event'] ?? null;
        if (!$contact_id || !$titre || !$date_event) {
            flash_set('Veuillez remplir titre et date.', 'error');
            header('Location: p.php?action=history&id=' . $contact_id); exit;
        }
        $stmt = $pdo->prepare("INSERT INTO historique (contact_id,titre,description,date_event) VALUES (?,?,?,?)");
        $stmt->execute([$contact_id,$titre,$description,$date_event]);
        flash_set('Événement ajouté.', 'success');
        header('Location: p.php?action=history&id=' . $contact_id); exit;
    }

} // end POST handling

// LOGOUT
if (isset($_GET['logout'])) {
    session_unset();
    session_destroy();
    header('Location: p.php?page=login'); exit;
}

// ---------------- GET DATA FOR PAGES ----------------
// fetch all contacts
$contacts = [];
try {
    $contacts = $pdo->query("SELECT * FROM contacts ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e){ $contacts = []; }

// single contact for edit/view
$contact = ['id'=>'','name'=>'','email'=>'','phone'=>'','address'=>'','dob'=>''];
if (isset($_GET['id']) && intval($_GET['id'])) {
    $cid = intval($_GET['id']);
    $stmt = $pdo->prepare("SELECT * FROM contacts WHERE id=? LIMIT 1");
    $stmt->execute([$cid]);
    $cd = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($cd) $contact = $cd;
}

// historique events for a patient
$events = [];
if ($action === 'history' && isset($_GET['id']) && intval($_GET['id'])) {
    $cid = intval($_GET['id']);
    $stmt = $pdo->prepare("SELECT * FROM historique WHERE contact_id=? ORDER BY date_event DESC");
    $stmt->execute([$cid]);
    $events = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// flash
$flash = flash_get();

// ---------------- HTML OUTPUT ----------------
?>
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Gestionnaire Médical - Dossier Patients</title>
<style>
    /* ====== Medical theme styles ====== */
    :root{
        --bg1: #f4fbff;
        --primary: #0ea5a4; /* teal */
        --accent: #115e59;  /* dark teal */
        --card: #ffffff;
        --muted: #6b7280;
        --danger: #ef4444;
    }
    *{box-sizing:border-box}
    body{
        margin:0;
        font-family: Inter, system-ui, Arial, sans-serif;
        background: linear-gradient(180deg,#e6f7fb 0%, #f9ffff 100%);
        color:#0f172a;
        padding:20px;
    }
    .app {
        max-width:1150px;
        margin:0 auto;
        background: linear-gradient(180deg, rgba(255,255,255,0.9), rgba(255,255,255,0.96));
        border-radius:14px;
        box-shadow: 0 10px 30px rgba(2,6,23,0.06);
        overflow:hidden;
    }
    header.app-header{
        display:flex;
        align-items:center;
        justify-content:space-between;
        padding:22px 28px;
        background: linear-gradient(90deg, var(--primary), #06b6d4);
        color:white;
    }
    .brand{
        display:flex; align-items:center; gap:16px;
    }
    .logo{
        width:64px; height:64px; border-radius:12px;
        background:rgba(255,255,255,0.14);
        display:flex; align-items:center; justify-content:center;
        font-weight:800; font-size:24px; box-shadow:0 8px 20px rgba(2,6,23,0.08);
    }
    .brand h1{margin:0; font-size:20px}
    .brand p{margin:0; opacity:.92; font-size:13px}
    nav.actions{display:flex; gap:12px; align-items:center}
    .btn{
        background:rgba(255,255,255,0.12);
        border:1px solid rgba(255,255,255,0.08);
        color:white; padding:10px 14px; border-radius:10px; text-decoration:none; font-weight:600;
    }
    .btn.logout{background:white;color:var(--accent)}
    main.container{display:flex;gap:20px;padding:28px}
    aside.sidebar{width:260px;padding:18px}
    .card{background:var(--card);padding:16px;border-radius:12px;box-shadow:0 6px 18px rgba(2,6,23,0.04)}
    .sidebar .menu a{display:block;padding:10px;border-radius:8px;color:var(--accent);text-decoration:none;margin-bottom:8px;font-weight:700}
    .sidebar .menu a.active{background:linear-gradient(90deg,#ecfeff,#e6f7fb);border-left:4px solid var(--primary)}
    section.content{flex:1;padding:8px}
    h2{margin:0 0 12px 0;color:var(--accent)}
    .toolbar{display:flex;justify-content:space-between;align-items:center;margin-bottom:16px}
    .btn-primary{background:linear-gradient(90deg,var(--primary),#06b6d4);color:white;border:none;padding:10px 14px;border-radius:10px;}
    .grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:16px}
    .patient-card{padding:14px;border-radius:12px;border-left:6px solid #06b6d4}
    .patient-card h3{margin:0 0 6px 0}
    .muted{color:var(--muted);font-size:14px}
    form .row{display:flex; gap:12px}
    form .col{flex:1}
    input.input, textarea.input, select.input{
        width:100%; padding:10px; border-radius:8px; border:1px solid #e6eef2; font-size:14px;
    }
    .small{font-size:13px;color:var(--muted)}
    .message{padding:10px;border-radius:8px;margin-bottom:12px}
    .message.success{background:#ecfdf5;color:#065f46}
    .message.error{background:#fff1f2;color:#9f1239}
    .actions a, .actions form{display:inline-block}
    .tiny{font-size:13px;padding:6px 10px;border-radius:8px;border:none}
    @media(max-width:900px){ main.container{flex-direction:column} aside.sidebar{width:100%} .grid{grid-template-columns:1fr} }
</style>
</head>
<body>
<div class="app">
    <header class="app-header">
        <div class="brand">
            <div class="logo">MD</div>
            <div>
                <h1>Clinique Lumière</h1>
                <p>Gestion des dossiers patients • Historique médical</p>
            </div>
        </div>

        <nav class="actions">
            <?php if (is_logged()): ?>
                <div style="color:white;font-weight:700;"><?php echo htmlspecialchars($_SESSION['username']); ?></div>
                <a href="p.php?logout=1" class="btn logout">Se déconnecter</a>
            <?php else: ?>
                <a href="p.php?page=login" class="btn">Connexion</a>
                <a href="p.php?page=register" class="btn">S'inscrire</a>
            <?php endif; ?>
        </nav>
    </header>

    <main class="container">
        <aside class="sidebar">
            <div class="card">
                <h3>Menu</h3>
                <div class="menu" style="margin-top:12px">
                    <a href="p.php" class="<?php echo ($page=='home'?'active':''); ?>">Liste des patients</a>
                    <a href="p.php?page=add" class="<?php echo ($page=='add'?'active':''); ?>">Ajouter patient</a>
                    <a href="p.php?page=register" class="<?php echo ($page=='register'?'active':''); ?>">Créer utilisateur</a>
                    <a href="p.php?page=login" class="<?php echo ($page=='login'?'active':''); ?>">Connexion</a>
                </div>
                <hr style="margin:12px 0">
                <div class="small">Clinique Lumière • Gestion simplifiée</div>
            </div>
        </aside>

        <section class="content">
            <?php if ($flash): ?>
                <div class="message <?php echo $flash['type']==='error' ? 'error' : 'success'; ?>">
                    <?php echo htmlspecialchars($flash['msg']); ?>
                </div>
            <?php endif; ?>

            <!-- ---------- AUTH PAGES ---------- -->
            <?php if (!$isLogged = is_logged()): ?>
                <?php if ($page === 'register'): ?>
                    <div class="card">
                        <h2>Créer un compte - Secrétaire / Clinique</h2>
                        <p class="small">Accès sécurisé pour gérer les dossiers patients.</p>
                        <form method="POST" style="margin-top:12px">
                            <div style="display:flex;gap:10px">
                                <div style="flex:1">
                                    <label class="small">Nom complet</label>
                                    <input class="input" name="username" required>
                                </div>
                            </div>
                            <div style="margin-top:8px">
                                <label class="small">Email</label>
                                <input class="input" type="email" name="email" required>
                            </div>
                            <div style="display:flex;gap:10px;margin-top:8px">
                                <div class="col">
                                    <label class="small">Mot de passe</label>
                                    <input class="input" type="password" name="password" required>
                                </div>
                                <div class="col">
                                    <label class="small">Confirmer</label>
                                    <input class="input" type="password" name="password2" required>
                                </div>
                            </div>
                            <div style="margin-top:12px; text-align:right">
                                <button class="btn-primary" name="do_register">Créer</button>
                            </div>
                        </form>
                    </div>

                <?php else: // login page ?>
                    <div class="card" style="max-width:520px">
                        <h2>Connexion</h2>
                        <p class="small">Accédez à l'espace de gestion des patients</p>
                        <form method="POST" style="margin-top:12px">
                            <label class="small">Email</label>
                            <input class="input" type="email" name="email" required>
                            <div style="margin-top:8px">
                                <label class="small">Mot de passe</label>
                                <input class="input" type="password" name="password" required>
                            </div>
                            <div style="margin-top:12px; display:flex;justify-content:space-between;align-items:center">
                                <a href="p.php?page=register" class="small">Créer un compte</a>
                                <button class="btn-primary" name="do_login">Se connecter</button>
                            </div>
                        </form>
                    </div>
                <?php endif; ?>

            <?php else: // ---------- LOGGED IN PAGES ---------- ?>

                <?php if ($page === 'add' || ($page === 'edit' && !empty($contact['id']))): 
                    // add or edit contact form
                    $isEdit = ($page === 'edit' && !empty($contact['id']));
                    ?>
                    <div class="card">
                        <h2><?php echo $isEdit ? 'Modifier patient' : 'Ajouter patient'; ?></h2>
                        <form method="POST" style="margin-top:12px">
                            <input type="hidden" name="id" value="<?php echo htmlspecialchars($contact['id']); ?>">
                            <div class="row">
                                <div class="col">
                                    <label class="small">Nom complet</label>
                                    <input class="input" name="name" required value="<?php echo htmlspecialchars($contact['name']); ?>">
                                </div>
                                <div class="col">
                                    <label class="small">Date de naissance</label>
                                    <input class="input" type="date" name="dob" value="<?php echo htmlspecialchars($contact['dob']); ?>">
                                </div>
                            </div>

                            <div style="margin-top:8px">
                                <label class="small">Email</label>
                                <input class="input" type="email" name="email" value="<?php echo htmlspecialchars($contact['email']); ?>">
                            </div>

                            <div style="display:flex;gap:10px;margin-top:8px">
                                <div class="col">
                                    <label class="small">Téléphone</label>
                                    <input class="input" name="phone" value="<?php echo htmlspecialchars($contact['phone']); ?>">
                                </div>
                                <div class="col">
                                    <label class="small">Adresse</label>
                                    <input class="input" name="address" value="<?php echo htmlspecialchars($contact['address']); ?>">
                                </div>
                            </div>

                            <div style="margin-top:12px;text-align:right">
                                <button class="btn-primary" name="save_contact"><?php echo $isEdit ? 'Enregistrer' : 'Ajouter'; ?></button>
                            </div>
                        </form>
                    </div>

                <?php elseif ($action === 'history' && isset($_GET['id'])): 
                    // show history for patient
                    $pid = intval($_GET['id']);
                    // fetch patient name (safety)
                    $stmt = $pdo->prepare("SELECT name FROM contacts WHERE id=? LIMIT 1");
                    $stmt->execute([$pid]);
                    $pname = $stmt->fetchColumn();
                    ?>
                    <div class="card">
                        <h2>Historique clinique - <?php echo htmlspecialchars($pname); ?></h2>
                        <div class="toolbar">
                            <div class="small">Patient: <?php echo htmlspecialchars($pname); ?></div>
                            <div>
                                <a href="p.php" class="tiny">← Retour à la liste</a>
                            </div>
                        </div>

                        <div style="margin-top:8px;">
                            <h3 style="margin-top:0">Ajouter un événement</h3>
                            <form method="POST">
                                <input type="hidden" name="contact_id" value="<?php echo $pid; ?>">
                                <div style="display:flex;gap:8px">
                                    <input class="input" name="titre" placeholder="Titre (ex: Consultation ORL)" required>
                                    <input class="input" type="date" name="date_event" required>
                                </div>
                                <div style="margin-top:8px">
                                    <textarea class="input" name="description" placeholder="Notes, ordonnance, résultats..." rows="4"></textarea>
                                </div>
                                <div style="margin-top:8px;text-align:right">
                                    <button class="btn-primary" name="save_event">Ajouter événement</button>
                                </div>
                            </form>
                        </div>

                        <hr style="margin:14px 0">
                        <h3>Evénements précédents</h3>
                        <?php if (empty($events)): ?>
                            <div class="small">Aucun événement enregistré.</div>
                        <?php else: ?>
                            <div style="margin-top:10px" class="grid">
                                <?php foreach($events as $e): ?>
                                    <div class="card patient-card">
                                        <h3><?php echo htmlspecialchars($e['titre']); ?></h3>
                                        <div class="small">Date: <?php echo htmlspecialchars($e['date_event']); ?></div>
                                        <div style="margin-top:8px"><?php echo nl2br(htmlspecialchars($e['description'])); ?></div>
                                        <div style="margin-top:10px;font-size:12px;color:#94a3b8">Ajouté le <?php echo substr($e['created_at'],0,10); ?></div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                <?php else: 
                    // default: list patients
                    ?>
                    <div style="display:flex;gap:18px;align-items:center;margin-bottom:12px">
                        <h2 style="margin:0">Liste des patients (<?php echo count($contacts); ?>)</h2>
                        <div style="margin-left:auto">
                            <a class="btn-primary" href="p.php?page=add">+ Nouveau patient</a>
                        </div>
                    </div>

                    <?php if (empty($contacts)): ?>
                        <div class="card">
                            <h3>Aucun patient</h3>
                            <p class="small">Ajoutez un nouveau patient pour commencer le suivi.</p>
                            <a href="p.php?page=add" class="btn-primary">Ajouter patient</a>
                        </div>
                    <?php else: ?>
                        <div class="grid">
                            <?php foreach ($contacts as $c): ?>
                                <div class="card patient-card">
                                    <h3><?php echo htmlspecialchars($c['name']); ?></h3>
                                    <div class="small">📅 Né: <?php echo $c['dob'] ? htmlspecialchars($c['dob']) : 'N/R'; ?></div>
                                    <div style="margin-top:8px" class="muted">
                                        📧 <?php echo htmlspecialchars($c['email'] ?: 'Non renseigné'); ?><br>
                                        📞 <?php echo htmlspecialchars($c['phone'] ?: 'Non renseigné'); ?><br>
                                        📍 <?php echo htmlspecialchars($c['address'] ?: 'Non renseignée'); ?>
                                    </div>

                                    <div style="margin-top:12px">
                                        <a href="p.php?page=edit&id=<?php echo $c['id']; ?>" class="tiny" style="background:#f1f5f9;padding:8px 10px;border-radius:8px;margin-right:6px">Modifier</a>

                                        <form method="POST" style="display:inline" onsubmit="return confirm('Supprimer patient ?');">
                                            <input type="hidden" name="id" value="<?php echo $c['id']; ?>">
                                            <button type="submit" name="delete_contact" style="background:#fee2e2;border:none;color:#b91c1c;padding:8px 10px;border-radius:8px">Supprimer</button>
                                        </form>

                                        <a href="p.php?action=history&id=<?php echo $c['id']; ?>" class="tiny" style="margin-left:8px;background:#ecfeff">Historique</a>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>

            <?php endif; // end logged logic ?>

        </section>
    </main>
</div>

</body>
</html>

<?php
// flush output buffer to allow headers earlier work reliably
ob_end_flush();
