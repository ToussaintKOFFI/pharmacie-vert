-- 17. Hiérarchie initiale du catalogue boutique

INSERT IGNORE INTO categories (nom, slug, description, statut, ordre_affichage)
VALUES
  ('Plantes naturelles', 'plantes-naturelles', 'Feuilles, racines, écorces et plantes naturelles.', 1, 10),
  ('Tisanes et infusions', 'tisanes-et-infusions', 'Mélanges de plantes pour tisanes et infusions.', 1, 20),
  ('Huiles naturelles', 'huiles-naturelles', 'Huiles végétales et huiles essentielles.', 1, 30),
  ('Bien-être', 'bien-etre', 'Produits naturels autorisés pour le bien-être.', 1, 40),
  ('Cosmétiques naturels', 'cosmetiques-naturels', 'Savons, crèmes et soins cosmétiques naturels.', 1, 50),
  ('Alimentation naturelle', 'alimentation-naturelle', 'Miel, épices et aliments naturels.', 1, 60),
  ('Livres', 'livres', 'Livres physiques et numériques.', 1, 70),
  ('Coffrets', 'coffrets', 'Packs et assortiments.', 1, 80);

INSERT IGNORE INTO categories (parent_id, nom, slug, description, statut, ordre_affichage)
SELECT parent.id, 'Feuilles', 'plantes-naturelles-feuilles', 'Feuilles naturelles.', 1, 11
FROM categories parent WHERE parent.slug = 'plantes-naturelles';
INSERT IGNORE INTO categories (parent_id, nom, slug, description, statut, ordre_affichage)
SELECT parent.id, 'Racines', 'plantes-naturelles-racines', 'Racines naturelles.', 1, 12
FROM categories parent WHERE parent.slug = 'plantes-naturelles';
INSERT IGNORE INTO categories (parent_id, nom, slug, description, statut, ordre_affichage)
SELECT parent.id, 'Écorces', 'plantes-naturelles-ecorces', 'Écorces naturelles.', 1, 13
FROM categories parent WHERE parent.slug = 'plantes-naturelles';

INSERT IGNORE INTO categories (parent_id, nom, slug, description, statut, ordre_affichage)
SELECT parent.id, 'Mélanges de plantes', 'tisanes-melanges-de-plantes', 'Mélanges de plantes pour infusions.', 1, 21
FROM categories parent WHERE parent.slug = 'tisanes-et-infusions';

INSERT IGNORE INTO categories (parent_id, nom, slug, description, statut, ordre_affichage)
SELECT parent.id, 'Huiles végétales', 'huiles-vegetales', 'Huiles végétales naturelles.', 1, 31
FROM categories parent WHERE parent.slug = 'huiles-naturelles';
INSERT IGNORE INTO categories (parent_id, nom, slug, description, statut, ordre_affichage)
SELECT parent.id, 'Huiles essentielles', 'huiles-essentielles', 'Huiles essentielles.', 1, 32
FROM categories parent WHERE parent.slug = 'huiles-naturelles';

INSERT IGNORE INTO categories (parent_id, nom, slug, description, statut, ordre_affichage)
SELECT parent.id, 'Produits autorisés', 'bien-etre-produits-autorises', 'Produits autorisés dans le domaine du bien-être.', 1, 41
FROM categories parent WHERE parent.slug = 'bien-etre';

INSERT IGNORE INTO categories (parent_id, nom, slug, description, statut, ordre_affichage)
SELECT parent.id, 'Savons', 'cosmetiques-savons', 'Savons naturels.', 1, 51
FROM categories parent WHERE parent.slug = 'cosmetiques-naturels';
INSERT IGNORE INTO categories (parent_id, nom, slug, description, statut, ordre_affichage)
SELECT parent.id, 'Crèmes', 'cosmetiques-cremes', 'Crèmes naturelles.', 1, 52
FROM categories parent WHERE parent.slug = 'cosmetiques-naturels';
INSERT IGNORE INTO categories (parent_id, nom, slug, description, statut, ordre_affichage)
SELECT parent.id, 'Soins', 'cosmetiques-soins', 'Soins cosmétiques naturels.', 1, 53
FROM categories parent WHERE parent.slug = 'cosmetiques-naturels';

INSERT IGNORE INTO categories (parent_id, nom, slug, description, statut, ordre_affichage)
SELECT parent.id, 'Miel', 'alimentation-miel', 'Miels naturels.', 1, 61
FROM categories parent WHERE parent.slug = 'alimentation-naturelle';
INSERT IGNORE INTO categories (parent_id, nom, slug, description, statut, ordre_affichage)
SELECT parent.id, 'Épices', 'alimentation-epices', 'Épices naturelles.', 1, 62
FROM categories parent WHERE parent.slug = 'alimentation-naturelle';

INSERT IGNORE INTO categories (parent_id, nom, slug, description, statut, ordre_affichage)
SELECT parent.id, 'Livres physiques', 'livres-physiques', 'Livres en format physique.', 1, 71
FROM categories parent WHERE parent.slug = 'livres';
INSERT IGNORE INTO categories (parent_id, nom, slug, description, statut, ordre_affichage)
SELECT parent.id, 'Livres numériques', 'livres-numeriques', 'Livres en format numérique.', 1, 72
FROM categories parent WHERE parent.slug = 'livres';

INSERT IGNORE INTO categories (parent_id, nom, slug, description, statut, ordre_affichage)
SELECT parent.id, 'Packs', 'coffrets-packs', 'Packs et lots de produits.', 1, 81
FROM categories parent WHERE parent.slug = 'coffrets';
INSERT IGNORE INTO categories (parent_id, nom, slug, description, statut, ordre_affichage)
SELECT parent.id, 'Assortiments', 'coffrets-assortiments', 'Assortiments de produits.', 1, 82
FROM categories parent WHERE parent.slug = 'coffrets';
