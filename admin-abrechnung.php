<?php
require __DIR__ . '/inc/bootstrap.php';
$u = require_admin();

$isDate = fn($d) => (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$d);
$von = $isDate($_GET['von'] ?? '') ? $_GET['von'] : date('Y-m-d');
$bis = $isDate($_GET['bis'] ?? '') ? $_GET['bis'] : $von;
if ($bis < $von) [$von, $bis] = [$bis, $von];
$vonDt = $von . ' 00:00:00';
$bisDt = date('Y-m-d', strtotime($bis . ' +1 day')) . ' 00:00:00';
$p = [$vonDt, $bisDt];

// ---------- CSV-Export ----------
if (isset($_GET['csv'])) {
    $rows = q("SELECT b.created_at, k.nachname AS k_nn, k.vorname AS k_vn, e.nachname AS e_nn, e.vorname AS e_vn,
                      b.artikel_name, b.menge, b.preis_cent, b.storniert_at
               FROM buchungen b JOIN mitglieder k ON k.id = b.konto_id JOIN mitglieder e ON e.id = b.erfasst_von
               WHERE b.created_at >= ? AND b.created_at < ? ORDER BY b.created_at", $p)->fetchAll();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="strichliste_' . $von . '_' . $bis . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    csv_zeile($out, ['Zeit', 'Konto', 'Erfasst von', 'Artikel', 'Menge', 'Einzelpreis', 'Summe', 'Storniert']);
    foreach ($rows as $r) {
        csv_zeile($out, [
            dt($r['created_at'], 'd.m.Y H:i'), $r['k_nn'] . ', ' . $r['k_vn'], $r['e_nn'] . ', ' . $r['e_vn'],
            $r['artikel_name'], $r['menge'],
            number_format($r['preis_cent'] / 100, 2, ',', ''), number_format($r['menge'] * $r['preis_cent'] / 100, 2, ',', ''),
            $r['storniert_at'] ? 'ja' : '',
        ]);
    }
    exit;
}

// ---------- Auswertungen ----------
$proMitglied = q("SELECT k.id, k.vorname, k.nachname, SUM(x.stueck) AS stueck, SUM(x.summe) AS summe,
                         GROUP_CONCAT(CONCAT(x.stueck, '× ', x.artikel_name) ORDER BY x.stueck DESC SEPARATOR ', ') AS positionen
                  FROM (SELECT konto_id, artikel_name, SUM(menge) AS stueck, SUM(menge * preis_cent) AS summe
                        FROM buchungen WHERE storniert_at IS NULL AND created_at >= ? AND created_at < ?
                        GROUP BY konto_id, artikel_name) x
                  JOIN mitglieder k ON k.id = x.konto_id
                  GROUP BY k.id, k.vorname, k.nachname ORDER BY k.nachname, k.vorname", $p)->fetchAll();

$proArtikel = q("SELECT artikel_name, SUM(menge) AS stueck, SUM(menge * preis_cent) AS summe
                 FROM buchungen WHERE storniert_at IS NULL AND created_at >= ? AND created_at < ?
                 GROUP BY artikel_name ORDER BY stueck DESC", $p)->fetchAll();

$fremdErfasst = q("SELECT e.vorname, e.nachname, COUNT(DISTINCT b.konto_id) AS konten, SUM(b.menge) AS stueck, SUM(b.menge * b.preis_cent) AS summe
                   FROM buchungen b JOIN mitglieder e ON e.id = b.erfasst_von
                   WHERE b.storniert_at IS NULL AND b.erfasst_von <> b.konto_id AND b.created_at >= ? AND b.created_at < ?
                   GROUP BY e.id ORDER BY stueck DESC", $p)->fetchAll();

$storniert = (int)q("SELECT COUNT(*) FROM buchungen WHERE storniert_at IS NOT NULL AND created_at >= ? AND created_at < ?", $p)->fetchColumn();
$gesamt = array_sum(array_column($proMitglied, 'summe'));
$gesamtStueck = array_sum(array_column($proArtikel, 'stueck'));

// Schnellwahl
$heute = date('Y-m-d');
$montag = date('Y-m-d', strtotime('monday this week'));
$schnell = [
    'Heute'        => [$heute, $heute],
    'Gestern'      => [date('Y-m-d', strtotime('-1 day')), date('Y-m-d', strtotime('-1 day'))],
    'Diese Woche'  => [$montag, $heute],
    'Dieser Monat' => [date('Y-m-01'), $heute],
    'Letzter Monat'=> [date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('last day of last month'))],
    'Dieses Jahr'  => [date('Y-01-01'), $heute],
];
$zeitraum = $von === $bis ? wochentag($von) . ', ' . dt($von, 'd.m.Y') : dt($von, 'd.m.Y') . ' – ' . dt($bis, 'd.m.Y');

page_header('Auswertung', 'admin-abrechnung.php', $u, true);
?>
<section class="card noprint">
  <form method="get" class="row-form">
    <label>von <input type="date" name="von" value="<?= h($von) ?>"></label>
    <label>bis <input type="date" name="bis" value="<?= h($bis) ?>"></label>
    <button class="btn">Anzeigen</button>
  </form>
  <div class="chips">
    <?php foreach ($schnell as $label => [$a, $b]): ?>
      <a class="chip <?= $a === $von && $b === $bis ? 'on' : '' ?>" href="?von=<?= $a ?>&bis=<?= $b ?>"><?= $label ?></a>
    <?php endforeach; ?>
  </div>
</section>

<section class="card">
  <div class="row between">
    <div>
      <h1>Auswertung <?= h($zeitraum) ?></h1>
      <p class="muted"><?= count($proMitglied) ?> Mitglieder · <?= (int)$gesamtStueck ?> Striche<?= $storniert ? " · $storniert storniert" : '' ?></p>
    </div>
    <div class="saldo big"><?= euro((int)$gesamt) ?></div>
  </div>
  <div class="row noprint">
    <a class="btn light small" href="?von=<?= $von ?>&bis=<?= $bis ?>&csv=1">CSV / Excel</a>
    <button class="btn light small" onclick="window.print()">Drucken</button>
    <a class="btn light small" href="admin-buchungen.php?von=<?= $von ?>&bis=<?= $bis ?>">Alle Einzelbuchungen</a>
  </div>
</section>

<section class="card">
  <h2>Pro Mitglied</h2>
  <?php if ($proMitglied): ?>
  <div class="scroll">
  <table class="tbl">
    <thead><tr><th>Mitglied</th><th>Positionen</th><th class="r">Summe</th></tr></thead>
    <tbody>
    <?php foreach ($proMitglied as $r): ?>
      <tr>
        <td><a href="konto.php?id=<?= (int)$r['id'] ?>&monat=<?= substr($von, 0, 7) ?>"><?= h($r['nachname'] . ', ' . $r['vorname']) ?></a></td>
        <td class="small"><?= h($r['positionen']) ?></td>
        <td class="r nowrap"><strong><?= euro((int)$r['summe']) ?></strong></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
    <tfoot><tr><th colspan="2">Gesamt</th><th class="r nowrap"><?= euro((int)$gesamt) ?></th></tr></tfoot>
  </table>
  </div>
  <?php else: ?><p class="muted">Keine Buchungen im Zeitraum.</p><?php endif; ?>
</section>

<section class="card">
  <h2>Pro Artikel</h2>
  <table class="tbl">
    <?php foreach ($proArtikel as $r): ?>
      <tr><td><?= h($r['artikel_name']) ?></td><td class="r"><?= (int)$r['stueck'] ?>×</td><td class="r"><?= euro((int)$r['summe']) ?></td></tr>
    <?php endforeach; ?>
  </table>
</section>

<?php if ($fremdErfasst): ?>
<section class="card">
  <h2>Für andere erfasst (Zapfer / Runden)</h2>
  <table class="tbl">
    <thead><tr><th>Erfasst von</th><th class="r">Konten</th><th class="r">Striche</th><th class="r">Wert</th></tr></thead>
    <?php foreach ($fremdErfasst as $r): ?>
      <tr><td><?= h($r['nachname'] . ', ' . $r['vorname']) ?></td><td class="r"><?= (int)$r['konten'] ?></td><td class="r"><?= (int)$r['stueck'] ?></td><td class="r"><?= euro((int)$r['summe']) ?></td></tr>
    <?php endforeach; ?>
  </table>
</section>
<?php endif; ?>

<?php page_footer($u, 'admin');
