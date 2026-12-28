# Audit et nettoyage des contenus — La Pharmacie Verte

**Date : 9 décembre 2026**

## Résumé

Une recherche statique a couvert les sources PHP, vues publiques et administratives, modèles d’e-mail, JavaScript, scripts et SQL du projet. Les contenus vides qui annonçaient une publication future ou exposaient un emplacement provisoire ont été remplacés par des états vides neutres; les rubriques institutionnelles sans contenu validé ne sont plus affichées.

Les simulations de paiement restent disponibles uniquement dans les environnements locaux et de recette. Les libellés correspondants indiquent explicitement qu’aucun paiement réel n’est confirmé. Aucun contenu de base de données ni historique commercial n’a été supprimé ou modifié.

L’application n’est toutefois pas prête à être mise en production sur la seule base de cet audit : les coordonnées et mentions officielles, la configuration SMTP/Wave, plusieurs notifications transactionnelles et la recette réelle restent à valider.

## Mentions provisoires détectées et traitées

- Accueil : catégories, produits, plantes, formations, livres, articles et événements sans contenu disponible.
- Boutique, bibliothèque, actualités, événements, formations et santé naturelle : messages laissant entendre que le contenu apparaîtrait ultérieurement après publication ou contrôle.
- Page « La Pharmacie » : textes d’attente pour l’histoire, la mission, la vision, les valeurs, l’équipe, les engagements et les partenaires. Ces sections sont maintenant omises tant que leur contenu réel n’est pas renseigné.
- Espace client : formulation d’attente pour les prochaines formations remplacée par un état vide clair.
- Parcours des livres : la disponibilité numérique est décrite comme dépendant du traitement du paiement, sans annoncer une confirmation de simulation comme un paiement réel.

Des états vides subsistent lorsqu’ils sont utiles à l’utilisateur, mais ils indiquent uniquement qu’aucun élément n’est disponible ou ne correspond aux filtres.

## E-mails automatiques

### Modèles revus

- `resources/emails/bienvenue.php` : remerciement pour l’inscription, présentation de l’espace client et invitation à découvrir les produits, livres et formations.
- `resources/emails/paiement_confirme.php` et `app/Services/CommandeEmailNotificationService.php` : ajout de la référence de transaction, de la date, du moyen de paiement et du montant de la ligne de paiement confirmée. L’envoi refuse un paiement qui n’est pas confirmé ou dont la référence/date manque.
- `resources/emails/paiement_simule_confirme.php` : le client reçoit un avis d’enregistrement de commande qui précise que le règlement attend encore la confirmation du prestataire. Seul le modèle `paiement_confirme` annonce un paiement confirmé.

Les modèles continuent d’utiliser `EmailTemplateService`, `MailService` et la file existante. Le rendu HTML échappe les variables; la version texte brut est fournie à PHPMailer. Le worker journalise les tentatives et l’acceptation SMTP ne constitue pas une preuve de livraison. Les communications marketing disposent du mécanisme de désinscription existant.

### Modèles et événements manquants

Le catalogue actuel couvre notamment bienvenue, vérification de compte, récupération du mot de passe, modification de profil/sécurité, préparation/annulation de commande, paiement confirmé, inscription/rappel/annonce de formation, contact, nouveau produit et campagnes.

Les parcours suivants n’ont pas tous un modèle et un déclencheur transactionnel correspondant : réception de commande, paiement en attente ou échoué, expédition/livraison, réception et confirmation de remboursement, attestation disponible, formation reportée/annulée et e-mails d’alerte administrateur. Les notifications administrateur présentes dans l’application sont principalement internes. Ces messages ne doivent être ajoutés qu’avec une source d’état serveur fiable et un destinataire configuré.

`resources/emails/test_smtp.php` reste réservé à la vérification SMTP demandée par l’administration. Son texte informe précisément sur l’acceptation par le serveur sans laisser croire que le message a forcément atteint la boîte de réception.

## Paiements, simulations et intégrations

- `ModePaiementService` limite les paiements simulés aux environnements `local`, `development`, `dev`, `test` et `testing`. Les services de simulation exigent cette garde côté serveur.
- Wave dispose d’un connecteur Checkout et d’un traitement de webhook vérifié côté serveur. Un retour navigateur ne confirme pas le paiement.
- Le message de paiement confirmé est déclenché par le traitement serveur après confirmation du paiement.
- `MailService` utilise PHPMailer/SMTP et `EmailWorkerService` traite la file; aucun envoi SMTP réel n’a été effectué pendant cet audit.
- Aucun transporteur réel n’a été recetté; le suivi et les changements de livraison ne doivent pas être présentés comme une confirmation externe sans preuve correspondante.
- Les fichiers SQL vérifiés ne contiennent pas de comptes ou commandes manifestement fictifs selon les motifs recherchés. Les tests utilisent des fixtures synthétiques isolées dans `tests/run.php`.

