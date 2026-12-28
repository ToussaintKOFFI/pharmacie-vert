-- Documents commerciaux : factures, justificatifs de paiement de test et proformas.
-- Les nouvelles répartitions HT/taxes restent NULL tant que le régime fiscal n'est pas configuré.

SET @sql := (SELECT IF(
  EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'factures' AND COLUMN_NAME = 'type_document'),
  'SET @migration_noop = 0',
  "ALTER TABLE factures ADD COLUMN type_document ENUM('facture','justificatif_test') NOT NULL DEFAULT 'facture' AFTER commande_id"
));
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

UPDATE factures SET type_document = 'justificatif_test' WHERE numero_facture LIKE 'SIM-FAC-%';

SET @sql := (SELECT IF(
  EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'factures' AND COLUMN_NAME = 'identifiant_public'),
  'SET @migration_noop = 0',
  'ALTER TABLE factures ADD COLUMN identifiant_public CHAR(64) NULL AFTER numero_facture'
));
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql := (SELECT IF(
  EXISTS(SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'factures' AND INDEX_NAME = 'uq_factures_identifiant_public'),
  'SET @migration_noop = 0',
  'CREATE UNIQUE INDEX uq_factures_identifiant_public ON factures (identifiant_public)'
));
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

ALTER TABLE factures
  MODIFY montant_ht DECIMAL(12,2) NULL DEFAULT NULL,
  MODIFY montant_taxes DECIMAL(12,2) NULL DEFAULT NULL;

SET @sql := (SELECT IF(
  EXISTS(SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'factures' AND INDEX_NAME = 'uq_facture_commande_type'),
  'SET @migration_noop = 0',
  'CREATE UNIQUE INDEX uq_facture_commande_type ON factures (commande_id, type_document)'
));
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql := (SELECT IF(
  EXISTS(SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'factures' AND INDEX_NAME = 'uq_facture_commande'),
  'ALTER TABLE factures DROP INDEX uq_facture_commande',
  'SET @migration_noop = 0'
));
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS proformas (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  commande_id BIGINT UNSIGNED NOT NULL UNIQUE,
  numero_proforma VARCHAR(100) NOT NULL UNIQUE,
  identifiant_public CHAR(64) NOT NULL UNIQUE,
  montant DECIMAL(12,2) NOT NULL,
  devise CHAR(3) NOT NULL DEFAULT 'XOF',
  date_emission DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_proformas_commande FOREIGN KEY (commande_id) REFERENCES commandes(id)
) ENGINE=InnoDB;
