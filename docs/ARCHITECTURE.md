# Architecture de l’application

L’organisation MVC suit le principe du projet Microfinance fourni : les contrôleurs et les modèles sont regroupés à la racine du projet, et les vues sont organisées par fonctionnalité.

```text
controllers/                 Contrôleurs, un fichier PHP par contrôleur
models/                      Modèles et repositories, un fichier par classe
views/<fonctionnalite>/      Vues publiques et d’administration de la fonctionnalité
views/layouts/               Gabarits partagés
views/partials/              Fragments HTML partagés
views/errors/                Pages d’erreur
routes/                      Déclaration des routes
app/Core/                    Noyau MVC et infrastructure
app/Services/                Services métier partagés
app/Helpers/                 Fonctions utilitaires partagées
```

Les contrôleurs sont plats dans `controllers/`. Les vues restent regroupées sous leur fonctionnalité, avec les sous-dossiers `public/` et `admin/` lorsque cela s’applique. Par exemple, `controllers/BoutiqueController.php` rend `views/boutique/public/boutique.php`, tandis que `controllers/LivraisonAdminController.php` rend `views/livraison/admin/zones-livraison.php`.

Les namespaces métier existants sont conservés pour éviter de modifier les contrats utilisés par les routes et les services. Composer charge les classes de `controllers/` et `models/` par classmap, et charge le noyau sous `App\` depuis `app/` en PSR-4.

Les routes restent déclarées dans `routes/`. Les ressources du navigateur sont servies depuis `public/assets/`; les fichiers téléversés restent dans `storage/`.
