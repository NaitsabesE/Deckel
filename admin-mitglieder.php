<?php
require __DIR__ . '/inc/bootstrap.php';
$u = require_admin();

$fehler = '';
if (is_post()) {
    csrf_check();
    $action = $_POST['action'] ?? '';
    if ($action === 'freischalten') {
        q("UPDATE mitglieder SET status = 'aktiv' WHERE id = ? AND status = 'offen'", [(int)$_POST['id']]);
        flash('Mitglied freigeschaltet.');
        redirect('admin-mitglieder.php');
    }
    if ($action === 'ablehnen') {
        // Nur offene Registrierungen ohne Buchungen dürfen gelöscht werden
        q("DELETE FROM mitglieder WHERE id = ? AND status = 'offen' AND NOT EXISTS (SELECT 1 FROM buchungen WHERE konto_id = ? OR erfasst_von = ?)",
            [(int)$_POST['id'], (int)$_POST['id'], (int)$_POST['id']]);
        flash('Registrierung gelöscht.');
        redirect('admin-mitglieder.php');
    }
    if ($action === 'neu') {
        $vn = trim($_POST['vorname'] ?? ''); $nn = trim($_POST['nachname'] ?? '');
        $lg = trim($_POST['login'] ?? '');   $pw = (string)($_POST['passwort'] ?? '');
        $rolle = in_array($_POST['rolle'] ?? '', ['mitglied', 'theke', 'admin'], true) ? $_POST['rolle'] : 'mitglied';
        if ($vn === '' || $nn === '' || $lg === '' || mb_strlen($pw) < PW_MIN) {
            $fehler = 'Bitte alle Felder ausfüllen (Passwort min. ' . PW_MIN . ' Zeichen).';
        } elseif (q('SELECT 1 FROM mitglieder WHERE login = ?', [$lg])->fetchColumn()) {
            $fehler = 'Benutzername/E-Mail ist schon vergeben.';
        } else {
            q("INSERT INTO mitglieder (vorname, nachname, login, pass_hash, rolle, status, created_at) VALUES (?,?,?,?,?, 'aktiv', ?)",
                [$vn, $nn, $lg, password_hash($pw, PASSWORD_DEFAULT), $rolle, now()]);
            flash("$vn $nn angelegt. Zugangsdaten: $lg / (vergebenes Passwort)");
            redirect('admin-mitglieder.php');
        }
    }
}

