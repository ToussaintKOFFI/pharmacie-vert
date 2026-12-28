-- 20. Structures finales CRM, LMS, stock et livraison

CREATE TABLE IF NOT EXISTS academie_chapitres (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  module_id BIGINT UNSIGNED NOT NULL,
  titre VARCHAR(200) NOT NULL,
  description TEXT NULL,
  ordre INT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_ac_chapitre_module FOREIGN KEY (module_id) REFERENCES formation_modules(id) ON DELETE CASCADE,
  INDEX idx_ac_chapitre_module_ordre (module_id, ordre)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @sql := (SELECT IF(
  EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'lecons' AND COLUMN_NAME = 'chapitre_id'),
  'SELECT 1',
  'ALTER TABLE lecons ADD COLUMN chapitre_id BIGINT UNSIGNED NULL AFTER module_id'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := (SELECT IF(
  EXISTS(SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
         WHERE CONSTRAINT_SCHEMA = DATABASE()
           AND TABLE_NAME = 'lecons'
           AND CONSTRAINT_NAME = 'fk_lecons_chapitre'),
  'SELECT 1',
  'ALTER TABLE lecons ADD CONSTRAINT fk_lecons_chapitre FOREIGN KEY (chapitre_id) REFERENCES academie_chapitres(id) ON DELETE SET NULL'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS favoris_utilisateurs (
  utilisateur_id BIGINT UNSIGNED NOT NULL,
  type_cible ENUM('produit','formation','livre','article','plante') NOT NULL,
  cible_id BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (utilisateur_id, type_cible, cible_id),
  CONSTRAINT fk_favoris_utilisateur FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS campagnes_promo (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nom VARCHAR(180) NOT NULL,
  code VARCHAR(80) NULL,
  type_promotion ENUM('pourcentage','montant') NOT NULL DEFAULT 'pourcentage',
  valeur DECIMAL(12,2) NOT NULL DEFAULT 0,
  date_debut DATETIME NULL,
  date_fin DATETIME NULL,
  actif TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
