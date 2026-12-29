<?php
require __DIR__ . '/inc/bootstrap.php';
$u = require_login();

if (is_post()) {
    csrf_check();
    $action = $_POST['action'] ?? '';
    if ($action === 'hinzufuegen') {
        $hid = (int)($_POST['helfer_id'] ?? 0);
        $ok = $hid !== $u['id'] && q("SELECT 1 FROM mitglieder WHERE id = ? AND status = 'aktiv'", [$hid])->fetchColumn();
        if ($ok) {
            q('INSERT IGNORE INTO freigaben (konto_id, helfer_id, created_at) VALUES (?,?,?)', [$u['id'], $hid, now()]);
            flash('Freigabe erteilt.');
        }
    } elseif ($action === 'entfernen') {
        q('DELETE FROM freigaben WHERE konto_id = ? AND helfer_id = ?', [$u['id'], (int)($_POST['helfer_id'] ?? 0)]);
        flash('Freigabe entfernt.');
    } elseif ($action === 'zurueckgeben') {
        q('DELETE FROM freigaben WHERE konto_id = ? AND helfer_id = ?', [(int)($_POST['konto_id'] ?? 0), $u['id']]);
        flash('Du kannst auf dieses Konto nicht mehr buchen.');
    }
    redirect('freigaben.php');
}

$meineHelfer = q("SELECT m.id, m.vorname, m.nachname, f.created_at,
                    (SELECT COUNT(*) FROM buchungen b WHERE b.konto_id = f.konto_id AND b.erfasst_von = m.id AND b.storniert_at IS NULL) AS anzahl
                  FROM freigaben f JOIN mitglieder m ON m.id = f.helfer_id
                  WHERE f.konto_id = ? ORDER BY m.nachname, m.vorname", [$u['id']])->fetchAll();
$fuerMich = q("SELECT m.id, m.vorname, m.nachname FROM freigaben f JOIN mitglieder m ON m.id = f.konto_id
               WHERE f.helfer_id = ? AND m.status = 'aktiv' ORDER BY m.nachname, m.vorname", [$u['id']])->fetchAll();
$schonDrin = array_map('intval', array_column($meineHelfer, 'id'));
$kandidaten = array_filter(
    q("SELECT id, vorname, nachname FROM mitglieder WHERE status = 'aktiv' AND id <> ? ORDER BY nachname, vorname", [$u['id']])->fetchAll(),
    fn($m) => !in_array((int)$m['id'], $schonDrin, true)
);

page_header('Freigaben', 'freigaben', $u);
?>
<section class="card">
  <h1>Wer darf auf mein Konto buchen?</h1>
  <p class="muted">Diese Mitglieder dürfen Striche auf deine Rechnung machen – z. B. wer gerade zapft oder für dich mitbestellt. Jeder Strich wird mit Name und Uhrzeit protokolliert.</p>
  <?php if ($meineHelfer): ?>
    <ul class="buchungsliste">
      <?php foreach ($meineHelfer as $m): ?>
        <li>
          <div><strong><?= h(full_name($m)) ?></strong><br>
            <small class="muted">seit <?= dt($m['created_at'], 'd.m.Y') ?> · <?= (int)$m['anzahl'] ?> Buchungen für dich</small></div>
          <form method="post" class="inline" onsubmit="return confirm('Freigabe entfernen?')">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="entfernen">
            <input type="hidden" name="helfer_id" value="<?= (int)$m['id'] ?>">
            <button class="btn small light">Entfernen</button>
          </form>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php else: ?>
    <p><em>Noch niemand.</em></p>
  <?php endif; ?>

  <form method="post" class="form row-form">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="hinzufuegen">
    <input type="search" class="filter" data-target="helfer-select" placeholder="Name suchen …">
    <select name="helfer_id" id="helfer-select" required>
      <?= member_options($kandidaten, null, '– Mitglied auswählen –') ?>
    </select>
    <button class="btn">Freigeben</button>
  </form>
</section>

<section class="card">
  <h2>Auf diese Konten darf ich buchen</h2>
  <?php if ($fuerMich): ?>
    <ul class="buchungsliste">
      <?php foreach ($fuerMich as $m): ?>
        <li>
          <div><strong><?= h(full_name($m)) ?></strong></div>
          <div class="row">
            <a class="btn small" href="index.php?konto=<?= (int)$m['id'] ?>">Striche machen</a>
            <form method="post" class="inline" onsubmit="return confirm('Freigabe zurückgeben?')">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="zurueckgeben">
              <input type="hidden" name="konto_id" value="<?= (int)$m['id'] ?>">
              <button class="btn small light">Zurückgeben</button>
            </form>
          </div>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php else: ?>
    <p class="muted">Bisher hat dich niemand freigegeben.</p>
  <?php endif; ?>
  <?php if (is_theke($u)): ?>
    <p class="hinweis">Du hast Thekendienst-Rechte und kannst auf <strong>alle</strong> Konten buchen.</p>
  <?php endif; ?>
</section>

<?php page_footer($u, 'freigaben');
