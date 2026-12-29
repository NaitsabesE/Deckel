<?php
require __DIR__ . '/inc/bootstrap.php';
$u = require_admin();

$id = (int)($_GET['id'] ?? 0);
$m = q('SELECT * FROM mitglieder WHERE id = ?', [$id])->fetch();
if (!$m) redirect('admin-mitglieder.php');

$fehler = '';
if (is_post()) {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'speichern') {
        $vn = trim($_POST['vorname'] ?? ''); $nn = trim($_POST['nachname'] ?? ''); $lg = trim($_POST['login'] ?? '');
        $rolle  = in_array($_POST['rolle'] ?? '', ['mitglied', 'theke', 'admin'], true) ? $_POST['rolle'] : $m['rolle'];
        $status = in_array($_POST['status'] ?? '', ['offen', 'aktiv', 'gesperrt'], true) ? $_POST['status'] : $m['status'];
        if ($id === $u['id'] && ($rolle !== 'admin' || $status !== 'aktiv')) {
            $fehler = 'Du kannst dir selbst nicht die Admin-Rechte entziehen oder dich sperren.';
        } elseif ($vn === '' || $nn === '' || $lg === '') {
            $fehler = 'Name und Login dürfen nicht leer sein.';
        } elseif (q('SELECT 1 FROM mitglieder WHERE login = ? AND id <> ?', [$lg, $id])->fetchColumn()) {
            $fehler = 'Login ist schon vergeben.';
        } else {
            q('UPDATE mitglieder SET vorname=?, nachname=?, login=?, rolle=?, status=? WHERE id=?', [$vn, $nn, $lg, $rolle, $status, $id]);
            if ($status !== 'aktiv') q('DELETE FROM login_tokens WHERE mitglied_id = ?', [$id]);
            flash('Gespeichert.');
            redirect("admin-mitglied.php?id=$id");
        }
    }
    if ($action === 'passwort') {
        $pw = (string)($_POST['passwort'] ?? '');
        if (mb_strlen($pw) < PW_MIN) {
            $fehler = 'Passwort min. ' . PW_MIN . ' Zeichen.';
        } else {
            q('UPDATE mitglieder SET pass_hash = ?, reset_angefragt = NULL WHERE id = ?', [password_hash($pw, PASSWORD_DEFAULT), $id]);
            q('DELETE FROM login_tokens WHERE mitglied_id = ?', [$id]);
            q('UPDATE passwort_tokens SET used_at = ? WHERE mitglied_id = ? AND used_at IS NULL', [now(), $id]);
            login_entsperren($id);
            flash('Neues Passwort gesetzt – alle Geräte wurden abgemeldet.');
            redirect("admin-mitglied.php?id=$id");
        }
    }
    if ($action === 'ep3_loesen') {
        q('UPDATE mitglieder SET ep3_uid = NULL, ep3_lock_sig = NULL WHERE id = ?', [$id]);
        flash('Verknüpfung gelöst. Bitte einen Reset-Link erstellen, damit das Mitglied ein eigenes Passwort vergibt.');
        redirect("admin-mitglied.php?id=$id#reset");
    }
    if ($action === 'ep3_verknuepfen' && ep3_aktiv() && !$m['ep3_uid']) {
        $ep = ep3_benutzer_per_uid((int)($_POST['uid'] ?? 0));
        if ($ep && mb_strtolower((string)$ep['email']) === mb_strtolower($m['login']) && !q('SELECT 1 FROM mitglieder WHERE ep3_uid = ?', [$ep['uid']])->fetchColumn()) {
            q('UPDATE mitglieder SET ep3_uid = ? WHERE id = ?', [$ep['uid'], $id]);
            q('DELETE FROM login_tokens WHERE mitglied_id = ?', [$id]);
            flash('Verknüpft. Ab jetzt gilt das Passwort aus dem Platzbuchungssystem.');
        } else flash('Verknüpfen nicht möglich.', 'err');
        redirect("admin-mitglied.php?id=$id#reset");
    }
    if ($action === 'entsperren') {
        login_entsperren($id);
        flash('Zugang entsperrt – das bisherige Passwort gilt wieder.');
        redirect("admin-mitglied.php?id=$id#reset");
    }
    if ($action === 'reset_link') {
        if ($m['status'] !== 'aktiv') {
            $fehler = 'Das Mitglied ist nicht aktiv – erst freischalten.';
        } else {
            $_SESSION['reset_link'] = ['id' => $id, 'url' => reset_link_erstellen($id, $u['id'])];
            redirect("admin-mitglied.php?id=$id#reset");
        }
    }
    if ($action === 'zahlung') {
        $betrag = parse_euro((string)($_POST['betrag'] ?? ''));
        $datum  = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['datum'] ?? '') ? $_POST['datum'] : date('Y-m-d');
        if (!$betrag) {
            $fehler = 'Bitte einen Betrag eingeben, z. B. 25,00.';
        } else {
            q('INSERT INTO zahlungen (mitglied_id, betrag_cent, datum, notiz, erfasst_von, created_at) VALUES (?,?,?,?,?,?)',
                [$id, $betrag, $datum, mb_substr(trim($_POST['notiz'] ?? ''), 0, 200), $u['id'], now()]);
            flash('Zahlung über ' . euro($betrag) . ' erfasst.');
            redirect("admin-mitglied.php?id=$id");
        }
    }
    if ($action === 'zahlung_loeschen') {
        q('DELETE FROM zahlungen WHERE id = ? AND mitglied_id = ? AND abrechnung_id IS NULL', [(int)$_POST['zid'], $id]);
        flash('Zahlung gelöscht.');
        redirect("admin-mitglied.php?id=$id");
    }
}

