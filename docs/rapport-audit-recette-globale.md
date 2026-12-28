# Rapport d’audit global — La Pharmacie Verte

**Date : 9 décembre 2026**
**Périmètre :** MVC PHP, repositories, routes, vues, JavaScript/CSS, scripts, migrations, tests, métadonnées MySQL et GET HTTP locaux. Les appels de recette MySQL ont été effectués en lecture seule, à l’exception des migrations 021, 023 et 024 décrites plus bas.

## Conclusion

Le dépôt contient un socle fonctionnel étendu, mais l’application n’est **pas terminée à 100 %** ni prête à être mise en production. Les blocages ne sont plus l’accès à la base locale : WAMP a été démarré, MySQL 8.4.7 a été diagnostiqué, et des pages publiques répondent. Les blocages restants concernent principalement l’absence de configuration métier validée, l’absence d’essais Wave/SMTP, des parcours incomplets et une baseline de migrations partielle.

Cette passe a ajouté l’administration des zones de livraison, le contrôle serveur pays/ville/commune, corrigé le raccordement du poids et ouvert un parcours de demande/examen des retours. La base locale n’a toutefois **aucune zone active** et ses **5 produits physiques** n’ont pas de poids `poids_kg` positif; le checkout physique reste donc indisponible jusqu’à la saisie de données réelles.

## Architecture et fonctions présentes

- PHP MVC natif avec PDO et séparation des routes publiques, client, administration et API.
- Catalogue, panier, prix/quantités serveur, réservation de stock, commandes, livraison boutique par zone et poids.
- Connecteur Wave vérifié côté serveur/webhook et simulation séparée des paiements réels.
- Administration basée sur permissions, MFA, CMS, gestion des contenus de santé et notifications internes persistantes.
- Espace client, bibliothèque privée, routes apprenant et formateur, progression, évaluations et attestations présents dans le code.
- Préférences marketing et file d’e-mails présentes; expédition SMTP non configurée/recettée.

## Audit par domaine

| Domaine | État constaté | Reste avant validation |
|---|---|---|
| Boutique et livraison | Zones configurables à présent dans `/admin/livraisons/zones`; tarifs calculés côté serveur; pays, ville et commune de l’adresse physique comparés à la zone. | Zéro zone active en base; 5/5 produits physiques sans poids positif; confirmer prix, seuils, tarifs, délais, restrictions et tester commande/stock en base. |
| Livres physiques | Parcours séparé avec forfait configuré par commande. | Mode forfait/zone-poids/par-produit non sélectionnable; les responsables doivent choisir et valider le tarif avant ventes physiques. |
| LMS / Académie | Routes apprenant/formateur, progression, évaluations, sessions, présence, liste d’attente et attestations sont présentes. | Aucun parcours complet apprenant/formateur exécuté contre MySQL; vérifier paiement, accès, prérequis/tentatives, capacité simultanée, révocation et QR public. |
| Bibliothèque numérique | PDF complets stockés hors racine publique et contrôles de droits côté serveur; tests isolés de simulation et de commande invitée. | Wave, comptes multiples, expiration/révocation et reconnexion navigateur non testés. |
| Client | Profil, commandes récentes, formations, livres, attestations, assistance et préférences visibles dans le tableau de bord. | Détail complet commande, historique paiements/factures et demande de retour client à finaliser/recetter. |
| Finance / remboursement | Facture créée après paiement; remboursement Wave total avec réponse prestataire et état restant en attente si résultat réseau ambigu. Demande client, examen administratif et réception du retour sont implémentés par la migration 024. | Taux/mentions de facture à valider; logique actuelle de taxe nulle non approuvée; lignes PDF, avoirs, remboursement non-Wave/partiel et rapprochement restent à compléter. Le nouveau parcours de retour n’a pas encore été essayé en session connectée. |
| Rapports | Tableau de bord et export CSV générique présents. | Rapports par domaine, filtres période/statut, Excel/PDF et rapprochement non validés. |
| Botanique / éditorial | CMS et liens à des sources vérifiées présents. | Sources, fiches et validations scientifiques réelles à fournir; consentement témoignage à tracer avant publication. |
| Juridique / consentements | Pages juridiques éditables et traçabilité newsletter présentes. | Versions/acceptations CGV/CGU au checkout, cookies, durées et textes finaux à valider; une page publiée n’est pas une approbation juridique. |
| Sécurité | CSRF, requêtes préparées, permissions serveur, MFA, stockage privé et vérification webhook présents. | Audit dynamique par rôle, sessions HTTPS, téléchargements, limites de débit et tests de sécurité restent à réaliser. |
| Exploitation | WAMP local lancé pour la recette; schéma local accessible. | Déploiement HTTPS, secrets, supervision, sauvegardes/restauration, retour arrière, SMTP, Wave et test de charge/accessibilité à préparer. |

## Base locale et migrations

