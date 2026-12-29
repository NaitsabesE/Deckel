# Sicherheit

[← Übersicht](../README.md)

## Eingebaut

- Datenbankabfragen mit Platzhaltern, CSRF-Schutz in den Formularen, Ausgaben maskiert
- Passwörter gehasht, neue mindestens 10 Zeichen
- Sperre nach 10 falschen Passwörtern, zusätzlich Bremse je IP-Adresse
- Passwortwechsel meldet alle anderen Geräte ab
- Schutz-Header (CSP, `X-Frame-Options`, `nosniff`, `Referrer-Policy`)
- Fehlermeldungen nur im Protokoll, nie im Browser
- QR-Codes erzeugt die App selbst, Links gehen an keinen fremden Dienst

## Checkliste vor dem Start

- [ ] Nur über HTTPS erreichbar
- [ ] `setup.php` gelöscht
- [ ] `config.php`, `inc/` und `sicherungen/` antworten mit 403
- [ ] Eigener Vereinscode, Freischaltung durch Admin aktiv
- [ ] Mindestens zwei Admins, aber nicht mehr als nötig
- [ ] Sicherung läuft und wird regelmäßig heruntergeladen

## Bekannte Grenzen

- Wer die E-Mail eines Admins kennt, kann dessen Zugang mit falschen Passwörtern sperren. Ein zweiter Admin hebt die Sperre auf.
- Ein in den Einstellungen eingetragenes Datenbank-Passwort fürs Buchungssystem liegt unverschlüsselt in der Datenbank und in den Sicherungen.
- Es gab keine unabhängige Sicherheitsprüfung. Einsatz auf eigene Verantwortung.

## Datenschutz

Die App speichert Namen, Zugänge und Verzehr der Mitglieder, bei Anmeldungen auch IP-Adressen. Kläre im Verein, wer Zugriff hat, wie lange ihr Daten aufbewahrt und was in eure Datenschutzhinweise gehört.

## Lücke gefunden?

Bitte nicht als öffentliches Issue melden, sondern direkt an den Betreiber des Repositorys.
