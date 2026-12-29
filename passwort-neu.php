<?php
require __DIR__ . '/inc/bootstrap.php';

$token = (string)($_GET['t'] ?? $_POST['t'] ?? '');
$t = ip_gesperrt('token') ? null : reset_token_pruefen($token);
if (!$t && $token !== '') ip_fehlversuch('token');
$fehler = '';

if ($t && is_post()) {
    csrf_check();
    $pw  = (string)($_POST['passwort'] ?? '');
    $pw2 = (string)($_POST['passwort2'] ?? '');
    if (mb_strlen($pw) < PW_MIN) {
        $fehler = 'Das Passwort muss mindestens ' . PW_MIN . ' Zeichen haben.';
    } elseif ($pw !== $pw2) {
        $fehler = 'Die beiden Passwörter stimmen nicht überein.';
    } else {
        $mid = (int)$t['mitglied_id'];
        q('UPDATE mitglieder SET pass_hash = ?, reset_angefragt = NULL WHERE id = ?', [password_hash($pw, PASSWORD_DEFAULT), $mid]);
        q('UPDATE passwort_tokens SET used_at = ? WHERE mitglied_id = ? AND used_at IS NULL', [now(), $mid]);
        q('DELETE FROM login_tokens WHERE mitglied_id = ?', [$mid]);   // alte Anmeldungen überall beenden
        login_entsperren($mid);
        logout_user();
        login_user($mid, true);
        flash('Neues Passwort gespeichert – du bist angemeldet.');
        redirect('index.php');
    }
}

page_header('Neues Passwort');
?>
<section class="card narrow">
  <h1>Neues Passwort</h1>
  <?php if (!$t): ?>
    <div class="flash err">Dieser Link ist ungültig, abgelaufen oder wurde schon benutzt.</div>
    <p class="muted">Fordere einfach einen neuen an.</p>
    <p><a class="btn" href="passwort-vergessen.php">Neuen Link anfordern</a></p>
  <?php else: ?>
    <p class="muted">Hallo <?= h($t['vorname']) ?>, vergib jetzt dein neues Passwort für <strong><?= h($t['login']) ?></strong>.</p>
    <?php if ($fehler): ?><div class="flash err"><?= h($fehler) ?></div><?php endif; ?>
    <form method="post" class="form">
      <?= csrf_field() ?>
      <input type="hidden" name="t" value="<?= h($token) ?>">
      <input type="text" name="username" value="<?= h($t['login']) ?>" autocomplete="username" hidden>
      <label>Neues Passwort (min. <?= PW_MIN ?> Zeichen) <input type="password" name="passwort" required minlength="<?= PW_MIN ?>" autocomplete="new-password"></label>
      <label>Wiederholen <input type="password" name="passwort2" required minlength="<?= PW_MIN ?>" autocomplete="new-password"></label>
      <button class="btn big">Speichern &amp; anmelden</button>
    </form>
  <?php endif; ?>
</section>
<?php page_footer();
