<?php
require __DIR__ . '/inc/bootstrap.php';
$u = require_login();

// ---------- Aktionen ----------
if (is_post()) {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'buchen') {
        $kontoId = (int)($_POST['konto_id'] ?? 0);
        $items   = json_decode((string)($_POST['items'] ?? '[]'), true);
        if (!can_book_for($u, $kontoId)) {
            flash('Auf dieses Konto darfst du nicht buchen.', 'err');
            redirect('index.php');
        }
        if (!is_array($items) || !$items) {
            flash('Bitte erst Artikel antippen.', 'err');
            redirect('index.php?konto=' . $kontoId);
        }
        $artikel = [];
        foreach (q('SELECT * FROM artikel WHERE aktiv = 1')->fetchAll() as $a) $artikel[(int)$a['id']] = $a;

        $vorgang = (string)($_POST['vorgang'] ?? '');
        $summe = 0; $stueck = 0;
        db()->beginTransaction();
        $status = vorgang_beanspruchen($vorgang, $u['id'], $kontoId . '|' . json_encode($items));
        if ($status !== 'neu') {
            db()->rollBack();
            if ($status === 'doppelt') flash('Diese Runde war schon gebucht – sie wurde nicht noch einmal gezählt.');
            else flash('Die Seite war nicht mehr aktuell, es wurde nichts gebucht. Bitte noch einmal antippen.', 'err');
            redirect('index.php?konto=' . $kontoId);
        }
        foreach ($items as $aid => $menge) {
            $aid = (int)$aid; $menge = (int)$menge;
            if (!isset($artikel[$aid]) || $menge < 1 || $menge > 50) continue;
            $a = $artikel[$aid];
            q('INSERT INTO buchungen (vorgang, konto_id, erfasst_von, artikel_id, artikel_name, menge, preis_cent, created_at) VALUES (?,?,?,?,?,?,?,?)',
                [$vorgang, $kontoId, $u['id'], $aid, $a['name'], $menge, $a['preis_cent'], now()]);
            $summe += $menge * (int)$a['preis_cent'];
            $stueck += $menge;
        }
        db()->commit();

        if ($stueck === 0) {
            flash('Nichts gebucht.', 'err');
        } else {
            $wer = $kontoId === $u['id'] ? 'dein Konto' : full_name(q('SELECT vorname, nachname FROM mitglieder WHERE id = ?', [$kontoId])->fetch());
            flash("$stueck " . ($stueck === 1 ? 'Strich' : 'Striche') . ' (' . euro($summe) . ") auf $wer gebucht.", 'ok', ['undo' => $vorgang]);
        }
        redirect('index.php?konto=' . $kontoId);
    }

    if ($action === 'storno_vorgang') {
        $ids = q('SELECT id FROM buchungen WHERE vorgang = ?', [(string)($_POST['vorgang'] ?? '')])->fetchAll(PDO::FETCH_COLUMN);
        $n = storno_buchungen($u, $ids);
        flash($n ? 'Buchung rückgängig gemacht.' : 'Stornieren nicht (mehr) möglich.', $n ? 'ok' : 'err');
        redirect('index.php');
    }

    if ($action === 'storno') {
        $n = storno_buchungen($u, [(int)($_POST['id'] ?? 0)]);
        flash($n ? 'Strich storniert.' : 'Stornieren nicht (mehr) möglich.', $n ? 'ok' : 'err');
        redirect(local_url((string)($_POST['zurueck'] ?? '')));
    }
}

// ---------- Anzeige ----------
$konten  = bookable_accounts($u);
$kontoId = (int)($_GET['konto'] ?? $u['id']);
if (!can_book_for($u, $kontoId)) $kontoId = $u['id'];

$artikel = q('SELECT * FROM artikel WHERE aktiv = 1 ORDER BY sort, name')->fetchAll();
$gruppen = [];
foreach ($artikel as $a) $gruppen[$a['kategorie']][] = $a;

