<?php
// Getränkebestand: Übersicht, Wareneingang/Schwund, Zählung, Einstellungen je Artikel
require __DIR__ . '/inc/bootstrap.php';
$u = require_admin();

$ansichten = ['uebersicht' => 'Übersicht', 'eingang' => 'Wareneingang', 'zaehlen' => 'Zählen', 'einstellungen' => 'Einstellungen'];
$ansicht = isset($ansichten[$_GET['ansicht'] ?? '']) ? $_GET['ansicht'] : 'uebersicht';

if (is_post()) {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if (in_array($action, ['eingang', 'schwund', 'zaehlung'], true)) {
        $zurueck = 'admin-bestand.php?ansicht=' . ($action === 'zaehlung' ? 'zaehlen' : 'eingang');
        $eingabe = (array)($_POST['m'] ?? []);
        $notiz = mb_substr(trim((string)($_POST['notiz'] ?? '')), 0, 200);
        $posten = [];
        foreach (bestand_liste() as $a) {
            $menge = bestand_menge((array)($eingabe[$a['id']] ?? []), (int)$a['gebinde']);
            if ($menge === false) {
                flash('Bei „' . $a['name'] . '“ bitte nur ganze Zahlen eintragen. Es wurde nichts gespeichert.', 'err');
                redirect($zurueck);
            }
            if ($menge === null || ($menge === 0 && $action !== 'zaehlung')) continue;
            if ($a['stand'] === null && $action !== 'zaehlung') continue;
            $posten[(int)$a['id']] = $menge;
        }
        if (!$posten) {
            flash('Keine Mengen eingetragen.', 'err');
            redirect($zurueck);
        }
        db()->beginTransaction();
        $status = vorgang_beanspruchen((string)($_POST['vorgang'] ?? ''), $u['id'], $action . '|' . $notiz . '|' . json_encode($posten));
        if ($status !== 'neu') {
            db()->rollBack();
            if ($status === 'doppelt') flash('Das war schon gespeichert – es wurde nicht noch einmal gezählt.');
            else flash('Die Seite war nicht mehr aktuell, es wurde nichts gespeichert. Bitte noch einmal eingeben.', 'err');
            redirect($status === 'doppelt' ? 'admin-bestand.php' : $zurueck);
        }
        $bis = (int)q('SELECT COALESCE(MAX(id), 0) FROM buchungen')->fetchColumn();
        foreach ($posten as $aid => $menge) {
            q('INSERT INTO bestand_bewegungen (artikel_id, art, menge, gezaehlt, buchung_bis, notiz, erfasst_von, created_at) VALUES (?,?,?,?,?,?,?,?)',
                [$aid, $action, $action === 'zaehlung' ? 0 : ($action === 'schwund' ? -$menge : $menge),
                 $action === 'zaehlung' ? $menge : null, $bis, $notiz, $u['id'], now()]);
        }
        db()->commit();
        $n = count($posten);
        flash(['eingang' => 'Wareneingang', 'schwund' => 'Schwund', 'zaehlung' => 'Zählung'][$action] . " für $n Artikel gespeichert.");
        redirect('admin-bestand.php');
    }

    if ($action === 'storno') {
        $n = q('UPDATE bestand_bewegungen SET storniert_at = ?, storniert_von = ? WHERE id = ? AND storniert_at IS NULL',
               [now(), $u['id'], (int)($_POST['id'] ?? 0)])->rowCount();
        flash($n ? 'Eintrag storniert, der Bestand ist neu berechnet.' : 'Eintrag war schon storniert.', $n ? 'ok' : 'err');
        redirect('admin-bestand.php');
    }

    if ($action === 'einstellungen') {
        foreach ((array)($_POST['a'] ?? []) as $id => $a) {
            q('UPDATE artikel SET bestand_fuehren = ?, gebinde = ?, mindestbestand = ? WHERE id = ?',
                [!empty($a['fuehren']) ? 1 : 0, max(1, min(999, (int)($a['gebinde'] ?? 1))), max(0, min(9999, (int)($a['mindest'] ?? 0))), (int)$id]);
        }
        flash('Einstellungen gespeichert.');
        redirect('admin-bestand.php?ansicht=einstellungen');
    }
    redirect('admin-bestand.php');
}

$liste   = bestand_liste();
$gefuehrt = array_filter($liste, fn($r) => $r['stand'] !== null);
$offen   = array_filter($liste, fn($r) => $r['stand'] === null);
$knapp   = array_filter($gefuehrt, fn($r) => $r['knapp']);
$gruppiert = function (array $rows): array {
    $g = [];
    foreach ($rows as $r) $g[$r['kategorie']][] = $r;
    return $g;
};
/** Eingabefelder Kisten + Stück */
$felder = function (array $r): string {
    $n = 'm[' . (int)$r['id'] . ']'; $name = h($r['name']);
    $s = '<input name="' . $n . '[s]" inputmode="numeric" maxlength="4" placeholder="Stück" aria-label="' . $name . ' Stück">';
    if ($r['gebinde'] < 2) return $s;
    return '<input name="' . $n . '[k]" inputmode="numeric" maxlength="4" placeholder="Kisten" aria-label="' . $name . ' Kisten"> + ' . $s;
};

