<?php
require __DIR__ . '/inc/bootstrap.php';
$u = require_admin();

$isDate = fn($d) => (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$d);
$von = $isDate($_GET['von'] ?? '') ? $_GET['von'] : date('Y-m-d', strtotime('-6 days'));
$bis = $isDate($_GET['bis'] ?? '') ? $_GET['bis'] : date('Y-m-d');
$konto = (int)($_GET['konto'] ?? 0);
$erf   = (int)($_GET['erfasser'] ?? 0);
$fremd = !empty($_GET['fremd']);
$stor  = !empty($_GET['storniert']);

$where = ['b.created_at >= ?', 'b.created_at < ?'];
$p = [$von . ' 00:00:00', date('Y-m-d', strtotime($bis . ' +1 day')) . ' 00:00:00'];
if ($konto) { $where[] = 'b.konto_id = ?'; $p[] = $konto; }
if ($erf)   { $where[] = 'b.erfasst_von = ?'; $p[] = $erf; }
if ($fremd) { $where[] = 'b.erfasst_von <> b.konto_id'; }
if ($stor)  { $where[] = 'b.storniert_at IS NOT NULL'; }

$rows = q("SELECT b.*, k.vorname AS k_vn, k.nachname AS k_nn, e.vorname AS e_vn, e.nachname AS e_nn,
                  s.vorname AS s_vn, s.nachname AS s_nn
           FROM buchungen b
           JOIN mitglieder k ON k.id = b.konto_id
           JOIN mitglieder e ON e.id = b.erfasst_von
           LEFT JOIN mitglieder s ON s.id = b.storniert_von
           WHERE " . implode(' AND ', $where) . "
           ORDER BY b.created_at DESC, b.id DESC LIMIT 1000", $p)->fetchAll();

$summe = 0; $stueck = 0;
foreach ($rows as $r) if (!$r['storniert_at']) { $summe += $r['menge'] * $r['preis_cent']; $stueck += $r['menge']; }

$alle = q("SELECT id, vorname, nachname FROM mitglieder ORDER BY nachname, vorname")->fetchAll();
$self = 'admin-buchungen.php?' . http_build_query($_GET);

page_header('Buchungen', 'admin-buchungen.php', $u, true);
?>
<section class="card noprint">
  <h1>Alle Buchungen</h1>
  <form method="get" class="filtergrid">
    <label>von <input type="date" name="von" value="<?= h($von) ?>"></label>
    <label>bis <input type="date" name="bis" value="<?= h($bis) ?>"></label>
    <label>Konto <select name="konto"><?= member_options($alle, $konto ?: null, 'alle') ?></select></label>
    <label>Erfasst von <select name="erfasser"><?= member_options($alle, $erf ?: null, 'alle') ?></select></label>
    <label class="check"><input type="checkbox" name="fremd" value="1" <?= $fremd ? 'checked' : '' ?>><span>nur für andere erfasst</span></label>
    <label class="check"><input type="checkbox" name="storniert" value="1" <?= $stor ? 'checked' : '' ?>><span>nur stornierte</span></label>
    <button class="btn">Filtern</button>
  </form>
</section>

<section class="card">
  <p><strong><?= count($rows) ?></strong> Buchungen · <?= $stueck ?> Striche · <strong><?= euro($summe) ?></strong> (ohne Stornos)<?= count($rows) >= 1000 ? ' – nur die neuesten 1000 angezeigt' : '' ?></p>
  <div class="scroll">
  <table class="tbl">
    <thead><tr><th>Zeit</th><th>Konto</th><th>Erfasst von</th><th>Artikel</th><th class="r">Betrag</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): $istFremd = (int)$r['konto_id'] !== (int)$r['erfasst_von']; ?>
      <tr class="<?= $r['storniert_at'] ? 'storniert' : '' ?>">
        <td class="nowrap"><?= wochentag($r['created_at']) ?> <?= dt($r['created_at'], 'd.m. H:i') ?></td>
        <td><a href="konto.php?id=<?= (int)$r['konto_id'] ?>&monat=<?= substr($r['created_at'], 0, 7) ?>"><?= h($r['k_nn'] . ', ' . $r['k_vn']) ?></a></td>
        <td class="<?= $istFremd ? 'fremd-txt' : 'muted' ?>"><?= $istFremd ? h($r['e_nn'] . ', ' . $r['e_vn']) : 'selbst' ?></td>
        <td><?= (int)$r['menge'] ?>× <?= h($r['artikel_name']) ?></td>
        <td class="r nowrap"><?= euro((int)$r['menge'] * (int)$r['preis_cent']) ?></td>
        <td class="nowrap">
          <?php if ($r['abrechnung_id'] && !$r['storniert_at']): ?>
            <small class="muted">abgerechnet #<?= (int)$r['abrechnung_id'] ?></small>
          <?php elseif ($r['storniert_at']): ?>
            <small class="muted">storniert <?= dt($r['storniert_at'], 'd.m. H:i') ?><?= $r['s_nn'] ? ' von ' . h($r['s_vn'] . ' ' . $r['s_nn']) : '' ?></small>
          <?php else: ?>
            <form method="post" action="index.php" class="inline" onsubmit="return confirm('Buchung stornieren?')">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="storno">
              <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              <input type="hidden" name="zurueck" value="<?= h($self) ?>">
              <button class="btn small light">Storno</button>
            </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</section>
<?php page_footer($u, 'admin');
