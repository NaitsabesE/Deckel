<?php
/**
 * Datenbank-Updates für bestehende Installationen. Läuft bei jedem Aufruf, tut aber nur etwas,
 * wenn die gespeicherte Schema-Version kleiner ist als SCHEMA_VERSION.
 */
const SCHEMA_VERSION = 7;

function migrate(): void
{
    try {
        db()->exec("CREATE TABLE IF NOT EXISTS einstellungen (schluessel VARCHAR(60) NOT NULL PRIMARY KEY, wert TEXT NULL)
                    ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $v = (int)(setting('schema_version') ?? 1);
        if ($v >= SCHEMA_VERSION) return;
        if (!db()->query("SHOW TABLES LIKE 'buchungen'")->fetchColumn()) return;   // Einrichtung noch nicht fertig
    } catch (Throwable $e) {
        return;
    }

    if ($v < 2) {
        // Abrechnungsläufe
        $pdo = db();
        $pdo->exec("CREATE TABLE IF NOT EXISTS abrechnungen (
            id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            stichtag     DATETIME NOT NULL,
            created_at   DATETIME NOT NULL,
            erstellt_von INT UNSIGNED NOT NULL,
            notiz        VARCHAR(200) NOT NULL DEFAULT '',
            summe_cent   INT NOT NULL DEFAULT 0,
            mitglieder   INT NOT NULL DEFAULT 0
          ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS abrechnung_posten (
            id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            abrechnung_id  INT UNSIGNED NOT NULL,
            mitglied_id    INT UNSIGNED NOT NULL,
            stueck         INT NOT NULL DEFAULT 0,
            verbrauch_cent INT NOT NULL DEFAULT 0,
            zahlungen_cent INT NOT NULL DEFAULT 0,
            uebertrag_cent INT NOT NULL DEFAULT 0,
            betrag_cent    INT NOT NULL DEFAULT 0,
            bezahlt_am     DATE NULL,
            UNIQUE KEY uq_abr_mitglied (abrechnung_id, mitglied_id),
            KEY ix_mitglied (mitglied_id)
          ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("ALTER TABLE buchungen ADD COLUMN IF NOT EXISTS abrechnung_id INT UNSIGNED NULL");
        $pdo->exec("ALTER TABLE buchungen ADD INDEX IF NOT EXISTS ix_abrechnung (abrechnung_id)");
        $pdo->exec("ALTER TABLE zahlungen ADD COLUMN IF NOT EXISTS abrechnung_id INT UNSIGNED NULL");
        $pdo->exec("ALTER TABLE zahlungen ADD COLUMN IF NOT EXISTS aus_abrechnung_id INT UNSIGNED NULL");
        $pdo->exec("ALTER TABLE zahlungen ADD INDEX IF NOT EXISTS ix_abrechnung (abrechnung_id)");
        setting_set('schema_version', '2');
    }

    if ($v < 3) {
        // Passwort-Reset
        $pdo = db();
        $pdo->exec("CREATE TABLE IF NOT EXISTS passwort_tokens (
            id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            mitglied_id  INT UNSIGNED NOT NULL,
            token_hash   CHAR(64) NOT NULL,
            expires_at   DATETIME NOT NULL,
            created_at   DATETIME NOT NULL,
            erstellt_von INT UNSIGNED NULL,
            used_at      DATETIME NULL,
            UNIQUE KEY uq_token (token_hash),
            KEY ix_mitglied (mitglied_id)
          ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("ALTER TABLE mitglieder ADD COLUMN IF NOT EXISTS reset_angefragt DATETIME NULL");
        setting_set('schema_version', '3');
    }

    if ($v < 4) {
        // Brute-Force-Schutz
        $pdo = db();
        $pdo->exec("ALTER TABLE mitglieder ADD COLUMN IF NOT EXISTS fehlversuche INT NOT NULL DEFAULT 0");
        $pdo->exec("ALTER TABLE mitglieder ADD COLUMN IF NOT EXISTS login_gesperrt DATETIME NULL");
        $pdo->exec("CREATE TABLE IF NOT EXISTS login_versuche (
            id    BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            ip    VARCHAR(45) NOT NULL,
            art   VARCHAR(20) NOT NULL,
            zeit  DATETIME NOT NULL,
            KEY ix_ip_zeit (ip, art, zeit)
          ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        setting_set('schema_version', '4');
    }

    if ($v < 5) {
        // Anbindung Platzbuchungssystem ep3-bs
        $pdo = db();
        $pdo->exec("ALTER TABLE mitglieder ADD COLUMN IF NOT EXISTS ep3_uid INT UNSIGNED NULL");
        $pdo->exec("ALTER TABLE mitglieder ADD COLUMN IF NOT EXISTS ep3_lock_sig CHAR(64) NULL");
        $pdo->exec("ALTER TABLE mitglieder ADD UNIQUE INDEX IF NOT EXISTS uq_ep3_uid (ep3_uid)");
        setting_set('schema_version', '5');
    }

    if ($v < 6) {
        // Vorgangsnummern gegen Doppelbuchungen + Getränkebestand
        $pdo = db();
        $pdo->exec("CREATE TABLE IF NOT EXISTS vorgaenge (
            vorgang     CHAR(16) NOT NULL PRIMARY KEY,
            mitglied_id INT UNSIGNED NOT NULL,
            inhalt_hash CHAR(64) NOT NULL,
            created_at  DATETIME NOT NULL,
            KEY ix_zeit (created_at)
          ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS bestand_bewegungen (
            id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            artikel_id    INT UNSIGNED NOT NULL,
            art           ENUM('zaehlung','eingang','schwund') NOT NULL,
            menge         INT NOT NULL DEFAULT 0,
            gezaehlt      INT NULL,
            buchung_bis   BIGINT UNSIGNED NOT NULL DEFAULT 0,
            notiz         VARCHAR(200) NOT NULL DEFAULT '',
            erfasst_von   INT UNSIGNED NOT NULL,
            created_at    DATETIME NOT NULL,
            storniert_at  DATETIME NULL,
            storniert_von INT UNSIGNED NULL,
            KEY ix_artikel (artikel_id, art, id)
          ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        // ohne „ADD COLUMN IF NOT EXISTS“, damit es auch auf MySQL (nicht nur MariaDB) läuft
        $spalten = array_column($pdo->query('SHOW COLUMNS FROM artikel')->fetchAll(), 'Field');
        foreach (['bestand_fuehren' => 'TINYINT(1) NOT NULL DEFAULT 1', 'gebinde' => 'INT NOT NULL DEFAULT 1', 'mindestbestand' => 'INT NOT NULL DEFAULT 0'] as $s => $typ) {
            if (in_array($s, $spalten, true)) continue;
            try { $pdo->exec("ALTER TABLE artikel ADD COLUMN $s $typ"); }
            catch (PDOException $e) { if (($e->errorInfo[1] ?? 0) !== 1060) throw $e; }   // 1060 = parallel schon angelegt
        }
        setting_set('schema_version', '6');
    }

    if ($v < 7) {
        // Gemerkte Anmeldungen verfallen bei Passwortwechsel
        $pdo = db();
        if (!in_array('pw_sig', array_column($pdo->query('SHOW COLUMNS FROM login_tokens')->fetchAll(), 'Field'), true)) {
            try { $pdo->exec('ALTER TABLE login_tokens ADD COLUMN pw_sig CHAR(64) NULL'); }
            catch (PDOException $e) { if (($e->errorInfo[1] ?? 0) !== 1060) throw $e; }
        }
        setting_set('schema_version', '7');
    }
}
