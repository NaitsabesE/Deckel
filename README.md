# Deckel – die digitale Strichliste fürs Vereinsheim

„Schreib’s auf meinen Deckel“, nur ohne Bierdeckel: Getränke und Essen mit dem Handy anschreiben, am Monatsende sauber abrechnen.

<p>
  <img src="docs/bilder/buchen.png" width="24%" alt="Striche machen: Artikel antippen und buchen">
  <img src="docs/bilder/konto.png" width="24%" alt="Mein Konto: Stand, Abrechnungen und Verzehr">
  <img src="docs/bilder/bestand.png" width="24%" alt="Getränkebestand mit Warnung zum Nachbestellen">
  <img src="docs/bilder/farben.png" width="24%" alt="Vereinsfarben einstellen">
</p>

## Was die App kann

- **Striche machen:** Artikel antippen, fertig. Eine Runde ist einfach mehrfach tippen.
- **Für andere buchen:** Mitglieder geben ihr Konto frei, der Thekendienst darf auf alle Konten buchen. Jeder Strich zeigt, wer ihn gemacht hat.
- **Abrechnen:** Zeitraum festschreiben, „bezahlt“ abhaken, als CSV ausgeben oder drucken.
- **Bestand:** zählen, Wareneingang in Kisten buchen, Warnung unter dem Mindestbestand.
- **Vereinsfarben:** Vorlagen oder freie Farbwahl, dazu eigener App- und Vereinsname.
- **QR-Aushang** für die Theke, direkt aus der App.
- **Ein Passwort für alles:** auf Wunsch Anmeldung mit den Zugängen aus dem Platzbuchungssystem [ep-3 Bookingsystem](https://github.com/tkrebs/ep3-bs).

Kein Framework, kein Build-Schritt, keine Aufrufe an fremde Dienste.

![Abrechnung mit bezahlten und offenen Posten](docs/bilder/abrechnung.png)

## Schnellstart

Du brauchst PHP ab 8.1 und MariaDB ab 10.5.

1. Dateien in ein Verzeichnis deines Webservers kopieren, z. B. `deckel/`.
2. `https://deine-adresse/deckel/setup.php` öffnen, Datenbank und ersten Admin anlegen.
3. `setup.php` löschen.
4. Unter **Verwaltung** Artikel und Preise, Name und Farben einstellen.

Ausführlich, auch für Webhosting ohne Datenbank-Admin: [Installation](docs/installation.md)

## Doku

| Seite | Inhalt |
|---|---|
| [Installation](docs/installation.md) | Voraussetzungen, Einrichtung, Updates, häufige Probleme |
| [Bedienung für Mitglieder](docs/mitglieder.md) | Striche, Storno, Konto, Freigaben |
| [Bedienung für Admins](docs/verwaltung.md) | Abrechnung, Bestand, Mitglieder, Farben, Sicherung |
| [Konfiguration](docs/konfiguration.md) | Alle Werte der `config.php` |
| [Platzbuchungssystem anbinden](docs/ep3-bs.md) | Anmeldung mit den Zugängen aus ep-3 |
| [Sicherheit](docs/sicherheit.md) | Schutzmaßnahmen, Checkliste, Grenzen |
| [Änderungen](CHANGELOG.md) | Was sich geändert hat |

## Entstehung

Idee, Anforderungen und Praxistest: [Sebastian (NaitsabesE)](https://github.com/NaitsabesE).
Der Code, die Tests und diese Doku sind in Zusammenarbeit mit **Claude**, dem KI-Assistenten von [Anthropic](https://www.anthropic.com), entstanden.

Dies ist ein privates Projekt. Es steht in keiner Verbindung zu Anthropic oder zum Projekt ep-3 Bookingsystem.
Verwendete fremde Bestandteile: [THIRD-PARTY.md](THIRD-PARTY.md)

## Lizenz

[MIT](LICENSE) © 2026 NaitsabesE. Nutzen, ändern und weitergeben ist erlaubt, solange der Lizenztext dabei bleibt. Ohne Gewähr.
