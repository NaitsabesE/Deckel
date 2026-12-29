<?php
/**
 * Anbindung an das Platzbuchungssystem ep3-bs (https://github.com/tkrebs/ep3-bs).
 * Liest Benutzer aus bs_users / bs_users_meta (nur lesend!). Passwörter sind dort bcrypt-Hashes ($2y$06$…)
 * und werden direkt geprüft. Einstellungen liegen in der Tabelle `einstellungen` (Verwaltung → Einstellungen).
 */

const EP3_ERLAUBT = ['enabled', 'assist', 'admin'];   // ep3-Status, die sich anmelden dürfen

function ep3_einstellung(string $key, string $default = ''): string
{
    try { return setting('ep3_' . $key) ?? $default; } catch (Throwable $e) { return $default; }
}

function ep3_aktiv(): bool
{
    return ep3_einstellung('aktiv') === '1';
}

/** Verbindung: eigene Zugangsdaten (falls eingetragen) oder die der Strichliste */
function ep3_pdo(): PDO
{
    static $pdo = null;
    if ($pdo) return $pdo;
    $user = ep3_einstellung('user');
    if ($user === '') return $pdo = db();
    $dsn = sprintf('mysql:host=%s;port=%d;charset=utf8mb4', ep3_einstellung('host', 'db') ?: 'db', (int)(ep3_einstellung('port', '3306') ?: 3306));
    return $pdo = new PDO($dsn, $user, ep3_einstellung('pass'), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}

/** Vollständiger Tabellenname, z. B. `ep3`.`bs_users` */
function ep3_tab(string $tabelle): string
{
    $db = ep3_einstellung('db');
    $prefix = ep3_einstellung('prefix', 'bs_');
    if (!preg_match('/^[A-Za-z0-9_$-]*$/', $db . $prefix)) throw new RuntimeException('Ungültiger Datenbank- oder Präfix-Name.');
    return ($db !== '' ? "`$db`." : '') . "`{$prefix}{$tabelle}`";
}

function ep3_q(string $sql, array $p = []): PDOStatement
{
    $st = ep3_pdo()->prepare($sql);
    $st->execute($p);
    return $st;
}

/** Benutzer + Namen aus den Meta-Daten anreichern */
function ep3_mit_meta(?array $u): ?array
{
    if (!$u) return null;
    $meta = [];
    foreach (ep3_q('SELECT `key`, `value` FROM ' . ep3_tab('users_meta') . ' WHERE uid = ?', [$u['uid']])->fetchAll() as $r) $meta[$r['key']] = $r['value'];
    $u['meta'] = $meta;
    $vn = trim($meta['firstname'] ?? '');
    $nn = trim($meta['lastname'] ?? '');
    if ($vn === '' && $nn === '') {
        // Fallback: Alias „Vorname Nachname“ (bzw. Firmenname) aufteilen
        $alias = trim($u['alias'] ?: ($meta['name'] ?? ''));
        $pos = strrpos($alias, ' ');
        [$vn, $nn] = $pos === false ? [$alias, ''] : [substr($alias, 0, $pos), substr($alias, $pos + 1)];
    }
    $u['vorname'] = $vn !== '' ? $vn : ($u['email'] ?? '?');
    $u['nachname'] = $nn;
    return $u;
}

/** ep3-Benutzer per E-Mail (eindeutig) – null bei 0 oder mehreren Treffern */
function ep3_benutzer_per_email(string $email): ?array
{
    if ($email === '' || !str_contains($email, '@')) return null;
    $rows = ep3_q('SELECT * FROM ' . ep3_tab('users') . ' WHERE email = ? LIMIT 2', [$email])->fetchAll();
    return count($rows) === 1 ? ep3_mit_meta($rows[0]) : null;
}

function ep3_benutzer_per_uid(int $uid): ?array
{
    return ep3_mit_meta(ep3_q('SELECT * FROM ' . ep3_tab('users') . ' WHERE uid = ?', [$uid])->fetch() ?: null);
}

/** Passwort gegen ep3 prüfen (bcrypt; Alt-Passwörter als md5 in Meta „legacy-pw“) */
function ep3_passwort_ok(array $ep, string $pw): bool
{
    $hash = (string)($ep['pw'] ?? '');
    if ($hash !== '') {
        if (password_verify($pw, $hash)) return true;
        $c = crypt($pw, $hash);
        if (is_string($c) && strlen($c) > 12 && hash_equals($hash, $c)) return true;
    }
    $legacy = $ep['meta']['legacy-pw'] ?? '';
    return $legacy !== '' && hash_equals($legacy, md5($pw));
}

/** Fingerabdruck des ep3-Passworts – ändert sich, sobald das Passwort in ep3 neu gesetzt wird */
function ep3_pw_signatur(array $ep): string
{
    return hash('sha256', (string)($ep['pw'] ?? '') . '|' . ($ep['meta']['legacy-pw'] ?? ''));
}

/**
 * Lokales Mitglied zum ep3-Benutzer finden (verknüpft oder gleiche E-Mail) – ohne anzulegen.
 * Über die E-Mail nur einfache Mitglieder. Admins/Thekendienst verknüpft ein Admin von Hand.
 */
function ep3_lokales_mitglied(array $ep): ?array
{
    $m = q('SELECT * FROM mitglieder WHERE ep3_uid = ?', [$ep['uid']])->fetch();
    if (!$m && !empty($ep['email'])) {
        $m = q("SELECT * FROM mitglieder WHERE login = ? AND ep3_uid IS NULL AND rolle = 'mitglied'", [$ep['email']])->fetch();
        if ($m && mb_strtolower($m['login']) !== mb_strtolower($ep['email'])) $m = null;   // Datenbank vergleicht é = e
    }
    return $m ?: null;
}

/** Gibt es hier schon ein anderes Konto mit dieser E-Mail, das nicht automatisch verknüpft werden darf? */
function ep3_konflikt(array $ep): ?array
{
    if (empty($ep['email']) || ep3_lokales_mitglied($ep)) return null;
    return q('SELECT * FROM mitglieder WHERE login = ?', [$ep['email']])->fetch() ?: null;
}

/** Mitglied anlegen bzw. verknüpfen und Name/E-Mail abgleichen; liefert die lokale Mitglieds-ID */
function ep3_uebernehmen(array $ep): int
{
    $m = ep3_lokales_mitglied($ep);
    $email = (string)$ep['email'];
    if ($m) {
        $login = $m['login'];
        if ($email !== '' && $email !== $login && !q('SELECT 1 FROM mitglieder WHERE login = ? AND id <> ?', [$email, $m['id']])->fetchColumn()) $login = $email;
        q('UPDATE mitglieder SET ep3_uid = ?, vorname = ?, nachname = ?, login = ? WHERE id = ?',
          [$ep['uid'], mb_substr($ep['vorname'], 0, 60), mb_substr($ep['nachname'], 0, 60), $login, $m['id']]);
        return (int)$m['id'];
    }
    $status = ep3_einstellung('auto_aktiv', '1') === '1' ? 'aktiv' : 'offen';
    q("INSERT INTO mitglieder (vorname, nachname, login, pass_hash, rolle, status, created_at, ep3_uid) VALUES (?,?,?,?, 'mitglied', ?, ?, ?)",
      [mb_substr($ep['vorname'], 0, 60), mb_substr($ep['nachname'], 0, 60), $email, password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT), $status, now(), $ep['uid']]);
    return (int)db()->lastInsertId();
}

