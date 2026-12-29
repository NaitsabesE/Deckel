<?php
// Einmalige Einrichtung: legt Tabellen an, füllt die Artikelliste und erstellt den ersten Admin.
// Funktioniert nur, solange noch kein Mitglied existiert. Danach gern löschen.
declare(strict_types=1);
date_default_timezone_set('Europe/Berlin');

// ---------- Schritt 1: Datenbank + config.php anlegen ----------
if (!is_file(__DIR__ . '/config.php')) {
    $fehler = ''; $configText = '';
    $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $host = trim($_POST['host'] ?? 'db');
        $port = (int)($_POST['port'] ?? 3306);
        $admin = trim($_POST['admin'] ?? 'root');
        $adminPass = (string)($_POST['admin_pass'] ?? '');
        $dbName = 'strichliste'; $dbUser = 'strichliste'; $dbPass = bin2hex(random_bytes(12));
        try {
            $pdo = new PDO("mysql:host=$host;port=$port;charset=utf8mb4", $admin, $adminPass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $pdo->exec("CREATE DATABASE IF NOT EXISTS `$dbName` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $pdo->exec("CREATE USER IF NOT EXISTS '$dbUser'@'%' IDENTIFIED BY " . $pdo->quote($dbPass));
            $pdo->exec("ALTER USER '$dbUser'@'%' IDENTIFIED BY " . $pdo->quote($dbPass));
            $pdo->exec("GRANT ALL PRIVILEGES ON `$dbName`.* TO '$dbUser'@'%'");
            $pdo->exec('FLUSH PRIVILEGES');
            $cfg = require __DIR__ . '/config.sample.php';
            $cfg = array_merge($cfg, [
                'db_host' => $host, 'db_port' => $port, 'db_name' => $dbName, 'db_user' => $dbUser, 'db_pass' => $dbPass,
                'vereinsname' => trim($_POST['vereinsname'] ?? '') ?: 'Tennisverein',
                'vereinscode' => trim($_POST['vereinscode'] ?? ''),
            ]);
            $configText = "<?php\n// Deckel – Konfiguration (erstellt " . date('d.m.Y H:i') . ")\n// Weitere Optionen: siehe config.sample.php\nreturn " . var_export($cfg, true) . ";\n";
            if (@file_put_contents(__DIR__ . '/config.php', $configText) !== false) {
                header('Location: setup.php'); exit;
            }
            $fehler = 'Datenbank angelegt, aber config.php konnte nicht geschrieben werden. Bitte diesen Inhalt als config.php im Ordner der App speichern:';
        } catch (Throwable $ex) {
            $fehler = $ex->getMessage();
        }
    }
    ?><!DOCTYPE html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Deckel – Einrichtung</title><link rel="stylesheet" href="assets/style.css"></head><body>
    <header class="topbar"><div class="brand"><strong>Deckel – Einrichtung</strong></div></header>
    <main class="wrap"><section class="card narrow">
      <h1>Datenbank anlegen</h1>
      <p class="muted">Legt auf dem MariaDB-Server die Datenbank <b>strichliste</b> mit eigenem Benutzer an. Andere Datenbanken bleiben unberührt. Ohne Admin-Zugang (z. B. bei Webhosting) stattdessen <code>config.sample.php</code> als <code>config.php</code> speichern und ausfüllen.</p>
      <?php if ($fehler): ?><div class="flash err"><?= $e($fehler) ?></div><?php endif; ?>
      <?php if ($configText): ?><pre style="white-space:pre-wrap"><?= $e($configText) ?></pre><?php else: ?>
      <form method="post" class="form">
        <label>DB-Host <input name="host" value="<?= $e($_POST['host'] ?? 'db') ?>"></label>
        <label>Port <input name="port" value="<?= $e($_POST['port'] ?? '3306') ?>"></label>
        <label>Admin-Benutzer <input name="admin" value="<?= $e($_POST['admin'] ?? 'root') ?>"></label>
        <label>Admin-Passwort der Datenbank (bei Docker: MARIADB_ROOT_PASSWORD) <input name="admin_pass" type="password"></label>
        <label>Vereinsname <input name="vereinsname" value="<?= $e($_POST['vereinsname'] ?? '') ?>" placeholder="z. B. TC Musterstadt"></label>
        <label>Vereinscode für die Registrierung (leer = keiner) <input name="vereinscode" value="<?= $e($_POST['vereinscode'] ?? strtoupper(bin2hex(random_bytes(3)))) ?>"></label>
        <button class="btn big">Einrichten</button>
      </form><?php endif; ?>
    </section></main></body></html><?php
    exit;
}

// ---------- Schritt 2: Tabellen, Artikel, erster Admin ----------
require __DIR__ . '/inc/bootstrap.php';

$sql = file_get_contents(__DIR__ . '/install.sql');
$sql = preg_replace('/^--.*$/m', '', $sql);
foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) {
    db()->exec($stmt);
}
migrate();

