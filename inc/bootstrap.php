<?php
declare(strict_types=1);

// ---------- Fehlerbehandlung: nichts Technisches an den Browser, alles ins Protokoll ----------
ini_set('display_errors', '0');
ini_set('log_errors', '0');   // wir schreiben selbst ins Sicherungsverzeichnis
error_reporting(E_ALL);

function fehler_log_dir(): string
{
    $d = __DIR__ . '/../sicherungen';
    if (!is_dir($d)) @mkdir($d, 0770, true);
    if (!is_file($d . '/.htaccess')) @file_put_contents($d . '/.htaccess', "Require all denied\n");
    if (!is_file($d . '/index.html')) @file_put_contents($d . '/index.html', '');
    return $d;
}

function fehler_log_pfad(): string
{
    return fehler_log_dir() . '/fehler.log';
}

function fehler_notieren(string $typ, string $msg, string $datei = '', int $zeile = 0): void
{
    $pfad = fehler_log_pfad();
    if (@is_file($pfad) && @filesize($pfad) > 512000) @rename($pfad, $pfad . '.1');   // einmal rotieren
    $eintrag = sprintf("[%s] %s: %s%s | %s %s\n",
        date('Y-m-d H:i:s'), $typ, str_replace(["\r", "\n"], ' ', $msg),
        $datei !== '' ? " ($datei:$zeile)" : '',
        $_SERVER['REQUEST_METHOD'] ?? '-', $_SERVER['REQUEST_URI'] ?? '-');
    @file_put_contents($pfad, $eintrag, FILE_APPEND | LOCK_EX);
}

/** Fehlgeschlagene Anmeldung protokollieren: sicherungen/anmeldungen.log (von außen gesperrt), Anzeige unter Admin → Protokoll */
function anmeldung_protokollieren(string $login, string $grund): void
{
    $pfad = fehler_log_dir() . '/anmeldungen.log';
    if (@is_file($pfad) && @filesize($pfad) > 512000) @rename($pfad, $pfad . '.1');
    $ip  = $_SERVER['REMOTE_ADDR'] ?? '-';
    $xff = trim(explode(',', (string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''))[0]);
    $zeile = sprintf("[%s] Anmeldung fehlgeschlagen: \"%s\" | %s | IP %s%s | %s | %s\n", date('Y-m-d H:i:s'),
        str_replace(["\r", "\n", '"'], ' ', mb_substr($login, 0, 80)), str_replace(["\r", "\n"], ' ', $grund),
        $ip, $xff !== '' ? " (weitergeleitet für $xff)" : '', $_SERVER['HTTP_HOST'] ?? '-',
        mb_substr(str_replace(["\r", "\n"], ' ', (string)($_SERVER['HTTP_USER_AGENT'] ?? '-')), 0, 120));
    @file_put_contents($pfad, $zeile, FILE_APPEND | LOCK_EX);
}

function fehler_seite_zeigen(): void
{
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=utf-8');
    }
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8">'
       . '<meta name="viewport" content="width=device-width, initial-scale=1"><title>Kurz nicht erreichbar</title>'
       . '<style>body{font:16px/1.5 system-ui,-apple-system,"Segoe UI",sans-serif;background:#f4f4f6;color:#222;margin:0;'
       . 'display:flex;min-height:100vh;align-items:center;justify-content:center}.k{background:#fff;border-radius:16px;'
       . 'box-shadow:0 6px 20px rgba(0,0,0,.12);padding:28px;max-width:360px;margin:16px;text-align:center}'
       . 'h1{font-size:1.2rem;margin:.2rem 0 .6rem}a{color:#222}</style></head><body><div class="k">'
       . '<h1>Gerade nicht erreichbar</h1><p>Es ist ein technisches Problem aufgetreten. Bitte versuch es gleich noch einmal.</p>'
       . '<p><a href="index.php">Neu laden</a></p></div></body></html>';
}

set_error_handler(function (int $no, string $str, string $datei = '', int $zeile = 0): bool {
    if (!(error_reporting() & $no)) return false;   // mit @ unterdrückte Fehler weiterhin ignorieren
    fehler_notieren('PHP', $str, $datei, $zeile);
    return true;   // nicht anzeigen; die Ausführung läuft wie gewohnt weiter
});

