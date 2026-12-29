<?php
require __DIR__ . '/inc/bootstrap.php';
$u = require_admin();

if (is_post()) {
    csrf_check();
    if (($_POST['action'] ?? '') === 'speichern') {
        foreach ((array)($_POST['a'] ?? []) as $id => $a) {
            $preis = parse_euro((string)($a['preis'] ?? ''));
            $name  = trim($a['name'] ?? '');
            if ($name === '' || $preis === null || $preis < 0) continue;
            q('UPDATE artikel SET name=?, kategorie=?, preis_cent=?, sort=?, aktiv=? WHERE id=?',
                [$name, trim($a['kategorie'] ?? '') ?: 'Sonstiges', $preis, (int)($a['sort'] ?? 0), !empty($a['aktiv']) ? 1 : 0, (int)$id]);
        }
        flash('Artikel gespeichert. Neue Preise gelten ab jetzt – alte Buchungen behalten ihren Preis.');
    }
    if (($_POST['action'] ?? '') === 'neu') {
        $preis = parse_euro((string)($_POST['preis'] ?? ''));
        $name  = trim($_POST['name'] ?? '');
        if ($name !== '' && $preis !== null && $preis >= 0) {
            $sort = (int)q('SELECT COALESCE(MAX(sort),0) + 10 FROM artikel')->fetchColumn();
            q('INSERT INTO artikel (name, kategorie, preis_cent, sort) VALUES (?,?,?,?)', [$name, trim($_POST['kategorie'] ?? '') ?: 'Sonstiges', $preis, $sort]);
            flash("„$name“ angelegt.");
        } else {
            flash('Bitte Name und Preis angeben.', 'err');
        }
    }
    redirect('admin-artikel.php');
}

$artikel = q('SELECT * FROM artikel ORDER BY sort, name')->fetchAll();
$kategorien = array_values(array_unique(array_column($artikel, 'kategorie')));

page_header('Artikel', 'admin-artikel.php', $u, true);
?>
<datalist id="kats"><?php foreach ($kategorien as $k): ?><option value="<?= h($k) ?>"><?php endforeach; ?></datalist>

<section class="card">
  <h1>Artikel & Preise</h1>
  <p class="muted small">Reihenfolge über „Pos.“ (kleinere Zahl = weiter oben). Artikel nicht löschen, sondern deaktivieren – dann bleiben alte Buchungen sauber.</p>
  <form method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="speichern">
    <div class="scroll">
    <table class="tbl edit">
      <thead><tr><th>Pos.</th><th>Name</th><th>Kategorie</th><th>Preis €</th><th>aktiv</th></tr></thead>
      <tbody>
      <?php foreach ($artikel as $a): $i = (int)$a['id']; ?>
        <tr class="<?= $a['aktiv'] ? '' : 'storniert' ?>">
          <td><input name="a[<?= $i ?>][sort]" value="<?= (int)$a['sort'] ?>" inputmode="numeric" class="w-xs"></td>
          <td><input name="a[<?= $i ?>][name]" value="<?= h($a['name']) ?>" required></td>
          <td><input name="a[<?= $i ?>][kategorie]" value="<?= h($a['kategorie']) ?>" list="kats" class="w-s"></td>
          <td><input name="a[<?= $i ?>][preis]" value="<?= number_format($a['preis_cent'] / 100, 2, ',', '') ?>" inputmode="decimal" class="w-xs"></td>
          <td class="center"><input type="checkbox" name="a[<?= $i ?>][aktiv]" value="1" <?= $a['aktiv'] ? 'checked' : '' ?>></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
    <button class="btn">Alle speichern</button>
  </form>
</section>

<section class="card">
  <h2>Neuer Artikel</h2>
  <form method="post" class="form">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="neu">
    <label>Name <input name="name" required placeholder="z. B. Aperol Spritz"></label>
    <label>Kategorie <input name="kategorie" list="kats" placeholder="Bier / Alkoholfrei / Essen …"></label>
    <label>Preis € <input name="preis" required inputmode="decimal" placeholder="1,80"></label>
    <button class="btn">Anlegen</button>
  </form>
</section>
<?php page_footer($u, 'admin');
