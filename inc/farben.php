<?php
/**
 * Vereinsfarben (Verwaltung → Einstellungen → Farben): Hauptfarbe, Zweitfarbe (Schrift auf Kopf und Knöpfen), Hintergrund.
 * Alle Zwischentöne werden daraus berechnet und so weit abgedunkelt, dass Text lesbar bleibt.
 */
const FARBEN_STANDARD = ['haupt' => '#5b2a86', 'zweit' => '#ffffff', 'grund' => '#f6f2fa'];
const FARBEN_VORLAGEN = [
    'Lila-Weiß (Standard)' => FARBEN_STANDARD,
    'Blau-Weiß'  => ['haupt' => '#0b4ea2', 'zweit' => '#ffffff', 'grund' => '#f1f5fb'],
    'Rot-Weiß'   => ['haupt' => '#b5121b', 'zweit' => '#ffffff', 'grund' => '#fbf4f3'],
    'Grün-Weiß'  => ['haupt' => '#0b6b3a', 'zweit' => '#ffffff', 'grund' => '#f1f8f3'],
];

function farbe_gueltig(string $f): bool { return (bool)preg_match('/^#[0-9a-f]{6}$/', $f); }

function farben(): array
{
    static $f = null;
    if ($f !== null) return $f;
    $f = FARBEN_STANDARD;
    foreach ($f as $k => $std) {
        try { $w = (string)setting('farbe_' . $k); } catch (Throwable $e) { break; }
        if (farbe_gueltig($w)) $f[$k] = $w;
    }
    return $f;
}

function farbe_rgb(string $f): array { return array_map('hexdec', str_split(substr($f, 1), 2)); }

/** $anteil von $b in $a mischen (0–1) */
function farbe_mix(string $a, string $b, float $anteil): string
{
    $x = farbe_rgb($a); $y = farbe_rgb($b); $o = '#';
    foreach ($x as $i => $w) $o .= sprintf('%02x', (int)round($w + ($y[$i] - $w) * $anteil));
    return $o;
}

/** Kontrastverhältnis nach WCAG (1–21) */
function farbe_kontrast(string $a, string $b): float
{
    $hell = function (string $f): float {
        $l = array_map(fn($w) => $w / 255 <= 0.04045 ? $w / 255 / 12.92 : (($w / 255 + 0.055) / 1.055) ** 2.4, farbe_rgb($f));
        return 0.2126 * $l[0] + 0.7152 * $l[1] + 0.0722 * $l[2];
    };
    $x = $hell($a); $y = $hell($b);
    return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
}

/** Fehlermeldung, wenn die Kombination nicht lesbar wäre, sonst null */
function farben_pruefen(array $f): ?string
{
    if (array_filter($f, fn($w) => !farbe_gueltig($w))) return 'Bitte gültige Farben wählen, z. B. #0b4ea2.';
    if (farbe_kontrast($f['haupt'], $f['zweit']) < 4.5) return 'Hauptfarbe und Zweitfarbe sind sich zu ähnlich – die Schrift auf Kopf und Knöpfen wäre schlecht lesbar.';
    if (farbe_kontrast($f['grund'], '#6e6580') < 4.5) return 'Der Hintergrund ist zu dunkel. Bitte einen sehr hellen Ton wählen.';
    return null;
}

/** Überschreibt die Farbvariablen aus style.css; leer bei Standardfarben */
function farben_css(): string
{
    $f = farben();
    if ($f === FARBEN_STANDARD) return '';
    ['haupt' => $h, 'zweit' => $z, 'grund' => $g] = $f;
    // Textfarbe: Hauptfarbe, notfalls abgedunkelt, bis sie auf hellen Flächen lesbar ist
    $text = $h; $hell = farbe_mix('#ffffff', $h, .09);
    for ($i = 0; $i < 20 && min(farbe_kontrast($text, $g), farbe_kontrast($text, $hell)) < 4.5; $i++) $text = farbe_mix($text, '#000000', .1);
    $akzent = farbe_mix($text, '#ffffff', .18);
    if (min(farbe_kontrast($akzent, $g), farbe_kontrast($akzent, '#ffffff')) < 4.5) $akzent = $text;
    // Verlauf: nur so stark, dass die Zweitfarbe darauf lesbar bleibt
    $stufe = function (string $ziel, float $a) use ($h, $z): string {
        while ($a > .01 && farbe_kontrast(farbe_mix($h, $ziel, $a), $z) < 4.5) $a -= .02;
        return $a > .01 ? farbe_mix($h, $ziel, $a) : $h;
    };
    $v = ['--haupt' => $h, '--auf' => $z, '--bg' => $g, '--lila' => $text, '--akzent' => $akzent, '--lila-hell' => $hell,
          '--lila-mittel' => farbe_mix('#ffffff', $text, .42), '--rand' => farbe_mix('#ffffff', $text, .14),
          '--schimmer' => farbe_mix('#ffffff', $h, .16), '--hauch' => farbe_mix('#ffffff', $h, .025),
          '--schatten-rgb' => implode(', ', farbe_rgb(farbe_mix($h, '#000000', .5))), '--glanz-rgb' => implode(', ', farbe_rgb($akzent)),
          '--verlauf' => 'linear-gradient(135deg, ' . $stufe('#ffffff', .2) . " 0%, $h 45%, " . $stufe('#000000', .32) . ' 100%)'];
    $css = '';
    foreach ($v as $k => $w) $css .= "$k:$w;";
    return "<style>:root{{$css}}</style>\n";
}

/** Adresse des App-Icons in Vereinsfarben */
function icon_url(int $groesse): string
{
    $f = farben();
    return "assets/icon.php?s=$groesse" . ($f === FARBEN_STANDARD ? '' : '&f=' . substr($f['haupt'], 1) . '&z=' . substr($f['zweit'], 1));
}
