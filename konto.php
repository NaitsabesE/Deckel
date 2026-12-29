<?php
require __DIR__ . '/inc/bootstrap.php';
$u = require_login();

$id = (int)($_GET['id'] ?? $u['id']);
if ($id !== $u['id'] && !is_admin($u)) $id = $u['id'];
$m = q('SELECT * FROM mitglieder WHERE id = ?', [$id])->fetch();
if (!$m) redirect('konto.php');

$monat = preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $_GET['monat'] ?? '') ? $_GET['monat'] : date('Y-m');
$von = $monat . '-01 00:00:00';
$bis = date('Y-m-d H:i:s', strtotime($von . ' +1 month'));
$vor = date('Y-m', strtotime($von . ' -1 month'));
$nach = date('Y-m', strtotime($von . ' +1 month'));
$monate = ['', 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
$monatName = $monate[(int)substr($monat, 5, 2)] . ' ' . substr($monat, 0, 4);

$buchungen = q("SELECT b.*, e.vorname AS e_vn, e.nachname AS e_nn
                FROM buchungen b JOIN mitglieder e ON e.id = b.erfasst_von
                WHERE b.konto_id = ? AND b.created_at >= ? AND b.created_at < ?
                ORDER BY b.created_at DESC, b.id DESC", [$id, $von, $bis])->fetchAll();

$proArtikel = q("SELECT artikel_name, SUM(menge) AS menge, SUM(menge * preis_cent) AS summe
                 FROM buchungen WHERE konto_id = ? AND storniert_at IS NULL AND created_at >= ? AND created_at < ?
                 GROUP BY artikel_name ORDER BY summe DESC", [$id, $von, $bis])->fetchAll();
$monatSumme = array_sum(array_column($proArtikel, 'summe'));

$zahlungen = q("SELECT * FROM zahlungen WHERE mitglied_id = ? AND datum >= ? AND datum < ? ORDER BY datum DESC",
               [$id, substr($von, 0, 10), substr($bis, 0, 10)])->fetchAll();

$tage = [];
foreach ($buchungen as $b) $tage[substr($b['created_at'], 0, 10)][] = $b;

$saldo = saldo($id);
$abrechnungen = q("SELECT p.*, a.stichtag, a.notiz FROM abrechnung_posten p JOIN abrechnungen a ON a.id = p.abrechnung_id
                   WHERE p.mitglied_id = ? ORDER BY a.id DESC LIMIT 24", [$id])->fetchAll();
$unbezahlt = array_sum(array_map(fn($p) => $p['bezahlt_am'] ? 0 : (int)$p['betrag_cent'], $abrechnungen));
$letzteAbr = q('SELECT id, stichtag FROM abrechnungen ORDER BY id DESC LIMIT 1')->fetch();
$eigen = $id === $u['id'];
$qs = fn($mo) => 'konto.php?' . http_build_query(array_filter(['id' => $eigen ? null : $id, 'monat' => $mo]));

page_header('Konto', $eigen ? 'konto' : 'admin', $u, !$eigen);
?>
<section class="card">
  <div class="row between">
    <div>
      <h1><?= $eigen ? 'Mein Konto' : h(full_name($m)) ?></h1>
      <div class="muted small">Laufender Stand<?= $letzteAbr ? ' seit Abrechnung #' . (int)$letzteAbr['id'] . ' vom ' . dt($letzteAbr['stichtag'], 'd.m.Y') : '' ?></div>
      <div class="saldo big <?= $saldo < 0 ? 'neg' : 'pos' ?>"><?= euro($saldo) ?></div>
      <div class="muted small"><?= $saldo < 0 ? 'wird mit der nächsten Abrechnung fällig' : ($saldo > 0 ? 'Guthaben' : 'nichts offen') ?></div>
      <?php if ($unbezahlt > 0): ?><div class="neg small" style="margin-top:6px"><strong>Aus Abrechnungen noch zu zahlen: <?= euro($unbezahlt) ?></strong></div><?php endif; ?>
    </div>
    <?php if (!$eigen): ?><a class="btn light" href="admin-mitglied.php?id=<?= $id ?>">Mitglied bearbeiten</a><?php endif; ?>
  </div>
</section>

<?php if ($abrechnungen): ?>
<section class="card">
  <h2>Abrechnungen</h2>
  <ul class="buchungsliste">
    <?php foreach ($abrechnungen as $p): ?>
      <li>
        <div><a href="abrechnung.php?id=<?= (int)$p['abrechnung_id'] ?><?= $eigen ? '' : '&m=' . $id ?>#m<?= $id ?>"><strong>#<?= (int)$p['abrechnung_id'] ?> bis <?= dt($p['stichtag'], 'd.m.Y') ?></strong></a>
          <?= $p['notiz'] !== '' ? '<span class="muted">· ' . h($p['notiz']) . '</span>' : '' ?><br>
          <small class="muted"><?= (int)$p['stueck'] ?> Striche · Verbrauch <?= euro((int)$p['verbrauch_cent']) ?></small></div>
        <div class="right"><strong><?= euro((int)$p['betrag_cent']) ?></strong><br>
          <small class="<?= $p['bezahlt_am'] ? 'pos' : 'neg' ?>"><?= $p['bezahlt_am'] ? '✓ bezahlt' : 'offen' ?></small></div>
      </li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>

<nav class="monatnav">
  <a class="btn light small" href="<?= h($qs($vor)) ?>">‹</a>
  <strong><?= h($monatName) ?></strong>
  <a class="btn light small" href="<?= h($qs($nach)) ?>">›</a>
</nav>

<section class="card">
  <h2>Verzehr im <?= h($monatName) ?>: <?= euro((int)$monatSumme) ?></h2>
  <?php if ($proArtikel): ?>
    <table class="tbl">
      <?php foreach ($proArtikel as $p): ?>
        <tr><td><?= (int)$p['menge'] ?>×</td><td><?= h($p['artikel_name']) ?></td><td class="r"><?= euro((int)$p['summe']) ?></td></tr>
      <?php endforeach; ?>
    </table>
  <?php else: ?>
    <p class="muted">Keine Striche in diesem Monat.</p>
  <?php endif; ?>
</section>

<?php if ($zahlungen): ?>
<section class="card">
  <h2>Zahlungen</h2>
  <table class="tbl">
    <?php foreach ($zahlungen as $z): ?>
      <tr><td><?= dt($z['datum'], 'd.m.Y') ?></td><td><?= h($z['notiz']) ?></td><td class="r pos"><?= euro((int)$z['betrag_cent']) ?></td></tr>
    <?php endforeach; ?>
  </table>
</section>
<?php endif; ?>

<?php foreach ($tage as $tag => $liste):
  $tagSumme = 0;
  foreach ($liste as $b) if (!$b['storniert_at']) $tagSumme += $b['menge'] * $b['preis_cent']; ?>
<section class="card">
  <h2 class="row between"><span><?= wochentag($tag) ?>, <?= dt($tag, 'd.m.Y') ?></span><span><?= euro($tagSumme) ?></span></h2>
  <ul class="buchungsliste">
    <?php foreach ($liste as $b): $fremd = (int)$b['erfasst_von'] !== $id; ?>
      <li class="<?= $b['storniert_at'] ? 'storniert' : '' ?> <?= $fremd ? 'fremd' : '' ?>">
        <div>
          <strong><?= (int)$b['menge'] ?>× <?= h($b['artikel_name']) ?></strong>
          <span class="muted"><?= euro((int)$b['menge'] * (int)$b['preis_cent']) ?></span><br>
          <small class="muted"><?= dt($b['created_at'], 'H:i') ?> Uhr
            <?php if ($fremd): ?> · erfasst von <strong><?= h($b['e_vn'] . ' ' . $b['e_nn']) ?></strong><?php endif; ?>
            <?php if ($b['storniert_at']): ?> · storniert <?= dt($b['storniert_at'], 'd.m. H:i') ?><?php endif; ?>
            <?php if ($b['abrechnung_id']): ?> · <span class="badge hell">abgerechnet #<?= (int)$b['abrechnung_id'] ?></span><?php endif; ?>
          </small>
        </div>
        <?php if (can_storno($u, $b)): ?>
          <form method="post" action="index.php" class="inline" onsubmit="return confirm('Diesen Strich stornieren?')">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="storno">
            <input type="hidden" name="id" value="<?= (int)$b['id'] ?>">
            <input type="hidden" name="zurueck" value="<?= h($qs($monat)) ?>">
            <button class="btn small light">Storno</button>
          </form>
        <?php endif; ?>
      </li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endforeach; ?>

<?php page_footer($u, $eigen ? 'konto' : 'admin');
