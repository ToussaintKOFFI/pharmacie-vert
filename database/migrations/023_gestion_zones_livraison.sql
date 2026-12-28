-- Zones de livraison administrables sans préremplir de tarifs ou de couverture fictifs.
SET @sql := (SELECT IF(
  EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'zones_livraison' AND COLUMN_NAME = 'delai_estime'),
  'SELECT 1',
  'ALTER TABLE zones_livraison ADD COLUMN delai_estime VARCHAR(120) NULL AFTER frais_par_kg'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := (SELECT IF(
  EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'zones_livraison' AND COLUMN_NAME = 'conditions_particulieres'),
  'SELECT 1',
  'ALTER TABLE zones_livraison ADD COLUMN conditions_particulieres TEXT NULL AFTER delai_estime'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := (SELECT IF(
  EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'zones_livraison' AND COLUMN_NAME = 'restrictions'),
  'SELECT 1',
  'ALTER TABLE zones_livraison ADD COLUMN restrictions TEXT NULL AFTER conditions_particulieres'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := (SELECT IF(
  EXISTS(SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'zones_livraison' AND INDEX_NAME = 'idx_zones_livraison_couverture'),
  'SELECT 1',
  'ALTER TABLE zones_livraison ADD INDEX idx_zones_livraison_couverture (statut, pays, ville, commune)'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

INSERT INTO permissions (nom, description, module)
VALUES ('livraisons.gerer', 'Gérer les zones et tarifs de livraison', 'livraisons')
ON DUPLICATE KEY UPDATE description = VALUES(description), module = VALUES(module);

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT role.id, permission.id
FROM roles role
CROSS JOIN permissions permission
WHERE role.nom = 'super_administrateur'
  AND permission.nom = 'livraisons.gerer';
