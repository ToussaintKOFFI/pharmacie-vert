SET @sql := (SELECT IF(
  EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'retours_commandes' AND COLUMN_NAME = 'decision_motif'),
  'SELECT 1',
  'ALTER TABLE retours_commandes ADD COLUMN decision_motif TEXT NULL AFTER motif'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := (SELECT IF(
  EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'retours_commandes' AND COLUMN_NAME = 'traite_par'),
  'SELECT 1',
  'ALTER TABLE retours_commandes ADD COLUMN traite_par BIGINT UNSIGNED NULL AFTER montant_rembourse'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := (SELECT IF(
  EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'retours_commandes' AND COLUMN_NAME = 'decision_at'),
  'SELECT 1',
  'ALTER TABLE retours_commandes ADD COLUMN decision_at DATETIME NULL AFTER traite_par'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := (SELECT IF(
  EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'retours_commandes' AND COLUMN_NAME = 'date_reception'),
  'SELECT 1',
  'ALTER TABLE retours_commandes ADD COLUMN date_reception DATETIME NULL AFTER decision_at'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := (SELECT IF(
  EXISTS(SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'retours_commandes' AND INDEX_NAME = 'idx_retours_statut_date'),
  'SELECT 1',
  'CREATE INDEX idx_retours_statut_date ON retours_commandes (statut, created_at)'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
