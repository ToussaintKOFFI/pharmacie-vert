# Connexion Google

Cette intégration utilise OAuth 2.0 et OpenID Connect pour la connexion et l’inscription des clients. La connexion locale par adresse e-mail et mot de passe reste disponible; le code OTP sécurise la récupération du mot de passe.

## 1. Installer les dépendances

Depuis le dossier du projet, lancer Composer une fois :

```powershell
cd C:\wamp64\www\phamacie-verte
C:\composer\composer.bat install
```

La bibliothèque `google/apiclient` doit apparaître dans `composer.json` et `composer.lock`.

## 2. Appliquer la migration

Dans la console MySQL, sélectionner la base puis exécuter la migration :

```sql
USE pharmacie_verte;
SOURCE C:/wamp64/www/phamacie-verte/database/migrations/014_authentification_google.sql;
```

La migration ajoute les marqueurs de méthode de connexion et la table `oauth_accounts`. Elle doit être exécutée une seule fois, après les migrations 012 et 013. Vérifier ensuite dans PowerShell :

```powershell
php scripts/diagnostic-db.php
```

Le résultat doit inclure `MIGRATION_014_GOOGLE OK`.

Après les migrations déjà en place, appliquer également la migration `026_mot_de_passe_google.sql`. Elle rend le hash nullable pour les comptes Google sans mot de passe et ajoute le compteur de version utilisé pour révoquer les sessions client après une modification du mot de passe :

```powershell
php scripts/appliquer-migration.php 026_mot_de_passe_google.sql
```

## 3. Créer les identifiants Google

Dans Google Cloud Console :

1. Choisir ou créer un projet et configurer l’écran de consentement OAuth.
2. En mode test, ajouter les adresses Google qui vont essayer la connexion.
3. Créer un identifiant OAuth de type **Application Web**.
4. Pour WAMP avec le chemin du projet `/phamacie-verte`, ajouter l’origine autorisée `http://localhost` et l’URI de redirection autorisée exacte :

   ```text
   http://localhost/phamacie-verte/auth/google/callback
   ```

Si le site utilise un autre nom d’hôte, un port ou un chemin, remplacer cette URI par l’adresse de callback réelle. Le schéma (`http`/`https`), le port et le chemin doivent correspondre exactement à `GOOGLE_REDIRECT_URI`.

5. Copier le client ID et le client secret dans le fichier `.env` local du projet :

   ```dotenv
   APP_URL=http://localhost/phamacie-verte
   GOOGLE_CLIENT_ID=client-id-fourni-par-google.apps.googleusercontent.com
   GOOGLE_CLIENT_SECRET=remplacer-par-le-secret-fourni-par-Google
   GOOGLE_REDIRECT_URI=http://localhost/phamacie-verte/auth/google/callback
   ```

Ne pas publier le secret et ne pas le placer dans `.env.example`. `.env` est ignoré par Git. En production, utiliser HTTPS et déclarer l’URI HTTPS correspondante dans Google Cloud.

Le client Google utilise le bundle d’autorités de certification fourni dans `config/google-ca-bundle.pem` lorsque PHP ne définit ni `curl.cainfo` ni `openssl.cafile`. La vérification TLS reste activée. Une installation peut choisir un autre bundle en définissant `GOOGLE_CA_BUNDLE` dans `.env`.

## 4. Parcours utilisateur

- Les boutons Google sont visibles sur les pages de connexion et d’inscription lorsque la bibliothèque et les deux identifiants sont configurés.
- Un nouveau compte n’est créé que si Google a confirmé une adresse e-mail vérifiée. Il reçoit le rôle `client`, l’adresse locale est marquée vérifiée et seul l’e-mail de bienvenue est mis en file.
- Une connexion Google existante est retrouvée par son identifiant stable `sub`, jamais par le nom ou la photo.
- Si l’adresse Google correspond à un compte local qui n’a pas encore de liaison Google, aucun compte n’est fusionné automatiquement. Le client doit se connecter normalement puis choisir **Mes connexions → Associer Google**.
- Dans **Sécurité et connexion**, le client voit les méthodes associées et peut ajouter un mot de passe sans ancien mot de passe si aucun n’existe. Le mot de passe est stocké uniquement sous forme de hash. Un mot de passe existant ne peut être modifié qu’avec vérification du mot de passe actuel.
- La récupération utilise le code OTP existant, limité dans le temps et à usage unique. Après vérification, il autorise uniquement la définition du nouveau mot de passe pendant une courte fenêtre; il n’ouvre pas directement une session client. Les autres codes de réinitialisation sont invalidés après usage.
- Une modification incrémente la version de sécurité du compte. Les autres sessions client sont rejetées à leur prochaine requête; la session qui vient de changer le mot de passe est renouvelée.
- Une dissociation Google exige une autre méthode de connexion active, ici un mot de passe local déjà configuré. Un compte créé uniquement avec Google conserve Google comme méthode tant qu’il n’en configure pas une autre.
- La connexion Google ne donne jamais de rôle administrateur.

