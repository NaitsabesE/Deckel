<?php
require __DIR__ . '/inc/bootstrap.php';
$u = require_admin();

$felder = ['db', 'prefix', 'host', 'port', 'user', 'url'];
$test = null;
$import = null;

if (is_post()) {
    csrf_check();
    $action = $_POST['action'] ?? '';
    if ($action === 'name') {
        $sauber = fn(string $k) => mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($_POST[$k] ?? '')) ?? ''), 0, 60);
        $titel = $sauber('app_titel');
        if ($titel === '') flash('Bitte einen Namen für die App eintragen.', 'err');
        else {
            setting_set('app_titel', $titel);
            setting_set('vereinsname', $sauber('vereinsname'));
            flash('Name gespeichert.');
        }
        redirect('admin-einstellungen.php');
    }
    if ($action === 'farben') {
        $neu = [];
        foreach (FARBEN_STANDARD as $k => $std) $neu[$k] = strtolower(trim((string)($_POST[$k] ?? '')));
        $f = farben_pruefen($neu);
        if ($f) {
            flash($f, 'err');
            if (!array_filter($neu, fn($w) => !farbe_gueltig($w))) $_SESSION['farben_entwurf'] = $neu;
        } else {
            foreach ($neu as $k => $w) setting_set('farbe_' . $k, $w);
            flash('Farben gespeichert – sie gelten ab sofort für alle Mitglieder.');
        }
        redirect('admin-einstellungen.php');
    }
    if ($action === 'speichern' || $action === 'testen') {
        foreach ($felder as $f) setting_set('ep3_' . $f, trim((string)($_POST[$f] ?? '')));
        if (($_POST['pass'] ?? '') !== '') setting_set('ep3_pass', (string)$_POST['pass']);
        if (!empty($_POST['pass_loeschen'])) setting_set('ep3_pass', '');
        setting_set('ep3_auto_aktiv', !empty($_POST['auto_aktiv']) ? '1' : '0');
        setting_set('ep3_nur', !empty($_POST['nur']) ? '1' : '0');
        $an = !empty($_POST['aktiv']);
        if ($an) {
            [$ok, $msg] = ep3_test();
            if (!$ok) { $an = false; flash('Nicht eingeschaltet – ' . $msg, 'err'); }
        }
        setting_set('ep3_aktiv', $an ? '1' : '0');
        if ($action === 'testen') { [$ok, $msg] = ep3_test(); $_SESSION['ep3_test'] = [$ok, $msg]; }
        elseif (!isset($_SESSION['flash'])) flash('Einstellungen gespeichert.');
        redirect('admin-einstellungen.php');
    }
    if ($action === 'importieren' && ep3_aktiv()) {
        try {
            [$neu, $vorhanden, $weg] = ep3_alle_uebernehmen();
            flash("Übernommen: $neu neu angelegt, $vorhanden verknüpft/aktualisiert" . ($weg ? ", $weg übersprungen (ohne/doppelte E-Mail oder nicht verknüpfte Admins/Thekendienst)" : '') . '.');
        } catch (Throwable $e) {
            flash('Übernahme fehlgeschlagen: ' . $e->getMessage(), 'err');
        }
        redirect('admin-einstellungen.php');
    }
}

$test = $_SESSION['ep3_test'] ?? null;
unset($_SESSION['ep3_test']);
$e = fn($k, $d = '') => h(ep3_einstellung($k, $d));
$hatPass = ep3_einstellung('pass') !== '';
$strichDb = cfg('db_name');
$farben = $_SESSION['farben_entwurf'] ?? farben();
unset($_SESSION['farben_entwurf']);

page_header('Einstellungen', 'admin-einstellungen.php', $u, true);
?>
<section class="card">
  <h1>Name</h1>
  <p class="muted">Steht oben in der Kopfzeile, auf der Anmeldeseite und auf dem QR-Aushang.</p>
  <form method="post" class="form">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="name">
    <label>Name der App <input name="app_titel" value="<?= h(cfg('app_titel', 'Deckel')) ?>" required maxlength="60"></label>
    <label>Verein <input name="vereinsname" value="<?= h(cfg('vereinsname', '')) ?>" maxlength="60" placeholder="z. B. TC Musterstadt"></label>
    <button class="btn">Name speichern</button>
  </form>
</section>

<section class="card">
  <h1>Farben</h1>
  <p class="muted">Vorlage antippen oder jede Farbe frei wählen. Hellere und dunklere Töne berechnet die App selbst.</p>
  <form method="post" class="form" id="farben">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="farben">
    <div class="vorlagen" style="margin:0">
      <?php foreach (FARBEN_VORLAGEN as $name => $v): ?>
        <button type="button" class="vorlage" data-farben="<?= h(json_encode($v)) ?>"><i style="background:linear-gradient(90deg,<?= $v['haupt'] ?> 50%,<?= $v['zweit'] ?> 50%)"></i><?= h($name) ?></button>
      <?php endforeach; ?>
    </div>
    <?php foreach (['haupt' => 'Hauptfarbe (Kopf, Knöpfe, Links)', 'zweit' => 'Zweitfarbe (Schrift auf Kopf und Knöpfen)', 'grund' => 'Hintergrund (sehr heller Ton)'] as $k => $label): ?>
      <label><?= $label ?>
        <span class="farbfeld"><input type="color" data-farbe="<?= $k ?>" value="<?= h($farben[$k]) ?>" aria-label="<?= h($label) ?> auswählen"><input name="<?= $k ?>" value="<?= h($farben[$k]) ?>" required pattern="#[0-9a-fA-F]{6}" maxlength="7" autocapitalize="none" spellcheck="false" title="z. B. #0b4ea2"></span>
      </label>
    <?php endforeach; ?>
    <div class="farbprobe" id="farbprobe" aria-hidden="true"><b>Vorschau</b><div><span>Pils 0,3 l</span><em>buchen</em></div></div>
    <p class="hinweis" id="farbwarnung" style="margin:0" hidden></p>
    <button class="btn">Farben speichern</button>
  </form>
