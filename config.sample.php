<?php
// Vorlage – setup.php erzeugt daraus automatisch config.php.
return [
    // Datenbank (eigene DB nur für die Strichliste)
    'db_host'   => 'db',
    'db_port'   => 3306,
    'db_name'   => 'strichliste',
    'db_user'   => 'strichliste',
    'db_pass'   => 'BITTE-AENDERN',

    // Verein / Darstellung
    'vereinsname' => 'Tennisverein',
    'app_titel'   => 'Deckel',

    // Öffentliche Adresse der App (für den QR-Code), z. B. 'https://tennis.example.de/strichliste/'
    // Leer lassen = wird automatisch aus dem Aufruf ermittelt.
    'base_url'    => '',

    // Angemeldet bleiben (Tage)
    'remember_days' => 40,

    // Brute-Force-Schutz: Zugang nach so vielen falschen Passwörtern sperren (nur noch Passwort-Reset)
    'max_fehlversuche' => 10,
    // Fehlversuche je IP-Adresse in 15 Minuten, danach 15 Minuten Pause
    'ip_max_fehlversuche' => 30,
    // true nur, wenn die App hinter einem eigenen Reverse-Proxy läuft (dann zählt X-Forwarded-For)
    'proxy_ip_header' => false,

    // Gültigkeit von Passwort-Reset-Links (Stunden)
    'reset_stunden' => 48,

    // Wie lange (Minuten) darf man eigene Buchungen selbst stornieren?
    'storno_minuten' => 15,

    // Selbst-Registrierung
    'registrierung_offen' => true,
    // Vereinscode, der bei der Registrierung eingegeben werden muss (z. B. auf dem QR-Aushang). Leer = kein Code.
    'vereinscode' => '',
    // true = neue Mitglieder sind sofort aktiv; false = Admin muss freischalten
    'auto_freischalten' => false,

    'timezone' => 'Europe/Berlin',
];