Les secrets du fichier `.env` et les enregistrements commerciaux de la base locale n’ont pas été consultés pour cet audit. Aucun compte, commande, paiement, facture, témoignage ou historique n’a été supprimé. Les données suspectes de la base active restent donc à examiner en lecture seule et à faire valider par leur responsable avant toute suppression.

## Informations officielles à fournir ou confirmer

Les valeurs suivantes ne doivent pas être inventées :

- `APP_URL` public HTTPS pour les liens et QR codes des documents; `http://localhost` dans `.env.example` est une valeur de développement.
- Configuration SMTP (`MAIL_HOST`, port, expéditeur et accès), DNS d’envoi et destinataire des alertes.
- Coordonnées du site à valider dans les paramètres : adresse, ville, téléphone, e-mail, horaires et éventuelles adresses de réseaux sociaux.
- Dénomination légale du vendeur et identifiants fiscaux/immatriculation (`INVOICE_SELLER_*`) ainsi que régime et mentions de facturation.
- Destinataires officiels des notifications administrateur.
- Secrets et URL HTTPS Wave de production, si Wave est retenu pour les paiements réels.

Les paramètres de contact stockés en base et le fichier `.env` réel n’ont pas été interrogés. Leur présence ou leur exactitude n’est donc pas attestée.

## Fichiers modifiés pour cet audit

- Services et paiement : `app/Services/CommandeEmailNotificationService.php`, `app/Services/FacturationService.php`.
- E-mails : `resources/emails/bienvenue.php`, `resources/emails/paiement_confirme.php`, `resources/emails/paiement_simule_confirme.php`.
- Vues publiques : `views/accueil/public/accueil.php`, `views/actualites/public/actualites.php`, `views/bibliotheque/public/bibliotheque.php`, `views/boutique/public/boutique.php`, `views/auth/public/client-dashboard.php`, `views/commandes/public/commande.php`, `views/evenements/public/evenements.php`, `views/academie/public/formations.php`, `views/paiements/public/paiement-simulation.php`, `views/pharmacie/public/pharmacie.php` et `views/sante-naturelle/public/`.
- Configuration et tests : `.env.example`, `tests/run.php`.
- Livrable : `AUDIT_NETTOYAGE_CONTENUS_LA_PHARMACIE_VERTE.md`.

Aucune migration SQL n’a été créée. Aucun contenu commercial ou officiel n’a été ajouté.

## Vérifications réellement exécutées

- `php tests/run.php` — réussi (`Tests ciblés réussis.`), incluant les détails du courriel de paiement confirmé, le refus d’un paiement en attente, l’omission des rubriques institutionnelles vides et le rejet d’une URL locale pour les documents en environnement de production.
- `git diff --check` — réussi; Git a signalé uniquement des conversions de fins de ligne LF/CRLF sur des fichiers déjà modifiés.
- Recherche statique des formulations provisoires, marqueurs Lorem ipsum, identifiants fictifs usuels et contenus explicitement marqués test/simulation.

Non exécutés : envoi SMTP, paiement Wave réel ou sandbox, Google OAuth, recette complète avec comptes réels, vérification visuelle sur plusieurs clients e-mail et inspection des lignes de la base active.

## Points restant à traiter, par priorité

1. **Bloquant avant production** — fournir et valider l’URL publique HTTPS, les informations légales de facturation, les coordonnées commerciales, le SMTP et les secrets du fournisseur de paiement; exécuter une recette contrôlée.
2. **Priorité haute** — ajouter les modèles et déclencheurs manquants pour commande reçue, paiement en attente/échec, expédition/livraison, remboursements et attestations. Chaque message doit dépendre d’un état confirmé, jamais du seul clic ou retour navigateur.
3. **Priorité haute** — configurer les destinataires des alertes administrateur et valider les événements de livraison/remboursement avec les responsables métier.
4. **Priorité normale** — faire examiner les comptes, avis, produits, formations, commandes et factures de la base active par leurs responsables; conserver une liste de suspicion et demander une approbation explicite avant toute suppression.
5. **Priorité normale** — tester les e-mails sur mobile et plusieurs clients, ainsi que l’envoi SMTP, les préférences de désinscription et les journaux de livraison.
