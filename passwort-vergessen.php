<?php
require __DIR__ . '/inc/bootstrap.php';
if (current_user()) redirect('index.php');

$fertig = false;
if (is_post()) {
    csrf_check();
    $login = trim($_POST['login'] ?? '');
    $zuViele = ip_gesperrt('reset');
    ip_fehlversuch('reset');   // jede Anfrage zählt (max. 30 je 15 Min. und IP)
    if ($login !== '' && !$zuViele) {
        // Anfrage vermerken (höchstens alle 10 Minuten neu), ohne zu verraten, ob es den Zugang gibt
        q("UPDATE mitglieder SET reset_angefragt = ? WHERE login = ? AND status = 'aktiv'
           AND (reset_angefragt IS NULL OR reset_angefragt < ?)", [now(), $login, date('Y-m-d H:i:s', time() - 600)]);
    }
    $fertig = true;
}

page_header('Passwort vergessen');
?>
<section class="card narrow">
  <h1>Passwort vergessen</h1>
  <?php if ($fertig): ?>
    <div class="flash ok">Danke! Falls es den Zugang gibt, ist deine Anfrage jetzt beim Vorstand/Thekenwart. Du bekommst einen Link (z. B. per WhatsApp), mit dem du ein neues Passwort setzt.</div>
    <p><a class="btn" href="login.php">Zurück zur Anmeldung</a></p>
  <?php else: ?>
    <?php if (ep3_aktiv()): ?><div class="hinweis">Du meldest dich mit dem Login vom <strong>Platzbuchungssystem</strong> an? Dann setze dein Passwort bitte dort zurück<?= ep3_einstellung('url') ? ': <a href="' . h(ep3_einstellung('url')) . '" target="_blank" rel="noopener">zum Platzbuchungssystem</a>' : '' ?>.</div><?php endif; ?>
    <p class="muted">Gib deine E-Mail bzw. deinen Benutzernamen ein. Der Vorstand/Thekenwart schickt dir dann einen Link, mit dem du selbst ein neues Passwort vergibst.</p>
    <form method="post" class="form">
      <?= csrf_field() ?>
      <label>E-Mail / Benutzername <input name="login" required autocomplete="username" autocapitalize="none"></label>
      <button class="btn big">Neues Passwort anfordern</button>
    </form>
    <p class="center muted"><a href="login.php">Zurück zur Anmeldung</a></p>
  <?php endif; ?>
</section>
<?php page_footer();
