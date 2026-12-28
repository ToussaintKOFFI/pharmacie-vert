-- 18. Compléments opérationnels commerce, LMS, migrations et sécurité

CREATE TABLE IF NOT EXISTS migrations_appliquees (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  fichier VARCHAR(190) NOT NULL UNIQUE,
  empreinte CHAR(64) NOT NULL,
  appliquee_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS academie_liste_attente (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  session_id BIGINT UNSIGNED NOT NULL,
  utilisateur_id BIGINT UNSIGNED NOT NULL,
  inscription_id BIGINT UNSIGNED NULL,
  statut ENUM('en_attente','notifie','confirme','annule') NOT NULL DEFAULT 'en_attente',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_academie_attente_session_user (session_id, utilisateur_id),
  CONSTRAINT fk_ala_session FOREIGN KEY (session_id) REFERENCES sessions_formation(id) ON DELETE CASCADE,
  CONSTRAINT fk_ala_utilisateur FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE,
  CONSTRAINT fk_ala_inscription FOREIGN KEY (inscription_id) REFERENCES inscriptions_formations(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS academie_remunerations (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  formateur_id BIGINT UNSIGNED NOT NULL,
  formation_id BIGINT UNSIGNED NULL,
  type_remuneration ENUM('fixe','pourcentage','par_inscription') NOT NULL DEFAULT 'fixe',
  montant DECIMAL(12,2) NOT NULL DEFAULT 0,
  pourcentage DECIMAL(5,2) NOT NULL DEFAULT 0,
  periode VARCHAR(20) NOT NULL,
  statut ENUM('a_payer','paye','annule') NOT NULL DEFAULT 'a_payer',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_ar_formateur FOREIGN KEY (formateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE,
  CONSTRAINT fk_ar_formation FOREIGN KEY (formation_id) REFERENCES formations(id) ON DELETE SET NULL,
  INDEX idx_ar_formateur_statut (formateur_id, statut)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS retours_commandes (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  commande_id BIGINT UNSIGNED NOT NULL,
  facture_id BIGINT UNSIGNED NULL,
  motif TEXT NOT NULL,
  statut ENUM('demande','valide','refuse','recu','rembourse') NOT NULL DEFAULT 'demande',
  montant_rembourse DECIMAL(12,2) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_rc_commande FOREIGN KEY (commande_id) REFERENCES commandes(id) ON DELETE CASCADE,
  CONSTRAINT fk_rc_facture FOREIGN KEY (facture_id) REFERENCES factures(id) ON DELETE SET NULL,
  INDEX idx_rc_commande_statut (commande_id, statut)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @sql := (SELECT IF(
  EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'produits' AND COLUMN_NAME = 'stock_minimum'),
  'SELECT 1',
  'ALTER TABLE produits ADD COLUMN stock_minimum INT UNSIGNED NOT NULL DEFAULT 0 AFTER description'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := (SELECT IF(
  EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'utilisateurs' AND COLUMN_NAME = 'mfa_secret'),
  'SELECT 1',
  'ALTER TABLE utilisateurs ADD COLUMN mfa_secret VARCHAR(255) NULL AFTER email_verifie_le'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := (SELECT IF(
  EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'utilisateurs' AND COLUMN_NAME = 'mfa_actif'),
  'SELECT 1',
  'ALTER TABLE utilisateurs ADD COLUMN mfa_actif TINYINT(1) NOT NULL DEFAULT 0 AFTER mfa_secret'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := (SELECT IF(
  EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'produits' AND COLUMN_NAME = 'poids_kg'),
  'SELECT 1',
  'ALTER TABLE produits ADD COLUMN poids_kg DECIMAL(10,3) NULL AFTER stock_minimum'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := (SELECT IF(
  EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sessions_formation' AND COLUMN_NAME = 'adresse'),
  'SELECT 1',
  'ALTER TABLE sessions_formation ADD COLUMN adresse VARCHAR(255) NULL AFTER lieu'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := (SELECT IF(
  EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sessions_formation' AND COLUMN_NAME = 'date_limite_inscription'),
  'SELECT 1',
  'ALTER TABLE sessions_formation ADD COLUMN date_limite_inscription DATETIME NULL AFTER date_fin'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := (SELECT IF(
  EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sessions_formation' AND COLUMN_NAME = 'informations_pratiques'),
  'SELECT 1',
  'ALTER TABLE sessions_formation ADD COLUMN informations_pratiques TEXT NULL AFTER adresse'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
