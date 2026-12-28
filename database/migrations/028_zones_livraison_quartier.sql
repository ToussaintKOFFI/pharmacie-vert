-- Zones de livraison avec couverture jusqu'au quartier.
-- Les nouveaux tarifs sont proposés et restent inactifs tant que couverture,
-- délai et montant n'ont pas été validés.
SET NAMES utf8mb4;

SET @sql := IF(
  EXISTS(
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'zones_livraison'
      AND COLUMN_NAME = 'quartier'
  ),
  'SELECT 1',
  'ALTER TABLE zones_livraison ADD COLUMN quartier VARCHAR(150) NULL AFTER commune'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

INSERT INTO zones_livraison
    (nom, pays, ville, commune, quartier, frais_fixes, frais_par_kg,
     delai_estime, conditions_particulieres, restrictions, statut)
SELECT
    CONCAT_WS(' · ', NULLIF(proposition.ville, ''), NULLIF(proposition.commune, ''), NULLIF(proposition.quartier, '')),
    'Côte d''Ivoire',
    proposition.ville,
    proposition.commune,
    proposition.quartier,
    proposition.frais_fixes,
    0,
    NULL,
    NULL,
    NULL,
    0
FROM (
    SELECT 'Abidjan' AS ville, 'Plateau' AS commune, CAST(NULL AS CHAR(150)) AS quartier, 1500 AS frais_fixes
    UNION ALL SELECT 'Abidjan', 'Adjamé', NULL, 1500
    UNION ALL SELECT 'Abidjan', 'Treichville', NULL, 1500
    UNION ALL SELECT 'Abidjan', 'Marcory', NULL, 1500
    UNION ALL SELECT 'Abidjan', 'Cocody', NULL, 2000
    UNION ALL SELECT 'Abidjan', 'Abobo', NULL, 2000
    UNION ALL SELECT 'Abidjan', 'Yopougon', NULL, 2000
    UNION ALL SELECT 'Abidjan', 'Attécoubé', NULL, 2000
    UNION ALL SELECT 'Abidjan', 'Koumassi', NULL, 2500
    UNION ALL SELECT 'Abidjan', 'Port-Bouët', NULL, 2500
    UNION ALL SELECT 'Abidjan', 'Bingerville', NULL, 2500
    UNION ALL SELECT 'Abidjan', 'Anyama', NULL, 2500
    UNION ALL SELECT 'Grand-Bassam', NULL, NULL, 3500
    UNION ALL SELECT 'Dabou', NULL, NULL, 3500
    UNION ALL SELECT 'Agboville', NULL, NULL, 3500
    UNION ALL SELECT 'Aboisso', NULL, NULL, 3500
    UNION ALL SELECT 'Bouaké', NULL, NULL, 4000
    UNION ALL SELECT 'Yamoussoukro', NULL, NULL, 4000
    UNION ALL SELECT 'Dimbokro', NULL, NULL, 4000
    UNION ALL SELECT 'Katiola', NULL, NULL, 4000
    UNION ALL SELECT 'Daloa', NULL, NULL, 4500
    UNION ALL SELECT 'Gagnoa', NULL, NULL, 4500
    UNION ALL SELECT 'Bouaflé', NULL, NULL, 4500
    UNION ALL SELECT 'Divo', NULL, NULL, 4500
    UNION ALL SELECT 'Korhogo', NULL, NULL, 5000
    UNION ALL SELECT 'Ferkessédougou', NULL, NULL, 5000
    UNION ALL SELECT 'Boundiali', NULL, NULL, 5000
    UNION ALL SELECT 'Bouna', NULL, NULL, 5000
    UNION ALL SELECT 'Man', NULL, NULL, 5000
    UNION ALL SELECT 'Danané', NULL, NULL, 5000
    UNION ALL SELECT 'Duékoué', NULL, NULL, 5000
    UNION ALL SELECT 'Guiglo', NULL, NULL, 5000
    UNION ALL SELECT 'San Pedro', NULL, NULL, 5000
    UNION ALL SELECT 'Soubré', NULL, NULL, 5000
    UNION ALL SELECT 'Sassandra', NULL, NULL, 5000
    UNION ALL SELECT 'Tabou', NULL, NULL, 5000
) AS proposition
WHERE NOT EXISTS (
    SELECT 1
    FROM zones_livraison AS existante
    WHERE existante.pays COLLATE utf8mb4_unicode_ci
          = 'Côte d''Ivoire' COLLATE utf8mb4_unicode_ci
      AND existante.ville COLLATE utf8mb4_unicode_ci
          <=> proposition.ville COLLATE utf8mb4_unicode_ci
      AND existante.commune COLLATE utf8mb4_unicode_ci
          <=> proposition.commune COLLATE utf8mb4_unicode_ci
      AND existante.quartier COLLATE utf8mb4_unicode_ci
          <=> proposition.quartier COLLATE utf8mb4_unicode_ci
);
