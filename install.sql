-- Strichliste – Datenbankschema (MySQL / MariaDB)
-- Wird von setup.php automatisch ausgeführt. Alternativ in phpMyAdmin importieren.

CREATE TABLE IF NOT EXISTS mitglieder (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  vorname     VARCHAR(60)  NOT NULL,
  nachname    VARCHAR(60)  NOT NULL,
  login       VARCHAR(120) NOT NULL,
  pass_hash   VARCHAR(255) NOT NULL,
  rolle       ENUM('mitglied','theke','admin') NOT NULL DEFAULT 'mitglied',
  status      ENUM('offen','aktiv','gesperrt') NOT NULL DEFAULT 'offen',
  created_at  DATETIME NOT NULL,
  last_login  DATETIME NULL,
  reset_angefragt DATETIME NULL,
  fehlversuche    INT NOT NULL DEFAULT 0,
  login_gesperrt  DATETIME NULL,
  ep3_uid         INT UNSIGNED NULL,
  ep3_lock_sig    CHAR(64) NULL,
  UNIQUE KEY uq_login (login),
  UNIQUE KEY uq_ep3_uid (ep3_uid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_tokens (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  mitglied_id    INT UNSIGNED NOT NULL,
  selector       CHAR(24) NOT NULL,
  validator_hash CHAR(64) NOT NULL,
  expires_at     DATETIME NOT NULL,
  created_at     DATETIME NOT NULL,
  pw_sig         CHAR(64) NULL,
  UNIQUE KEY uq_selector (selector),
  KEY ix_mitglied (mitglied_id),
  CONSTRAINT fk_tok_mitglied FOREIGN KEY (mitglied_id) REFERENCES mitglieder(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS artikel (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name        VARCHAR(80) NOT NULL,
  kategorie   VARCHAR(40) NOT NULL DEFAULT 'Getränke',
  preis_cent  INT UNSIGNED NOT NULL,
  sort        INT NOT NULL DEFAULT 0,
  aktiv       TINYINT(1) NOT NULL DEFAULT 1,
  bestand_fuehren TINYINT(1) NOT NULL DEFAULT 1,
  gebinde         INT NOT NULL DEFAULT 1,
  mindestbestand  INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Wer (helfer_id) darf auf wessen Konto (konto_id) Striche machen
CREATE TABLE IF NOT EXISTS freigaben (
  konto_id    INT UNSIGNED NOT NULL,
  helfer_id   INT UNSIGNED NOT NULL,
  created_at  DATETIME NOT NULL,
  PRIMARY KEY (konto_id, helfer_id),
  KEY ix_helfer (helfer_id),
  CONSTRAINT fk_frei_konto  FOREIGN KEY (konto_id)  REFERENCES mitglieder(id) ON DELETE CASCADE,
  CONSTRAINT fk_frei_helfer FOREIGN KEY (helfer_id) REFERENCES mitglieder(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Jeder Strich. Preis und Name werden zum Buchungszeitpunkt festgehalten.
CREATE TABLE IF NOT EXISTS buchungen (
  id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  vorgang       CHAR(16) NOT NULL,
  konto_id      INT UNSIGNED NOT NULL,
  erfasst_von   INT UNSIGNED NOT NULL,
  artikel_id    INT UNSIGNED NOT NULL,
  artikel_name  VARCHAR(80) NOT NULL,
  menge         SMALLINT UNSIGNED NOT NULL,
  preis_cent    INT UNSIGNED NOT NULL,
  created_at    DATETIME NOT NULL,
  storniert_at  DATETIME NULL,
  storniert_von INT UNSIGNED NULL,
  abrechnung_id INT UNSIGNED NULL,
  KEY ix_abrechnung (abrechnung_id),
  KEY ix_konto_zeit (konto_id, created_at),
  KEY ix_zeit (created_at),
  KEY ix_erfasser (erfasst_von, created_at),
  KEY ix_vorgang (vorgang),
  CONSTRAINT fk_b_konto   FOREIGN KEY (konto_id)    REFERENCES mitglieder(id),
  CONSTRAINT fk_b_erf     FOREIGN KEY (erfasst_von) REFERENCES mitglieder(id),
  CONSTRAINT fk_b_artikel FOREIGN KEY (artikel_id)  REFERENCES artikel(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Einzahlungen / Ausgleich (positiv = eingezahlt, negativ = Korrektur)
CREATE TABLE IF NOT EXISTS zahlungen (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  mitglied_id  INT UNSIGNED NOT NULL,
  betrag_cent  INT NOT NULL,
  datum        DATE NOT NULL,
  notiz        VARCHAR(200) NOT NULL DEFAULT '',
  erfasst_von  INT UNSIGNED NOT NULL,
  created_at   DATETIME NOT NULL,
  abrechnung_id     INT UNSIGNED NULL,
  aus_abrechnung_id INT UNSIGNED NULL,
  KEY ix_mitglied (mitglied_id),
  KEY ix_abrechnung (abrechnung_id),
  CONSTRAINT fk_z_mitglied FOREIGN KEY (mitglied_id) REFERENCES mitglieder(id),
  CONSTRAINT fk_z_erf      FOREIGN KEY (erfasst_von) REFERENCES mitglieder(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Einstellungen / Merker (z. B. Tag der letzten Sicherung)
CREATE TABLE IF NOT EXISTS einstellungen (
  schluessel  VARCHAR(60) NOT NULL PRIMARY KEY,
  wert        TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Abrechnungsläufe (festgeschriebene Zeiträume)
CREATE TABLE IF NOT EXISTS abrechnungen (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  stichtag     DATETIME NOT NULL,
  created_at   DATETIME NOT NULL,
  erstellt_von INT UNSIGNED NOT NULL,
  notiz        VARCHAR(200) NOT NULL DEFAULT '',
  summe_cent   INT NOT NULL DEFAULT 0,
  mitglieder   INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS abrechnung_posten (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Passwort-Reset-Links (nur der Hash wird gespeichert)
CREATE TABLE IF NOT EXISTS passwort_tokens (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  mitglied_id  INT UNSIGNED NOT NULL,
  token_hash   CHAR(64) NOT NULL,
  expires_at   DATETIME NOT NULL,
  created_at   DATETIME NOT NULL,
  erstellt_von INT UNSIGNED NULL,
  used_at      DATETIME NULL,
  UNIQUE KEY uq_token (token_hash),
  KEY ix_mitglied (mitglied_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Fehlversuche je IP (Brute-Force-Schutz)
CREATE TABLE IF NOT EXISTS login_versuche (
  id    BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ip    VARCHAR(45) NOT NULL,
  art   VARCHAR(20) NOT NULL,
  zeit  DATETIME NOT NULL,
  KEY ix_ip_zeit (ip, art, zeit)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Vorgangsnummern: verhindern, dass dasselbe Formular doppelt gebucht wird
CREATE TABLE IF NOT EXISTS vorgaenge (
  vorgang     CHAR(16) NOT NULL PRIMARY KEY,
  mitglied_id INT UNSIGNED NOT NULL,
  inhalt_hash CHAR(64) NOT NULL,
  created_at  DATETIME NOT NULL,
  KEY ix_zeit (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bestand: Zählung, Wareneingang (+), Schwund (−)
CREATE TABLE IF NOT EXISTS bestand_bewegungen (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
