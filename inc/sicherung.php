<?php
/**
 * Datenbanksicherung: einmal täglich beim ersten Seitenaufruf – nach dem Ausliefern der Seite –
 * ein SQL-Dump nach sicherungen/strichliste_JJJJ-MM-TT_HHMM.sql.gz.
 * Aufbewahrt werden die letzten 30 Tage und je Monat die erste Sicherung (12 Monate).
 */
const SICHERUNG_DIR = __DIR__ . '/../sicherungen';
const SICHERUNG_PREFIX = 'strichliste_';
// Nur eigene Tabellen: In derselben Datenbank kann das Platzbuchungssystem liegen – dessen Daten gehören nicht in die
// Sicherung und dürfen beim Zurückspielen nicht überschrieben werden.
const SICHERUNG_TABELLEN = ['mitglieder', 'login_tokens', 'artikel', 'freigaben', 'buchungen', 'zahlungen', 'einstellungen', 'abrechnungen',
    'abrechnung_posten', 'passwort_tokens', 'login_versuche', 'vorgaenge', 'bestand_bewegungen'];

/** Warum die Sicherung (und das Protokoll) gerade nicht geschrieben werden kann – null, wenn alles passt */
function sicherung_problem(): ?string
{
    $dir = sicherung_ordner();
    if (!is_writable($dir)) return 'Der Webserver darf nicht in den Ordner „sicherungen“ schreiben. Bitte per FTP die Rechte des Ordners auf 775 (notfalls 777) setzen.';
    foreach (['.lock', 'fehler.log', 'anmeldungen.log'] as $f) {
        if (is_file("$dir/$f") && !is_writable("$dir/$f")) return "Die Datei „sicherungen/{$f}“ ist schreibgeschützt. Bitte per FTP löschen, sie wird neu angelegt.";
    }
    return null;
}

function setting(string $key): ?string
{
    $v = q('SELECT wert FROM einstellungen WHERE schluessel = ?', [$key])->fetchColumn();
    return $v === false ? null : (string)$v;
}

function setting_set(string $key, ?string $value): void
{
    q('INSERT INTO einstellungen (schluessel, wert) VALUES (?, ?) ON DUPLICATE KEY UPDATE wert = VALUES(wert)', [$key, $value]);
}

function sicherung_ordner(): string
{
    if (!is_dir(SICHERUNG_DIR)) @mkdir(SICHERUNG_DIR, 0770, true);
    if (!is_file(SICHERUNG_DIR . '/.htaccess')) @file_put_contents(SICHERUNG_DIR . '/.htaccess', "Require all denied\n");
    if (!is_file(SICHERUNG_DIR . '/index.html')) @file_put_contents(SICHERUNG_DIR . '/index.html', '');
    return SICHERUNG_DIR;
}