Le serveur ne conserve pas les jetons Google. Il valide la signature, l’émetteur, l’audience, l’expiration, le nonce et l’adresse e-mail avant d’utiliser les informations du profil. La photo vient du jeton OpenID ou du point d’accès `userinfo` et n’est affichée que depuis `googleusercontent.com` en HTTPS. La connexion demande uniquement les autorisations de base `openid`, `email` et `profile`. Le numéro de téléphone n’est pas demandé à Google ; le client peut le saisir ou le modifier dans son profil.

Google ne communique jamais le mot de passe du compte. Un client se connecte avec le bouton Google ; un mot de passe propre au site doit être défini séparément et ne peut pas être importé depuis Google.

## 5. Vérification

Après la configuration Google et la migration, ouvrir `/client/connexion` et `/client/inscription`, puis tester :

1. la création d’un nouveau compte avec Google ;
2. la connexion suivante avec ce même compte Google ;
3. une adresse Google égale à celle d’un compte local non lié (aucune fusion automatique) ;
4. la liaison depuis un compte local connecté ;
5. le refus de dissocier Google si c’est la seule méthode de connexion ;
6. la dissociation d’un compte qui a un mot de passe local.
7. l’ajout d’un mot de passe depuis le profil du compte Google, puis la connexion locale au même compte ;
8. la modification avec ancien mot de passe, puis la récupération OTP et la réinitialisation.

Les tests locaux valident aussi le rejet des claims d’identité mal adressés, expirés, avec un nonce incorrect ou une adresse non vérifiée. Ils ne remplacent pas un essai réel avec le client ID, le secret, l’écran de consentement et un compte Google autorisé.

## 6. Dépannage du retour Google

Si Google a accepté le compte mais que l’application affiche une erreur au retour, vérifier séparément l’étape d’identité et le stockage du compte :

1. Confirmer que MySQL est démarré dans WAMP et que les paramètres `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` et `DB_PASSWORD` du `.env` local correspondent à l’instance.
2. Exécuter `php scripts/diagnostic-db.php`. La connexion doit afficher `DB_OK`; vérifier aussi `MIGRATION_014_GOOGLE OK`.
3. Comparer `GOOGLE_REDIRECT_URI` à `APP_URL` suivi de `/auth/google/callback`, puis vérifier que la même URI est inscrite dans le client OAuth Google.
4. Si les journaux indiquent une erreur TLS, vérifier la lecture du bundle CA par l’utilisateur qui exécute PHP et utiliser un fichier CA valide. Ne pas désactiver la vérification TLS.

Le bouton Google n’est proposé que si les identifiants, l’URI de retour et un bundle CA lisible sont disponibles. Le callback distingue une panne PDO d’un échec OAuth et journalise un code de diagnostic limité (par exemple `fournisseur_invalid_grant`, `connexion_tls_ou_reseau` ou `bundle_ca_inaccessible`); aucun code OAuth, jeton, secret ni corps de réponse fournisseur n’est écrit dans le journal.

Si l’utilisateur voit « Google n’a pas pu confirmer cette connexion », consulter le journal PHP correspondant au même horaire :

- `fournisseur_invalid_grant` : relancer le parcours depuis la page de connexion, puis vérifier que `GOOGLE_REDIRECT_URI` correspond exactement à l’URI inscrite dans Google Cloud; une autorisation réutilisée ou expirée peut aussi produire ce code.
- `fournisseur_invalid_client` : vérifier les identifiants OAuth côté serveur sans les copier dans un ticket ni un journal.
- `connexion_tls_ou_reseau`, `bundle_ca_absent` ou `bundle_ca_inaccessible` : vérifier l’accès réseau de PHP et la lecture du bundle CA; ne pas désactiver la validation TLS.
- `jeton_ou_identite_non_valide` : vérifier l’horloge du serveur, l’URI/Client ID OAuth et que le compte autorisé fournit une adresse vérifiée.
- `reponse_http_<code>` : vérifier la disponibilité et la configuration OAuth du fournisseur.

Le journal ne contient pas les valeurs des identifiants. Si l’échec persiste, transmettre uniquement le code de diagnostic et l’heure de l’essai à l’administrateur technique.
