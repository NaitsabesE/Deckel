<?php
require __DIR__ . '/inc/bootstrap.php';
$u = require_admin();

// Download
if (isset($_GET['datei'])) {
    $name = basename((string)$_GET['datei']);
    $pfad = SICHERUNG_DIR . '/' . $name;
    if (!preg_match('/^strichliste_[\d_-]+\.sql(\.gz)?$/', $name) || !is_file($pfad)) { http_response_code(404); exit('Nicht gefunden.'); }
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . $name . '"');
    header('Content-Length: ' . filesize($pfad));
    readfile($pfad);
    exit;
}

if (is_post() && ($_POST['action'] ?? '') === 'loeschen') {
    csrf_check();
    $name = basename((string)($_POST['datei'] ?? ''));
    $ok = sicherung_loeschen($name);
    flash($ok ? "Sicherung $name gelöscht." : 'Löschen nicht möglich.', $ok ? 'ok' : 'err');
    redirect('admin-sicherung.php');
}

if (is_post()) {
    csrf_check();
    try {
        $name = sicherung_erstellen();
        setting_set('sicherung_tag', date('Y-m-d'));
        flash("Sicherung $name erstellt.");
    } catch (Throwable $e) {
        flash('Sicherung fehlgeschlagen: ' . $e->getMessage(), 'err');
    }
    redirect('admin-sicherung.php');
}

$liste  = sicherung_liste();
$fehler = setting('sicherung_fehler');
$groesse = fn(int $b) => $b >= 1048576 ? number_format($b / 1048576, 1, ',', '.') . ' MB' : number_format(max(1, $b / 1024), 0, ',', '.') . ' KB';

page_header('Sicherung', 'admin-sicherung.php', $u, true);
?>
<section class="card">
  <h1>Datenbanksicherung</h1>
  <p class="muted">Automatisch einmal täglich beim ersten Aufruf der App – pro Tag bleibt nur die neueste Sicherung. Aufbewahrt werden die letzten 30 Tage und je Monat eine Sicherung (12 Monate). Ablage: Ordner <code>strichliste/sicherungen</code>.</p>
  <?php if ($problem = sicherung_problem()): ?><div class="flash err"><span><strong>Es wird nicht gesichert.</strong> <?= h($problem) ?></span></div><?php endif; ?>
  <?php if ($fehler): ?><div class="flash err">Letzter Fehler: <?= h($fehler) ?></div><?php endif; ?>
  <form method="post"><?= csrf_field() ?><button class="btn">Jetzt sichern</button></form>
</section>

<section class="card">
  <h2>Vorhandene Sicherungen (<?= count($liste) ?>)</h2>
  <?php if ($liste): ?>
    <table class="tbl">
      <?php foreach ($liste as $s): ?>
        <tr>
          <?php $ts = preg_match('/_(\d{4}-\d{2}-\d{2})_(\d{2})(\d{2})/', $s['name'], $mm) ? strtotime("$mm[1] $mm[2]:$mm[3]") : $s['zeit']; ?>
          <td><a href="?datei=<?= rawurlencode($s['name']) ?>" title="<?= h($s['name']) ?> herunterladen"><?= wochentag(date('Y-m-d', $ts)) ?>, <?= date('d.m.Y', $ts) ?></a>
            <span class="muted small"><?= date('H:i', $ts) ?> Uhr</span></td>
          <td class="r nowrap"><?= $groesse($s['groesse']) ?></td>
          <td class="r"><form method="post" class="inline" onsubmit="return confirm('Sicherung <?= h($s['name']) ?> wirklich löschen?')">
            <?= csrf_field() ?><input type="hidden" name="action" value="loeschen"><input type="hidden" name="datei" value="<?= h($s['name']) ?>">
            <button class="btn small light muell" title="Löschen" aria-label="Löschen"><?= icon('trash') ?></button></form></td>
        </tr>
      <?php endforeach; ?>
    </table>
  <?php else: ?>
    <p class="muted">Noch keine Sicherung vorhanden.</p>
  <?php endif; ?>
</section>
<?php page_footer($u, 'admin');
