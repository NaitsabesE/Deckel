# Deckel installieren

[← Übersicht](../README.md)

## Voraussetzungen

- PHP ab 8.1 mit `pdo_mysql` und `mbstring`. Mit `gd` zeichnet die App ihre Symbole, mit `zlib` packt sie Sicherungen.
- MariaDB ab 10.5. **MySQL wird nicht unterstützt**, weil die Datenbank-Updates MariaDB-Befehle nutzen.
- Apache mit aktivem `.htaccess` (`AllowOverride All`). Für nginx siehe unten.
- HTTPS, sobald die App aus dem Internet erreichbar ist.

## Weg 1: mit Datenbank-Admin (eigener Server, NAS, Docker)

1. Dateien ins Web-Verzeichnis kopieren.
2. `setup.php` im Browser öffnen, Datenbank-Host und Admin-Zugang eintragen. Die App legt Datenbank, eigenen Benutzer und `config.php` an.
3. Den ersten Admin anlegen.
4. `setup.php` löschen.

Führe die Einrichtung direkt nach dem Hochladen durch: Bis der erste Admin existiert, kann jeder die Seite aufrufen.

## Weg 2: Webhosting ohne Datenbank-Admin

1. Im Kundenmenü des Hosters eine leere Datenbank anlegen.
2. `config.sample.php` als `config.php` speichern, Datenbank-Zugang und [weitere Werte](konfiguration.md) eintragen.
3. Dateien hochladen, `setup.php` öffnen, ersten Admin anlegen, `setup.php` löschen.

## Schreibrechte

Die App schreibt nur in den Ordner `sicherungen/` (tägliche Sicherung und Protokoll). Fehlt er, legt sie ihn an.
Darf der Webserver dort nicht schreiben, zeigt die Verwaltung einen Punkt bei „Sicherung“. Dann die Rechte auf 775 setzen.

## nginx

nginx liest keine `.htaccess`. Sperre die internen Dateien selbst (Pfad anpassen) und stelle die Regeln **vor** den PHP-Block:

```nginx
location ~ ^/deckel/(inc|sicherungen)/ { deny all; }
location ~ ^/deckel/(config\.php|config\.sample\.php|install\.sql|.*\.md)$ { deny all; }
```

Prüfe danach im Browser, dass `config.php` und `sicherungen/` mit 403 antworten.

## Updates

1. Unter Verwaltung → Sicherung „Jetzt sichern“ und die Datei herunterladen.
2. Alle Dateien überschreiben, außer `config.php` und `sicherungen/`. `setup.php` nicht wieder hochladen.
3. App öffnen. Die Datenbank wird beim ersten Aufruf angepasst.

## Sicherung zurückspielen

Die `.sql.gz` in phpMyAdmin importieren oder:

```sh
gunzip -c strichliste_JJJJ-MM-TT_HHMM.sql.gz | mariadb -u BENUTZER -p DATENBANK
```

Das ersetzt den kompletten Stand von Deckel. Andere Tabellen bleiben unberührt.
