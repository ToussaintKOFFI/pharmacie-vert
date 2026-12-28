# Recette V1 — matrice des exigences

> Cette matrice est une photographie de la première passe. Pour le constat actualisé après diagnostic MySQL, migrations 021/023/024, gestion des zones et parcours de retours, consulter [la recette globale](recette-globale.md) et [le rapport d’audit global](rapport-audit-recette-globale.md).

**La Pharmacie Verte · 9 décembre 2026**

## Estimation

| Mesure | Estimation | Sens du chiffre |
|---|---:|---|
| Développé | ~68 % | Fonctionnalités V1 regroupées qui ont déjà une implémentation substantielle dans le dépôt. |
| Connecté | ~35 % | Parcours câblés entre routes, contrôleurs, services et contrat de persistance/API dans le code. Ce chiffre ne confirme pas qu’un fournisseur externe est joignable. |
| Vérifié | ~18 % | Exigences ayant au moins une preuve de test ciblé ou de contrôle statique. Ce n’est pas une recette de bout en bout. |

Estimations qualitatives sur les grands domaines du cahier des charges, pas un comptage des fichiers ni une certification de préparation commerciale.

## Matrice

| Domaine V1 | Statut | Éléments livrés / preuve | Reste à faire |
|---|---|---|---|
| Site public, CMS, pages et navigation | connecté | Routes publiques et écrans d’administration branchés au schéma de contenus. | Vérifier la base réelle, les contenus publiés, les parcours mobiles et les états vides. |
| Comptes, vérification e-mail et récupération | développé | Authentification, jetons temporaires et OTP; file d’e-mails côté code. | Vérifier MySQL, SMTP, DNS et les parcours sur comptes de recette. |
| MFA administrateur obligatoire | développé | Enrôlement TOTP à la première connexion; défi avant ouverture de session; anciennes sessions sans MFA rejetées; journal des échecs. | Recette MySQL/UI, génération/stockage en production et procédure de récupération MFA. |
| Catalogue, panier et stock | connecté | Prix/quantités recalculés côté serveur; tables et services de réservation présents. | Valider concurrence, inventaires, lots/alertes et jeu de données réel. |
| Commandes, livraison et retours | partiel | Checkout contrôlé; calcul serveur par zone, tarif fixe et poids pour la boutique. | Connexion MySQL, zones/tarifs/poids validés, transporteur, expédition, retours et annulations complets. Le parcours de livres physiques conserve un forfait dédié. |
| Paiement Wave | développé | Session API, retour navigateur non fiable, rapprochement montant/devise/référence, webhook signé, déduplication, statuts et remboursement total. | Clés et marchand sandbox, HTTPS public, webhook enregistré, MySQL; scénarios d’intégration jamais exécutés ici. |
| Simulation de paiement | vérifié | Modes et fournisseur affiché contrôlés; seule l’option Wave (simulation) est présentée; simulation interdite en production. | Vérifier les écrans réels sur le serveur de recette. |
| LMS / Académie | partiel | Catalogue, gestion des sessions/contenus et inscriptions présentes. | Parcours complet apprenant/formateur, progression, évaluations, capacité, annulations et attestations vérifiables. |
| Bibliothèque numérique | développé | Catalogue et téléchargement privé; les droits associés à une commande sont confirmés côté serveur après paiement. | MySQL et scénarios Wave; collections avancées, auteurs, offres et précommandes selon les choix de contenu. |
| Livres physiques | partiel | Commande dédiée et frais de livraison configurables. | Tarification par zone et poids, stock/expédition et validation des données commerciales. |
| Plantes, conseils et blog | partiel | CMS, publication et workflow éditorial présents. | Fiches, sources scientifiques, contre-indications et contenus doivent être fournis et validés; pas de contenu médical inventé. |
| CRM, newsletter et campagnes e-mail | développé | Consentement/préférences, file, journaux et scripts CLI raccordés au code. | SMTP, cron, DNS, erreurs/reprises et désabonnement à recetter. |
| SMS, WhatsApp, visioconférence, livraison tierce | absent | Aucun prestataire/secret externe exploitable n’est configuré. | Fournir les contrats et accès uniquement si retenus en V1. |
| Administration et permissions | partiel | Nombreux écrans, contrôles serveur, journaux et configuration MFA. | Recette par rôle et action sur MySQL; couverture des fonctions restantes. |
| Rapports et exports | partiel | Tableau de bord connecté au modèle; export CSV sur certaines données. | Marges, rapprochement, PDF/XLSX et validation des calculs comptables. |
| Factures, taxes, remboursements et comptabilité | partiel | Facturation après paiement et remboursement total Wave; traces de demande prévues. | Valider taxes, avoirs, règles ivoiriennes et rapprochement. Aucun conseil de conformité fiscale n’est donné. |
| Migrations | développé | Installation ordonnée, registre à empreinte et script qui refuse une migration absente ou altérée; migration 021 ajoutée. | État de la base locale impossible à lire; établir une baseline sûre et appliquer 021 sur recette. |
| Sécurité et données privées | partiel | CSRF, requêtes préparées, échappement, contrôles d’accès, fichiers privés, HMAC Wave, MFA admin. | Audit transversal, session/proxy HTTPS, permissions et tests de téléchargement sur environnement réel. |
| Responsive, accessibilité et performance | partiel | Styles et composants adaptatifs présents; préférences de mouvement repérées. | Audit clavier/contrastes/WCAG, navigateurs et mesure LCP ≤ 2,5 s non effectués. |
| Contenus juridiques et commerciaux | partiel | Pages et paramètres éditoriaux administrables. | Faire approuver CGV/CGU, confidentialité, livraison, retours, prix, témoignages et allégations de santé. |
| Déploiement, sauvegarde et restauration | absent | Pas de procédure démontrée dans ce dépôt. | Préparer HTTPS, secrets, sauvegardes et restauration testée, supervision et retour arrière. |