$mitglieder = q("SELECT m.*,
                   COALESCE((SELECT SUM(betrag_cent) FROM zahlungen z WHERE z.mitglied_id = m.id AND z.abrechnung_id IS NULL), 0)
                 - COALESCE((SELECT SUM(menge * preis_cent) FROM buchungen b WHERE b.konto_id = m.id AND b.storniert_at IS NULL AND b.abrechnung_id IS NULL), 0) AS saldo,
                   COALESCE((SELECT SUM(p.betrag_cent) FROM abrechnung_posten p WHERE p.mitglied_id = m.id AND p.bezahlt_am IS NULL), 0) AS unbezahlt
                 FROM mitglieder m ORDER BY m.nachname, m.vorname")->fetchAll();
$offen = array_filter($mitglieder, fn($m) => $m['status'] === 'offen');
$resets = array_filter($mitglieder, fn($m) => $m['reset_angefragt'] !== null && $m['status'] === 'aktiv');
$summeOffen = array_sum(array_map(fn($m) => min(0, (int)$m['saldo']), $mitglieder));
$rollen = ['mitglied' => '', 'theke' => 'Theke', 'admin' => 'Admin'];

page_header('Mitglieder', 'admin-mitglieder.php', $u, true);
?>
<?php if ($offen): ?>
<section class="card hl">
  <h2>Neue Registrierungen (<?= count($offen) ?>)</h2>
  <ul class="buchungsliste">
    <?php foreach ($offen as $m): ?>
      <li>
        <div><strong><?= h(full_name($m)) ?></strong><br><small class="muted"><?= h($m['login']) ?> · <?= dt($m['created_at']) ?></small></div>
        <div class="row">
          <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="freischalten"><input type="hidden" name="id" value="<?= (int)$m['id'] ?>"><button class="btn small">Freischalten</button></form>
          <form method="post" class="inline" onsubmit="return confirm('Registrierung löschen?')"><?= csrf_field() ?><input type="hidden" name="action" value="ablehnen"><input type="hidden" name="id" value="<?= (int)$m['id'] ?>"><button class="btn small light">Löschen</button></form>
        </div>
      </li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>

<?php if ($resets): ?>
<section class="card hl">
  <h2>Passwort zurücksetzen (<?= count($resets) ?>)</h2>
  <ul class="buchungsliste">
    <?php foreach ($resets as $m): ?>
      <li>
        <div><strong><?= h(full_name($m)) ?></strong><?php if ($m['login_gesperrt']): ?> <span class="badge rot">gesperrt nach Fehlversuchen</span><?php endif; ?><br><small class="muted"><?= h($m['login']) ?> · angefragt <?= dt($m['reset_angefragt']) ?></small></div>
        <form method="post" action="admin-mitglied.php?id=<?= (int)$m['id'] ?>" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="reset_link"><button class="btn small">Reset-Link erstellen</button></form>
      </li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>

<section class="card">
  <div class="row between">
    <h1>Mitglieder (<?= count($mitglieder) ?>)</h1>
    <div class="right"><div class="muted small">Laufend offen · aus Abrechnungen unbezahlt</div><strong class="neg"><?= euro($summeOffen) ?> · <?= euro(-array_sum(array_map(fn($m) => (int)$m['unbezahlt'], $mitglieder))) ?></strong></div>
  </div>
  <input type="search" class="filter" data-target="mitglieder-tbl" placeholder="Suchen …">
  <div class="scroll">
  <table class="tbl" id="mitglieder-tbl">
    <thead><tr><th>Name</th><th>Login</th><th></th><th class="r">Laufend</th><th class="r">Aus Abr. offen</th></tr></thead>
    <tbody>
    <?php foreach ($mitglieder as $m): if ($m['status'] === 'offen') continue; ?>
      <tr class="<?= $m['status'] === 'gesperrt' ? 'storniert' : '' ?>">
        <td><a href="admin-mitglied.php?id=<?= (int)$m['id'] ?>"><?= h($m['nachname'] . ', ' . $m['vorname']) ?></a></td>
        <td class="small muted"><?= h($m['login']) ?></td>
        <td><?php if ($rollen[$m['rolle']]): ?><span class="badge"><?= $rollen[$m['rolle']] ?></span><?php endif; ?>
            <?php if ($m['status'] === 'gesperrt'): ?><span class="badge grau">gesperrt</span><?php endif; ?>
            <?php if ($m['login_gesperrt']): ?><span class="badge rot">Login gesperrt</span><?php endif; ?>
            <?php if ($m['ep3_uid']): ?><span class="badge hell" title="Anmeldung über das Platzbuchungssystem">ep3</span><?php endif; ?></td>
        <td class="r nowrap <?= $m['saldo'] < 0 ? 'neg' : '' ?>"><?= euro((int)$m['saldo']) ?></td>
        <td class="r nowrap <?= $m['unbezahlt'] > 0 ? 'neg' : 'muted' ?>"><?= $m['unbezahlt'] > 0 ? euro((int)$m['unbezahlt']) : '–' ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</section>

<section class="card">
  <h2>Mitglied anlegen</h2>
  <?php if ($fehler): ?><div class="flash err"><?= h($fehler) ?></div><?php endif; ?>
  <form method="post" class="form">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="neu">
    <label>Vorname <input name="vorname" required value="<?= h($_POST['vorname'] ?? '') ?>"></label>
    <label>Nachname <input name="nachname" required value="<?= h($_POST['nachname'] ?? '') ?>"></label>
    <label>E-Mail / Benutzername <input name="login" required autocapitalize="none" value="<?= h($_POST['login'] ?? '') ?>"></label>
    <label>Start-Passwort <input name="passwort" required minlength="<?= PW_MIN ?>"></label>
    <label>Rolle
      <select name="rolle">
        <option value="mitglied">Mitglied</option>
        <option value="theke">Thekendienst (darf auf alle Konten buchen)</option>
        <option value="admin">Admin</option>
      </select>
    </label>
    <button class="btn">Anlegen</button>
  </form>
</section>
<?php page_footer($u, 'admin');