$saldo = saldo($id);
$zahlungen = q('SELECT z.*, e.vorname AS e_vn FROM zahlungen z JOIN mitglieder e ON e.id = z.erfasst_von WHERE z.mitglied_id = ? ORDER BY z.datum DESC, z.id DESC LIMIT 50', [$id])->fetchAll();
$helfer = q('SELECT m.vorname, m.nachname FROM freigaben f JOIN mitglieder m ON m.id = f.helfer_id WHERE f.konto_id = ?', [$id])->fetchAll();

page_header(full_name($m), 'admin-mitglieder.php', $u, true);
?>
<?php if ($fehler): ?><div class="flash err"><?= h($fehler) ?></div><?php endif; ?>
<section class="card">
  <div class="row between">
    <div>
      <h1><?= h(full_name($m)) ?></h1>
      <p class="muted small">Registriert <?= dt($m['created_at'], 'd.m.Y') ?><?= $m['last_login'] ? ' · zuletzt angemeldet ' . dt($m['last_login']) : '' ?></p>
      <?php if ($helfer): ?><p class="small">Darf für ihn/sie buchen: <?= h(implode(', ', array_map('full_name', $helfer))) ?></p><?php endif; ?>
    </div>
    <div class="right">
      <div class="saldo big <?= $saldo < 0 ? 'neg' : 'pos' ?>"><?= euro($saldo) ?></div>
      <a class="btn light small" href="konto.php?id=<?= $id ?>">Kontoauszug</a>
    </div>
  </div>
</section>

