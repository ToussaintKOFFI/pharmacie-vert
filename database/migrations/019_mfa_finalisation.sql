-- 19. Champs MFA administrateur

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