if ((int)q('SELECT COUNT(*) FROM artikel')->fetchColumn() === 0) {
    $artikel = [
        ['Pils 0,3 l',          'Bier',        180],
        ['Pils 0,5 l',          'Bier',        250],
        ['Radler 0,5 l',        'Bier',        250],
        ['Weizen 0,5 l',        'Bier',        280],
        ['Alkoholfreies Bier',  'Bier',        180],
        ['Cola',                'Alkoholfrei', 100],
        ['Limonade',            'Alkoholfrei', 100],
        ['Apfelschorle',        'Alkoholfrei', 100],
        ['Wasser',              'Alkoholfrei',  80],
        ['Kaffee',              'Alkoholfrei', 100],
        ['Weinschorle',         'Wein & Co.',  200],
        ['Sekt (Glas)',         'Wein & Co.',  250],
        ['Kurzer',              'Wein & Co.',  150],
        ['Bratwurst',           'Essen',       150],
        ['Kuchen',              'Essen',       150],
        ['Chips / Snack',       'Essen',       100],
    ];
    foreach ($artikel as $i => [$n, $k, $p]) {
        q('INSERT INTO artikel (name, kategorie, preis_cent, sort) VALUES (?,?,?,?)', [$n, $k, $p, ($i + 1) * 10]);
    }
}

$hatMitglieder = (int)q('SELECT COUNT(*) FROM mitglieder')->fetchColumn() > 0;
$fehler = '';

if (!$hatMitglieder && is_post()) {
    csrf_check();
    $vn = trim($_POST['vorname'] ?? '');
    $nn = trim($_POST['nachname'] ?? '');
    $lg = trim($_POST['login'] ?? '');
    $pw = (string)($_POST['passwort'] ?? '');
    if ($vn === '' || $nn === '' || $lg === '' || mb_strlen($pw) < PW_MIN) {
        $fehler = 'Bitte alles ausfüllen, Passwort mindestens ' . PW_MIN . ' Zeichen.';
    } else {
        q("INSERT INTO mitglieder (vorname, nachname, login, pass_hash, rolle, status, created_at) VALUES (?,?,?,?, 'admin', 'aktiv', ?)",
            [$vn, $nn, $lg, password_hash($pw, PASSWORD_DEFAULT), now()]);
        login_user((int)db()->lastInsertId(), true);
        flash('Einrichtung fertig. Du bist als Admin angemeldet. Bitte setup.php jetzt löschen.');
        redirect('admin-artikel.php');
    }
}

page_header('Einrichtung');
?>
<section class="card narrow">
  <h1>Einrichtung</h1>
  <?php if ($hatMitglieder): ?>
    <p>Die Datenbank ist eingerichtet und es gibt bereits Mitglieder. Diese Seite ist gesperrt – bitte <code>setup.php</code> löschen.</p>
    <p><a class="btn" href="login.php">Zur Anmeldung</a></p>
  <?php else: ?>
    <p class="muted">Tabellen und Artikelliste sind angelegt. Jetzt den ersten Admin anlegen.</p>
    <?php if ($fehler): ?><div class="flash err"><?= h($fehler) ?></div><?php endif; ?>
    <form method="post" class="form">
      <?= csrf_field() ?>
      <label>Vorname <input name="vorname" required value="<?= h($_POST['vorname'] ?? '') ?>"></label>
      <label>Nachname <input name="nachname" required value="<?= h($_POST['nachname'] ?? '') ?>"></label>
      <label>E-Mail / Benutzername <input name="login" required autocomplete="username" value="<?= h($_POST['login'] ?? '') ?>"></label>
      <label>Passwort (min. <?= PW_MIN ?> Zeichen) <input name="passwort" type="password" required minlength="<?= PW_MIN ?>" autocomplete="new-password"></label>
      <button class="btn">Admin anlegen</button>
    </form>
  <?php endif; ?>
</section>
<?php page_footer();
