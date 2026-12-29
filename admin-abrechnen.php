<?php
require __DIR__ . '/inc/bootstrap.php';
$u = require_admin();

// Stichtag: Datum + Uhrzeit, Standard = jetzt
$stichtagEingabe = (string)($_REQUEST['stichtag'] ?? '');
$stichtag = preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $stichtagEingabe) ? str_replace('T', ' ', $stichtagEingabe) . ':59' : now();
if ($stichtag > now()) $stichtag = now();

if (is_post() && ($_POST['action'] ?? '') === 'abrechnen') {
    csrf_check();
    if (($_POST['bestaetigt'] ?? '') !== 'ja') {
        flash('Bitte das Häkchen zur Bestätigung setzen.', 'err');
        redirect('admin-abrechnen.php');
    }
    $stand = offener_stand($stichtag);
    if (!$stand) {
        flash('Es gibt nichts abzurechnen.', 'err');
        redirect('admin-abrechnen.php');
    }
    try {
        sicherung_erstellen();   // vorher sichern
    } catch (Throwable $e) {
        // Sicherung ist nice-to-have, Abrechnung trotzdem durchführen
    }
    $id = abrechnung_erstellen($u, $stichtag, trim($_POST['notiz'] ?? ''));
    flash("Abrechnung #$id erstellt und festgeschrieben. Alle Konten stehen wieder auf 0.");
    redirect("abrechnung.php?id=$id");
}

$stand = offener_stand($stichtag);
$summeVerbrauch = array_sum(array_column($stand, 'verbrauch'));
$summeZahlungen = array_sum(array_column($stand, 'zahlungen'));
$summeBetrag = 0;
foreach ($stand as $s) $summeBetrag += max(0, $s['verbrauch'] - $s['zahlungen']);

$liste = q("SELECT a.*, m.vorname AS e_vn,
              (SELECT COUNT(*) FROM abrechnung_posten p WHERE p.abrechnung_id = a.id AND p.bezahlt_am IS NULL) AS offen_anzahl,
              (SELECT COALESCE(SUM(p.betrag_cent),0) FROM abrechnung_posten p WHERE p.abrechnung_id = a.id AND p.bezahlt_am IS NULL) AS offen_summe
            FROM abrechnungen a JOIN mitglieder m ON m.id = a.erstellt_von
            ORDER BY a.id DESC")->fetchAll();
$letzte = $liste[0] ?? null;

page_header('Abrechnen', 'admin-abrechnen.php', $u, true);
?>
<section class="card">
  <h1>Abrechnen &amp; festschreiben</h1>
  <p class="muted">Alle offenen Striche und Vorauszahlungen bis zum Stichtag werden einer neuen Abrechnung zugeordnet und festgeschrieben.
    Danach stehen alle Konten wieder auf 0, abgerechnete Striche lassen sich nicht mehr stornieren.
    <?php if ($letzte): ?>Letzte Abrechnung: #<?= (int)$letzte['id'] ?> bis <?= dt($letzte['stichtag']) ?>.<?php endif; ?></p>
  <form method="get" class="row-form noprint">
    <label>Stichtag (bis einschließlich)
      <input type="datetime-local" name="stichtag" value="<?= date('Y-m-d\TH:i', strtotime($stichtag)) ?>" max="<?= date('Y-m-d\TH:i') ?>">
    </label>
    <button class="btn light">Vorschau aktualisieren</button>
  </form>
</section>

<section class="card">
  <div class="row between">
    <h2>Offener Stand bis <?= dt($stichtag) ?></h2>
    <div class="saldo big"><?= euro($summeBetrag) ?></div>
  </div>
  <?php if ($stand): ?>
  <div class="scroll">
  <table class="tbl" id="vorschau">
    <thead><tr><th>Mitglied</th><th class="r">Striche</th><th class="r">Verbrauch</th><th class="r">Vorausgezahlt</th><th class="r">Zu zahlen</th></tr></thead>
    <tbody>
    <?php foreach ($stand as $mid => $s): $betrag = $s['verbrauch'] - $s['zahlungen']; ?>
      <tr>
        <td><?= h($s['nachname'] . ', ' . $s['vorname']) ?></td>
        <td class="r"><?= $s['stueck'] ?></td>
        <td class="r nowrap"><?= euro($s['verbrauch']) ?></td>
        <td class="r nowrap muted"><?= $s['zahlungen'] ? euro($s['zahlungen']) : '–' ?></td>
        <td class="r nowrap"><strong><?= $betrag >= 0 ? euro($betrag) : '<span class="pos">Guthaben ' . euro(-$betrag) . '</span>' ?></strong></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
    <tfoot><tr><th>Summe (<?= count($stand) ?>)</th><th></th><th class="r nowrap"><?= euro($summeVerbrauch) ?></th><th class="r nowrap"><?= euro($summeZahlungen) ?></th><th class="r nowrap"><?= euro($summeBetrag) ?></th></tr></tfoot>
  </table>
  </div>

  <form method="post" class="form" style="margin-top:16px" onsubmit="return confirm('Abrechnung jetzt erstellen und festschreiben?')">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="abrechnen">
    <input type="hidden" name="stichtag" value="<?= date('Y-m-d\TH:i', strtotime($stichtag)) ?>">
    <label>Bezeichnung (optional) <input name="notiz" placeholder="z. B. Saison 2026 / Oktober"></label>
    <label class="check"><input type="checkbox" name="bestaetigt" value="ja" required><span>Stand bis <?= dt($stichtag) ?> abrechnen und festschreiben</span></label>
    <button class="btn big">Abrechnung erstellen (<?= euro($summeBetrag) ?>)</button>
  </form>
  <?php else: ?>
    <p class="muted">Bis zu diesem Stichtag gibt es nichts abzurechnen.</p>
  <?php endif; ?>
</section>

<section class="card">
  <h2>Bisherige Abrechnungen</h2>
  <?php if ($liste): ?>
  <div class="scroll">
  <table class="tbl">
    <thead><tr><th>Nr.</th><th>Stichtag</th><th>Bezeichnung</th><th class="r">Summe</th><th class="r">Noch offen</th></tr></thead>
    <tbody>
    <?php foreach ($liste as $a): ?>
      <tr>
        <td><a href="abrechnung.php?id=<?= (int)$a['id'] ?>">#<?= (int)$a['id'] ?></a></td>
        <td class="nowrap"><a href="abrechnung.php?id=<?= (int)$a['id'] ?>"><?= dt($a['stichtag'], 'd.m.Y H:i') ?></a></td>
        <td><?= h($a['notiz']) ?> <small class="muted">(<?= (int)$a['mitglieder'] ?> Mitgl., <?= h($a['e_vn']) ?>)</small></td>
        <td class="r nowrap"><?= euro((int)$a['summe_cent']) ?></td>
        <td class="r nowrap <?= $a['offen_summe'] > 0 ? 'neg' : 'pos' ?>"><?= $a['offen_summe'] > 0 ? euro((int)$a['offen_summe']) . ' (' . (int)$a['offen_anzahl'] . ')' : 'alles bezahlt' ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?php else: ?>
    <p class="muted">Noch keine Abrechnung erstellt.</p>
  <?php endif; ?>
</section>
<?php page_footer($u, 'admin');