/** Alle anmeldefähigen ep3-Benutzer übernehmen: [neu, verknüpft/aktualisiert, übersprungen] */
function ep3_alle_uebernehmen(): array
{
    $neu = 0; $vorhanden = 0; $weg = 0;
    $platz = implode(',', array_fill(0, count(EP3_ERLAUBT), '?'));
    foreach (ep3_q('SELECT * FROM ' . ep3_tab('users') . " WHERE status IN ($platz) ORDER BY uid", EP3_ERLAUBT)->fetchAll() as $u) {
        if (empty($u['email']) || (int)ep3_q('SELECT COUNT(*) FROM ' . ep3_tab('users') . ' WHERE email = ?', [$u['email']])->fetchColumn() > 1) { $weg++; continue; }
        $ep = ep3_mit_meta($u);
        if (ep3_konflikt($ep)) { $weg++; continue; }
        ep3_lokales_mitglied($ep) ? $vorhanden++ : $neu++;
        ep3_uebernehmen($ep);
    }
    return [$neu, $vorhanden, $weg];
}

/** Verbindungstest: [ok, Meldung] */
function ep3_test(): array
{
    try {
        $gesamt = (int)ep3_q('SELECT COUNT(*) FROM ' . ep3_tab('users'))->fetchColumn();
        $platz = implode(',', array_fill(0, count(EP3_ERLAUBT), '?'));
        $aktiv = (int)ep3_q('SELECT COUNT(*) FROM ' . ep3_tab('users') . " WHERE status IN ($platz) AND email IS NOT NULL AND email <> ''", EP3_ERLAUBT)->fetchColumn();
        ep3_q('SELECT COUNT(*) FROM ' . ep3_tab('users_meta'))->fetchColumn();
        $verkn = (int)q('SELECT COUNT(*) FROM mitglieder WHERE ep3_uid IS NOT NULL')->fetchColumn();
        return [true, "Verbindung ok: $gesamt Benutzer im Buchungssystem, davon $aktiv anmeldefähig. $verkn bereits mit der Strichliste verknüpft."];
    } catch (Throwable $e) {
        return [false, 'Keine Verbindung: ' . $e->getMessage()];
    }
}

/** Ist das Mitglied mit ep3 verknüpft (Passwort kommt dann aus ep3)? */
function ep3_verknuepft(array $m): bool
{
    return ep3_aktiv() && !empty($m['ep3_uid']);
}
