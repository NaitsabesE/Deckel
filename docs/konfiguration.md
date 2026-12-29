# Konfiguration

[← Übersicht](../README.md)

Vorlage ist [`config.sample.php`](../config.sample.php). `config.php` enthält Zugangsdaten und gehört nie in ein Repository.

| Wert | Standard | Bedeutung |
|---|---|---|
| `db_host`, `db_port`, `db_name`, `db_user`, `db_pass` | | Datenbank-Zugang |
| `vereinsname`, `app_titel` | | Startwerte. Die Einstellungen in der App gehen vor. |
| `base_url` | leer | Öffentliche Adresse für QR-Codes und Links. Leer = aus dem Aufruf ermittelt |
| `remember_days` | 40 | Tage angemeldet bleiben |
| `max_fehlversuche` | 10 | Falsche Passwörter bis zur Sperre des Zugangs |
| `ip_max_fehlversuche` | 30 | Fehlversuche je IP-Adresse in 15 Minuten |
| `proxy_ip_header` | `false` | Nur hinter einem eigenen Reverse-Proxy auf `true`, dann zählt `X-Forwarded-For` |
| `reset_stunden` | 48 | Gültigkeit der Links zum Zurücksetzen |
| `storno_minuten` | 15 | So lange dürfen Mitglieder selbst stornieren |
| `registrierung_offen` | `true` | Selbst registrieren erlaubt |
| `vereinscode` | leer | Code für die Registrierung. Leer = kein Code |
| `auto_freischalten` | `false` | `true` = neue Mitglieder sind sofort aktiv |
| `timezone` | `Europe/Berlin` | Zeitzone |

Ist die App öffentlich erreichbar, setze einen schwer zu erratenden Vereinscode und lass `auto_freischalten` auf `false`.
