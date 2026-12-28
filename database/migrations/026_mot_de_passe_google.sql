-- Autorise un mot de passe absent pour les comptes Google et permet de révoquer
-- les sessions client déjà ouvertes après un changement de mot de passe.
ALTER TABLE utilisateurs
  MODIFY mot_de_passe VARCHAR(255) NULL,
  ADD COLUMN version_mot_de_passe INT UNSIGNED NOT NULL DEFAULT 1
    AFTER mot_de_passe_configure;

UPDATE utilisateurs
SET mot_de_passe = NULL
WHERE methode_inscription = 'google' AND mot_de_passe_configure = 0;
