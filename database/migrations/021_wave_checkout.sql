-- 21. Rapprochement Wave et accès privé aux commandes invité

SET @sql := (SELECT IF(
  EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'commandes' AND COLUMN_NAME = 'identifiant_invite_hash'),
  'SELECT 1',
  'ALTER TABLE commandes ADD COLUMN identifiant_invite_hash CHAR(64) NULL AFTER cle_idempotence'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

ALTER TABLE paiements
  MODIFY statut ENUM('en_attente','confirme','echoue','rembourse','annule','expire') NOT NULL DEFAULT 'en_attente';

ALTER TABLE commandes
  MODIFY statut_paiement ENUM('en_attente','partiel','paye','echoue','rembourse','simule','annule','expire') NOT NULL DEFAULT 'en_attente';
