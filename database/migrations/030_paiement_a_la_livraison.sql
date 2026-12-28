-- 30. Paiement à la livraison pour les commandes physiques

SET @sql := (SELECT IF(
  EXISTS(SELECT 1 FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'commandes' AND COLUMN_NAME = 'methode_paiement'),
  'SET @noop := 1',
  'ALTER TABLE commandes ADD COLUMN methode_paiement ENUM(''wave'',''paiement_livraison'') NULL AFTER statut_paiement'
));
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

UPDATE commandes commande
SET methode_paiement = 'wave'
WHERE methode_paiement IS NULL
  AND EXISTS (
    SELECT 1 FROM paiements paiement
    WHERE paiement.commande_id = commande.id AND paiement.prestataire = 'wave'
  );
