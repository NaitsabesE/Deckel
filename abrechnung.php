<?php
// Detail einer Abrechnung. Admin: alle Mitglieder + Bezahlt-Status. Mitglied: nur der eigene Posten.
require __DIR__ . '/inc/bootstrap.php';
$u = require_login();
$admin = is_admin($u);

$id = (int)($_GET['id'] ?? 0);
$a = q('SELECT a.*, m.vorname AS e_vn, m.nachname AS e_nn FROM abrechnungen a JOIN mitglieder m ON m.id = a.erstellt_von WHERE a.id = ?', [$id])->fetch();
if (!$a) redirect($admin ? 'admin-abrechnen.php' : 'konto.php');
$vorher = q('SELECT MAX(stichtag) FROM abrechnungen WHERE id < ?', [$id])->fetchColumn();

// ---------- Aktionen (nur Admin) ----------
if (is_post() && $admin) {
    csrf_check();
    $action = $_POST['action'] ?? '';
    if ($action === 'bezahlt') {
        $datum = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['datum'] ?? '') ? $_POST['datum'] : date('Y-m-d');
        q('UPDATE abrechnung_posten SET bezahlt_am = ? WHERE abrechnung_id = ? AND mitglied_id = ?', [$datum, $id, (int)$_POST['mitglied_id']]);
    } elseif ($action === 'offen') {
        q('UPDATE abrechnung_posten SET bezahlt_am = NULL WHERE abrechnung_id = ? AND mitglied_id = ? AND betrag_cent > 0', [$id, (int)$_POST['mitglied_id']]);
    } elseif ($action === 'alle_bezahlt') {
        q('UPDATE abrechnung_posten SET bezahlt_am = ? WHERE abrechnung_id = ? AND bezahlt_am IS NULL', [date('Y-m-d'), $id]);
        flash('Alle Posten als bezahlt markiert.');
    } elseif ($action === 'zuruecknehmen' && abrechnung_ruecknehmbar($id)) {
        abrechnung_zuruecknehmen($id);
        flash("Abrechnung #$id wurde zurückgenommen – die Striche sind wieder offen.");
        redirect('admin-abrechnen.php');
    }
    redirect("abrechnung.php?id=$id" . (isset($_GET['nur_offen']) ? '&nur_offen=1' : ''));
}