// Virtuelle Kategorie „Häufig gebucht“: eigene Favoriten (120 Tage), aufgefüllt mit den Vereins-Favoriten (30 Tage)
$proId = array_column($artikel, null, 'id');
$seit120 = date('Y-m-d', strtotime('-120 days'));
$seit30  = date('Y-m-d', strtotime('-30 days'));
$favIds = q("SELECT artikel_id FROM buchungen WHERE erfasst_von = ? AND storniert_at IS NULL AND created_at >= ?
             GROUP BY artikel_id ORDER BY SUM(menge) DESC LIMIT 6", [$u['id'], $seit120])->fetchAll(PDO::FETCH_COLUMN);
if (count($favIds) < 6) {
    $verein = q("SELECT artikel_id FROM buchungen WHERE storniert_at IS NULL AND created_at >= ?
                 GROUP BY artikel_id ORDER BY SUM(menge) DESC LIMIT 12", [$seit30])->fetchAll(PDO::FETCH_COLUMN);
    $favIds = array_slice(array_values(array_unique(array_merge($favIds, $verein))), 0, 6);
}
$favoriten = [];
foreach ($favIds as $fid) if (isset($proId[$fid])) $favoriten[] = $proId[$fid];
if (count($favoriten) >= 2) $gruppen = ['★ Häufig gebucht' => $favoriten] + $gruppen;

$letzte = q("SELECT b.*, k.vorname AS k_vn, k.nachname AS k_nn, e.vorname AS e_vn, e.nachname AS e_nn
             FROM buchungen b
             JOIN mitglieder k ON k.id = b.konto_id
             JOIN mitglieder e ON e.id = b.erfasst_von
             WHERE b.erfasst_von = ? OR b.konto_id = ?
             ORDER BY b.created_at DESC, b.id DESC LIMIT 12", [$u['id'], $u['id']])->fetchAll();

// Stand des gerade gewählten Kontos (eigenes oder fremdes)
$saldo = saldo($kontoId);
$kontoName = $kontoId === $u['id'] ? null : full_name(q('SELECT vorname, nachname FROM mitglieder WHERE id = ?', [$kontoId])->fetch());
$mehrereKonten = count($konten['freigegeben']) + count($konten['alle']) > 0;

page_header('Striche machen', 'buchen', $u);
?>
<section class="konto-wahl card">
  <div class="row between">
    <div>
      <?php if ($kontoName === null): ?>
        <div class="muted small">Dein laufender Stand</div>
        <a href="konto.php" class="saldo <?= $saldo < 0 ? 'neg' : 'pos' ?>"><?= euro($saldo) ?></a>
      <?php else: ?>
        <div class="muted small">Laufender Stand von <strong><?= h($kontoName) ?></strong></div>
        <?php if (is_admin($u)): ?>
          <a href="konto.php?id=<?= $kontoId ?>" class="saldo <?= $saldo < 0 ? 'neg' : 'pos' ?>"><?= euro($saldo) ?></a>
        <?php else: ?>
          <span class="saldo <?= $saldo < 0 ? 'neg' : 'pos' ?>"><?= euro($saldo) ?></span>
        <?php endif; ?>
      <?php endif; ?>
    </div>
    <?php if ($mehrereKonten): ?>
    <label class="buchen-fuer">
      <span class="muted small">Striche für</span>
      <select id="konto" onchange="location='index.php?konto='+this.value">
        <option value="<?= $u['id'] ?>" <?= $kontoId === $u['id'] ? 'selected' : '' ?>>mich selbst</option>
        <?php if ($konten['freigegeben']): ?>
          <optgroup label="Freigegeben für mich"><?= member_options($konten['freigegeben'], $kontoId) ?></optgroup>
        <?php endif; ?>
        <?php if ($konten['alle']): ?>
          <optgroup label="Alle Mitglieder (Thekendienst)"><?= member_options($konten['alle'], $kontoId) ?></optgroup>
        <?php endif; ?>
      </select>
    </label>
    <?php endif; ?>
  </div>
  <?php if ($kontoId !== $u['id']): ?>
    <div class="hinweis">Du buchst gerade auf ein <strong>fremdes Konto</strong>. Es wird vermerkt, dass du die Striche gemacht hast.</div>
  <?php endif; ?>
</section>

<?php if (!$artikel): ?>
  <p class="card">Noch keine Artikel angelegt.</p>
<?php endif; ?>

<?php foreach ($gruppen as $kat => $liste): ?>
  <h2 class="kat <?= str_starts_with($kat, '★') ? 'fav' : '' ?>"><?= h($kat) ?></h2>
  <div class="artikel-grid">
    <?php foreach ($liste as $a): ?>
      <button type="button" class="artikel" data-id="<?= (int)$a['id'] ?>" data-preis="<?= (int)$a['preis_cent'] ?>">
        <span class="name"><?= h($a['name']) ?></span>
        <span class="preis"><?= euro((int)$a['preis_cent']) ?></span>
        <span class="anzahl" hidden>0</span>
        <span class="minus" role="button" aria-label="einen weniger" hidden>−</span>
      </button>
    <?php endforeach; ?>
  </div>
<?php endforeach; ?>

<form method="post" id="korb" class="korb" hidden>
  <?= csrf_field() ?>
  <?= vorgang_feld() ?>
  <input type="hidden" name="action" value="buchen">
  <input type="hidden" name="konto_id" value="<?= $kontoId ?>">
  <input type="hidden" name="items" id="items" value="{}">
  <button type="button" class="btn light" id="korb-leeren">Leeren</button>
  <button class="btn big" id="korb-buchen">
    <span id="korb-stueck">0</span> Striche · <span id="korb-summe">0,00 €</span> buchen
  </button>
</form>

<?php if ($letzte): ?>
<section class="card">
  <h2>Deine letzten Striche</h2>
  <ul class="buchungsliste">
    <?php foreach ($letzte as $b):
      $fremd = (int)$b['konto_id'] !== (int)$b['erfasst_von']; ?>
      <li class="<?= $b['storniert_at'] ? 'storniert' : '' ?>">
        <div>
          <strong><?= (int)$b['menge'] ?>× <?= h($b['artikel_name']) ?></strong>
          <span class="muted"><?= euro((int)$b['menge'] * (int)$b['preis_cent']) ?></span><br>
          <small class="muted">
            <?= dt($b['created_at'], 'd.m. H:i') ?>
            <?php if ($fremd): ?>
              · <?= (int)$b['konto_id'] === $u['id'] ? 'erfasst von ' . h($b['e_vn'] . ' ' . $b['e_nn']) : 'für ' . h($b['k_vn'] . ' ' . $b['k_nn']) ?>
            <?php endif; ?>
            <?php if ($b['storniert_at']): ?> · storniert<?php endif; ?>
          </small>
        </div>
        <?php if (can_storno($u, $b)): ?>
          <form method="post" class="inline" onsubmit="return confirm('Diesen Strich stornieren?')">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="storno">
            <input type="hidden" name="id" value="<?= (int)$b['id'] ?>">
            <button class="btn small light">Storno</button>
          </form>
        <?php endif; ?>
      </li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>

<?php page_footer($u, 'buchen');
