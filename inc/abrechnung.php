<?php
/**
 * Abrechnungsläufe: Alle offenen Striche und Zahlungen bis zu einem Stichtag werden einer Abrechnung
 * zugeordnet (festgeschrieben). Danach stehen die Konten wieder auf 0.
 * Guthaben (mehr gezahlt als verbraucht) wird als Zahlung in den neuen Zeitraum übertragen.
 */

/** Zahlung gehört zum Zeitraum: Zahlungsdatum vor dem Stichtag-Tag, oder am Stichtag-Tag und bis zur Stichtag-Uhrzeit erfasst */
const ZAHLUNG_BIS_STICHTAG = '(z.datum < ? OR (z.datum = ? AND z.created_at <= ?))';

/** Offener Stand je Mitglied bis zum Stichtag: [mitglied_id => [vorname, nachname, stueck, verbrauch, zahlungen]] */
function offener_stand(string $stichtag): array
{
    $stand = [];
    $rows = q("SELECT m.id, m.vorname, m.nachname, SUM(b.menge) AS stueck, SUM(b.menge * b.preis_cent) AS verbrauch
               FROM buchungen b JOIN mitglieder m ON m.id = b.konto_id
               WHERE b.abrechnung_id IS NULL AND b.storniert_at IS NULL AND b.created_at <= ?
               GROUP BY m.id, m.vorname, m.nachname", [$stichtag])->fetchAll();
    foreach ($rows as $r) {
        $stand[(int)$r['id']] = ['vorname' => $r['vorname'], 'nachname' => $r['nachname'],
            'stueck' => (int)$r['stueck'], 'verbrauch' => (int)$r['verbrauch'], 'zahlungen' => 0];
    }
    $rows = q("SELECT m.id, m.vorname, m.nachname, SUM(z.betrag_cent) AS summe
               FROM zahlungen z JOIN mitglieder m ON m.id = z.mitglied_id
               WHERE z.abrechnung_id IS NULL AND " . ZAHLUNG_BIS_STICHTAG . "
               GROUP BY m.id, m.vorname, m.nachname", [substr($stichtag, 0, 10), substr($stichtag, 0, 10), $stichtag])->fetchAll();
    foreach ($rows as $r) {
        $id = (int)$r['id'];
        $stand[$id] ??= ['vorname' => $r['vorname'], 'nachname' => $r['nachname'], 'stueck' => 0, 'verbrauch' => 0, 'zahlungen' => 0];
        $stand[$id]['zahlungen'] = (int)$r['summe'];
    }
    // Nur Mitglieder mit Verzehr im Zeitraum abrechnen – reine Zahlungen/Guthaben bleiben offen stehen
    $stand = array_filter($stand, fn($s) => $s['stueck'] > 0);
    uasort($stand, fn($a, $b) => strcmp($a['nachname'] . $a['vorname'], $b['nachname'] . $b['vorname']));
    return $stand;
}

/** Abrechnung erstellen und festschreiben; liefert die neue ID */
function abrechnung_erstellen(array $u, string $stichtag, string $notiz): int
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stand = offener_stand($stichtag);
        q('INSERT INTO abrechnungen (stichtag, created_at, erstellt_von, notiz) VALUES (?,?,?,?)', [$stichtag, now(), $u['id'], mb_substr($notiz, 0, 200)]);
        $id = (int)$pdo->lastInsertId();
        $summe = 0; $anzahl = 0;
        foreach ($stand as $mid => $s) {
            $diff = $s['verbrauch'] - $s['zahlungen'];
            $betrag = max(0, $diff);
            $uebertrag = max(0, -$diff);   // Guthaben
            q('INSERT INTO abrechnung_posten (abrechnung_id, mitglied_id, stueck, verbrauch_cent, zahlungen_cent, uebertrag_cent, betrag_cent, bezahlt_am)
               VALUES (?,?,?,?,?,?,?,?)',
              [$id, $mid, $s['stueck'], $s['verbrauch'], $s['zahlungen'], $uebertrag, $betrag, $betrag === 0 ? date('Y-m-d') : null]);
            $summe += $betrag; $anzahl++;
        }
        // Festschreiben: alle offenen Buchungen (auch stornierte) und Zahlungen bis zum Stichtag
        q('UPDATE buchungen SET abrechnung_id = ? WHERE abrechnung_id IS NULL AND created_at <= ?', [$id, $stichtag]);
        if ($stand) {
            $ids = implode(',', array_map('intval', array_keys($stand)));
            q("UPDATE zahlungen z SET abrechnung_id = ? WHERE abrechnung_id IS NULL AND mitglied_id IN ($ids) AND " . ZAHLUNG_BIS_STICHTAG,
              [$id, substr($stichtag, 0, 10), substr($stichtag, 0, 10), $stichtag]);
        }
        // Guthaben in den neuen Zeitraum übertragen
        foreach ($stand as $mid => $s) {
            $guthaben = $s['zahlungen'] - $s['verbrauch'];
            if ($guthaben > 0) {
                q('INSERT INTO zahlungen (mitglied_id, betrag_cent, datum, notiz, erfasst_von, created_at, aus_abrechnung_id) VALUES (?,?,?,?,?,?,?)',
                  [$mid, $guthaben, substr($stichtag, 0, 10), "Guthaben aus Abrechnung #$id", $u['id'], now(), $id]);
            }
        }
        q('UPDATE abrechnungen SET summe_cent = ?, mitglieder = ? WHERE id = ?', [$summe, $anzahl, $id]);
        $pdo->commit();
        return $id;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/** Nur die letzte Abrechnung kann zurückgenommen werden, solange noch nichts als bezahlt markiert wurde (außer 0-€-Posten) */
function abrechnung_ruecknehmbar(int $id): bool
{
    $letzte = (int)q('SELECT MAX(id) FROM abrechnungen')->fetchColumn();
    if ($letzte !== $id) return false;
    return !q('SELECT 1 FROM abrechnung_posten WHERE abrechnung_id = ? AND bezahlt_am IS NOT NULL AND betrag_cent > 0', [$id])->fetchColumn();
}

function abrechnung_zuruecknehmen(int $id): void
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        q('DELETE FROM zahlungen WHERE aus_abrechnung_id = ?', [$id]);
        q('UPDATE buchungen SET abrechnung_id = NULL WHERE abrechnung_id = ?', [$id]);
        q('UPDATE zahlungen SET abrechnung_id = NULL WHERE abrechnung_id = ?', [$id]);
        q('DELETE FROM abrechnung_posten WHERE abrechnung_id = ?', [$id]);
        q('DELETE FROM abrechnungen WHERE id = ?', [$id]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/** Positionen (Artikel aggregiert) eines Mitglieds in einer Abrechnung */
function abrechnung_positionen(int $abrId, int $mitgliedId): array
{
    return q("SELECT artikel_name, SUM(menge) AS stueck, SUM(menge * preis_cent) AS summe
              FROM buchungen WHERE abrechnung_id = ? AND konto_id = ? AND storniert_at IS NULL
              GROUP BY artikel_name ORDER BY summe DESC", [$abrId, $mitgliedId])->fetchAll();
}
