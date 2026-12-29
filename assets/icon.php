<?php
// App-Icon als PNG (für iPhone/Android-Homebildschirm), mit GD gezeichnet.
$s = (int)($_GET['s'] ?? 192);
if (!in_array($s, [180, 192, 512], true)) $s = 192;
if (!function_exists('imagecreatetruecolor')) { header('Location: icon.svg'); exit; }
$S = $s * 4; // vergrößert zeichnen, dann glatt verkleinern
$im = imagecreatetruecolor($S, $S);
$farbe = function (string $name, string $std) use ($im): int {
    $f = $_GET[$name] ?? '';
    [$r, $g, $b] = array_map('hexdec', str_split(is_string($f) && preg_match('/^[0-9a-f]{6}$/', $f) ? $f : $std, 2));
    return imagecolorallocate($im, $r, $g, $b);
};
$lila  = $farbe('f', '5b2a86');
$weiss = $farbe('z', 'ffffff');
imagefill($im, 0, 0, $lila);
$c = (int)($S / 2);
$r = (int)($S * 0.33);
imagefilledellipse($im, $c, $c, 2 * $r, 2 * $r, $weiss);
// Naht des Tennisballs: zwei Bögen
imagesetthickness($im, max(2, (int)($S * 0.035)));
$d = (int)($r * 2.2);
imagearc($im, $c - (int)($r * 1.45), $c, $d, $d, -38, 38, $lila);
imagearc($im, $c + (int)($r * 1.45), $c, $d, $d, 142, 218, $lila);
$out = imagecreatetruecolor($s, $s);
imagecopyresampled($out, $im, 0, 0, 0, 0, $s, $s, $S, $S);
header('Content-Type: image/png');
header('Cache-Control: public, max-age=2592000');
imagepng($out);