</section>

<section class="card">
  <h1>Platzbuchungssystem (ep3-bs)</h1>
  <p class="muted">Ist der Haken gesetzt, melden sich Mitglieder mit <strong>E-Mail und Passwort aus dem Platzbuchungssystem</strong> an. Beim ersten Login wird das Mitglied in der Strichliste angelegt bzw. mit einem vorhandenen (gleiche E-Mail) verknüpft. Das Passwort wird bei jeder Anmeldung direkt im Buchungssystem geprüft – die Strichliste liest dort nur und ändert nichts.</p>
  <?php if ($test): ?><div class="flash <?= $test[0] ? 'ok' : 'err' ?>"><?= h($test[1]) ?></div><?php endif; ?>
  <form method="post" class="form">
    <?= csrf_field() ?>
    <label class="check"><input type="checkbox" name="aktiv" value="1" <?= ep3_aktiv() ? 'checked' : '' ?>><span><strong>Benutzer &amp; Passwörter aus dem Platzbuchungssystem verwenden</strong></span></label>
    <label>Datenbank des Buchungssystems <input name="db" value="<?= $e('db') ?>" placeholder="leer = gleiche Datenbank wie die Strichliste (<?= h($strichDb) ?>)"></label>
    <label>Tabellen-Präfix <input name="prefix" value="<?= $e('prefix', 'bs_') ?>"></label>
    <label>Adresse des Buchungssystems (für „Passwort vergessen“) <input name="url" value="<?= $e('url') ?>" placeholder="https://…/ep3/"></label>
    <label class="check"><input type="checkbox" name="auto_aktiv" value="1" <?= ep3_einstellung('auto_aktiv', '1') === '1' ? 'checked' : '' ?>><span>Neue Mitglieder aus dem Buchungssystem sofort freischalten</span></label>
    <label class="check"><input type="checkbox" name="nur" value="1" <?= ep3_einstellung('nur') === '1' ? 'checked' : '' ?>><span>Eigene Registrierung in der Strichliste abschalten (nur Buchungssystem-Benutzer)</span></label>

    <details <?= ep3_einstellung('user') !== '' ? 'open' : '' ?>>
      <summary>Eigene Datenbank-Zugangsdaten (nur nötig, wenn die Strichliste keine Leserechte auf die Buchungs-Datenbank hat)</summary>
      <p class="muted small">Entweder hier die Zugangsdaten aus der ep3-Datei <code>config/autoload/local.php</code> eintragen – oder einmalig in phpMyAdmin Leserechte vergeben:<br>
        <code>GRANT SELECT ON `<?= $e('db', 'ep3') ?: 'ep3' ?>`.* TO '<?= h(cfg('db_user')) ?>'@'%';</code></p>
      <div class="form">
        <label>Host <input name="host" value="<?= $e('host') ?>" placeholder="db"></label>
        <label>Port <input name="port" value="<?= $e('port') ?>" placeholder="3306"></label>
        <label>Benutzer <input name="user" value="<?= $e('user') ?>" autocomplete="off"></label>
        <label>Passwort <input name="pass" type="password" autocomplete="new-password" placeholder="<?= $hatPass ? '•••••• (gespeichert – leer lassen = unverändert)' : '' ?>"></label>
        <?php if ($hatPass): ?><label class="check"><input type="checkbox" name="pass_loeschen" value="1"><span>gespeichertes Passwort löschen</span></label><?php endif; ?>
      </div>
    </details>

    <div class="row">
      <button class="btn" name="action" value="speichern">Speichern</button>
      <button class="btn light" name="action" value="testen">Speichern &amp; Verbindung testen</button>
    </div>
  </form>
</section>

<?php if (ep3_aktiv()): ?>
<section class="card">
  <h2>Alle Benutzer übernehmen</h2>
  <p class="muted">Legt alle aktiven Benutzer des Buchungssystems sofort in der Strichliste an (bzw. verknüpft vorhandene per E-Mail und gleicht Namen ab). Nicht nötig – das passiert sonst automatisch beim ersten Login. Praktisch, wenn du vorher schon Thekendienst oder Freigaben vergeben willst.</p>
  <form method="post" onsubmit="return confirm('Alle aktiven Benutzer aus dem Buchungssystem übernehmen?')">
    <?= csrf_field() ?><input type="hidden" name="action" value="importieren">
    <button class="btn">Jetzt übernehmen</button>
  </form>
</section>
<?php endif; ?>
<?php page_footer($u, 'admin');
