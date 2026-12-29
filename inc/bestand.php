<?php
/**
 * Getränkebestand. Stand = letzte Zählung + Wareneingang − Schwund − Striche seit der Zählung (ohne Stornos).
 * Es wird nichts mitgezählt, was auseinanderlaufen kann: der Stand wird immer aus den Buchungen berechnet.
 */

/** Alle aktiven Artikel mit Bestandsführung; 'stand' ist null, solange noch nie gezählt wurde */
function bestand_liste(): array
{
    $rows = q("SELECT a.id, a.name, a.kategorie, a.gebinde, a.mindestbestand, z.gezaehlt, z.created_at AS gezaehlt_am,
                 (SELECT COALESCE(SUM(w.menge), 0) FROM bestand_bewegungen w
                   WHERE w.artikel_id = a.id AND w.id > z.id AND w.art <> 'zaehlung' AND w.storniert_at IS NULL) AS bewegt,
                 (SELECT COALESCE(SUM(b.menge), 0) FROM buchungen b
                   WHERE b.artikel_id = a.id AND b.id > z.buchung_bis AND b.storniert_at IS NULL) AS verkauft,
                 (SELECT COALESCE(SUM(b.menge), 0) FROM buchungen b
                   WHERE b.artikel_id = a.id AND b.created_at >= ? AND b.storniert_at IS NULL) AS t30
               FROM artikel a
               LEFT JOIN bestand_bewegungen z ON z.id = (SELECT MAX(x.id) FROM bestand_bewegungen x
                   WHERE x.artikel_id = a.id AND x.art = 'zaehlung' AND x.storniert_at IS NULL)
               WHERE a.aktiv = 1 AND a.bestand_fuehren = 1
               ORDER BY a.sort, a.name", [date('Y-m-d H:i:s', strtotime('-30 days'))])->fetchAll();
    foreach ($rows as &$r) {
        $r['stand'] = $r['gezaehlt'] === null ? null : (int)$r['gezaehlt'] + (int)$r['bewegt'] - (int)$r['verkauft'];
        $r['knapp'] = $r['stand'] !== null && ($r['stand'] <= 0 || $r['stand'] < (int)$r['mindestbestand']);
        $r['wochen'] = $r['stand'] !== null && $r['stand'] > 0 && $r['t30'] > 0 ? $r['stand'] / ((int)$r['t30'] / 30 * 7) : null;
    }
    return $rows;
}

/** Anzahl Artikel, die nachbestellt werden sollten (für den Punkt im Menü) */
function bestand_knapp(): int
{
    return count(array_filter(bestand_liste(), fn($r) => $r['knapp']));
}

/** 47 Stück bei Kiste à 20 → „2 Kisten + 7“ */
function bestand_kisten(int $stand, int $gebinde): string
{
    if ($gebinde < 2 || $stand < $gebinde) return '';
    $k = intdiv($stand, $gebinde); $r = $stand % $gebinde;
    return $k . ($k === 1 ? ' Kiste' : ' Kisten') . ($r ? " + $r" : '');
}

/** Eingabe „Kisten“ + „Stück“ → Stück; null = nichts eingegeben, false = ungültig */
function bestand_menge(array $z, int $gebinde): int|false|null
{
    $k = trim((string)($z['k'] ?? '')); $s = trim((string)($z['s'] ?? ''));
    if ($k === '' && $s === '') return null;
    foreach ([$k, $s] as $t) if ($t !== '' && !preg_match('/^\d{1,4}$/', $t)) return false;
    return (int)$k * max(1, $gebinde) + (int)$s;
}
