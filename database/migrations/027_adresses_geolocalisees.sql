SET @sql := IF(
  EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'adresses' AND COLUMN_NAME = 'latitude'),
  'SELECT 1',
  'ALTER TABLE adresses ADD COLUMN latitude DECIMAL(10,7) NULL AFTER adresse_complete'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql := IF(
  EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'adresses' AND COLUMN_NAME = 'longitude'),
  'SELECT 1',
  'ALTER TABLE adresses ADD COLUMN longitude DECIMAL(10,7) NULL AFTER latitude'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql := IF(
  EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'adresses' AND COLUMN_NAME = 'google_place_id'),
  'SELECT 1',
  'ALTER TABLE adresses ADD COLUMN google_place_id VARCHAR(255) NULL AFTER longitude'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql := IF(
  EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'livraisons' AND COLUMN_NAME = 'latitude'),
  'SELECT 1',
  'ALTER TABLE livraisons ADD COLUMN latitude DECIMAL(10,7) NULL AFTER adresse_livraison'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql := IF(
  EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'livraisons' AND COLUMN_NAME = 'longitude'),
  'SELECT 1',
  'ALTER TABLE livraisons ADD COLUMN longitude DECIMAL(10,7) NULL AFTER latitude'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
