<?php
require __DIR__ . '/inc/bootstrap.php';

if (current_user()) redirect('index.php');

$fehler = '';
$gesperrt = false;
$gesperrtEp3 = false;
$max = (int)cfg('max_fehlversuche', 10);
$ep3 = ep3_aktiv();

/** Fehlversuch am lokalen Mitglied zählen und ggf. sperren */
$fehlversuch = function (?array $m, ?array $ep) use ($max, &$gesperrt, &$gesperrtEp3): void {
    ip_fehlversuch('login');
    if (!$m) return;
    q('UPDATE mitglieder SET fehlversuche = fehlversuche + 1 WHERE id = ?', [$m['id']]);
    if ((int)q('SELECT fehlversuche FROM mitglieder WHERE id = ?', [$m['id']])->fetchColumn() >= $max) {
        q('UPDATE mitglieder SET login_gesperrt = ?, ep3_lock_sig = ?, reset_angefragt = COALESCE(reset_angefragt, ?) WHERE id = ?',
          [now(), $ep ? ep3_pw_signatur($ep) : null, now(), $m['id']]);
        $gesperrt = true;
        $gesperrtEp3 = (bool)$ep;
    }
};

if (is_post()) {
    csrf_check();
    $login = trim($_POST['login'] ?? '');
    $pw    = (string)($_POST['passwort'] ?? '');
    if (ip_gesperrt('login')) {
        $fehler = 'Zu viele Fehlversuche von diesem Gerät. Bitte in 15 Minuten erneut versuchen.';
    } else {
        $m  = q('SELECT * FROM mitglieder WHERE login = ?', [$login])->fetch() ?: null;
        $ep = null;
        if ($ep3) {
            try {
                $ep = ep3_benutzer_per_email($login);
                if (!$ep && $m && $m['ep3_uid']) $ep = ep3_benutzer_per_uid((int)$m['ep3_uid']);   // mit altem Benutzernamen angemeldet
                if ($ep) {
                    $konflikt = ep3_konflikt($ep);
                    if ($konflikt) { $m = $konflikt; $ep = null; }   // Admin/Theke ohne Verknüpfung: nur mit dem Strichlisten-Passwort
                    else $m = ep3_lokales_mitglied($ep);
                }
            } catch (Throwable $e) {
                $ep = null;
                error_log('Strichliste ep3: ' . $e->getMessage());
                if ($m && $m['ep3_uid']) $fehler = 'Das Platzbuchungssystem ist gerade nicht erreichbar. Bitte später erneut versuchen.';
            }
        }

        // Sperre: bei ep3-Benutzern automatisch aufheben, sobald das Passwort im Buchungssystem neu gesetzt wurde
        if (!$fehler && $m && $m['login_gesperrt'] && $ep && $m['ep3_lock_sig'] && !hash_equals($m['ep3_lock_sig'], ep3_pw_signatur($ep))) {
            login_entsperren((int)$m['id']);
            $m = q('SELECT * FROM mitglieder WHERE id = ?', [$m['id']])->fetch();
        }

        if ($fehler) {
            // Buchungssystem nicht erreichbar
        } elseif ($m && $m['login_gesperrt']) {
            ip_fehlversuch('login');
            $gesperrt = true;
            $gesperrtEp3 = (bool)$ep;
        } elseif ($ep) {
            // ---------- Anmeldung über das Buchungssystem ----------
            if (!ep3_passwort_ok($ep, $pw)) {
                $fehlversuch($m, $ep);
                if (!$gesperrt) $fehler = 'Anmeldung fehlgeschlagen. Bitte E-Mail und Passwort (wie im Platzbuchungssystem) prüfen.';
            } elseif (!in_array($ep['status'], EP3_ERLAUBT, true)) {
                $fehler = 'Dein Zugang im Platzbuchungssystem ist nicht aktiv.';
            } else {
                $id = ep3_uebernehmen($ep);
                $m = q('SELECT * FROM mitglieder WHERE id = ?', [$id])->fetch();
                if ($m['status'] === 'offen') {
                    $fehler = 'Dein Zugang ist eingerichtet, muss aber noch vom Vorstand/Thekenwart freigeschaltet werden.';
                } elseif ($m['status'] === 'gesperrt') {
                    $fehler = 'Dein Zugang zur Strichliste ist gesperrt.';
                } else {
                    if ((int)$m['fehlversuche'] > 0) q('UPDATE mitglieder SET fehlversuche = 0 WHERE id = ?', [$id]);
                    login_user($id, !empty($_POST['merken']));
                    redirect('index.php');
                }
            }
        } elseif (!$m || ($ep3 && $m['ep3_uid']) || !password_verify($pw, $m['pass_hash'])) {
            // ---------- lokale Anmeldung (ep3-verknüpfte Mitglieder nur über ep3) ----------
            $fehlversuch($m, null);
            if (!$gesperrt) $fehler = 'Anmeldung fehlgeschlagen. Bitte ' . ($ep3 ? 'E-Mail' : 'Benutzername') . ' und Passwort prüfen.';
        } elseif ($m['status'] === 'offen') {
            $fehler = 'Dein Zugang ist noch nicht freigeschaltet. Bitte beim Vorstand/Thekenwart melden.';
        } elseif ($m['status'] === 'gesperrt') {
            $fehler = 'Dein Zugang ist gesperrt.';
        } else {
            if (password_needs_rehash($m['pass_hash'], PASSWORD_DEFAULT)) {
                q('UPDATE mitglieder SET pass_hash = ? WHERE id = ?', [password_hash($pw, PASSWORD_DEFAULT), $m['id']]);
            }
            if ((int)$m['fehlversuche'] > 0) q('UPDATE mitglieder SET fehlversuche = 0 WHERE id = ?', [$m['id']]);
            login_user((int)$m['id'], !empty($_POST['merken']));
            redirect('index.php');
        }
    }
}