## Vérifications exécutées

| Contrôle | Résultat | Limite |
|---|---|---|
| Signature webhook Wave, âge/futur, modes de configuration | vérifié par tests ciblés | Ne valide pas l’envoi réel d’un webhook depuis Wave. |
| Code TOTP courant / incorrect et enrôlement obligatoire câblé | vérifié par tests ciblés et inspection du flux | Pas d’authentification admin exercée sur MySQL. |
| Calcul livraison de zone, poids, numérique sans frais et blocage sans tarif | vérifié avec test SQLite isolé | Aucune zone métier réelle n’est configurée. |
| `git diff --check` | vérifié | Avertissements Git de conversion LF/CRLF sur certains fichiers; aucune erreur de whitespace. |
| `php scripts/diagnostic-db.php` | bloqué | Renvoie `DB_ERROR`; aucune recette de persistance possible. |
| Wave sandbox, SMTP et navigateur | non vérifié | Identifiants/serveurs de recette absents. |

## Dépendances et limites de fin

- MySQL de recette joignable; confirmer la version du schéma existant et le registre des migrations avant toute application.
- Compte Wave sandbox, `WAVE_API_KEY`, `WAVE_WEBHOOK_SECRET`, éventuellement `WAVE_API_SIGNING_SECRET`, `APP_URL` HTTPS publique, et enregistrement de `POST /api/paiement/webhook`.
- SMTP et tâche planifiée, données de stock/catalogue, poids, zones et tarifs validés.
- Approbation des textes juridiques, règles fiscales/comptables, contenus botaniques et pédagogiques.
- Environnement HTTPS, sauvegarde/restauration, supervision et recette responsive/accessibilité/performance.

**V1 n’est pas déclarée complète ni prête pour la production tant que ces parcours ne sont pas vérifiés.**

## Exclusions ultérieures

Application mobile, marketplace, distributeurs/entrepôts multiples, vente grossiste, langues/devises supplémentaires et réseau communautaire complet restent hors V1 selon le brief.
