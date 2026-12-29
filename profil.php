<?php
require __DIR__ . '/inc/bootstrap.php';
$u = require_login();

$fehler = '';
if (is_post() && !ep3_verknuepft($u)) {
    csrf_check();
    $alt = (string)($_POST['alt'] ?? '');
    $neu = (string)($_POST['neu'] ?? '');
    if (!password_verify($alt, $u['pass_hash'])) {
        $fehler = 'Das bisherige Passwort stimmt nicht.';
    } elseif (mb_strlen($neu) < PW_MIN) {
        $fehler = 'Das neue Passwort muss mindestens ' . PW_MIN . ' Zeichen haben.';
    } else {
        q('UPDATE mitglieder SET pass_hash = ? WHERE id = ?', [password_hash($neu, PASSWORD_DEFAULT), $u['id']]);
        q('DELETE FROM login_tokens WHERE mitglied_id = ?', [$u['id']]);   // alle anderen Geräte abmelden
        login_user($u['id'], !empty($_COOKIE[REMEMBER_COOKIE]));
        flash('Passwort geändert. Alle anderen Geräte wurden abgemeldet.');
        redirect('profil.php');
    }
}

$geraete = (int)q('SELECT COUNT(*) FROM login_tokens WHERE mitglied_id = ? AND expires_at > ?', [$u['id'], now()])->fetchColumn();
$rollen = ['mitglied' => 'Mitglied', 'theke' => 'Thekendienst', 'admin' => 'Admin'];

page_header('Profil', '', $u);
?>
<section class="card">
  <h1><?= h(full_name($u)) ?></h1>
  <p class="muted">Anmeldung: <?= h($u['login']) ?> · Rolle: <?= $rollen[$u['rolle']] ?></p>
</section>

<?php if (ep3_verknuepft($u)): ?>
<section class="card">
  <h2>Passwort</h2>
  <p class="muted">Du meldest dich mit deinem Zugang vom <strong>Platzbuchungssystem</strong> an. Dein Passwort änderst du dort<?= ep3_einstellung('url') ? ' – <a href="' . h(ep3_einstellung('url')) . '" target="_blank" rel="noopener">zum Platzbuchungssystem</a>' : '' ?>.</p>
</section>
<?php else: ?>
<section class="card">
  <h2>Passwort ändern</h2>
  <?php if ($fehler): ?><div class="flash err"><?= h($fehler) ?></div><?php endif; ?>
  <form method="post" class="form">
    <?= csrf_field() ?>
    <label>Bisheriges Passwort <input type="password" name="alt" required autocomplete="current-password"></label>
    <label>Neues Passwort <input type="password" name="neu" required minlength="<?= PW_MIN ?>" autocomplete="new-password"></label>
    <button class="btn">Speichern</button>
  </form>
</section>
<?php endif; ?>

<section class="card">
  <h2>Abmelden</h2>
  <p class="muted">Gemerkte Anmeldungen: <?= $geraete ?> Gerät(e).</p>
  <form method="post" action="logout.php" class="row">
    <?= csrf_field() ?>
    <button class="btn light">Abmelden</button>
    <button class="btn light" name="alle" value="1">Auf allen Geräten abmelden</button>
  </form>
</section>

<?php page_footer($u);
