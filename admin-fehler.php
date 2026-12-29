<?php
// Fehlerprotokoll: technische Meldungen, die sonst niemand sieht (statt Anzeige im Browser).
require __DIR__ . '/inc/bootstrap.php';
$u = require_admin();

if (is_post()) {
    csrf_check();
    if (($_POST['action'] ?? '') === 'anmeldungen_leeren') {
        @unlink(fehler_log_dir() . '/anmeldungen.log');
        @unlink(fehler_log_dir() . '/anmeldungen.log.1');
        flash('Anmeldeprotokoll geleert.');
    }
    if (($_POST['action'] ?? '') === 'leeren') {
        @unlink(fehler_log_pfad());
        @unlink(fehler_log_pfad() . '.1');
        flash('Fehlerprotokoll geleert.');
    }
    redirect('admin-fehler.php');
}

$zeilen = [];
foreach ([fehler_log_pfad(), fehler_log_pfad() . '.1'] as $pfad) {
    if (is_file($pfad)) {
        foreach (file($pfad, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $z) $zeilen[] = $z;
    }
}
$zeilen = array_reverse($zeilen);          // neueste zuerst
$gesamt = count($zeilen);
$zeilen = array_slice($zeilen, 0, 300);    // nur die neuesten 300 anzeigen

// fehlgeschlagene Anmeldungen
$anm = [];
foreach ([fehler_log_dir() . '/anmeldungen.log.1', fehler_log_dir() . '/anmeldungen.log'] as $pfad) {
    if (is_file($pfad)) foreach (file($pfad, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $z) $anm[] = $z;
}
$anm = array_reverse($anm);
$anmGesamt = count($anm);
$anm = array_slice($anm, 0, 300);

page_header('Protokoll', 'admin-fehler.php', $u, true);
$problem = sicherung_problem();
?>
<?php if ($problem): ?><div class="flash err"><span><strong>Es kann nichts protokolliert werden.</strong> <?= h($problem) ?></span></div><?php endif; ?>
<section class="card">
  <div class="row between">
    <div>
      <h1>Fehlerprotokoll</h1>
      <p class="muted small">Technische Meldungen der App. Besuchern wird nur „Gerade nicht erreichbar“ angezeigt – die Einzelheiten landen hier. Ablage: <code>strichliste/sicherungen/fehler.log</code> (von außen gesperrt).</p>
    </div>
    <?php if ($gesamt): ?>
    <form method="post" onsubmit="return confirm('Protokoll wirklich leeren?')">
      <?= csrf_field() ?><input type="hidden" name="action" value="leeren">
      <button class="btn light small muell" title="Leeren" aria-label="Leeren"><?= icon('trash') ?></button>
    </form>
    <?php endif; ?>
  </div>

  <?php if (!$gesamt && $problem): ?>
    <p class="muted">Keine Einträge.</p>
  <?php elseif (!$gesamt): ?>
    <p class="pos"><strong>Keine Fehler protokolliert.</strong> Alles in Ordnung.</p>
  <?php else: ?>
    <p class="muted small"><?= $gesamt ?> Eintrag/Einträge<?= $gesamt > 300 ? ' – die neuesten 300 werden gezeigt' : '' ?>.</p>
    <div class="scroll">
      <table class="tbl">
        <tbody>
        <?php foreach ($zeilen as $z):
          $typ = preg_match('/\]\s*(Fatal|Ausnahme|PHP)\b/', $z, $mm) ? $mm[1] : '';
          $klasse = $typ === 'PHP' ? 'hell' : 'rot'; ?>
          <tr><td class="small" style="word-break:break-word"><?= h($z) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<section class="card">
  <div class="row between">
    <div>
      <h1>Fehlgeschlagene Anmeldungen</h1>
      <p class="muted small">Jeder fehlgeschlagene oder gesperrte Anmeldeversuch mit Zeit, Benutzername, Grund und IP-Adresse. Ablage: <code>strichliste/sicherungen/anmeldungen.log</code> (von außen gesperrt).</p>
    </div>
    <?php if ($anmGesamt): ?>
    <form method="post" onsubmit="return confirm('Anmeldeprotokoll wirklich leeren?')">
      <?= csrf_field() ?><input type="hidden" name="action" value="anmeldungen_leeren">
      <button class="btn light small muell" title="Leeren" aria-label="Leeren"><?= icon('trash') ?></button>
    </form>
    <?php endif; ?>
  </div>
  <?php if (!$anmGesamt && $problem): ?>
    <p class="muted">Keine Einträge.</p>
  <?php elseif (!$anmGesamt): ?>
    <p class="pos"><strong>Keine fehlgeschlagenen Anmeldungen.</strong></p>
  <?php else: ?>
    <p class="muted small"><?= $anmGesamt ?> Eintrag/Einträge<?= $anmGesamt > 300 ? ' – die neuesten 300 werden gezeigt' : '' ?>.</p>
    <div class="scroll">
      <table class="tbl"><tbody>
      <?php foreach ($anm as $z): ?><tr><td class="small" style="word-break:break-word"><?= h($z) ?></td></tr><?php endforeach; ?>
      </tbody></table>
    </div>
  <?php endif; ?>
</section>
<?php page_footer($u, 'admin');
