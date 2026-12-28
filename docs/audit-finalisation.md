# Audit de finalisation — première passe Wave/MFA

**Date : 9 décembre 2026**

## État de livraison

Ce document conserve l’audit de la première passe Wave/MFA. Son constat de base MySQL injoignable est historique. La recette globale ultérieure est dans [le rapport d’audit global](rapport-audit-recette-globale.md), avec l’état MySQL actuel, les migrations 021/023/024, l’administration des zones, le parcours des retours et les anomalies restantes.

Estimation sur les groupes d’exigences V1 (ordre de grandeur, pas une mesure du volume de code) : **développé ~68 %**, **connecté au niveau du code ~35 %**, **vérifié ~18 %**. « Connecté » signifie ici que les routes, services et contrats de persistance ou d’API sont câblés dans l’application; cela ne prouve pas qu’une instance externe fonctionne. Les tests isolés et contrôles statiques ne sont pas comptés comme une recette de bout en bout.

Le détail des statuts et exclusions se trouve dans [la matrice de recette V1](recette-v1.md).

## Changements de cette passe

- Préparation de Wave Checkout : création de sessions, redirection, vérification serveur, signature du webhook, déduplication des événements, rapprochement de référence/montant/devise, provisionnement transactionnel, états annulation/expiration et remboursement total.
- Verrouillage du checkout sur les modes configurés : simulation uniquement en environnement local/test; Wave seulement lorsque le mode, le fournisseur et les secrets nécessaires sont présents. Aucun autre moyen de paiement n’est affiché.
- Protection des commandes invitées par empreinte du jeton; contrôle des droits de commande et de téléchargement.
- Calcul serveur des frais de livraison physique par zone, forfait, poids et tarif au kilogramme; absence de tarif ou de poids configuré bloque la commande.
- Remboursement : écriture préalable d’une demande en attente; une issue réseau ambiguë reste à rapprocher dans Wave et ne peut pas être renvoyée automatiquement.
- MFA administrateur obligatoire : enrôlement TOTP lors de la première connexion sans MFA; aucune session admin n’est ouverte avant validation du code. Les anciennes sessions sans MFA active sont rejetées sur les routes protégées; les échecs entrent dans la limite existante.
- Migration 021 pour l’identifiant invité et les états distincts d’annulation/expiration; registre avec empreintes de migrations et refus des changements après enregistrement.
- README, audit et architecture révisés pour refléter le code et ses limites.

## Wave et paiement

Le connecteur suit l’API documentée par Wave : création et lecture des sessions Checkout, webhook signé selon l’en-tête `Wave-Signature`, et remboursement total de session. Les retours navigateur ne valident jamais le paiement; la confirmation dépend d’un événement authentifié ou d’une lecture côté serveur. Wave distingue l’échec d’une tentative de la fin d’une session, et le code conserve cette distinction. Références : [Wave Checkout](https://docs.wave.com/checkout) et [Wave Webhooks](https://docs.wave.com/webhook).

Le code n’a appelé aucune API Wave et aucun paiement n’a été lancé. Le test sandbox et les cas d’intégration restent en attente du compte et des secrets Wave.

## Vérifications et limites

- Lors de la première passe, `php scripts/diagnostic-db.php` retournait `DB_ERROR`; depuis, le diagnostic MySQL local est réussi. Les migrations 021, 023 et 024 ont ensuite été appliquées/enregistrées après comparaison du schéma; 022 était déjà enregistrée.
- La dernière exécution `php tests/run.php` est passée avec un bundle PEM temporaire constitué des racines de confiance Windows, supprimé après le test. Aucun appel réseau Google n’a eu lieu; le test ne valide pas un vrai handshake OAuth.
- Les tests couvrent les primitives de signature Wave, les fenêtres d’horodatage, les portes de configuration, les codes TOTP et les calculs de livraison. Ils ne couvrent pas de vraies transactions MySQL, Wave ou SMTP.
- Les contrôles PHP, route et diff sont résumés dans la réponse de livraison finale. Aucun test de paiement réel, déploiement, navigateur, lecteur d’écran, charge/performance, sauvegarde ou restauration n’a été exécuté.
- La base locale indique que les objets clés 016–018 existent, mais les migrations correspondantes ne sont pas présentes au registre. Une personne responsable de la base doit comparer l’ensemble du schéma et établir la baseline; ne pas rejouer ces migrations à l’aveugle.

## Blocages avant recette et production

1. **Base de données** : distinguer la base locale de toute base de production, confirmer les migrations historiques 016–018 et terminer la baseline; ne pas copier la base locale dans la recette publique.
2. **Wave sandbox** : fournir à l’équipe via son gestionnaire de secrets un compte marchand de test, `WAVE_API_KEY` et `WAVE_WEBHOOK_SECRET`; ajouter `WAVE_API_SIGNING_SECRET` si Wave l’exige pour l’API. Configurer `PAYMENT_MODE=wave`, `PAYMENT_PROVIDER=wave` et `APP_URL` HTTPS publiquement joignable, puis enregistrer `/api/paiement/webhook` dans Wave.
3. **E-mails** : configurer le serveur SMTP, l’expéditeur officiel, `APP_URL` et la tâche planifiée des scripts CLI; vérifier envoi, erreurs, relances et désabonnement.
4. **Livraison et contenu métier** : fournir les zones, frais fixes et au kilogramme, poids des produits, délais/transporteur et règles d’annulation validés; fournir prix, stocks, contenus botaniques sourcés, cours, livres, coordonnées et témoignages approuvés.
5. **Règles officielles** : faire approuver les CGV, retours, taxes, factures, avoirs, motifs de remboursement, confidentialité, consentements et toute allégation de santé par les personnes compétentes.
6. **Infrastructure** : fournir l’environnement de déploiement HTTPS, le plan de sauvegarde/restauration testé, la supervision, les journaux et le processus de retour arrière.
7. **Recette V1** : après configuration, jouer les scénarios Wave en sandbox (succès, échec, annulation, expiration, doublon, incohérence et remboursement total), les parcours de commande/stock/droits, les permissions et les vues sur appareils ciblés.

## Sources officielles Wave

- [Wave Checkout API](https://docs.wave.com/checkout)
- [Wave Webhooks](https://docs.wave.com/webhook)
