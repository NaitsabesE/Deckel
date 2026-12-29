<?php

function page_header(string $title, string $active = '', ?array $u = null, bool $adminNav = false): void
{
    $app = cfg('app_titel', 'Deckel');
    $verein = cfg('vereinsname', '');
    $f = flash();
    ?><!DOCTYPE html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="<?= h(farben()['haupt']) ?>">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="<?= h($app) ?>">
<title><?= h($title) ?> · <?= h($app) ?></title>
<link rel="manifest" href="manifest.php">
<link rel="icon" href="<?= h(icon_url(192)) ?>" type="image/png">
<link rel="apple-touch-icon" href="<?= h(icon_url(180)) ?>">
<link rel="stylesheet" href="assets/style.css?v=11">
<?= farben_css() ?></head>
<body class="<?= $u ? 'mit-nav' : 'gast' ?>">
<header class="topbar">
  <div class="topzeile">
    <a class="brand" href="index.php" title="Zu den Strichen">
      <span class="logo" aria-hidden="true"><?= ball_svg() ?></span>
      <span><strong><?= h($app) ?></strong><?php if ($verein): ?><small><?= h($verein) ?></small><?php endif; ?></span>
    </a>
    <?php if ($u): ?>
      <a class="user" href="profil.php" title="Profil"><?= h($u['vorname']) ?></a>
    <?php endif; ?>
  </div>
  <?php if ($u):
    $haupt = in_array($active, ['buchen', 'konto', 'freigaben'], true) ? $active : (str_starts_with($active, 'admin') || $adminNav ? 'admin' : '');
    $tabs = ['index.php' => ['buchen', 'plus', 'Striche'], 'konto.php' => ['konto', 'list', 'Mein Konto'], 'freigaben.php' => ['freigaben', 'users', 'Freigaben']];
    if (is_admin($u)) $tabs['admin-abrechnen.php'] = ['admin', 'chart', 'Verwaltung']; ?>
  <nav class="hauptnav">
    <?php foreach ($tabs as $href => [$key, $ic, $label]): ?>
      <a href="<?= $href ?>" class="<?= $haupt === $key ? 'on' : '' ?>"><?= icon($ic) ?><span><?= $label ?></span></a>
    <?php endforeach; ?>
  </nav>
  <?php endif; ?>
</header>
<?php if ($adminNav && $u && is_admin($u)):
  $subnav = ['admin-abrechnen.php' => 'Abrechnen', 'admin-abrechnung.php' => 'Auswertung', 'admin-verbrauch.php' => 'Verbrauch', 'admin-bestand.php' => 'Bestand' . (bestand_knapp() ? ' •' : ''), 'admin-buchungen.php' => 'Buchungen', 'admin-mitglieder.php' => 'Mitglieder', 'admin-artikel.php' => 'Artikel', 'admin-qr.php' => 'QR-Aushang', 'admin-sicherung.php' => 'Sicherung' . (sicherung_problem() ? ' •' : ''), 'admin-einstellungen.php' => 'Einstellungen'];
  $subnav['admin-fehler.php'] = 'Protokoll' . (@filesize(fehler_log_pfad()) > 0 ? ' •' : ''); ?>
<nav class="subnav">
  <?php foreach ($subnav as $href => $label): ?>
    <a href="<?= $href ?>" class="<?= $active === $href ? 'on' : '' ?>"><?= $label ?></a>
  <?php endforeach; ?>
</nav>
<?php endif; ?>
<main class="wrap">
<?php if ($f): ?>
  <div class="flash <?= h($f['type']) ?>">
    <span><?= h($f['msg']) ?></span>
    <?php if (!empty($f['undo'])): ?>
      <form method="post" action="index.php" class="inline">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="storno_vorgang">
        <input type="hidden" name="vorgang" value="<?= h($f['undo']) ?>">
        <button class="btn small light">Rückgängig</button>
      </form>
    <?php endif; ?>
  </div>
<?php endif;
}

function page_footer(?array $u = null, string $active = ''): void
{
    ?>
</main>
<script src="assets/app.js?v=5"></script>
</body>
</html>
<?php
}

function ball_svg(): string
{
    return '<svg viewBox="0 0 32 32" width="28" height="28"><circle cx="16" cy="16" r="14" fill="var(--auf)"/>'
         . '<path d="M5 8c6 4 6 12 0 16M27 8c-6 4-6 12 0 16" stroke="var(--haupt)" stroke-width="2.2" fill="none"/></svg>';
}

function icon(string $name): string
{
    $p = [
        'plus'  => '<path d="M12 5v14M5 12h14"/>',
        'list'  => '<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>',
        'users' => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
        'chart' => '<path d="M3 3v18h18"/><path d="M7 15l4-4 3 3 6-6"/>',
        'trash' => '<path d="M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6M10 11v6M14 11v6"/>',
    ][$name] ?? '';
    return '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' . $p . '</svg>';
}