page_header('Bestand', 'admin-bestand.php', $u, true);
?>
<section class="card">
  <h1>Getränkebestand</h1>
  <div class="chips noprint">
    <?php foreach ($ansichten as $k => $label): ?>
      <a class="chip <?= $k === $ansicht ? 'on' : '' ?>" href="?ansicht=<?= $k ?>"><?= $label ?></a>
    <?php endforeach; ?>
  </div>
</section>

<?php if ($ansicht === 'uebersicht'): ?>
<section class="card">
  <?php if (!$gefuehrt): ?>
    <p>Noch kein Bestand erfasst. Lege zuerst unter <a href="?ansicht=einstellungen">Einstellungen</a> die Kistengrößen fest und trage dann unter <a href="?ansicht=zaehlen">Zählen</a> ein, was gerade da ist.</p>
  <?php else: ?>
    <?php if ($knapp): ?>
      <p class="hinweis"><strong>Nachbestellen:</strong> <?= h(implode(', ', array_column($knapp, 'name'))) ?></p>
    <?php endif; ?>
    <div class="scroll">
    <table class="tbl verbrauch">
      <thead><tr><th>Artikel</th><th class="r">Bestand</th><th class="r">Minimum</th><th class="r">reicht ca.</th></tr></thead>
      <?php foreach ($gruppiert($gefuehrt) as $kat => $rows): ?>
        <tbody>
          <tr class="kat-zeile"><td colspan="4"><?= h($kat) ?></td></tr>
          <?php foreach ($rows as $r): ?>
            <tr class="<?= $r['knapp'] ? 'knapp' : '' ?>">
              <td><?= h($r['name']) ?><br><small class="muted">gezählt <?= dt($r['gezaehlt_am'], 'd.m.Y') ?></small></td>
              <td class="r nowrap"><strong><?= $r['stand'] < 0 ? '−' . abs($r['stand']) : $r['stand'] ?></strong><br><small class="muted"><?= bestand_kisten($r['stand'], (int)$r['gebinde']) ?></small></td>
              <td class="r muted"><?= (int)$r['mindestbestand'] ?: '–' ?></td>
              <td class="r muted nowrap"><?= $r['wochen'] === null ? '–' : ($r['wochen'] < 1 ? 'unter 1 Wo.' : (int)floor($r['wochen']) . ' Wo.') ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      <?php endforeach; ?>
    </table>
    </div>
    <p class="muted small">„reicht ca.“ rechnet mit dem Verbrauch der letzten 30 Tage. Ein Minus heißt: Es wurde mehr gebucht als erfasst – bitte neu zählen.</p>
  <?php endif; ?>
  <?php if ($gefuehrt && $offen): ?>
    <p class="muted small">Noch nicht gezählt: <?= h(implode(', ', array_column($offen, 'name'))) ?></p>
  <?php endif; ?>
</section>

