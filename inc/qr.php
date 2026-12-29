<?php
/**
 * QR-Codes selbst erzeugen (Byte-Modus, Fehlerkorrektur M, Version 1–20 = bis 666 Zeichen).
 * Ausgabe als SVG direkt in der Seite – kein Link verlässt den Server.
 */
function qr_matrix(string $text): array
{
    $eccJe = [0, 10, 16, 26, 18, 24, 16, 18, 22, 22, 26, 30, 22, 22, 24, 24, 28, 28, 26, 26, 26];
    $bloecke = [0, 1, 1, 1, 2, 2, 4, 4, 4, 5, 5, 5, 8, 9, 9, 10, 10, 11, 13, 14, 16];

    // Kleinste passende Version
    $len = strlen($text);
    for ($v = 1; ; $v++) {
        if ($v > 20) throw new RuntimeException('Text zu lang für den QR-Code.');
        $roh = (16 * $v + 128) * $v + 64;
        if ($v >= 2) {
            $anz = intdiv($v, 7) + 2;
            $roh -= (25 * $anz - 10) * $anz - 55;
            if ($v >= 7) $roh -= 36;
        }
        $gesamt = intdiv($roh, 8);
        $daten = $gesamt - $eccJe[$v] * $bloecke[$v];
        $lenBits = $v < 10 ? 8 : 16;
        if (4 + $lenBits + 8 * $len <= $daten * 8) break;
    }

    // Datenbits
    $bits = '0100' . str_pad(decbin($len), $lenBits, '0', STR_PAD_LEFT);
    for ($i = 0; $i < $len; $i++) $bits .= str_pad(decbin(ord($text[$i])), 8, '0', STR_PAD_LEFT);
    $bits .= str_repeat('0', min(4, $daten * 8 - strlen($bits)));
    $bits .= str_repeat('0', (8 - strlen($bits) % 8) % 8);
    $cw = array_map('bindec', str_split($bits, 8));
    for ($p = 0xEC; count($cw) < $daten; $p ^= 0xEC ^ 0x11) $cw[] = $p;

    // Reed-Solomon
    $mul = function (int $x, int $y): int {
        $z = 0;
        for ($i = 7; $i >= 0; $i--) {
            $z = ($z << 1) ^ (($z >> 7) * 0x11D);
            $z ^= (($y >> $i) & 1) * $x;
        }
        return $z;
    };
    $grad = $eccJe[$v];
    $gen = array_fill(0, $grad - 1, 0);
    $gen[] = 1;
    $wurzel = 1;
    for ($i = 0; $i < $grad; $i++) {
        for ($j = 0; $j < $grad; $j++) {
            $gen[$j] = $mul($gen[$j], $wurzel);
            if ($j + 1 < $grad) $gen[$j] ^= $gen[$j + 1];
        }
        $wurzel = $mul($wurzel, 2);
    }
    $nb = $bloecke[$v];
    $kurzeBloecke = $nb - $gesamt % $nb;
    $kurz = intdiv($gesamt, $nb) - $grad;
    $dBl = []; $eBl = []; $pos = 0;
    for ($b = 0; $b < $nb; $b++) {
        $d = array_slice($cw, $pos, $kurz + ($b < $kurzeBloecke ? 0 : 1));
        $pos += count($d);
        $rest = array_fill(0, $grad, 0);
        foreach ($d as $byte) {
            $f = $byte ^ array_shift($rest);
            $rest[] = 0;
            foreach ($gen as $i => $g) $rest[$i] ^= $mul($g, $f);
        }
        $dBl[] = $d; $eBl[] = $rest;
    }
    $alle = [];
    for ($i = 0; $i <= $kurz; $i++) foreach ($dBl as $d) if (isset($d[$i])) $alle[] = $d[$i];
    for ($i = 0; $i < $grad; $i++) foreach ($eBl as $e) $alle[] = $e[$i];

    // Feste Muster ($fest = gehört nicht zu den Daten)
    $n = 17 + 4 * $v;
    $m = array_fill(0, $n, array_fill(0, $n, 0));
    $fest = $m;
    $setz = function (int $x, int $y, int $w) use (&$m, &$fest): void { $m[$y][$x] = $w; $fest[$y][$x] = 1; };
    for ($i = 0; $i < $n; $i++) { $setz(6, $i, 1 - $i % 2); $setz($i, 6, 1 - $i % 2); }
    foreach ([[3, 3], [$n - 4, 3], [3, $n - 4]] as [$cx, $cy]) {
        for ($dy = -4; $dy <= 4; $dy++) for ($dx = -4; $dx <= 4; $dx++) {
            $x = $cx + $dx; $y = $cy + $dy; $r = max(abs($dx), abs($dy));
            if ($x >= 0 && $x < $n && $y >= 0 && $y < $n) $setz($x, $y, $r !== 2 && $r !== 4 ? 1 : 0);
        }
    }
    if ($v >= 2) {
        $anz = intdiv($v, 7) + 2;
        $schritt = intdiv($v * 4 + $anz * 2 + 1, $anz * 2 - 2) * 2;
        $lagen = [6];
        for ($i = $anz - 2; $i >= 0; $i--) $lagen[] = $n - 7 - $i * $schritt;
        foreach ($lagen as $i => $cx) foreach ($lagen as $j => $cy) {
            if (($i === 0 && $j === 0) || ($i === 0 && $j === $anz - 1) || ($i === $anz - 1 && $j === 0)) continue;
            for ($dy = -2; $dy <= 2; $dy++) for ($dx = -2; $dx <= 2; $dx++) $setz($cx + $dx, $cy + $dy, max(abs($dx), abs($dy)) !== 1 ? 1 : 0);
        }
    }
    if ($v >= 7) {
        $r = $v;
        for ($i = 0; $i < 12; $i++) $r = ($r << 1) ^ (($r >> 11) * 0x1F25);
        $info = $v << 12 | $r;
        for ($i = 0; $i < 18; $i++) {
            $a = $n - 11 + $i % 3; $b = intdiv($i, 3);
            $setz($a, $b, $info >> $i & 1); $setz($b, $a, $info >> $i & 1);
        }
    }
    $format = function (int $maske) use ($setz, $n): void {   // Fehlerkorrektur M = 00
        $r = $maske;
        for ($i = 0; $i < 10; $i++) $r = ($r << 1) ^ (($r >> 9) * 0x537);
        $f = ($maske << 10 | $r) ^ 0x5412;
        $bit = fn(int $i): int => $f >> $i & 1;
        for ($i = 0; $i <= 5; $i++) $setz(8, $i, $bit($i));
        $setz(8, 7, $bit(6)); $setz(8, 8, $bit(7)); $setz(7, 8, $bit(8));
        for ($i = 9; $i < 15; $i++) $setz(14 - $i, 8, $bit($i));
        for ($i = 0; $i < 8; $i++) $setz($n - 1 - $i, 8, $bit($i));
        for ($i = 8; $i < 15; $i++) $setz(8, $n - 15 + $i, $bit($i));
        $setz(8, $n - 8, 1);
    };
    $format(0);

    // Daten im Zickzack
    $i = 0; $max = count($alle) * 8;
    for ($rechts = $n - 1; $rechts >= 1; $rechts -= 2) {
        if ($rechts === 6) $rechts = 5;
        for ($k = 0; $k < $n; $k++) for ($j = 0; $j < 2; $j++) {
            $x = $rechts - $j;
            $y = (($rechts + 1) & 2) === 0 ? $n - 1 - $k : $k;
            if (!$fest[$y][$x] && $i < $max) { $m[$y][$x] = $alle[$i >> 3] >> (7 - ($i & 7)) & 1; $i++; }
        }
    }

    // Beste Maske wählen
    $roh = $m; $beste = null; $min = PHP_INT_MAX;
    for ($maske = 0; $maske < 8; $maske++) {
        $m = $roh;
        for ($y = 0; $y < $n; $y++) for ($x = 0; $x < $n; $x++) {
            if ($fest[$y][$x]) continue;
            $um = match ($maske) {
                0 => ($x + $y) % 2, 1 => $y % 2, 2 => $x % 3, 3 => ($x + $y) % 3,
                4 => (intdiv($x, 3) + intdiv($y, 2)) % 2, 5 => $x * $y % 2 + $x * $y % 3,
                6 => ($x * $y % 2 + $x * $y % 3) % 2, 7 => (($x + $y) % 2 + $x * $y % 3) % 2,
            };
            if ($um === 0) $m[$y][$x] ^= 1;
        }
        $format($maske);
        $strafe = 0; $dunkel = 0; $zeilen = [];
        for ($y = 0; $y < $n; $y++) {
            $zeilen[] = implode('', $m[$y]);
            $zeilen[] = implode('', array_column($m, $y));
            $dunkel += array_sum($m[$y]);
        }
        foreach ($zeilen as $z) {
            preg_match_all('/0{5,}|1{5,}/', $z, $t);
            foreach ($t[0] as $lauf) $strafe += strlen($lauf) - 2;
            $strafe += 40 * (preg_match_all('/(?=10111010000|00001011101)/', $z));
        }
        for ($y = 0; $y < $n - 1; $y++) for ($x = 0; $x < $n - 1; $x++) {
            $s = $m[$y][$x] + $m[$y][$x + 1] + $m[$y + 1][$x] + $m[$y + 1][$x + 1];
            if ($s === 0 || $s === 4) $strafe += 3;
        }
        $strafe += 10 * (int)floor(abs($dunkel / ($n * $n) - 0.5) * 20);
        if ($strafe < $min) { $min = $strafe; $beste = $m; }
    }
    return $beste;
}

/** Fertiges <svg> mit weißem Rand (4 Module) */
function qr_svg(string $text, string $klasse = 'qr'): string
{
    $m = qr_matrix($text);
    $n = count($m) + 8;
    $d = '';
    foreach ($m as $y => $zeile) foreach ($zeile as $x => $an) if ($an) $d .= 'M' . ($x + 4) . ' ' . ($y + 4) . 'h1v1h-1z';
    return '<svg class="' . h($klasse) . '" role="img" aria-label="QR-Code" viewBox="0 0 ' . $n . ' ' . $n . '" shape-rendering="crispEdges">'
         . '<path fill="#fff" d="M0 0h' . $n . 'v' . $n . 'H0z"/><path fill="#000" d="' . $d . '"/></svg>';
}
