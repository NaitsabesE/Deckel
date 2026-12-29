# Bedienung für Admins

[← Übersicht](../README.md)

## Rollen

| Rolle | Darf |
|---|---|
| Mitglied | auf das eigene Konto und auf freigegebene Konten buchen |
| Thekendienst | auf alle aktiven Konten buchen |
| Admin | alles, dazu die ganze Verwaltung |

Vergib Admin-Rechte sparsam, behalte aber mindestens zwei Admins. Sperrt sich einer aus, kann der andere helfen.

## Abrechnen

![Abrechnung](bilder/abrechnung.png)

1. **Verwaltung → Abrechnen**, Stichtag wählen, bestätigen.
2. Die Striche bis zum Stichtag sind festgeschrieben, die Konten beginnen wieder bei 0. Guthaben wird übertragen.
3. Zahlungen mit **bezahlt** abhaken. Liste als CSV ausgeben oder drucken.

Die letzte Abrechnung lässt sich zurücknehmen, solange nichts bezahlt ist. Preisänderungen wirken nur auf neue Striche.

## Bestand

<img src="bilder/bestand.png" width="280" alt="Bestand">

1. **Einstellungen:** Stück pro Kiste und Mindestbestand eintragen. Haken weg bei allem, was sich nicht in Stück zählen lässt, z. B. Fassbier.
2. **Zählen:** einmal eintragen, was da ist.
3. **Wareneingang:** Lieferungen in Kisten und Stück buchen, Bruch als Schwund.

Bestand = letzte Zählung + Eingang − Schwund − Striche seit der Zählung. Gebucht werden kann auch bei Bestand 0.

## Verbrauch

![Verbrauch](bilder/verbrauch.png)

Verkaufte Stück je Artikel in 7 und 30 Tagen als Grundlage fürs Nachbestellen.

## QR-Aushang

<img src="bilder/qr-aushang.png" width="520" alt="QR-Aushang">

Ausdrucken und an die Theke hängen. Der Vereinscode steht mit drauf, der Aushang gehört also nicht ins Internet.

## Name und Farben

![Farbvarianten](bilder/farbvarianten.png)

Unter **Einstellungen**: App-Name, Verein, Haupt-, Zweit- und Hintergrundfarbe. Schlecht lesbare Kombinationen lehnt die App ab.

## Mitglieder

Neue Registrierungen freischalten, Rollen vergeben, Zahlungen erfassen und Links zum Zurücksetzen des Passworts erzeugen (per WhatsApp, E-Mail oder QR-Code). Ein Mailserver ist nicht nötig.

## Sicherung und Protokoll

Einmal am Tag sichert die App ihre Tabellen nach `sicherungen/`. Sie behält 30 Tage und je Monat eine Sicherung für 12 Monate.
**Lade regelmäßig eine herunter.** Fällt der Server aus, sind die Sicherungen dort sonst mit weg.

Unter **Protokoll** stehen technische Fehler und fehlgeschlagene Anmeldungen.
