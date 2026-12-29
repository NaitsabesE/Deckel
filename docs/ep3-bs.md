# Platzbuchungssystem anbinden

[← Übersicht](../README.md)

Mitglieder können sich mit E-Mail und Passwort aus dem [ep-3 Bookingsystem](https://github.com/tkrebs/ep3-bs) anmelden. Deckel liest dort nur und ändert nichts.

## Einrichten

1. Der Datenbank-Benutzer von Deckel (Standard: `strichliste`) braucht Leserechte auf die Tabellen des Buchungssystems:
   ```sql
   GRANT SELECT ON `ep3`.* TO 'strichliste'@'%';
   ```
   Alternativ in den Einstellungen eigene Zugangsdaten eintragen.
2. **Verwaltung → Einstellungen:** Datenbank und Tabellen-Präfix (`bs_`) eintragen, Haken setzen, „Speichern & Verbindung testen“.

## So verhält es sich

- Beim ersten Login wird das Mitglied angelegt oder über dieselbe E-Mail verknüpft.
- Admins und Thekendienst verknüpft ein Admin von Hand auf der Mitgliedsseite.
- Ändert jemand sein Passwort im Buchungssystem oder wird dort gesperrt, enden seine Anmeldungen hier nach spätestens fünf Minuten.

## Wichtig

Kann sich im Buchungssystem jeder selbst registrieren, schalte „Neue Mitglieder aus dem Buchungssystem sofort freischalten“ **aus**. Aktive Mitglieder sehen unter Freigaben die Namen aller anderen.