<section class="card">
  <h2>Vorauszahlung / Ausgleich erfassen</h2>
  <p class="muted small">Gilt für den laufenden, noch nicht abgerechneten Zeitraum. Bezahlte Abrechnungen hakst du unter Verwaltung → Abrechnen ab.</p>
  <form method="post" class="form">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="zahlung">
    <label>Betrag in € <input name="betrag" inputmode="decimal" placeholder="z. B. 25,00" value="<?= $saldo < 0 ? number_format(-$saldo / 100, 2, ',', '') : '' ?>"></label>
    <label>Datum <input type="date" name="datum" value="<?= date('Y-m-d') ?>"></label>
    <label>Notiz <input name="notiz" placeholder="bar / Überweisung / Lastschrift …"></label>
    <button class="btn">Zahlung buchen</button>
  </form>
  <?php if ($zahlungen): ?>
    <table class="tbl">
      <?php foreach ($zahlungen as $z): ?>
        <tr>
          <td class="nowrap"><?= dt($z['datum'], 'd.m.Y') ?></td>
          <td><?= h($z['notiz']) ?> <small class="muted">(<?= h($z['e_vn']) ?>)</small></td>
          <td class="r nowrap"><?= euro((int)$z['betrag_cent']) ?></td>
          <td><?php if ($z['abrechnung_id']): ?><small class="muted">Abr. #<?= (int)$z['abrechnung_id'] ?></small><?php else: ?><form method="post" class="inline" onsubmit="return confirm('Zahlung löschen?')"><?= csrf_field() ?><input type="hidden" name="action" value="zahlung_loeschen"><input type="hidden" name="zid" value="<?= (int)$z['id'] ?>"><button class="btn small light">×</button></form><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
    </table>
  <?php endif; ?>
</section>

<section class="card">
  <h2>Stammdaten</h2>
  <form method="post" class="form">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="speichern">
    <label>Vorname <input name="vorname" required value="<?= h($m['vorname']) ?>"></label>
    <label>Nachname <input name="nachname" required value="<?= h($m['nachname']) ?>"></label>
    <label>E-Mail / Benutzername <input name="login" required value="<?= h($m['login']) ?>"></label>
    <label>Rolle
      <select name="rolle">
        <?php foreach (['mitglied' => 'Mitglied', 'theke' => 'Thekendienst (darf auf alle Konten buchen)', 'admin' => 'Admin'] as $k => $v): ?>
          <option value="<?= $k ?>" <?= $m['rolle'] === $k ? 'selected' : '' ?>><?= $v ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>Status
      <select name="status">
        <?php foreach (['aktiv' => 'aktiv', 'offen' => 'noch nicht freigeschaltet', 'gesperrt' => 'gesperrt'] as $k => $v): ?>
          <option value="<?= $k ?>" <?= $m['status'] === $k ? 'selected' : '' ?>><?= $v ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <button class="btn">Speichern</button>
  </form>
</section>

