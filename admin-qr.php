<?php
require __DIR__ . '/inc/bootstrap.php';
$u = require_admin();

$url  = app_url();
$code = (string)cfg('vereinscode', '');
$regUrl = $url . 'register.php' . ($code !== '' ? '?code=' . rawurlencode($code) : '');

page_header('QR-Aushang', 'admin-qr.php', $u, true);
?>
<section class="card noprint">
  <p class="muted">Diesen Aushang ausdrucken und an die Theke hängen. Der erste QR-Code führt zur Anmeldung, der zweite direkt zur Registrierung (mit Vereinscode). Die Adresse lässt sich in <code>config.php</code> unter <code>base_url</code> festlegen – sonst wird die Adresse genommen, unter der du diese Seite gerade aufrufst.</p>
  <button class="btn" onclick="window.print()">Drucken</button>
</section>

<section class="aushang">
  <div class="aushang-kopf">
    <span class="logo big"><?= ball_svg() ?></span>
    <div>
      <h1><?= h(cfg('app_titel', 'Deckel')) ?></h1>
      <p><?= h(cfg('vereinsname', '')) ?></p>
    </div>
  </div>
  <p class="aushang-text">Bier, Wurst &amp; Co. einfach mit dem Handy anschreiben.</p>
  <div class="qr-paar">
    <figure>
      <?= qr_svg($url) ?>
      <figcaption><strong>Anmelden &amp; Striche machen</strong><br><small><?= h($url) ?></small></figcaption>
    </figure>
    <?php if (registrierung_offen()): ?>
    <figure>
      <?= qr_svg($regUrl) ?>
      <figcaption><strong>Neu hier? Registrieren</strong><?php if ($code !== ''): ?><br><small>Vereinscode: <b><?= h($code) ?></b></small><?php endif; ?></figcaption>
    </figure>
    <?php endif; ?>
  </div>
  <p class="aushang-tipp">Tipp: Im Browser „Zum Home-Bildschirm“ wählen – dann hast du alles wie eine App griffbereit.</p>
</section>
<?php page_footer($u, 'admin');
