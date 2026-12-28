-- Notifications persistantes, destinataires selon permissions et préférences administrateur.
SET @sql := (SELECT IF(
  EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notifications' AND COLUMN_NAME = 'categorie'),
  'SELECT 1',
  "ALTER TABLE notifications ADD COLUMN categorie VARCHAR(40) NOT NULL DEFAULT 'autres' AFTER canal"
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := (SELECT IF(
  EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notifications' AND COLUMN_NAME = 'priorite'),
  'SELECT 1',
  "ALTER TABLE notifications ADD COLUMN priorite ENUM('ordinaire','importante','urgente') NOT NULL DEFAULT 'ordinaire' AFTER categorie"
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := (SELECT IF(
  EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notifications' AND COLUMN_NAME = 'reference_type'),
  'SELECT 1',
  'ALTER TABLE notifications ADD COLUMN reference_type VARCHAR(60) NULL AFTER priorite'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := (SELECT IF(
  EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notifications' AND COLUMN_NAME = 'reference_id'),
  'SELECT 1',
  'ALTER TABLE notifications ADD COLUMN reference_id BIGINT UNSIGNED NULL AFTER reference_type'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := (SELECT IF(
  EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notifications' AND COLUMN_NAME = 'url_interne'),
  'SELECT 1',
  'ALTER TABLE notifications ADD COLUMN url_interne VARCHAR(500) NULL AFTER reference_id'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := (SELECT IF(
  EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notifications' AND COLUMN_NAME = 'donnees_json'),
  'SELECT 1',
  'ALTER TABLE notifications ADD COLUMN donnees_json JSON NULL AFTER url_interne'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := (SELECT IF(
  EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notifications' AND COLUMN_NAME = 'cle_deduplication'),
  'SELECT 1',
  'ALTER TABLE notifications ADD COLUMN cle_deduplication CHAR(64) NULL AFTER donnees_json'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := (SELECT IF(
  EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notifications' AND COLUMN_NAME = 'archivee_le'),
  'SELECT 1',
  'ALTER TABLE notifications ADD COLUMN archivee_le DATETIME NULL AFTER date_lecture'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := (SELECT IF(
  EXISTS(SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notifications' AND INDEX_NAME = 'uq_notifications_user_dedupe'),
  'SELECT 1',
  'ALTER TABLE notifications ADD UNIQUE INDEX uq_notifications_user_dedupe (utilisateur_id, cle_deduplication)'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := (SELECT IF(
  EXISTS(SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notifications' AND INDEX_NAME = 'idx_notifications_user_flux'),
  'SELECT 1',
  'ALTER TABLE notifications ADD INDEX idx_notifications_user_flux (utilisateur_id, est_lue, archivee_le, id)'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS preferences_notifications (
  utilisateur_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
  notifications_actives BOOLEAN NOT NULL DEFAULT TRUE,
  sons_actifs BOOLEAN NOT NULL DEFAULT FALSE,
  volume_son TINYINT UNSIGNED NOT NULL DEFAULT 70,
  notifications_natives BOOLEAN NOT NULL DEFAULT FALSE,
  categories_json JSON NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_preferences_notifications_user FOREIGN KEY (utilisateur_id)
    REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB;
