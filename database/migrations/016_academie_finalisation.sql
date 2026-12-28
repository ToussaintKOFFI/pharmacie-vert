-- 16. Finalisation du LMS Académie

CREATE TABLE IF NOT EXISTS academie_categories (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nom VARCHAR(150) NOT NULL,
  slug VARCHAR(180) NOT NULL UNIQUE,
  description TEXT NULL,
  presentation LONGTEXT NULL,
  image VARCHAR(255) NULL,
  statut TINYINT(1) NOT NULL DEFAULT 1,
  ordre_affichage SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  meta_titre VARCHAR(180) NULL,
  meta_description VARCHAR(320) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS academie_formation_categories (
  formation_id BIGINT UNSIGNED NOT NULL,
  categorie_id BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (formation_id, categorie_id),
  CONSTRAINT fk_afc_formation FOREIGN KEY (formation_id) REFERENCES formations(id) ON DELETE CASCADE,
  CONSTRAINT fk_afc_categorie FOREIGN KEY (categorie_id) REFERENCES academie_categories(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS academie_module_prerequis (
  module_id BIGINT UNSIGNED NOT NULL,
  prerequis_module_id BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (module_id, prerequis_module_id),
  CONSTRAINT fk_amp_module FOREIGN KEY (module_id) REFERENCES formation_modules(id) ON DELETE CASCADE,
  CONSTRAINT fk_amp_prerequis FOREIGN KEY (prerequis_module_id) REFERENCES formation_modules(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS academie_classes_live (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  formation_id BIGINT UNSIGNED NOT NULL,
  session_id BIGINT UNSIGNED NULL,
  titre VARCHAR(200) NOT NULL,
  date_debut DATETIME NOT NULL,
  date_fin DATETIME NULL,
  lien_visioconference VARCHAR(500) NULL,
  informations TEXT NULL,
  statut ENUM('planifiee','en_cours','terminee','annulee') NOT NULL DEFAULT 'planifiee',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_acl_formation FOREIGN KEY (formation_id) REFERENCES formations(id) ON DELETE CASCADE,
  CONSTRAINT fk_acl_session FOREIGN KEY (session_id) REFERENCES sessions_formation(id) ON DELETE SET NULL,
  INDEX idx_acl_dates (date_debut, statut)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS academie_attestation_verifications (
  attestation_id BIGINT UNSIGNED NOT NULL,
  identifiant_public VARCHAR(128) NOT NULL UNIQUE,
  nombre_consultations INT UNSIGNED NOT NULL DEFAULT 0,
  derniere_consultation DATETIME NULL,
  PRIMARY KEY (attestation_id),
  CONSTRAINT fk_aav_attestation FOREIGN KEY (attestation_id) REFERENCES attestations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @sql := (SELECT IF(
  EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'formations' AND COLUMN_NAME = 'reference_unique'),
  'SELECT 1',
  'ALTER TABLE formations ADD COLUMN reference_unique VARCHAR(100) NULL AFTER slug'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := (SELECT IF(
  EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'formations' AND COLUMN_NAME = 'competences'),
  'SELECT 1',
  'ALTER TABLE formations ADD COLUMN competences TEXT NULL AFTER objectifs'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := (SELECT IF(
  EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'formations' AND COLUMN_NAME = 'prerequis'),
  'SELECT 1',
  'ALTER TABLE formations ADD COLUMN prerequis TEXT NULL AFTER competences'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := (SELECT IF(
  EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'formations' AND COLUMN_NAME = 'public_cible'),
  'SELECT 1',
  'ALTER TABLE formations ADD COLUMN public_cible TEXT NULL AFTER prerequis'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := (SELECT IF(
  EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'formations' AND COLUMN_NAME = 'tarif_promotionnel'),
  'SELECT 1',
  'ALTER TABLE formations ADD COLUMN tarif_promotionnel DECIMAL(12,2) NULL AFTER prix'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := (SELECT IF(
  EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'formation_modules' AND COLUMN_NAME = 'obligatoire'),
  'SELECT 1',
  'ALTER TABLE formation_modules ADD COLUMN obligatoire TINYINT(1) NOT NULL DEFAULT 1 AFTER ordre'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := (SELECT IF(
  EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'lecons' AND COLUMN_NAME = 'obligatoire'),
  'SELECT 1',
  'ALTER TABLE lecons ADD COLUMN obligatoire TINYINT(1) NOT NULL DEFAULT 1 AFTER est_gratuite'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