set_exception_handler(function (Throwable $e): void {
    fehler_notieren('Ausnahme', $e->getMessage(), $e->getFile(), $e->getLine());
    fehler_seite_zeigen();
    exit;
});

register_shutdown_function(function (): void {
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_RECOVERABLE_ERROR], true)) {
        fehler_notieren('Fatal', $e['message'], $e['file'], $e['line']);
        fehler_seite_zeigen();
    }
});

$cfgFile = __DIR__ . '/../config.php';
if (!is_file($cfgFile)) {
    header('Location: setup.php');
    exit;
}
$GLOBALS['CFG'] = require $cfgFile;

// ---------- Sicherheits-Header ----------
header_remove('X-Powered-By');
header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'self'");

const PW_MIN = 10;   // Mindestlänge für neue Passwörter
date_default_timezone_set(cfg('timezone', 'Europe/Berlin'));

function cfg(string $key, $default = null)
{
    return $GLOBALS['CFG'][$key] ?? $default;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            cfg('db_host', 'localhost'), (int)cfg('db_port', 3306), cfg('db_name'));
        $pdo = new PDO($dsn, cfg('db_user'), cfg('db_pass'), [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    }
    return $pdo;
}

function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

// ---------- Basis-Pfad & Session ----------
function base_path(): string
{
    $dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
    return rtrim($dir, '/') . '/';
}

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

function app_url(): string
{
    $u = (string)cfg('base_url', '');
    if ($u !== '') return rtrim($u, '/') . '/';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return (is_https() ? 'https' : 'http') . '://' . $host . base_path();
}

ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_name('strichliste_sid');
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => base_path(),
    'secure'   => is_https(),
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