/** Beim ersten Aufruf des Tages Sicherung vormerken (läuft nach der Seitenausgabe) */
function sicherung_taeglich(): void
{
    try {
        $tag = setting('sicherung_tag');
    } catch (Throwable $e) {
        // Tabelle fehlt (ältere Einrichtung) -> anlegen
        try {
            db()->exec("CREATE TABLE IF NOT EXISTS einstellungen (schluessel VARCHAR(60) NOT NULL PRIMARY KEY, wert TEXT NULL)
                        ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $tag = null;
        } catch (Throwable $e2) { return; }
    }
    if ($tag === date('Y-m-d')) return;
    register_shutdown_function(function () {
        if (function_exists('fastcgi_finish_request')) @fastcgi_finish_request();
        ignore_user_abort(true);
        @set_time_limit(300);
        $lock = @fopen(sicherung_ordner() . '/.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) return;   // läuft schon (paralleler Aufruf)
        try {
            if (setting('sicherung_tag') !== date('Y-m-d')) {
                sicherung_erstellen();
                setting_set('sicherung_tag', date('Y-m-d'));
            }
        } catch (Throwable $e) {
            try { setting_set('sicherung_fehler', date('d.m.Y H:i') . ': ' . mb_substr($e->getMessage(), 0, 200)); } catch (Throwable $e2) {}
        } finally { flock($lock, LOCK_UN); fclose($lock); }
    });
}

/** Vollständigen SQL-Dump schreiben; liefert den Dateinamen */
function sicherung_erstellen(): string
{
    $dir = sicherung_ordner();
    if (!is_writable($dir)) throw new RuntimeException('Ordner sicherungen ist nicht beschreibbar.');
    $gz = function_exists('gzopen');
    $name = SICHERUNG_PREFIX . date('Y-m-d_Hi') . ($gz ? '.sql.gz' : '.sql');
    $tmp = "$dir/.$name.tmp";
    $f = $gz ? gzopen($tmp, 'wb6') : fopen($tmp, 'wb');
    if (!$f) throw new RuntimeException('Sicherungsdatei konnte nicht angelegt werden.');
    $w = fn(string $s) => $gz ? gzwrite($f, $s) : fwrite($f, $s);
    $pdo = db();
    $w("-- Strichliste Datenbanksicherung " . date('d.m.Y H:i:s') . "\n");
    $w("SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n\n");
    foreach ($pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM) as [$tab, $typ]) {
        if ($typ !== 'BASE TABLE' || !in_array($tab, SICHERUNG_TABELLEN, true)) continue;
        $create = $pdo->query("SHOW CREATE TABLE `$tab`")->fetch(PDO::FETCH_NUM)[1];
        $w("DROP TABLE IF EXISTS `$tab`;\n$create;\n");
        $st = $pdo->query("SELECT * FROM `$tab`");
        $zeilen = [];
        $spalten = null;
        while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
            $spalten ??= '(`' . implode('`,`', array_keys($r)) . '`)';
            $zeilen[] = '(' . implode(',', array_map(fn($x) => $x === null ? 'NULL' : $pdo->quote((string)$x), $r)) . ')';
            if (count($zeilen) >= 200) { $w("INSERT INTO `$tab` $spalten VALUES\n" . implode(",\n", $zeilen) . ";\n"); $zeilen = []; }
        }
        if ($zeilen) $w("INSERT INTO `$tab` $spalten VALUES\n" . implode(",\n", $zeilen) . ";\n");
        $w("\n");
    }
    $w("SET FOREIGN_KEY_CHECKS=1;\n-- Ende der Sicherung\n");
    $gz ? gzclose($f) : fclose($f);
    if (!rename($tmp, "$dir/$name")) throw new RuntimeException('Sicherungsdatei konnte nicht umbenannt werden.');
    sicherung_aufraeumen();
    try { q("DELETE FROM einstellungen WHERE schluessel = 'sicherung_fehler'"); } catch (Throwable $e) {}
    return $name;
}

/** Eine Sicherung löschen (nur gültige Dateinamen im Sicherungsordner) */
function sicherung_loeschen(string $name): bool
{
    $name = basename($name);
    if (!preg_match('/^' . SICHERUNG_PREFIX . '[\d_-]+\.sql(\.gz)?$/', $name)) return false;
    $pfad = SICHERUNG_DIR . '/' . $name;
    return is_file($pfad) && @unlink($pfad);
}

/** Vorhandene Sicherungen, neueste zuerst */
function sicherung_liste(): array
{
    $l = [];
    foreach (glob(SICHERUNG_DIR . '/' . SICHERUNG_PREFIX . '*.sql*') ?: [] as $p) {
        $l[] = ['name' => basename($p), 'groesse' => filesize($p), 'zeit' => filemtime($p)];
    }
    usort($l, fn($a, $b) => strcmp($b['name'], $a['name']));
    return $l;
}

/** Behalten: je Tag nur die neueste; davon alle der letzten 30 Tage + je Monat die erste (12 Monate) */
function sicherung_aufraeumen(): void
{
    $off = strlen(SICHERUNG_PREFIX);
    $tage = [];
    foreach (sicherung_liste() as $s) {   // neueste zuerst
        $tag = substr($s['name'], $off, 10);
        if (isset($tage[$tag])) @unlink(SICHERUNG_DIR . '/' . $s['name']);
        else $tage[$tag] = true;
    }
    $behalten = []; $monate = [];
    foreach (array_reverse(sicherung_liste()) as $s) {   // älteste zuerst
        $tag = substr($s['name'], $off, 10); $monat = substr($tag, 0, 7);
        if ($tag >= date('Y-m-d', strtotime('-30 days'))) $behalten[$s['name']] = true;
        if (!isset($monate[$monat])) $monate[$monat] = $s['name'];
    }
    foreach (array_slice(array_reverse($monate, true), 0, 12) as $n) $behalten[$n] = true;
    foreach (sicherung_liste() as $s) if (empty($behalten[$s['name']])) @unlink(SICHERUNG_DIR . '/' . $s['name']);
}
