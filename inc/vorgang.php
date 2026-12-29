<?php
/**
 * Schutz vor Doppelbuchungen: Jedes Formular bekommt beim Anzeigen eine einmalige Vorgangsnummer (verstecktes Feld).
 * Kommt dieselbe Nummer ein zweites Mal an (Neuladen, Funkloch, Doppeltipp), wird nicht noch einmal gebucht.
 */
function vorgang_feld(): string
{
    return '<input type="hidden" name="vorgang" value="' . bin2hex(random_bytes(8)) . '" autocomplete="off">';
}

/**
 * Innerhalb einer Transaktion aufrufen. Liefert 'neu', 'doppelt' (gleicher Inhalt schon gebucht)
 * oder 'veraltet' (Nummer ungültig bzw. schon mit anderem Inhalt verwendet).
 */
function vorgang_beanspruchen(string $vorgang, int $mitgliedId, string $inhalt): string
{
    if (!preg_match('/^[a-f0-9]{16}$/', $vorgang)) return 'veraltet';
    $hash = hash('sha256', $inhalt);
    // Bei gleichzeitigen Anfragen wartet die zweite hier, bis die erste fertig ist
    $neu = q('INSERT IGNORE INTO vorgaenge (vorgang, mitglied_id, inhalt_hash, created_at) VALUES (?,?,?,?)',
             [$vorgang, $mitgliedId, $hash, now()])->rowCount();
    if ($neu) {
        if (random_int(1, 100) === 1) q('DELETE FROM vorgaenge WHERE created_at < ?', [date('Y-m-d H:i:s', strtotime('-30 days'))]);
        return 'neu';
    }
    $alt = q('SELECT mitglied_id, inhalt_hash FROM vorgaenge WHERE vorgang = ? FOR UPDATE', [$vorgang])->fetch();
    return $alt && (int)$alt['mitglied_id'] === $mitgliedId && hash_equals($alt['inhalt_hash'], $hash) ? 'doppelt' : 'veraltet';
}