// ---------- Helfer ----------
function h($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function euro(int $cent): string
{
    $neg = $cent < 0;
    $s = number_format(abs($cent) / 100, 2, ',', '.') . ' €';
    return $neg ? '−' . $s : $s;
}

function parse_euro(string $s): ?int
{
    $s = trim(str_replace(['€', ' '], '', $s));
    if ($s === '') return null;
    if (str_contains($s, ',')) $s = str_replace(['.', ','], ['', '.'], $s);
    if (!is_numeric($s)) return null;
    return (int)round((float)$s * 100);
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

function dt(string $mysql, string $fmt = 'd.m.Y H:i'): string
{
    return date($fmt, strtotime($mysql));
}

function wochentag(string $date): string
{
    return ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'][(int)date('w', strtotime($date))];
}

function redirect(string $to): void
{
    header('Location: ' . $to);
    exit;
}

/** Nur lokale Seiten dieser App als Rücksprungziel zulassen */
function local_url(string $url, string $default = 'index.php'): string
{
    return preg_match('/^[a-z0-9\-]+\.php(\?[^\r\n]*)?$/i', $url) ? $url : $default;
}

function flash(?string $msg = null, string $type = 'ok', array $extra = []): ?array
{
    if ($msg !== null) {
        $_SESSION['flash'] = ['msg' => $msg, 'type' => $type] + $extra;
        return null;
    }
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
}

function csrf_check(): void
{
    if (!hash_equals(csrf_token(), (string)($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('Sitzung abgelaufen – bitte Seite neu laden.');
    }
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function full_name(array $m): string
{
    return trim($m['vorname'] . ' ' . $m['nachname']);
}

// ---------- Anmeldung ----------
const REMEMBER_COOKIE = 'strichliste_remember';

function set_remember_cookie(string $value, int $expires): void
{
    setcookie(REMEMBER_COOKIE, $value, [
        'expires'  => $expires,
        'path'     => base_path(),
        'secure'   => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

/**
 * Fingerabdruck des aktuellen Passworts. Ändert es sich (hier oder im Buchungssystem), gelten alte Anmeldungen nicht mehr.
 * '' = Zugang im Buchungssystem gesperrt/gelöscht, null = Buchungssystem gerade nicht erreichbar.
 */
function anmelde_signatur(array $m): ?string
{
    if (!ep3_verknuepft($m)) return hash('sha256', 'lokal|' . $m['pass_hash']);
    try {
        $ep = ep3_benutzer_per_uid((int)$m['ep3_uid']);
    } catch (Throwable $e) { return null; }
    return $ep && in_array($ep['status'], EP3_ERLAUBT, true) ? hash('sha256', 'ep3|' . ep3_pw_signatur($ep)) : '';
}

function login_user(int $id, bool $remember): void
{
    session_regenerate_id(true);
    $_SESSION['uid'] = $id;
    $sig = anmelde_signatur(q('SELECT * FROM mitglieder WHERE id = ?', [$id])->fetch());
    $_SESSION['sig'] = $sig; $_SESSION['sig_zeit'] = time();
    q('UPDATE mitglieder SET last_login = ? WHERE id = ?', [now(), $id]);
    if ($remember) {
        $days      = (int)cfg('remember_days', 40);
        $selector  = bin2hex(random_bytes(12));
        $validator = bin2hex(random_bytes(32));
        $expires   = time() + $days * 86400;
        q('INSERT INTO login_tokens (mitglied_id, selector, validator_hash, expires_at, created_at, pw_sig) VALUES (?,?,?,?,?,?)',
            [$id, $selector, hash('sha256', $validator), date('Y-m-d H:i:s', $expires), now(), $sig]);
        set_remember_cookie($selector . ':' . $validator, $expires);
    }
}

function logout_user(bool $allDevices = false): void
{
    $uid = $_SESSION['uid'] ?? null;
    if (!empty($_COOKIE[REMEMBER_COOKIE])) {
        [$sel] = explode(':', (string)$_COOKIE[REMEMBER_COOKIE] . ':');
        q('DELETE FROM login_tokens WHERE selector = ?', [$sel]);
        set_remember_cookie('', time() - 3600);
    }
    if ($allDevices && $uid) q('DELETE FROM login_tokens WHERE mitglied_id = ?', [$uid]);
    $_SESSION = [];
    session_regenerate_id(true);
}

function try_remember_login(): void
{
    if (!empty($_SESSION['uid']) || empty($_COOKIE[REMEMBER_COOKIE])) return;
    $parts = explode(':', (string)$_COOKIE[REMEMBER_COOKIE]);
    if (count($parts) !== 2) return;
    [$sel, $val] = $parts;
    $row = q('SELECT t.*, m.status, m.pass_hash, m.ep3_uid FROM login_tokens t JOIN mitglieder m ON m.id = t.mitglied_id WHERE t.selector = ?', [$sel])->fetch();
    if (!$row || $row['expires_at'] < now() || !hash_equals($row['validator_hash'], hash('sha256', $val)) || $row['status'] !== 'aktiv') {
        if ($row) q('DELETE FROM login_tokens WHERE id = ?', [$row['id']]);
        set_remember_cookie('', time() - 3600);
        return;
    }
    $sig = anmelde_signatur($row);
    if ($sig === '' || ($sig !== null && $row['pw_sig'] !== null && !hash_equals($row['pw_sig'], $sig))) {
        q('DELETE FROM login_tokens WHERE id = ?', [$row['id']]);   // Passwort geändert oder Zugang gesperrt
        set_remember_cookie('', time() - 3600);
        return;
    }
    if ($row['pw_sig'] === null && $sig !== null) q('UPDATE login_tokens SET pw_sig = ? WHERE id = ?', [$sig, $row['id']]);
    session_regenerate_id(true);
    $_SESSION['uid'] = (int)$row['mitglied_id'];
    $_SESSION['sig'] = $sig; $_SESSION['sig_zeit'] = time();
}

/** Laufende Sitzung gegen das aktuelle Passwort prüfen (Buchungssystem nur alle 5 Minuten) */
function sitzung_gueltig(array $m): bool
{
    if (ep3_verknuepft($m) && isset($_SESSION['sig']) && time() - (int)($_SESSION['sig_zeit'] ?? 0) < 300) return true;
    $sig = anmelde_signatur($m);
    if ($sig === null) return true;
    if ($sig === '' || (isset($_SESSION['sig']) && !hash_equals($_SESSION['sig'], $sig))) return false;
    $_SESSION['sig'] = $sig; $_SESSION['sig_zeit'] = time();
    return true;
}

function current_user(): ?array
{
    static $user = false;
    if ($user !== false) return $user;
    try_remember_login();
    $user = null;
    if (!empty($_SESSION['uid'])) {
        $u = q('SELECT * FROM mitglieder WHERE id = ?', [$_SESSION['uid']])->fetch();
        if ($u && $u['status'] === 'aktiv' && sitzung_gueltig($u)) {
            $u['id'] = (int)$u['id'];
            $user = $u;
        } else {
            $_SESSION = [];
        }
    }
    return $user;
}

function require_login(): array
{
    $u = current_user();
    if (!$u) redirect('login.php');
    return $u;
}

function is_admin(array $u): bool { return $u['rolle'] === 'admin'; }
function is_theke(array $u): bool { return in_array($u['rolle'], ['theke', 'admin'], true); }

function require_admin(): array
{
    $u = require_login();
    if (!is_admin($u)) { http_response_code(403); exit('Nur für Admins.'); }
    return $u;
}

// ---------- Rechte ----------
function can_book_for(array $u, int $kontoId): bool
{
    if ($kontoId === $u['id']) return true;
    $ziel = q("SELECT status FROM mitglieder WHERE id = ?", [$kontoId])->fetchColumn();
    if ($ziel !== 'aktiv') return false;
    if (is_theke($u)) return true;
    return (bool)q('SELECT 1 FROM freigaben WHERE konto_id = ? AND helfer_id = ?', [$kontoId, $u['id']])->fetchColumn();
}

/** Liefert [ 'eigen' => [..], 'freigegeben' => [...], 'alle' => [...] ] */
function bookable_accounts(array $u): array
{
    $frei = q("SELECT m.id, m.vorname, m.nachname FROM freigaben f JOIN mitglieder m ON m.id = f.konto_id
               WHERE f.helfer_id = ? AND m.status = 'aktiv' ORDER BY m.nachname, m.vorname", [$u['id']])->fetchAll();
    $alle = [];
    if (is_theke($u)) {
        $alle = q("SELECT id, vorname, nachname FROM mitglieder WHERE status = 'aktiv' AND id <> ? ORDER BY nachname, vorname", [$u['id']])->fetchAll();
    }
    return ['eigen' => [$u], 'freigegeben' => $frei, 'alle' => $alle];
}

function can_storno(array $u, array $b): bool
{
    if ($b['storniert_at'] !== null) return false;
    if (!empty($b['abrechnung_id'])) return false;   // festgeschrieben
    if (is_admin($u)) return true;
    $grenze = date('Y-m-d H:i:s', time() - 60 * (int)cfg('storno_minuten', 15));
    return ((int)$b['erfasst_von'] === $u['id'] || (int)$b['konto_id'] === $u['id']) && $b['created_at'] >= $grenze;
}

function storno_buchungen(array $u, array $ids): int
{
    $n = 0;
    foreach ($ids as $id) {
        $b = q('SELECT * FROM buchungen WHERE id = ?', [(int)$id])->fetch();
        if ($b && can_storno($u, $b)) {
            q('UPDATE buchungen SET storniert_at = ?, storniert_von = ? WHERE id = ? AND storniert_at IS NULL', [now(), $u['id'], $b['id']]);
            $n++;
        }
    }
    return $n;
}

function saldo(int $mitgliedId): int
{
    // nur der offene (noch nicht abgerechnete) Zeitraum
    $verbrauch = (int)q('SELECT COALESCE(SUM(menge * preis_cent),0) FROM buchungen WHERE konto_id = ? AND storniert_at IS NULL AND abrechnung_id IS NULL', [$mitgliedId])->fetchColumn();
    $gezahlt   = (int)q('SELECT COALESCE(SUM(betrag_cent),0) FROM zahlungen WHERE mitglied_id = ? AND abrechnung_id IS NULL', [$mitgliedId])->fetchColumn();
    return $gezahlt - $verbrauch;
}

// ---------- Brute-Force-Schutz ----------
function client_ip(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    // Nur wenn die App hinter einem eigenen Reverse-Proxy läuft (config: proxy_ip_header => true)
    if (cfg('proxy_ip_header', false) && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $ip = trim(explode(',', (string)$_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
    }
    return substr($ip, 0, 45);
}

/** Zu viele Fehlversuche von dieser IP in den letzten 15 Minuten? */
function ip_gesperrt(string $art): bool
{
    try {
        $n = (int)q('SELECT COUNT(*) FROM login_versuche WHERE ip = ? AND art = ? AND zeit > ?',
                    [client_ip(), $art, date('Y-m-d H:i:s', time() - 900)])->fetchColumn();
    } catch (Throwable $e) { return false; }
    return $n >= (int)cfg('ip_max_fehlversuche', 30);
}

function ip_fehlversuch(string $art): void
{
    try {
        q('INSERT INTO login_versuche (ip, art, zeit) VALUES (?,?,?)', [client_ip(), $art, now()]);
        if (random_int(1, 50) === 1) q('DELETE FROM login_versuche WHERE zeit < ?', [date('Y-m-d H:i:s', time() - 86400)]);
    } catch (Throwable $e) {}
    usleep(random_int(400000, 900000));   // bremst automatisierte Versuche
}

/** Zugang entsperren (nach neuem Passwort oder durch Admin) */
function login_entsperren(int $mitgliedId): void
{
    q('UPDATE mitglieder SET fehlversuche = 0, login_gesperrt = NULL WHERE id = ?', [$mitgliedId]);
}

// ---------- Passwort-Reset ----------
/** Erzeugt einen einmaligen Reset-Link (alte offene Links des Mitglieds verfallen); liefert die URL */
function reset_link_erstellen(int $mitgliedId, ?int $erstelltVon): string
{
    $token = bin2hex(random_bytes(24));
    $stunden = (int)cfg('reset_stunden', 48);
    q('UPDATE passwort_tokens SET used_at = ? WHERE mitglied_id = ? AND used_at IS NULL', [now(), $mitgliedId]);
    q('INSERT INTO passwort_tokens (mitglied_id, token_hash, expires_at, created_at, erstellt_von) VALUES (?,?,?,?,?)',
        [$mitgliedId, hash('sha256', $token), date('Y-m-d H:i:s', time() + $stunden * 3600), now(), $erstelltVon]);
    q('UPDATE mitglieder SET reset_angefragt = NULL WHERE id = ?', [$mitgliedId]);
    return app_url() . 'passwort-neu.php?t=' . $token;
}

/** Gültigen Token-Datensatz (inkl. Mitglied) zum Klartext-Token liefern oder null */
function reset_token_pruefen(string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{48}$/', $token)) return null;
    $t = q("SELECT t.*, m.vorname, m.nachname, m.login, m.status FROM passwort_tokens t JOIN mitglieder m ON m.id = t.mitglied_id
            WHERE t.token_hash = ? AND t.used_at IS NULL AND t.expires_at > ?", [hash('sha256', $token), now()])->fetch();
    return ($t && $t['status'] === 'aktiv') ? $t : null;
}

/** CSV-Zeile schreiben; Texte, die Excel als Formel ausführen würde (=, +, -, @), werden entschärft */
function csv_zeile($out, array $werte): void
{
    fputcsv($out, array_map(fn($w) => is_string($w) && preg_match('/^[=+\-@\t\r]/', $w) && !preg_match('/^-?[\d.,]+$/', $w) ? "'" . $w : $w, $werte), ';');
}

function member_options(array $members, ?int $selected = null, string $empty = ''): string
{
    $out = $empty !== '' ? '<option value="">' . h($empty) . '</option>' : '';
    foreach ($members as $m) {
        $out .= '<option value="' . (int)$m['id'] . '"' . ((int)$m['id'] === $selected ? ' selected' : '') . '>'
              . h($m['nachname'] . ', ' . $m['vorname']) . '</option>';
    }
    return $out;
}

require __DIR__ . '/layout.php';
require __DIR__ . '/sicherung.php';
require __DIR__ . '/migrate.php';
require __DIR__ . '/vorgang.php';
require __DIR__ . '/qr.php';
require __DIR__ . '/bestand.php';
require __DIR__ . '/farben.php';
require __DIR__ . '/abrechnung.php';
require __DIR__ . '/ep3.php';

/** Eigene Registrierung möglich? (aus, wenn nur Benutzer aus dem Platzbuchungssystem erlaubt sind) */
function registrierung_offen(): bool
{
    return (bool)cfg('registrierung_offen', true) && !(ep3_aktiv() && ep3_einstellung('nur') === '1');
}

migrate();
// Name der App und des Vereins: Einstellungen gehen vor config.php
foreach (['app_titel', 'vereinsname'] as $k) {
    try { $w = setting($k); } catch (Throwable $e) { break; }
    if ($w !== null) $GLOBALS['CFG'][$k] = $w;
}
unset($k, $w);
sicherung_taeglich();