// jede fehlgeschlagene Anmeldung protokollieren (Admin → Protokoll)
if (is_post() && ($fehler !== '' || $gesperrt)) anmeldung_protokollieren((string)($login ?? ''), $gesperrt ? 'Zugang gesperrt (zu viele Fehlversuche)' : $fehler);

$ep3Url = ep3_einstellung('url');
page_header('Anmelden');
?>
<section class="card narrow">
  <h1>Anmelden</h1>
  <?php if ($gesperrt): ?>
    <div class="flash err">Dieser Zugang wurde nach <?= $max ?> Fehlversuchen gesperrt. Anmelden geht erst wieder mit einem neuen Passwort.</div>
    <?php if ($gesperrtEp3): ?>
      <p>Setze dein Passwort im <strong>Platzbuchungssystem</strong> über „Passwort vergessen“ neu – danach kannst du dich hier mit dem neuen Passwort wieder anmelden.</p>
      <?php if ($ep3Url): ?><p><a class="btn" href="<?= h($ep3Url) ?>" target="_blank" rel="noopener">Zum Platzbuchungssystem</a></p><?php endif; ?>
    <?php else: ?>
      <p>Der Vorstand/Thekenwart wurde informiert und schickt dir einen Link zum Zurücksetzen.</p>
      <p><a class="btn" href="passwort-vergessen.php">Passwort zurücksetzen lassen</a></p>
    <?php endif; ?>
  <?php endif; ?>
  <?php if ($fehler): ?><div class="flash err"><?= h($fehler) ?></div><?php endif; ?>
  <?php if ($ep3): ?><p class="muted small">Melde dich mit deiner <strong>E-Mail und deinem Passwort vom Platzbuchungssystem</strong> an.</p><?php endif; ?>
  <form method="post" class="form">
    <?= csrf_field() ?>
    <label><?= $ep3 ? 'E-Mail' : 'E-Mail / Benutzername' ?>
      <input name="login" required autocomplete="username" autocapitalize="none" <?= $ep3 ? 'inputmode="email"' : '' ?> value="<?= h($_POST['login'] ?? '') ?>">
    </label>
    <label>Passwort
      <input name="passwort" type="password" required autocomplete="current-password">
    </label>
    <label class="check">
      <input type="checkbox" name="merken" value="1" checked>
      <span><?= (int)cfg('remember_days', 40) ?> Tage angemeldet bleiben</span>
    </label>
    <button class="btn big">Anmelden</button>
  </form>
  <p class="center"><a href="<?= $ep3 && $ep3Url ? h($ep3Url) : 'passwort-vergessen.php' ?>"<?= $ep3 && $ep3Url ? ' target="_blank" rel="noopener"' : '' ?>>Passwort vergessen?</a></p>
  <?php if (registrierung_offen()): ?>
    <p class="center muted">Noch kein Zugang? <a href="register.php">Jetzt registrieren</a></p>
  <?php endif; ?>
</section>
<?php page_footer();