<section class="card" id="reset">
  <h2>Passwort zurücksetzen</h2>
  <?php
  $link = (($_SESSION['reset_link']['id'] ?? 0) === $id) ? $_SESSION['reset_link']['url'] : null;
  unset($_SESSION['reset_link']);
  $offenerLink = q('SELECT expires_at FROM passwort_tokens WHERE mitglied_id = ? AND used_at IS NULL AND expires_at > ? ORDER BY id DESC LIMIT 1', [$id, now()])->fetchColumn();
  ?>
  <?php if ($m['login_gesperrt']): ?>
    <div class="flash err">Anmeldung gesperrt seit <?= dt($m['login_gesperrt']) ?> (<?= (int)$m['fehlversuche'] ?> Fehlversuche). Entsperrt wird mit einem neuen Passwort.</div>
    <form method="post" class="inline" onsubmit="return confirm('Ohne neues Passwort entsperren? Nur wenn du sicher bist, dass es das Mitglied selbst war.')"><?= csrf_field() ?><input type="hidden" name="action" value="entsperren"><button class="btn small light">Trotzdem ohne neues Passwort entsperren</button></form>
  <?php elseif ($m['fehlversuche'] > 0): ?>
    <p class="muted small"><?= (int)$m['fehlversuche'] ?> Fehlversuch(e) seit der letzten erfolgreichen Anmeldung.</p>
  <?php endif; ?>
  <?php if ($m['reset_angefragt'] && !$m['login_gesperrt']): ?><p class="hinweis">Hat am <?= dt($m['reset_angefragt']) ?> „Passwort vergessen“ angefragt.</p><?php endif; ?>
  <?php
  $epKandidat = null;
  if (ep3_aktiv() && !$m['ep3_uid'] && $m['rolle'] !== 'mitglied') { try { $epKandidat = ep3_benutzer_per_email($m['login']); } catch (Throwable $e) {} }
  if ($epKandidat && !q('SELECT 1 FROM mitglieder WHERE ep3_uid = ?', [$epKandidat['uid']])->fetchColumn()): ?>
    <form method="post" class="hinweis" style="margin-bottom:12px" onsubmit="return confirm('Gehört der Zugang im Buchungssystem wirklich dieser Person? Sie bekommt damit die Rechte dieses Kontos.')">
      <?= csrf_field() ?><input type="hidden" name="action" value="ep3_verknuepfen"><input type="hidden" name="uid" value="<?= (int)$epKandidat['uid'] ?>">
      Im Platzbuchungssystem gibt es <strong><?= h(full_name($epKandidat)) ?></strong> (#<?= (int)$epKandidat['uid'] ?>) mit derselben E-Mail. Konten mit Theken- oder Admin-Rechten werden aus Sicherheitsgründen nicht automatisch verknüpft.<br>
      <button class="btn small light" style="margin-top:8px">Verknüpfen</button>
    </form>
  <?php endif; ?>
  <?php if (ep3_verknuepft($m)): ?>
    <p class="hinweis">Dieses Mitglied meldet sich mit dem Zugang vom <strong>Platzbuchungssystem</strong> an (ep3-Benutzer #<?= (int)$m['ep3_uid'] ?>). Das Passwort wird dort geändert bzw. zurückgesetzt – eine Sperre hier hebt sich automatisch auf, sobald dort ein neues Passwort gesetzt wurde.</p>
    <form method="post" class="inline" onsubmit="return confirm('Verknüpfung lösen? Danach meldet sich das Mitglied wieder mit einem eigenen Strichlisten-Passwort an.')"><?= csrf_field() ?><input type="hidden" name="action" value="ep3_loesen"><button class="btn small light">Verknüpfung lösen</button></form>
  <?php elseif ($link):
    $text = 'Hallo ' . $m['vorname'] . ', hier kannst du dein Passwort für die ' . cfg('app_titel', 'Deckel') . ' neu setzen (' . (int)cfg('reset_stunden', 48) . ' Std. gültig): ' . $link; ?>
    <div class="reset-link">
      <p><strong>Reset-Link für <?= h($m['vorname']) ?></strong> – nur jetzt sichtbar, gültig <?= (int)cfg('reset_stunden', 48) ?> Stunden, einmal nutzbar:</p>
      <input type="text" readonly value="<?= h($link) ?>" id="reset-url" onclick="this.select()">
      <div class="row">
        <button type="button" class="btn small" data-copy="reset-url">Kopieren</button>
        <a class="btn small" href="https://wa.me/?text=<?= rawurlencode($text) ?>" target="_blank" rel="noopener">Per WhatsApp senden</a>
        <a class="btn small light" href="mailto:<?= str_contains($m['login'], '@') ? h($m['login']) : '' ?>?subject=<?= rawurlencode('Passwort ' . cfg('app_titel', 'Deckel')) ?>&body=<?= rawurlencode($text) ?>">Per E-Mail</a>
      </div>
      <?= qr_svg($link, 'qr klein') ?>
      <p class="muted small">Oder das Mitglied scannt den QR-Code direkt von deinem Handy.</p>
    </div>
  <?php else: ?>
    <p class="muted">Erzeugt einen Link, mit dem das Mitglied selbst ein neues Passwort vergibt.<?= $offenerLink ? ' Ein früherer Link (gültig bis ' . dt($offenerLink) . ') wird dabei ungültig.' : '' ?></p>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="reset_link"><button class="btn">Reset-Link erstellen</button></form>
  <?php endif; ?>

  <?php if (!ep3_verknuepft($m)): ?>
  <details style="margin-top:14px">
    <summary>Oder Passwort direkt setzen</summary>
    <form method="post" class="form row-form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="passwort">
      <input name="passwort" minlength="<?= PW_MIN ?>" required placeholder="neues Passwort">
      <button class="btn">Setzen</button>
    </form>
  </details>
  <?php endif; ?>
</section>
<?php page_footer($u, 'admin');