<?php $bew = q("SELECT w.*, a.name, m.vorname, m.nachname FROM bestand_bewegungen w JOIN artikel a ON a.id = w.artikel_id
                LEFT JOIN mitglieder m ON m.id = w.erfasst_von ORDER BY w.id DESC LIMIT 40")->fetchAll();
if ($bew): ?>
<section class="card noprint">
  <h2>Letzte Einträge</h2>
  <ul class="buchungsliste">
    <?php foreach ($bew as $w): ?>
      <li class="<?= $w['storniert_at'] ? 'storniert' : '' ?>">
        <div>
          <strong><?= $w['art'] === 'zaehlung' ? 'Gezählt: ' . (int)$w['gezaehlt'] : ($w['menge'] < 0 ? '−' : '+') . abs((int)$w['menge']) ?> × <?= h($w['name']) ?></strong><br>
          <small class="muted"><?= dt($w['created_at'], 'd.m. H:i') ?> · <?= ['zaehlung' => 'Zählung', 'eingang' => 'Wareneingang', 'schwund' => 'Schwund'][$w['art']] ?> · <?= h(trim($w['vorname'] . ' ' . $w['nachname'])) ?><?= $w['notiz'] !== '' ? ' · ' . h($w['notiz']) : '' ?><?= $w['storniert_at'] ? ' · storniert' : '' ?></small>
        </div>
        <?php if (!$w['storniert_at']): ?>
          <form method="post" class="inline" onsubmit="return confirm('Diesen Eintrag stornieren?')">
            <?= csrf_field() ?><input type="hidden" name="action" value="storno"><input type="hidden" name="id" value="<?= (int)$w['id'] ?>">
            <button class="btn small light">Storno</button>
          </form>
        <?php endif; ?>
      </li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>

<?php elseif ($ansicht === 'einstellungen'):
  $alle = q('SELECT * FROM artikel WHERE aktiv = 1 ORDER BY sort, name')->fetchAll(); ?>
<section class="card">
  <p class="muted small">Haken weg bei allem, was sich nicht in Stück zählen lässt (z. B. Kaffee, Fassbier). „Kiste à“ = Stück pro Kiste, 1 = keine Kisten. Unter dem Minimum erscheint die Warnung.</p>
  <form method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="einstellungen">
    <div class="scroll">
    <table class="tbl edit">
      <thead><tr><th>zählen</th><th>Artikel</th><th>Kiste à</th><th>Minimum</th></tr></thead>
      <tbody>
      <?php foreach ($alle as $a): $i = (int)$a['id']; ?>
        <tr>
          <td class="center"><input type="hidden" name="a[<?= $i ?>][da]" value="1"><input type="checkbox" name="a[<?= $i ?>][fuehren]" value="1" aria-label="<?= h($a['name']) ?> zählen" <?= $a['bestand_fuehren'] ? 'checked' : '' ?>></td>
          <td><?= h($a['name']) ?></td>
          <td><input name="a[<?= $i ?>][gebinde]" value="<?= (int)$a['gebinde'] ?>" inputmode="numeric" class="w-xs"></td>
          <td><input name="a[<?= $i ?>][mindest]" value="<?= (int)$a['mindestbestand'] ?>" inputmode="numeric" class="w-xs"></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
    <button class="btn">Speichern</button>
  </form>
</section>

<?php else:
  $zaehlen = $ansicht === 'zaehlen';
  $rows = $zaehlen ? $liste : $gefuehrt; ?>
<section class="card">
  <?php if (!$rows): ?>
    <p><?= $zaehlen ? 'Kein Artikel wird gezählt. Das stellst du unter <a href="?ansicht=einstellungen">Einstellungen</a> ein.' : 'Bitte zuerst einmal <a href="?ansicht=zaehlen">zählen</a>, was da ist. Danach kannst du Wareneingänge buchen.' ?></p>
  <?php else: ?>
  <p class="muted small"><?= $zaehlen
      ? 'Trag ein, was wirklich da ist. Leere Felder bleiben unverändert, für „nichts mehr da“ eine 0 eintragen. Striche ab jetzt werden automatisch abgezogen.'
      : 'Nur ausfüllen, was geliefert wurde bzw. fehlt.' ?><?= !$zaehlen && $offen ? ' Noch nie gezählte Artikel erscheinen hier erst nach der ersten Zählung.' : '' ?></p>
  <form method="post">
    <?= csrf_field() ?>
    <?= vorgang_feld() ?>
    <div class="scroll">
    <table class="tbl edit">
      <thead><tr><th>Artikel</th><th class="r">Bestand</th><th class="r"><?= $zaehlen ? 'gezählt' : 'Menge' ?></th></tr></thead>
      <?php foreach ($gruppiert($rows) as $kat => $grp): ?>
        <tbody>
          <tr class="kat-zeile"><td colspan="3"><?= h($kat) ?></td></tr>
          <?php foreach ($grp as $r): ?>
            <tr>
              <td><?= h($r['name']) ?><?= $r['gebinde'] > 1 ? '<br><small class="muted">Kiste à ' . (int)$r['gebinde'] . '</small>' : '' ?></td>
              <td class="r muted"><?= $r['stand'] ?? '–' ?></td>
              <td class="r menge"><?= $felder($r) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      <?php endforeach; ?>
    </table>
    </div>
    <div class="form" style="margin-top:14px">
      <label>Notiz <input name="notiz" maxlength="200" placeholder="<?= $zaehlen ? 'z. B. Monatszählung' : 'z. B. Lieferant, Lieferschein-Nr.' ?>"></label>
      <?php if ($zaehlen): ?>
        <button class="btn big" name="action" value="zaehlung">Zählung speichern</button>
      <?php else: ?>
        <button class="btn big" name="action" value="eingang">Wareneingang buchen</button>
        <button class="btn light" name="action" value="schwund" onclick="return confirm('Mengen als Schwund (Bruch, abgelaufen, verschenkt) abziehen?')">Als Schwund abziehen</button>
      <?php endif; ?>
    </div>
  </form>
  <?php endif; ?>
</section>
<?php endif; ?>
<?php page_footer($u, 'admin');