- `php scripts/diagnostic-db.php` répond `DB_OK` sur MySQL 8.4.7. Le serveur local n’est pas en lecture seule (`read_only=0`); seules les métadonnées et des agrégats sans données personnelles ont été consultés.
- La migration 022 des notifications était déjà présente avec schéma et empreinte conformes.
- La migration 021 Wave avait son schéma (colonne invitée et ENUM de statuts exacts) mais pas d’entrée au registre. Après cette vérification, `php scripts/appliquer-migration.php 021_wave_checkout.sql` l’a appliquée/enregistrée; elle n’a pas modifié les valeurs métier.
- La migration 023 ajoute les champs délai/conditions/restrictions et la permission de gérer les zones. Elle a été appliquée et son empreinte concorde. Aucune zone ni aucun tarif n’a été créé.
- La migration 024 ajoute la traçabilité des décisions de retour et l’index de la file; elle est appliquée et son empreinte concorde. Aucun retour n’a été créé.
- Les contrôles des objets des migrations 016–018 passent, mais ces trois fichiers ne figurent pas dans `migrations_appliquees`. Les fichiers 019–024 ont des empreintes correspondantes. Une baseline historique complète reste à établir; ne pas rejouer aveuglément 016–018.
- Agrégats réels : `zones_livraison` actives = 0; produits physiques sans poids `poids_kg` positif = 5. Cela bloque le parcours physique jusqu’à configuration métier.

## Recette réellement exécutée

| Contrôle | Résultat | Limite |
|---|---|---|
| `php tests/run.php` | Réussi : `Tests ciblés réussis.` | Le bundle temporaire a été constitué à partir des racines de confiance Windows, puis supprimé. Aucun appel Google/Wave n’a eu lieu; aucun handshake OAuth réel n’est prouvé. |
| `php -l` sur `app`, vues, scripts, tests | Réussi : 208 fichiers PHP, dont les nouveaux contrôleurs et la vue de retours. | Contrôle de syntaxe, pas intégration. |
| `php scripts/verifier-routes.php` | Réussi : `Routes chargées`. | N’exerce pas toutes les permissions/données. |
| `php scripts/diagnostic-db.php` | Réussi : schéma 007–024 requis présent; empreintes 021–024 OK. | Les migrations 016–018 restent hors registre; pas de transaction métier jouée. |
| GET HTTP local | `200` pour `/`, `/boutique`, `/formations`, `/bibliotheque`, `/contact`, `/commande/creer`; `/admin/livraisons/zones` aboutit à la page de connexion sans session. | Test de fumée HTTP uniquement; pas de navigateur visuel, de session admin ni d’action formulaire. |
| Calcul zone, poids et incohérence géographique | Réussi en tests ciblés SQLite après correction : calcul, numérique sans frais, zone absente et ville non concordante. | Ne remplace pas un achat réel avec les données locales. |
| `composer validate --no-check-publish` | Valide avec avertissement : licence non renseignée. | Pas une recette fonctionnelle. |
| `node --check` sur JS notifications et apprenant | Réussi. | Pas de validation DOM, audio, réseau ou accessibilité. |
| Wave sandbox, SMTP, Google sign-in réel | Non exécutés. | Secrets/fournisseurs non fournis; l’environnement CLI n’a pas de chemin CA Google configuré par défaut. |
| `git diff --check` | Passé; avertissements Git de conversion LF/CRLF seulement. | Aucun test de déploiement/restauration/performance n’a eu lieu. |

Le détail scénario par scénario se trouve dans [la matrice de recette](recette-globale.md). Les validations métier et juridiques attendues sont dans [le registre des validations](../VALIDATIONS_A_FOURNIR_LA_PHARMACIE_VERTE.md).

## Fichiers et migrations de cette passe

- Livraison : `controllers/LivraisonAdminController.php`, `controllers/CheckoutController.php`, `app/Helpers/AdminAccess.php`, `app/Services/AdministrationContexte.php`, `app/Services/CalculLivraisonService.php`, `app/Services/CheckoutService.php`, `views/livraison/admin/zones-livraison.php`, `views/commandes/public/commande.php`, `views/layouts/administration.php`, `routes/admin.php`.
- Schéma/outils : `database/migrations/021_wave_checkout.sql` appliquée/enregistrée après contrôle; `database/migrations/023_gestion_zones_livraison.sql` et `024_parcours_retours_clients.sql` créées et appliquées; 022 vérifiée préexistante; dumps SQL, `scripts/diagnostic-db.php` et `tests/run.php` mis à jour.
- Retours : formulaire client, autorisation par propriétaire, file de décisions admin, journaux et notifications ajoutés. Les remboursements via un prestataire autre que Wave restent en attente et ne marquent plus la commande remboursée sur simple clic; l’écran de rapprochement externe reste à développer.
- Documentation : `README.md`, `VALIDATIONS_A_FOURNIR_LA_PHARMACIE_VERTE.md`, `docs/rapport-audit-recette-globale.md`, `docs/recette-globale.md`.
- Le dépôt présentait déjà de nombreux changements non commités. Ils ont été conservés; `git status --short` montre l’état courant complet.

## Anomalies et décision de lancement

1. Aucun tarif/couverture livraison n’est configuré; aucun produit physique n’a un poids `poids_kg` positif.
2. La politique de livraison des livres physiques doit être choisie explicitement; le forfait actuel est le seul mode présent.
3. La baseline 016–018 du registre n’est pas établie, même si les objets contrôlés existent; une revue DBA doit comparer les migrations avant baseline.
4. La fiscalité et les mentions de facture ne sont pas validées; un montant de taxe nul dans le code n’est pas une décision fiscale.
5. Retours clients, rapprochement de remboursements non Wave/partiels, rapports complets et versions juridiques sont encore incomplets.
6. Académie, Wave, SMTP, OAuth réel, navigateur/accessibilité, sauvegarde, restauration et charge n’ont pas passé une recette bout en bout.
7. Fiches botaniques, témoignages, cours, livres, coordonnées et documents légaux/financiers doivent être validés par leurs responsables.

**Décision : pas de mise en production avant ces corrections, validations et scénarios de recette.**
