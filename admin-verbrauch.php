<?php
// Verbrauchsübersicht für die Nachbestellung: Stückzahlen je Artikel (letzte 7 / 30 Tage, Ø pro Woche)
require __DIR__ . '/inc/bootstrap.php';
$u = require_admin();

$jetzt  = now();
$seit7  = date('Y-m-d H:i:s', strtotime('-7 days'));
$seit30 = date('Y-m-d H:i:s', strtotime('-30 days'));

$rows = q("SELECT a.id, a.name, a.kategorie, a.aktiv, a.sort,
             COALESCE(SUM(CASE WHEN b.created_at >= ? THEN b.menge END), 0) AS w7,
             COALESCE(SUM(CASE WHEN b.created_at >= ? THEN b.menge END), 0) AS t30,
             COALESCE(SUM(CASE WHEN b.created_at >= ? THEN b.menge * b.preis_cent END), 0) AS umsatz30
           FROM artikel a
           LEFT JOIN buchungen b ON b.artikel_id = a.id AND b.storniert_at IS NULL AND b.created_at >= ? AND b.created_at <= ?
           GROUP BY a.id, a.name, a.kategorie, a.aktiv, a.sort
           ORDER BY a.sort, a.name", [$seit7, $seit30, $seit30, $seit30, $jetzt])->fetchAll();

// inaktive Artikel ohne Verbrauch ausblenden
$rows = array_filter($rows, fn($r) => $r['aktiv'] || $r['t30'] > 0);
$gruppen = [];
foreach ($rows as $r) $gruppen[$r['kategorie']][] = $r;

$schnitt = fn($r) => $r['t30'] / 30 * 7;   // Ø pro Woche aus 30 Tagen

if (isset($_GET['csv'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="verbrauch_' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    csv_zeile($out, ['Kategorie', 'Artikel', 'Letzte 7 Tage', 'Letzte 30 Tage', 'Ø pro Woche']);
    foreach ($rows as $r) {
        csv_zeile($out, [$r['kategorie'], $r['name'], $r['w7'], $r['t30'], number_format($schnitt($r), 1, ',', '')]);
    }
    exit;
}

$summe7  = array_sum(array_column($rows, 'w7'));
$summe30 = array_sum(array_column($rows, 't30'));
$umsatz30 = array_sum(array_column($rows, 'umsatz30'));

page_header('Verbrauch', 'admin-verbrauch.php', $u, true);
?>
<section class="card">
  <div class="row between">
    <div>
      <h1>Verbrauch &amp; Nachbestellung</h1>
      <p class="muted small">Stand <?= dt($jetzt) ?> · letzte 7 Tage ab <?= dt($seit7, 'd.m.') ?>, letzte 30 Tage ab <?= dt($seit30, 'd.m.') ?> · ohne Stornos</p>
    </div>
    <div class="right">
      <div class="muted small">Umsatz 30 Tage</div>
      <div class="saldo"><?= euro((int)$umsatz30) ?></div>
    </div>
  </div>
  <div class="row noprint">
    <a class="btn light small" href="?csv=1">CSV / Excel</a>
    <button class="btn light small" onclick="window.print()">Drucken</button>
    <a class="btn light small" href="admin-abrechnung.php?von=<?= date('Y-m-d', strtotime('-6 days')) ?>&bis=<?= date('Y-m-d') ?>">Details in der Auswertung</a>
  </div>
</section>

<section class="card">
  <div class="scroll">
  <table class="tbl verbrauch">
    <thead><tr><th>Artikel</th><th class="r">7 Tage</th><th class="r">30 Tage</th><th class="r">Ø / Woche</th></tr></thead>
    <?php foreach ($gruppen as $kat => $liste): ?>
      <tbody>
        <tr class="kat-zeile"><td colspan="4"><?= h($kat) ?></td></tr>
        <?php foreach ($liste as $r): ?>
          <tr class="<?= $r['t30'] == 0 ? 'erledigt' : '' ?>">
            <td><?= h($r['name']) ?><?= $r['aktiv'] ? '' : ' <span class="badge grau">inaktiv</span>' ?></td>
            <td class="r"><strong><?= (int)$r['w7'] ?></strong></td>
            <td class="r"><strong><?= (int)$r['t30'] ?></strong></td>
            <td class="r muted"><?= number_format($schnitt($r), 1, ',', '') ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    <?php endforeach; ?>
    <tfoot><tr><th>Summe Stück</th><th class="r"><?= (int)$summe7 ?></th><th class="r"><?= (int)$summe30 ?></th><th class="r"><?= number_format($summe30 / 30 * 7, 1, ',', '') ?></th></tr></tfoot>
  </table>
  </div>
  <p class="muted small">Tipp: „Ø / Woche“ × Wochen bis zur nächsten Lieferung = Bestellmenge.</p>
</section>
<?php page_footer($u, 'admin');