// ---------- Daten ----------
$where = 'p.abrechnung_id = ?';
$params = [$id];
if (!$admin) { $where .= ' AND p.mitglied_id = ?'; $params[] = $u['id']; }
if ($admin && isset($_GET['nur_offen'])) $where .= ' AND p.bezahlt_am IS NULL';
$posten = q("SELECT p.*, m.vorname, m.nachname, m.login FROM abrechnung_posten p JOIN mitglieder m ON m.id = p.mitglied_id
             WHERE $where ORDER BY m.nachname, m.vorname", $params)->fetchAll();

if (!$admin && !$posten) {
    flash('Für dich gibt es in dieser Abrechnung keinen Posten.', 'err');
    redirect('konto.php');
}

// CSV (Admin)
if ($admin && isset($_GET['csv'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="abrechnung_' . $id . '_' . substr($a['stichtag'], 0, 10) . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    $f = fn(int $c) => number_format($c / 100, 2, ',', '');
    csv_zeile($out, ['Nachname', 'Vorname', 'Login', 'Striche', 'Verbrauch', 'Vorausgezahlt', 'Guthaben-Übertrag', 'Zu zahlen', 'Bezahlt am', 'Positionen']);
    foreach ($posten as $p) {
        $pos = implode(', ', array_map(fn($x) => $x['stueck'] . '× ' . $x['artikel_name'], abrechnung_positionen($id, (int)$p['mitglied_id'])));
        csv_zeile($out, [$p['nachname'], $p['vorname'], $p['login'], $p['stueck'], $f((int)$p['verbrauch_cent']), $f((int)$p['zahlungen_cent']),
            $f((int)$p['uebertrag_cent']), $f((int)$p['betrag_cent']), $p['bezahlt_am'] ? dt($p['bezahlt_am'], 'd.m.Y') : '', $pos]);
    }
    exit;
}

$summe = array_sum(array_map(fn($p) => (int)$p['betrag_cent'], $posten));
$offen = array_sum(array_map(fn($p) => $p['bezahlt_am'] ? 0 : (int)$p['betrag_cent'], $posten));
$zeitraum = ($vorher ? 'ab ' . dt($vorher) . ' ' : '') . 'bis ' . dt($a['stichtag']);

page_header("Abrechnung #$id", $admin ? 'admin-abrechnen.php' : 'konto', $u, $admin);
?>
<section class="card">
  <div class="row between">
    <div>
      <h1>Abrechnung #<?= $id ?><?= $a['notiz'] !== '' ? ' · ' . h($a['notiz']) : '' ?></h1>
      <p class="muted small">Zeitraum <?= h($zeitraum) ?> · erstellt <?= dt($a['created_at']) ?> von <?= h($a['e_vn'] . ' ' . $a['e_nn']) ?></p>
    </div>
    <div class="right">
      <div class="muted small"><?= $admin ? 'Summe' : 'Dein Betrag' ?></div>
      <div class="saldo big"><?= euro($summe) ?></div>
      <?php if ($admin): ?><div class="small <?= $offen > 0 ? 'neg' : 'pos' ?>"><?= $offen > 0 ? 'noch offen ' . euro($offen) : 'alles bezahlt' ?></div><?php endif; ?>
    </div>
  </div>
  <?php if ($admin): ?>
  <div class="row noprint" style="margin-top:10px">
    <a class="btn light small" href="?id=<?= $id ?>&csv=1">CSV / Excel</a>
    <button class="btn light small" onclick="window.print()">Drucken</button>
    <?php if (isset($_GET['nur_offen'])): ?>
      <a class="btn light small" href="?id=<?= $id ?>">Alle anzeigen</a>
    <?php else: ?>
      <a class="btn light small" href="?id=<?= $id ?>&nur_offen=1">Nur unbezahlte</a>
    <?php endif; ?>
    <?php if ($offen > 0): ?>
      <form method="post" class="inline" onsubmit="return confirm('Alle offenen Posten als bezahlt markieren?')"><?= csrf_field() ?><input type="hidden" name="action" value="alle_bezahlt"><button class="btn light small">Alle bezahlt</button></form>
    <?php endif; ?>
    <?php if (abrechnung_ruecknehmbar($id)): ?>
      <form method="post" class="inline" onsubmit="return confirm('Abrechnung zurücknehmen? Die Striche werden wieder offen.')"><?= csrf_field() ?><input type="hidden" name="action" value="zuruecknehmen"><button class="btn light small">Zurücknehmen</button></form>
    <?php endif; ?>
  </div>
  <?php endif; ?>
</section>

<?php if ($admin): ?>
<section class="card">
  <input type="search" class="filter noprint" data-target="posten-tbl" placeholder="Mitglied suchen …">
  <div class="scroll">
  <table class="tbl" id="posten-tbl">
    <thead><tr><th>Mitglied</th><th>Positionen</th><th class="r hide-s">Verbrauch</th><th class="r">Zu zahlen</th><th>Bezahlt</th></tr></thead>
    <tbody>
    <?php foreach ($posten as $p): $mid = (int)$p['mitglied_id']; ?>
      <tr class="<?= $p['bezahlt_am'] ? 'erledigt' : '' ?>">
        <td><a href="abrechnung.php?id=<?= $id ?>&m=<?= $mid ?>#m<?= $mid ?>"><?= h($p['nachname'] . ', ' . $p['vorname']) ?></a></td>
        <td class="small"><?= h(implode(', ', array_map(fn($x) => $x['stueck'] . '× ' . $x['artikel_name'], abrechnung_positionen($id, $mid)))) ?>
          <?php if ($p['zahlungen_cent']): ?><br><span class="muted">vorausgezahlt <?= euro((int)$p['zahlungen_cent']) ?></span><?php endif; ?>
          <?php if ($p['uebertrag_cent']): ?><br><span class="pos">Guthaben <?= euro((int)$p['uebertrag_cent']) ?> übertragen</span><?php endif; ?></td>
        <td class="r nowrap hide-s"><?= euro((int)$p['verbrauch_cent']) ?></td>
        <td class="r nowrap"><strong><?= euro((int)$p['betrag_cent']) ?></strong></td>
        <td class="nowrap">
          <?php if ($p['bezahlt_am']): ?>
            <span class="pos">✓ <?= dt($p['bezahlt_am'], 'd.m.') ?></span>
            <?php if ($p['betrag_cent'] > 0): ?>
              <form method="post" class="inline noprint"><?= csrf_field() ?><input type="hidden" name="action" value="offen"><input type="hidden" name="mitglied_id" value="<?= $mid ?>"><button class="btn small light" title="wieder offen">↺</button></form>
            <?php endif; ?>
          <?php else: ?>
            <form method="post" class="inline noprint"><?= csrf_field() ?><input type="hidden" name="action" value="bezahlt"><input type="hidden" name="mitglied_id" value="<?= $mid ?>"><button class="btn small">bezahlt</button></form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
    <tfoot><tr><th colspan="2">Summe (<?= count($posten) ?>)</th><th class="hide-s"></th><th class="r nowrap"><?= euro($summe) ?></th><th></th></tr></tfoot>
  </table>
  </div>
</section>
<?php endif; ?>

<?php
// Detailansicht für ein Mitglied: eigene (Mitglied) oder gewählte (Admin, ?m=)
$detailId = $admin ? (int)($_GET['m'] ?? 0) : $u['id'];
$detail = null;
foreach ($posten as $p) if ((int)$p['mitglied_id'] === $detailId) $detail = $p;
if ($detail):
  $einzel = q("SELECT b.*, e.vorname AS e_vn, e.nachname AS e_nn FROM buchungen b JOIN mitglieder e ON e.id = b.erfasst_von
               WHERE b.abrechnung_id = ? AND b.konto_id = ? ORDER BY b.created_at", [$id, $detailId])->fetchAll(); ?>
<section class="card" id="m<?= $detailId ?>">
  <h2><?= $admin ? h($detail['vorname'] . ' ' . $detail['nachname']) : 'Deine Abrechnung' ?></h2>
  <table class="tbl">
    <?php foreach (abrechnung_positionen($id, $detailId) as $x): ?>
      <tr><td><?= (int)$x['stueck'] ?>×</td><td><?= h($x['artikel_name']) ?></td><td class="r"><?= euro((int)$x['summe']) ?></td></tr>
    <?php endforeach; ?>
    <tr><th colspan="2">Verbrauch</th><th class="r"><?= euro((int)$detail['verbrauch_cent']) ?></th></tr>
    <?php if ($detail['zahlungen_cent']): ?><tr><td colspan="2">abzgl. Vorauszahlungen</td><td class="r">−<?= euro((int)$detail['zahlungen_cent']) ?></td></tr><?php endif; ?>
    <?php if ($detail['uebertrag_cent']): ?><tr><td colspan="2" class="pos">Guthaben in neuen Zeitraum übertragen</td><td class="r pos"><?= euro((int)$detail['uebertrag_cent']) ?></td></tr><?php endif; ?>
    <tfoot><tr><th colspan="2">Zu zahlen</th><th class="r"><?= euro((int)$detail['betrag_cent']) ?></th></tr></tfoot>
  </table>
  <p class="<?= $detail['bezahlt_am'] ? 'pos' : 'neg' ?>"><strong><?= $detail['bezahlt_am'] ? '✓ bezahlt am ' . dt($detail['bezahlt_am'], 'd.m.Y') : 'noch nicht bezahlt' ?></strong></p>

  <details>
    <summary>Alle <?= count($einzel) ?> Einzelbuchungen</summary>
    <ul class="buchungsliste">
      <?php foreach ($einzel as $b): $fremd = (int)$b['erfasst_von'] !== $detailId; ?>
        <li class="<?= $b['storniert_at'] ? 'storniert' : '' ?> <?= $fremd ? 'fremd' : '' ?>">
          <div><strong><?= (int)$b['menge'] ?>× <?= h($b['artikel_name']) ?></strong> <span class="muted"><?= euro((int)$b['menge'] * (int)$b['preis_cent']) ?></span><br>
            <small class="muted"><?= wochentag($b['created_at']) ?> <?= dt($b['created_at'], 'd.m.Y H:i') ?>
              <?php if ($fremd): ?> · erfasst von <?= h($b['e_vn'] . ' ' . $b['e_nn']) ?><?php endif; ?>
              <?php if ($b['storniert_at']): ?> · storniert<?php endif; ?></small></div>
        </li>
      <?php endforeach; ?>
    </ul>
  </details>
</section>
<?php endif; ?>

<?php page_footer($u, $admin ? 'admin' : 'konto');
