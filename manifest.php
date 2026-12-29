<?php
require __DIR__ . '/inc/bootstrap.php';
header('Content-Type: application/manifest+json; charset=utf-8');
echo json_encode([
    'name'             => cfg('app_titel', 'Deckel') . ' – ' . cfg('vereinsname', ''),
    'short_name'       => cfg('app_titel', 'Deckel'),
    'start_url'        => base_path() . 'index.php',
    'scope'            => base_path(),
    'display'          => 'standalone',
    'background_color' => '#ffffff',
    'theme_color'      => farben()['haupt'],
    'icons'            => [
        ['src' => base_path() . icon_url(192), 'sizes' => '192x192', 'type' => 'image/png'],
        ['src' => base_path() . icon_url(512), 'sizes' => '512x512', 'type' => 'image/png'],
    ],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
