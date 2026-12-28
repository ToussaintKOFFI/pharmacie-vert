# Rapport d’enrichissement — La Pharmacie Verte

## Résultat

L’application PHP MVC existante a été enrichie et le jeu de démonstration a été importé dans la base MySQL locale. **Les changements sont à consulter sur `http://localhost/phamacie-verte`**; recharger l’onglet pour obtenir les données après import.

L’import a créé les fiches suivantes :

| Rubrique | Nouveaux enregistrements |
| --- | ---: |
| Produits | 25 |
| Livres | 15 |
| Articles de magazine | 25 |
| Conseils | 20 |
| Formations | 10 |
| Témoignages fictifs | 10 |
| FAQ | 20 |
| Présentation et engagements | 6 |
| Bannières | 6 |

Une requête de contrôle a confirmé ces comptes par marqueur en base. Un second passage de l’import a ajouté **zéro** ligne dans chacune des neuf rubriques, ce qui vérifie l’idempotence.

## Fichiers créés

- `app/Helpers/ContenusDemonstration.php` — détection et filtrage des contenus de démonstration.
- `scripts/data/demo-content.php` — données fictives.
- `scripts/alimenter-contenus-demo.php` — aperçu, génération de visuels, import idempotent et retrait contrôlé.
- `public/assets/css/demo-content.css` — badges, bandeau, livres CSS 3D, règles mobiles et réduction des animations.
- `public/assets/images/demo/` — 95 illustrations SVG locales distinctes.
- `RAPPORT_ENRICHISSEMENT_LA_PHARMACIE_VERTE.md` — ce rapport.

Les 95 SVG sont des illustrations vectorielles, pas des photographies réalistes de produits. Des photos et packagings approuvés restent à fournir avant toute présentation commerciale. Les PDF des livres sont des supports courts de démonstration, pas des ouvrages complets prêts à la vente.

## Fichiers modifiés pour cette intégration

- Contrôleurs : `controllers/BoutiqueAdminController.php`, `ContactAdminController.php`, `ContenuAccueilAdminController.php` et `SanteNaturelleAdminController.php`.
- Modèles : `models/ContactRepository.php` et `SanteNaturelleRepository.php`.
- Vue partagée : `views/layouts/public.php`.
- Pages publiques : `views/accueil/public/accueil.php`, `views/actualites/public/actualite.php`, `views/bibliotheque/public/bibliotheque.php`, `views/boutique/public/boutique.php`, `views/contact/public/contact.php`, `views/academie/public/formation.php`, `views/bibliotheque/public/livre.php` et `views/sante-naturelle/public/conseils.php`.
- Administration : `views/accueil/admin/accueil-actualites.php`, `views/accueil/admin/accueil-formations.php`, `views/accueil/admin/accueil-livres.php`, `views/accueil/admin/accueil-temoignages.php`, `views/boutique/admin/produits.php`, `views/contact/admin/faq.php` et `views/sante-naturelle/admin/articles.php`.
- Styles : `public/assets/css/admin-modules.css`.

Le projet contenait déjà d’importantes modifications non validées; elles ont été conservées.

## Fonctionnalités intégrées

- Le bandeau et les badges signalent les contenus fictifs sur le site.
- Les pages d’administration disposent de filtres « Tous », « Démonstration » et « Réel » pour produits, livres, actualités, témoignages, articles santé et FAQ.
- Les maquettes de livres utilisent une perspective CSS avec tranche, pages et survol discret; elles s’adaptent au mobile et respectent `prefers-reduced-motion`.
- Les articles du magazine sont rendus avec des intertitres structurés. Les conseils restent en relecture et ne contiennent pas de dosage ni de promesse thérapeutique.
- Les supports numériques restent dans `storage/livres` et les contrôleurs existants continuent de vérifier les droits d’accès.
- Les modules existants — MVC, PDO/MySQL, boutique, bibliothèque, CMS, LMS, checkout et administration — sont réutilisés. Aucune nouvelle table ni migration n’a été créée.

## Import et retrait

Depuis la racine du projet :

```powershell
php scripts/alimenter-contenus-demo.php --preview
php scripts/alimenter-contenus-demo.php --assets-only
php scripts/alimenter-contenus-demo.php --apply --confirm=DEMO-LOCAL
php scripts/alimenter-contenus-demo.php --remove --confirm=REMOVE-DEMO-LOCAL
```

`--preview` ne modifie pas MySQL. `--apply` et `--remove` exigent un environnement local/de test/de démonstration, une confirmation explicite, un schéma conforme et l’absence de paiement réel. L’import utilise une transaction, ignore les marqueurs existants et ne remplace pas les contenus déjà présents. Le retrait cible les marqueurs dédiés; il conserve notamment les livres liés à des achats, droits, paniers ou autres collections, et ne retire les fichiers générés que lorsqu’ils ne sont plus référencés. Le retrait n’a pas été lancé.

L’import n’a créé ni zone de livraison ni configuration de paiement. Wave et les paiements réels ne sont pas activés.

## Vérifications et limites

- Aperçu : réussi, avec les neuf volumes du tableau.
- Import explicite : réussi; les comptes SQL ont ensuite été vérifiés par marqueur.
- Second import : réussi; zéro nouvel enregistrement dans toutes les rubriques.
- Visuels : 95 SVG régénérés et validés comme XML. Un `\n` littéral après la déclaration XML empêchait Chrome de décoder les images; le générateur a été corrigé et les visuels sont maintenant valides.
- Routes : chargées par `scripts/verifier-routes.php`.
- Syntaxe : les 222 fichiers PHP du périmètre ont passé `php -l`; après les derniers ajustements, les scripts d’import et de données ont aussi été relus par `php -l`.
- Garde-fou : l’import en `APP_ENV=production` a été refusé avant toute écriture.
- `php tests/run.php` : interrompu au test OAuth Google, car PHP voit `config/google-ca-bundle.pem` mais `is_readable()` retourne faux. Le reste de cette suite n’a donc pas été validé.
- Après le correctif, la boutique a été vérifiée dans Chrome : les illustrations SVG des produits se chargent avec des dimensions d’image valides. L’URL locale utilisée est bien `http://localhost/phamacie-verte/`.
- Les parcours d’achat, livraison et paiement n’ont pas été validés de bout en bout. La livraison nécessite des zones actives et les contenus commerciaux, de santé, juridiques et historiques demandent une validation humaine.

Les images générées sont des illustrations SVG, pas des photographies commerciales. Les visuels commerciaux, les informations réglementaires, les origines, compositions, précautions, sources de santé et coordonnées réelles doivent être validés par l’équipe. Les témoignages de démonstration ne doivent pas être présentés comme authentiques.
