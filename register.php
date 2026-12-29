<?php
require __DIR__ . '/inc/bootstrap.php';

if (!registrierung_offen()) redirect('login.php');
if (current_user()) redirect('index.php');

$code   = (string)cfg('vereinscode', '');
$fehler = '';
$fertig = false;

if (is_post()) {
    csrf_check();
    $vn = trim($_POST['vorname'] ?? '');
    $nn = trim($_POST['nachname'] ?? '');
    $lg = trim($_POST['login'] ?? '');
    $pw = (string)($_POST['passwort'] ?? '');
    if ($vn === '' || $nn === '' || $lg === '') {
        $fehler = 'Bitte Vorname, Nachname und E-Mail/Benutzername angeben.';
    } elseif (mb_strlen($pw) < PW_MIN) {
        $fehler = 'Das Passwort muss mindestens ' . PW_MIN . ' Zeichen haben.';
    } elseif (ip_gesperrt('register')) {
        $fehler = 'Zu viele Versuche von diesem Gerät. Bitte in 15 Minuten erneut versuchen.';
    } elseif ($code !== '' && mb_strtolower(trim($_POST['code'] ?? '')) !== mb_strtolower($code)) {
        ip_fehlversuch('register');
        $fehler = 'Der Vereinscode stimmt nicht. Er hängt am Aushang im Clubheim.';
    } elseif (q('SELECT 1 FROM mitglieder WHERE login = ?', [$lg])->fetchColumn()) {
        $fehler = 'Diese E-Mail / dieser Benutzername ist schon registriert.';
    } else {
        $status = cfg('auto_freischalten', false) ? 'aktiv' : 'offen';
        q("INSERT INTO mitglieder (vorname, nachname, login, pass_hash, rolle, status, created_at) VALUES (?,?,?,?, 'mitglied', ?, ?)",
            [$vn, $nn, $lg, password_hash($pw, PASSWORD_DEFAULT), $status, now()]);
        if ($status === 'aktiv') {
            login_user((int)db()->lastInsertId(), true);
            flash('Willkommen! Dein Konto ist eingerichtet.');
            redirect('index.php');
        }
        $fertig = true;
    }
}

page_header('Registrieren');
?>
<section class="card narrow">
  <h1>Registrieren</h1>
  <?php if (ep3_aktiv()): ?><div class="hinweis">Du hast schon einen Zugang zum <strong>Platzbuchungssystem</strong>? Dann musst du dich nicht registrieren – melde dich einfach mit dieser E-Mail und dem Passwort an.</div><?php endif; ?>
  <?php if ($fertig): ?>
    <div class="flash ok">Danke! Dein Zugang wird vom Vorstand/Thekenwart freigeschaltet. Danach kannst du dich anmelden.</div>
    <p><a class="btn" href="login.php">Zur Anmeldung</a></p>
  <?php else: ?>
    <?php if ($fehler): ?><div class="flash err"><?= h($fehler) ?></div><?php endif; ?>
    <form method="post" class="form">
      <?= csrf_field() ?>
      <label>Vorname <input name="vorname" required autocomplete="given-name" value="<?= h($_POST['vorname'] ?? '') ?>"></label>
      <label>Nachname <input name="nachname" required autocomplete="family-name" value="<?= h($_POST['nachname'] ?? '') ?>"></label>
      <label>E-Mail / Benutzername <input name="login" required autocomplete="username" autocapitalize="none" value="<?= h($_POST['login'] ?? '') ?>"></label>
      <label>Passwort (min. <?= PW_MIN ?> Zeichen) <input name="passwort" type="password" required minlength="<?= PW_MIN ?>" autocomplete="new-password"></label>
      <?php if ($code !== ''): ?>
        <label>Vereinscode (steht am Aushang) <input name="code" required autocapitalize="none" value="<?= h($_POST['code'] ?? ($_GET['code'] ?? '')) ?>"></label>
      <?php endif; ?>
      <button class="btn big">Registrieren</button>
    </form>
    <p class="center muted"><a href="login.php">Zurück zur Anmeldung</a></p>
  <?php endif; ?>
</section>
<?php page_footer();
