<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use App\Helpers\Html;
use App\Helpers\IdentifiantChiffre;
use App\Helpers\JetonCsrf;
use App\Helpers\AdminAccess;
use App\Exceptions\ErreurApplication;
use App\Modules\Contenus\Models\SiteRepository;
use App\Modules\SanteNaturelle\Models\SanteNaturelleRepository;
use App\Services\PanierService;
use App\Services\AdministrationContexte;
use App\Services\InitialAdminBootstrapService;
use App\Services\AuthentificationService;
use App\Services\ChangementMotDePasseService;
use App\Services\ReinitialisationMotDePasseService;
use App\Services\EtatCheckout;
use App\Services\CheckoutService;
use App\Services\LivreAchatService;
use App\Services\PaiementService;
use App\Services\ModePaiementService;
use App\Services\SimulationPaiementService;
use App\Services\SimulationPaiementLivreService;
use App\Services\WavePaiementService;
use App\Services\FacturationService;
use App\Services\CalculLivraisonService;
use App\Services\TotpService;
use App\Services\EmailQueueService;
use App\Services\EmailTemplateService;
use App\Services\GoogleOAuthService;
use App\Services\NotificationEventDispatcher;
use App\Modules\Commandes\Controllers\CheckoutController;

function verifier(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$_SESSION = ['_jeton_csrf' => 'jeton-de-test'];
$_ENV['APP_ENV'] = 'testing';
$_ENV['PAYMENT_MODE'] = 'simulation';
verifier(
    NotificationEventDispatcher::typeTransitionStock(8, 5, 5) === 'stock_faible'
        && NotificationEventDispatcher::typeTransitionStock(2, 0, 5) === 'rupture_stock'
        && NotificationEventDispatcher::typeTransitionStock(5, 5, 5) === null
        && NotificationEventDispatcher::typeTransitionStock(3, 2, 5) === null
        && NotificationEventDispatcher::typeTransitionStock(7, 6, 5) === null
        && NotificationEventDispatcher::typeTransitionStock(6, 5, 5) === 'stock_faible',
    'Une alerte de stock doit suivre une vraie transition de seuil ou de rupture, jamais une consultation ni un stock déjà critique.'
);
foreach (['commande', 'paiement', 'alerte', 'message', 'important'] as $sonNotification) {
    verifier(
        is_file(dirname(__DIR__) . '/public/assets/audio/notifications/' . $sonNotification . '.wav'),
        'Chaque son de notification doit pointer vers un véritable fichier WAV.'
    );
}
verifier(
    str_contains((string) file_get_contents(dirname(__DIR__) . '/routes/admin.php'), "GET /admin/notifications/flux")
        && str_contains((string) file_get_contents(dirname(__DIR__) . '/routes/admin.php'), "POST /admin/notifications/action")
        && str_contains((string) file_get_contents(dirname(__DIR__) . '/app/Services/NotificationService.php'), 'notification.utilisateur_id = :utilisateur'),
    'Le polling doit avoir une route admin et garder le périmètre des notifications à leur destinataire.'
);
$migrationNotifications = (string) file_get_contents(dirname(__DIR__) . '/database/migrations/022_notifications_admin_temps_reel.sql');
verifier(
    str_contains($migrationNotifications, 'cle_deduplication')
        && str_contains($migrationNotifications, 'preferences_notifications')
        && str_contains($migrationNotifications, 'archivee_le'),
    'La migration des notifications doit persister les préférences, l’archivage et le dédoublonnage.'
);
verifier(JetonCsrf::estValide('jeton-de-test'), 'Le jeton CSRF valide doit être accepté.');
verifier(!JetonCsrf::estValide('jeton-invalide'), 'Un jeton CSRF invalide doit être rejeté.');
verifier(!JetonCsrf::estValide(['jeton-invalide']), 'Un jeton CSRF non textuel doit être rejeté.');
$identifiantChiffreTest = IdentifiantChiffre::chiffrer(13);
verifier(
    str_starts_with($identifiantChiffreTest, 'v1.')
        && IdentifiantChiffre::dechiffrer($identifiantChiffreTest) === 13
        && IdentifiantChiffre::dechiffrer('13') === null
        && IdentifiantChiffre::dechiffrer('v1.invalide') === null,
    'Les identifiants utilisateur doivent être chiffrés, authentifiés et refusés lorsqu’ils sont bruts ou invalides.'
);
verifier(
    str_contains((string) file_get_contents(dirname(__DIR__) . '/resources/emails/layout.php'), 'cid:logo-pharmacie-verte')
        || str_contains((string) file_get_contents(dirname(__DIR__) . '/resources/emails/layout.php'), 'logoUrl'),
    'Le modèle d’e-mail doit référencer le logo intégré ou son variable CID.'
);
verifier(
    is_file(dirname(__DIR__) . '/public/assets/images/logo-email-pharmacie-verte.png')
        && str_contains((string) file_get_contents(dirname(__DIR__) . '/app/Services/EmailWorkerService.php'), 'logo-email-pharmacie-verte.png')
        && str_contains((string) file_get_contents(dirname(__DIR__) . '/app/Services/MailService.php'), 'logo-email-pharmacie-verte.png'),
    'Le worker et le service SMTP doivent intégrer le logo optimisé.'
);
verifier(
    Html::echapper('<script>alert(1)</script>') === '&lt;script&gt;alert(1)&lt;/script&gt;',
    'Le contenu HTML doit être échappé.'
);
$horlogeGoogleTest = 2_000_000_000;
$claimsGoogleTest = [
    'iss' => 'https://accounts.google.com',
    'aud' => 'client-google-test',
    'exp' => $horlogeGoogleTest + 300,
    'iat' => $horlogeGoogleTest,
    'nonce' => 'nonce-google-test',
    'sub' => 'google-user-123',
    'email' => 'CLIENT@example.test',
    'email_verified' => true,
    'given_name' => 'Awa',
    'family_name' => 'Test',
    'picture' => 'https://lh3.googleusercontent.com/a/photo=s96-c',
];
$identiteGoogleTest = GoogleOAuthService::validerClaims(
    $claimsGoogleTest,
    'nonce-google-test',
    'client-google-test',
    $horlogeGoogleTest
);
verifier(
    $identiteGoogleTest['sub'] === 'google-user-123'
        && $identiteGoogleTest['email'] === 'client@example.test'
        && $identiteGoogleTest['email_verified'] === true
        && $identiteGoogleTest['picture'] === $claimsGoogleTest['picture'],
    'L’identité Google doit normaliser l’adresse et ne conserver que des claims vérifiés.'
);
$claimsGoogleInvalides = [
    array_merge($claimsGoogleTest, ['iss' => 'https://attacker.example']),
    array_merge($claimsGoogleTest, ['aud' => 'autre-client']),
    array_merge($claimsGoogleTest, ['exp' => $horlogeGoogleTest - 1]),
    array_merge($claimsGoogleTest, ['nonce' => 'nonce-different']),
    array_merge($claimsGoogleTest, ['email_verified' => false]),
];
foreach ($claimsGoogleInvalides as $claimsInvalides) {
    $jetonGoogleRefuse = false;
    try {
        GoogleOAuthService::validerClaims(
            $claimsInvalides,
            'nonce-google-test',
            'client-google-test',
            $horlogeGoogleTest
        );
    } catch (UnexpectedValueException) {
        $jetonGoogleRefuse = true;
    }
    verifier($jetonGoogleRefuse, 'Un jeton Google mal adressé, expiré ou non vérifié doit être rejeté.');
}
verifier(
    \App\Services\PhotoProfilService::estUrlGoogleValide('https://lh3.googleusercontent.com/a/photo=s96-c')
        && !\App\Services\PhotoProfilService::estUrlGoogleValide('https://example.test/photo.jpg'),
    'Les photos de profil distantes doivent être limitées au domaine de Google.'
);
$sessionAvantGoogle = $_SESSION;
$_ENV['GOOGLE_CLIENT_ID'] = 'client-google-test.apps.googleusercontent.com';
$_ENV['GOOGLE_CLIENT_SECRET'] = 'secret-google-test';
$_ENV['GOOGLE_REDIRECT_URI'] = 'http://localhost/phamacie-verte/auth/google/callback';
$_ENV['GOOGLE_CA_BUNDLE'] = dirname(__DIR__) . '/config/google-ca-bundle.pem';
$diagnosticOauthGoogleTest = new ReflectionMethod(
    \App\Modules\Auth\Controllers\GoogleAuthController::class,
    'diagnosticEchecOAuth'
);
$diagnosticOauthGoogleTest->setAccessible(true);
$diagnosticErreurFournisseurGoogle = $diagnosticOauthGoogleTest->invoke(
    new \App\Modules\Auth\Controllers\GoogleAuthController(),
    new UnexpectedValueException('Google OAuth token exchange failed (invalid_grant).')
);
$bundleCaAvantTestGoogle = $_ENV['GOOGLE_CA_BUNDLE'];
$_ENV['GOOGLE_CA_BUNDLE'] = 'C:\\certificats\\introuvable.pem';
$configurationGoogleIncompleteTest = !GoogleOAuthService::estConfigure();
$_ENV['GOOGLE_CA_BUNDLE'] = $bundleCaAvantTestGoogle;
$configurationGoogleValideTest = GoogleOAuthService::estConfigure();
$urlAutorisationGoogle = (new GoogleOAuthService())->demarrer('connexion');
$parametresGoogle = [];
parse_str((string) parse_url($urlAutorisationGoogle, PHP_URL_QUERY), $parametresGoogle);
$contexteGoogle = GoogleOAuthService::consommerContexte($parametresGoogle['state'] ?? null);
verifier(
    $configurationGoogleValideTest
        && $configurationGoogleIncompleteTest
        && $diagnosticErreurFournisseurGoogle === 'fournisseur_invalid_grant'
        && str_starts_with($urlAutorisationGoogle, 'https://accounts.google.com/')
        && ($parametresGoogle['client_id'] ?? null) === 'client-google-test.apps.googleusercontent.com'
        && ($parametresGoogle['redirect_uri'] ?? null) === $_ENV['GOOGLE_REDIRECT_URI']
        && ($parametresGoogle['scope'] ?? null) === 'openid email profile'
        && is_string($parametresGoogle['nonce'] ?? null)
        && is_array($contexteGoogle)
        && ($contexteGoogle['nonce'] ?? null) === $parametresGoogle['nonce'],
    'Le flux Google doit générer l’URL OAuth avec state, nonce, callback et scopes attendus.'
);
$detecteurErreurPdoGoogleTest = new ReflectionMethod(
    \App\Modules\Auth\Controllers\GoogleAuthController::class,
    'trouverErreurPdo'
);
$detecteurErreurPdoGoogleTest->setAccessible(true);
$exceptionPdoGoogleTest = new PDOException('Erreur de base simulée.');
$exceptionEnveloppeGoogleTest = new RuntimeException('Échec de persistance.', 500, $exceptionPdoGoogleTest);
verifier(
    $detecteurErreurPdoGoogleTest->invoke(
        new \App\Modules\Auth\Controllers\GoogleAuthController(),
        $exceptionEnveloppeGoogleTest
    ) === $exceptionPdoGoogleTest
        && $detecteurErreurPdoGoogleTest->invoke(
            new \App\Modules\Auth\Controllers\GoogleAuthController(),
            new RuntimeException('Erreur de validation simulée.')
        ) === null,
    'Le retour Google doit distinguer une panne PDO enveloppée d’une erreur OAuth.'
);
$_SESSION = $sessionAvantGoogle;
unset($_ENV['GOOGLE_CLIENT_ID'], $_ENV['GOOGLE_CLIENT_SECRET'], $_ENV['GOOGLE_REDIRECT_URI']);
unset($_ENV['GOOGLE_CA_BUNDLE']);
$_ENV['APP_URL'] = 'http://localhost/phamacie-verte';
verifier(Html::url('/panier') === '/phamacie-verte/panier', 'Les URL internes doivent conserver le chemin de montage du site.');
verifier(Html::url('https://example.test/image.jpg') === 'https://example.test/image.jpg', 'Les URL absolues ne doivent pas être préfixées.');
unset($_ENV['APP_URL']);

$donnees = [
    'banniere' => null,
    'banniere_promo' => null,
    'presentation' => null,
    'categories' => [],
    'produits' => [],
    'plantes' => [],
    'formations' => [],
    'livres' => [],
    'articles' => [],
    'temoignages' => [],
    'parametres' => [],
];
$titre = 'La Pharmacie Verte';
$description = 'Test accueil';
$lienBanniere = '#boutique';
$lienPromotion = '#boutique';
$lienCarte = '';
$logo = '';
$telephone = '';
$telephoneLien = '';
$emailContact = '';
$whatsappNumero = '';
$lienWhatsApp = '';
$termeRecherche = '';
$resultatsRecherche = [];
$nombreArticlesPanier = 0;
$jetonCsrf = JetonCsrf::obtenir();
$messageNewsletter = null;
ob_start();
require dirname(__DIR__) . '/views/accueil/public/accueil.php';
$page = (string) ob_get_clean();

foreach (['Nos univers', 'Santé naturelle', "L'Académie", 'Conseils et', 'newsletter'] as $texte) {
    verifier(stripos($page, $texte) !== false, 'La page d’accueil doit contenir la section « ' . $texte . ' ».');
}
verifier(
    str_contains($page, 'src="/assets/images/logo-pharmacie-verte.png"'),
    'Le logo officiel doit être utilisé lorsque aucun logo personnalisé n’est configuré.'
);
verifier(str_contains($page, 'Aucune catégorie n’est actuellement disponible.'), 'La boutique vide doit afficher un état vide explicite.');
verifier(str_contains($page, 'href="/client"'), 'Le lien Espace client doit pointer vers sa page de connexion ou son tableau de bord.');
verifier(
    isset((require dirname(__DIR__) . '/routes/client.php')['GET /client']),
    'La route Espace client doit être déclarée.'
);
verifier(
    isset((require dirname(__DIR__) . '/routes/client.php')['GET /client/formation/{slug}'])
        && isset((require dirname(__DIR__) . '/routes/client.php')['GET /formateur/academie']),
    'Les routes apprenant et formateur du LMS doivent être déclarées.'
);
verifier(
    isset((require dirname(__DIR__) . '/routes/web.php')['GET /attestation/verifier/{identifiant}']),
    'La route publique de vérification d’attestation doit être déclarée.'
);
verifier(
    class_exists(\App\Services\ProgressionAcademieService::class)
        && class_exists(\App\Services\AttestationAcademieService::class),
    'Les services de progression et d’attestation doivent être autoloadables.'
);

$donnees['produits'] = [[
    'id' => 1,
    'nom' => '<script>alert(1)</script>',
    'slug' => 'produit-test',
    'description' => 'Description du produit',
    'prix_vente' => '2500.00',
    'prix_promotionnel' => null,
    'type_produit' => 'physique',
    'created_at' => date('Y-m-d H:i:s'),
    'categorie_nom' => 'Catégorie de test',
    'chemin_image' => null,
    'texte_alternatif' => null,
    'stock_disponible' => 1,
    'note_moyenne' => null,
]];
ob_start();
require dirname(__DIR__) . '/views/accueil/public/accueil.php';
$pageAvecProduit = (string) ob_get_clean();
verifier(
    str_contains($pageAvecProduit, '&lt;script&gt;alert(1)&lt;/script&gt;'),
    'Les noms de produits provenant de la base doivent être échappés.'
);
verifier(str_contains($pageAvecProduit, 'Ajouter au panier'), 'Les produits mis en avant doivent proposer l’ajout au panier.');

$logo = '/uploads/logo-configure.png';
ob_start();
require dirname(__DIR__) . '/views/accueil/public/accueil.php';
$pageAvecLogoConfigure = (string) ob_get_clean();
verifier(
    str_contains($pageAvecLogoConfigure, 'src="/uploads/logo-configure.png"'),
    'Le logo personnalisé doit continuer à remplacer le logo par défaut.'
);

$donnees = [
    'presentation' => null,
    'histoire' => null,
    'mission' => null,
    'vision' => null,
    'etapes' => [],
    'valeurs' => [],
    'engagements' => [],
    'equipe' => [],
    'partenaires' => [],
];
$parametres = [];
$pageCourante = 'pharmacie';
$termeRecherche = '';
$nombreArticlesPanier = 0;
$titre = 'La Pharmacie Verte';
$description = 'Test pharmacie';
$logo = '';
$telephone = '';
$telephoneLien = '';
$emailContact = '';
$lienWhatsApp = '';
ob_start();
require dirname(__DIR__) . '/views/pharmacie/public/pharmacie.php';
$pagePharmacie = (string) ob_get_clean();
preg_match('~<nav class="main-nav".*?</nav>~s', $pagePharmacie, $navigationPrincipale);
preg_match('~<nav id="mobile-site-navigation".*?</nav>~s', $pagePharmacie, $navigationMobile);
verifier(
    isset($navigationPrincipale[0])
        && substr_count($navigationPrincipale[0], 'aria-current="page"') === 1
        && str_contains($navigationPrincipale[0], 'class="nav-dropdown active"'),
    'La navigation principale doit indiquer une seule rubrique active et la page courante.'
);
verifier(
    isset($navigationMobile[0])
        && substr_count($navigationMobile[0], 'aria-current="page"') === 1
        && str_contains($navigationMobile[0], 'data-nav-key="pharmacie"'),
    'La navigation mobile doit refléter la même rubrique active avec aria-current.'
);
verifier(
    str_contains($navigationPrincipale[0] ?? '', 'class="nav-active-indicator"'),
    'La navigation principale doit fournir son indicateur actif animé.'
);
$parametresAvantNavigationPersonnalisee = $parametres;
$pageCouranteAvantNavigationPersonnalisee = $pageCourante;
$parametres['_navigation_public'] = [
    ['libelle' => 'Boutique externe', 'url' => 'https://exemple.test/boutique'],
    ['libelle' => 'Catégorie de boutique', 'url' => '/boutique/categorie/plantes'],
    ['libelle' => 'Boutique', 'url' => '/boutique'],
];
$pageCourante = 'boutique';
ob_start();
require dirname(__DIR__) . '/views/partials/header-public.php';
$navigationPersonnalisee = (string) ob_get_clean();
$parametres = $parametresAvantNavigationPersonnalisee;
$pageCourante = $pageCouranteAvantNavigationPersonnalisee;
preg_match('~<nav class="main-nav".*?</nav>~s', $navigationPersonnalisee, $navigationPrincipalePersonnalisee);
preg_match('~<nav id="mobile-site-navigation".*?</nav>~s', $navigationPersonnalisee, $navigationMobilePersonnalisee);
verifier(
    isset($navigationPrincipalePersonnalisee[0])
        && substr_count($navigationPrincipalePersonnalisee[0], 'aria-current="page"') === 1
        && str_contains($navigationPrincipalePersonnalisee[0], 'href="' . Html::echapper(Html::url('/boutique/categorie/plantes')) . '"'),
    'Une route de catégorie doit activer le seul lien local correspondant dans le menu personnalisé.'
);
verifier(
    isset($navigationMobilePersonnalisee[0])
        && substr_count($navigationMobilePersonnalisee[0], 'aria-current="page"') === 1
        && str_contains($navigationMobilePersonnalisee[0], 'href="' . Html::echapper(Html::url('/boutique/categorie/plantes')) . '"'),
    'Le menu mobile personnalisé doit conserver le même lien de rubrique actif.'
);
verifier(
    !str_contains($pagePharmacie, 'id="histoire"')
        && !str_contains($pagePharmacie, 'id="notre-mission"')
        && !str_contains($pagePharmacie, 'id="notre-vision"')
        && !str_contains($pagePharmacie, 'id="nos-valeurs"')
        && !str_contains($pagePharmacie, 'id="notre-equipe"')
        && !str_contains($pagePharmacie, 'id="nos-engagements"')
        && !str_contains($pagePharmacie, 'id="nos-partenaires"')
        && !str_contains($pagePharmacie, 'seront détaillés ici'),
    'Les sections institutionnelles sans contenu validé ne doivent pas afficher de textes provisoires.'
);
verifier(
    str_contains($pagePharmacie, 'data-three-scene="pharmacy-hero"'),
    'La page pharmacie doit fournir son point de montage Three.js.'
);

$donnees['histoire'] = ['titre' => 'Notre histoire', 'contenu' => '<script>alert(1)</script>'];
ob_start();
require dirname(__DIR__) . '/views/pharmacie/public/pharmacie.php';
$pagePharmacieAvecContenu = (string) ob_get_clean();
verifier(
    str_contains($pagePharmacieAvecContenu, 'id="histoire"')
        && str_contains($pagePharmacieAvecContenu, '&lt;script&gt;alert(1)&lt;/script&gt;'),
    'Le contenu institutionnel provenant de la base doit être échappé.'
);

$connexionPanier = new PDO('sqlite::memory:');
$connexionPanier->exec(
    "CREATE TABLE paniers (
        id INTEGER PRIMARY KEY,
        utilisateur_id INTEGER NULL,
        identifiant_invite TEXT NULL,
        statut TEXT NOT NULL
    )"
);
$connexionPanier->exec(
    "INSERT INTO paniers (id, utilisateur_id, identifiant_invite, statut)
     VALUES (1, NULL, 'invite-test', 'actif'), (2, NULL, 'invite-test', 'converti')"
);
(new PanierService($connexionPanier))->associerInviteAuClient(12, 'invite-test');
$paniersAssocies = $connexionPanier->query('SELECT utilisateur_id, identifiant_invite, statut FROM paniers ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
verifier(
    (int) $paniersAssocies[0]['utilisateur_id'] === 12
        && $paniersAssocies[0]['identifiant_invite'] === null
        && $paniersAssocies[1]['utilisateur_id'] === null,
    'La connexion doit rattacher au compte uniquement les paniers invités actifs.'
);

$connexionSante = new PDO('sqlite::memory:');
$connexionSante->exec(
    "CREATE TABLE plantes (
        id INTEGER PRIMARY KEY, nom_courant TEXT, nom_scientifique TEXT, slug TEXT,
        nom_local TEXT, famille TEXT, origine TEXT, description TEXT, parties_utilisees TEXT,
        usages_traditionnels TEXT, niveau_preuve_scientifique TEXT, precautions TEXT,
        interactions TEXT, contre_indications TEXT, references_scientifiques TEXT,
        statut TEXT, a_la_une INTEGER, ordre_affichage INTEGER
    );
    CREATE TABLE plante_images (
        id INTEGER PRIMARY KEY, plante_id INTEGER, chemin_image TEXT, texte_alternatif TEXT,
        description TEXT, est_principale INTEGER, ordre INTEGER
    );
    CREATE TABLE categories_plantes (id INTEGER PRIMARY KEY, nom TEXT, slug TEXT, statut INTEGER, ordre_affichage INTEGER);
    CREATE TABLE plante_categories (plante_id INTEGER, categorie_id INTEGER);
    CREATE TABLE sources_documentaires (
        id INTEGER PRIMARY KEY, titre TEXT, auteur TEXT, publication TEXT, annee INTEGER,
        doi TEXT, url TEXT, type_source TEXT, est_verifiee INTEGER
    );
    CREATE TABLE plante_sources (plante_id INTEGER, source_id INTEGER);
    CREATE TABLE informations_plantes (
        id INTEGER PRIMARY KEY, plante_id INTEGER, propriete TEXT, resume TEXT,
        niveau_preuve TEXT, statut_verification TEXT, ordre INTEGER
    );
    CREATE TABLE information_sources (information_id INTEGER, source_id INTEGER);
    CREATE TABLE plante_produits (plante_id INTEGER, produit_id INTEGER);
    CREATE TABLE produits (
        id INTEGER PRIMARY KEY, nom TEXT, slug TEXT, prix_vente REAL,
        prix_promotionnel REAL, statut TEXT
    );
    CREATE TABLE produit_images (id INTEGER PRIMARY KEY, produit_id INTEGER, chemin_image TEXT, est_principale INTEGER, ordre INTEGER);
    CREATE TABLE articles (id INTEGER PRIMARY KEY, titre TEXT, slug TEXT, resume TEXT, image TEXT, date_publication TEXT, statut TEXT);
    CREATE TABLE articles_sante (article_id INTEGER, statut_revision TEXT);
    CREATE TABLE articles_plantes (article_id INTEGER, plante_id INTEGER);
    CREATE TABLE articles_sources (article_id INTEGER, source_id INTEGER);"
);
$connexionSante->exec(
    "INSERT INTO plantes
     (id, nom_courant, nom_scientifique, slug, description, usages_traditionnels, precautions, statut)
     VALUES (1, 'Fiche de test', 'Planta testis', 'fiche-test',
             'Texte non documenté', 'Usage non documenté', 'Précaution non documentée', 'publie');
     INSERT INTO sources_documentaires (id, titre, est_verifiee) VALUES (1, 'Source en attente', 0);
     INSERT INTO plante_sources (plante_id, source_id) VALUES (1, 1);
     INSERT INTO informations_plantes
     (id, plante_id, propriete, resume, niveau_preuve, statut_verification, ordre)
     VALUES (1, 1, 'Propriété à contrôler', 'Résumé en attente', 'À préciser', 'verifiee', 0);
     INSERT INTO information_sources (information_id, source_id) VALUES (1, 1);"
);
$depotSante = new SanteNaturelleRepository($connexionSante);
$resultatsRecherche = $depotSante->chargerPlantes('Fiche', '', '', 1);
verifier(
    $resultatsRecherche['total'] === 1 && $resultatsRecherche['plantes'][0]['description'] === null,
    'La recherche par nom doit trouver les fiches publiques sans exposer de description non sourcée.'
);
$ficheSansSourceVerifiee = $depotSante->trouverPlante('fiche-test');
verifier(
    $ficheSansSourceVerifiee !== null
        && !$ficheSansSourceVerifiee['informations_verifiees']
        && $ficheSansSourceVerifiee['description'] === null
        && $ficheSansSourceVerifiee['usages_traditionnels'] === null
        && $ficheSansSourceVerifiee['informations'] === [],
    'Les informations botaniques et usages ne doivent pas apparaître sans source vérifiée.'
);
$connexionSante->exec(
    "UPDATE sources_documentaires SET est_verifiee = 1 WHERE id = 1;
     INSERT INTO sources_documentaires (id, titre, est_verifiee) VALUES (2, 'Source non associée', 0);
     INSERT INTO informations_plantes
     (id, plante_id, propriete, resume, niveau_preuve, statut_verification, ordre)
     VALUES (2, 1, 'Information sans référence vérifiée', 'Résumé sans référence', 'À préciser', 'verifiee', 1);
     INSERT INTO information_sources (information_id, source_id) VALUES (2, 2);"
);
$ficheSourceVerifiee = $depotSante->trouverPlante('fiche-test');
verifier(
    $ficheSourceVerifiee['informations_verifiees']
        && $ficheSourceVerifiee['description'] === 'Texte non documenté'
        && count($ficheSourceVerifiee['informations']) === 1
        && $ficheSourceVerifiee['informations'][0]['sources'][0]['titre'] === 'Source en attente',
    'Seules les informations botaniques associées à des sources vérifiées doivent être exposées.'
);
$connexionSante->exec(
    "INSERT INTO categories_plantes (id, nom, slug, statut, ordre_affichage)
     VALUES (1, 'Catégorie de test', 'categorie-test', 1, 0);
     INSERT INTO plante_categories (plante_id, categorie_id) VALUES (1, 1);"
);
$resultatsCategorie = $depotSante->chargerPlantes('', 'categorie-test', '', 1);
$resultatsPropriete = $depotSante->chargerPlantes('', '', 'Propriété à contrôler', 1);
$resultatsProprieteNonVerifiee = $depotSante->chargerPlantes('', '', 'Information sans référence vérifiée', 1);
verifier(
    $resultatsCategorie['total'] === 1
        && $resultatsPropriete['total'] === 1
        && $resultatsProprieteNonVerifiee['total'] === 0,
    'Les filtres catégorie et propriété doivent exiger des contenus et références vérifiés.'
);

$connexionSite = new PDO('sqlite::memory:');
$connexionSite->exec('CREATE TABLE parametres (cle TEXT, valeur TEXT, groupe TEXT)');
$navigationTest = json_encode([
    ['libelle' => 'Accueil', 'url' => '/'],
    ['libelle' => '<script>', 'url' => 'javascript:alert(1)'],
    ['libelle' => 'Boutique', 'url' => 'https://example.test/boutique'],
], JSON_UNESCAPED_UNICODE);
$connexionSite->prepare('INSERT INTO parametres (cle, valeur, groupe) VALUES (?, ?, ?)')->execute([
    'site.navigation_public',
    $navigationTest,
    'site',
]);
$connexionSite->prepare('INSERT INTO parametres (cle, valeur, groupe) VALUES (?, ?, ?)')->execute([
    'site.footer_links_public',
    '{invalid json',
    'site',
]);
$parametresSite = (new SiteRepository($connexionSite))->chargerParametres();
verifier(
    count($parametresSite['_navigation_public']) === 2
        && $parametresSite['_navigation_public'][1]['libelle'] === 'Boutique'
        && $parametresSite['_footer_links_public'] === null,
    'Les liens publics doivent être limités aux URL autorisées et retomber sans erreur sur une configuration invalide.'
);

$connexionPermissions = new PDO('sqlite::memory:');
$connexionPermissions->exec(
    "CREATE TABLE utilisateurs (id INTEGER PRIMARY KEY, statut TEXT);
     CREATE TABLE utilisateur_roles (utilisateur_id INTEGER, role_id INTEGER);
     CREATE TABLE role_permissions (role_id INTEGER, permission_id INTEGER);
     CREATE TABLE permissions (id INTEGER PRIMARY KEY, nom TEXT);
     CREATE TABLE roles (id INTEGER PRIMARY KEY, nom TEXT);
     CREATE TABLE notifications (
       id INTEGER PRIMARY KEY, utilisateur_id INTEGER, titre TEXT, message TEXT,
       created_at TEXT, est_lue INTEGER, canal TEXT, date_lecture TEXT
     );
     INSERT INTO utilisateurs (id, statut) VALUES (1, 'actif'), (2, 'suspendu');
     INSERT INTO roles (id, nom) VALUES (1, 'direction');
     INSERT INTO permissions (id, nom) VALUES (1, 'tableau_bord.consulter'), (2, 'utilisateurs.gerer');
     INSERT INTO utilisateur_roles (utilisateur_id, role_id) VALUES (1, 1), (2, 1);
     INSERT INTO role_permissions (role_id, permission_id) VALUES (1, 1);
     INSERT INTO notifications (id, utilisateur_id, titre, message, created_at, est_lue, canal)
       VALUES (1, 1, 'Test', 'Notification de test', '2026-01-01 00:00:00', 0, 'interne');"
);
verifier(
    AdminAccess::aUnePermission($connexionPermissions, 1, ['tableau_bord.consulter'])
        && !AdminAccess::aUnePermission($connexionPermissions, 1, ['utilisateurs.gerer'])
        && !AdminAccess::aUnePermission($connexionPermissions, 2, ['tableau_bord.consulter'])
        && !AdminAccess::aUnePermission($connexionPermissions, 1, ["' OR 1=1 --"]),
    'Les permissions doivent être vérifiées côté serveur, liées au compte actif et recherchées avec des paramètres préparés.'
);

$connexionPermissions->exec(
    'ALTER TABLE utilisateurs ADD COLUMN prenom TEXT; ALTER TABLE utilisateurs ADD COLUMN nom TEXT;
     ALTER TABLE utilisateurs ADD COLUMN email TEXT; ALTER TABLE utilisateurs ADD COLUMN photo TEXT;
     UPDATE utilisateurs SET prenom = \'Direction\', nom = \'Test\', email = \'direction@example.test\' WHERE id = 1;'
);
$contexteDirection = AdministrationContexte::charger($connexionPermissions, 1);
verifier(
    count($contexteDirection['menu']) === 2
        && $contexteDirection['menu'][0]['liens'][0]['url'] === '/admin'
        && $contexteDirection['menu'][1]['titre'] === 'Administration'
        && $contexteDirection['menu'][1]['liens'][0] === [
            'titre' => 'Double authentification',
            'url' => '/admin/mfa/configurer',
        ],
    'La navigation doit afficher les rubriques autorisées et l’accès à la double authentification.'
);

$adminContexte = ['permissions' => ['utilisateurs.gerer' => true]];
$rolesAttribuables = [['id' => 3, 'nom' => 'Gestionnaire & contenu']];
$utilisateurs = [];
$total = 0;
$page = 1;
$terme = '';
$statutFiltre = '';
$roleFiltre = null;
$rolesDisponibles = [];
$jetonCsrf = JetonCsrf::obtenir();
ob_start();
require dirname(__DIR__) . '/views/administration/admin/utilisateurs.php';
$pageUtilisateurs = (string) ob_get_clean();
verifier(
    str_contains($pageUtilisateurs, 'action="/admin/utilisateurs/creer"')
        && str_contains($pageUtilisateurs, 'name="mot_de_passe" minlength="8"')
        && str_contains($pageUtilisateurs, 'Gestionnaire &amp; contenu')
        && !str_contains($pageUtilisateurs, 'super_administrateur'),
    'La gestion des utilisateurs doit proposer un formulaire sécurisé pour créer un compte avec un rôle administratif attribuable.'
);
$adminContexte = ['permissions' => []];
ob_start();
require dirname(__DIR__) . '/views/administration/admin/utilisateurs.php';
$pageSansDroit = (string) ob_get_clean();
verifier(
    !str_contains($pageSansDroit, 'Ajouter un administrateur'),
    'Le formulaire de création de compte doit être masqué sans permission de gestion des utilisateurs.'
);
verifier(
    (require dirname(__DIR__) . '/routes/admin.php')['POST /admin/utilisateurs/creer'][1] === 'creerAdministrateur',
    'La création d’un administrateur doit être routée vers son action POST dédiée.'
);

$routesConfigurationAdmin = require dirname(__DIR__) . '/routes/web.php';
verifier(
    $routesConfigurationAdmin['GET /configuration-admin'][1] === 'index'
        && $routesConfigurationAdmin['POST /configuration-admin'][1] === 'index',
    'La configuration initiale doit avoir des routes GET et POST dédiées.'
);

$connexionBootstrap = new PDO('sqlite::memory:');
$connexionBootstrap->exec(
    "CREATE TABLE roles (id INTEGER PRIMARY KEY, nom TEXT UNIQUE);
     CREATE TABLE permissions (id INTEGER PRIMARY KEY, nom TEXT);
     CREATE TABLE role_permissions (role_id INTEGER, permission_id INTEGER, UNIQUE(role_id, permission_id));
     CREATE TABLE utilisateurs (
       id INTEGER PRIMARY KEY AUTOINCREMENT, nom TEXT, prenom TEXT, email TEXT UNIQUE,
       mot_de_passe TEXT, statut TEXT
     );
     CREATE TABLE utilisateur_roles (
       utilisateur_id INTEGER, role_id INTEGER, UNIQUE(utilisateur_id, role_id)
     );
     CREATE TABLE journaux_activites (
       id INTEGER PRIMARY KEY AUTOINCREMENT, utilisateur_id INTEGER, action TEXT, module TEXT,
       description TEXT, adresse_ip TEXT, navigateur TEXT, donnees_avant TEXT, donnees_apres TEXT
     );
     INSERT INTO roles (id, nom) VALUES (1, 'super_administrateur');
     INSERT INTO permissions (id, nom) VALUES (1, 'tableau_bord.consulter'), (2, 'utilisateurs.gerer');"
);
$serviceBootstrap = new InitialAdminBootstrapService();
verifier($serviceBootstrap->estDisponible($connexionBootstrap), 'La configuration initiale doit être disponible avant la création du premier administrateur.');
$hashBootstrap = password_hash('MotDePasseDeTest-Securise-42', PASSWORD_DEFAULT);
$adminBootstrapId = $serviceBootstrap->creer(
    $connexionBootstrap,
    'Nom',
    'Prenom',
    'admin@example.test',
    $hashBootstrap
);
$rolesBootstrap = $connexionBootstrap->query(
    'SELECT role.nom, COUNT(role_permission.permission_id) AS permissions
     FROM utilisateur_roles utilisateur_role
     JOIN roles role ON role.id = utilisateur_role.role_id
     LEFT JOIN role_permissions role_permission ON role_permission.role_id = role.id
     WHERE utilisateur_role.utilisateur_id = ' . $adminBootstrapId . '
     GROUP BY role.id'
)->fetch();
$hashStocke = $connexionBootstrap->query(
    'SELECT mot_de_passe FROM utilisateurs WHERE id = ' . $adminBootstrapId
)->fetchColumn();
verifier(
    !$serviceBootstrap->estDisponible($connexionBootstrap)
        && $rolesBootstrap['nom'] === 'super_administrateur'
        && (int) $rolesBootstrap['permissions'] === 2
        && password_verify('MotDePasseDeTest-Securise-42', $hashStocke),
    'Le bootstrap doit créer un seul compte, lui attribuer toutes les permissions et stocker uniquement un hash.'
);
$bootstrapRefuse = false;
try {
    $serviceBootstrap->creer(
        $connexionBootstrap,
        'Autre',
        'Compte',
        'autre@example.test',
        password_hash('AutreMotDePasse-Securise-42', PASSWORD_DEFAULT)
    );
} catch (ErreurApplication $exception) {
    $bootstrapRefuse = $exception->getCode() === 409;
}
verifier($bootstrapRefuse, 'La configuration initiale ne doit pas permettre de créer un second super-administrateur.');

$connexionAuthentification = new PDO('sqlite::memory:');
$connexionAuthentification->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$connexionAuthentification->exec(
    "CREATE TABLE utilisateurs (
       id INTEGER PRIMARY KEY, nom TEXT, prenom TEXT, email TEXT UNIQUE,
       mot_de_passe TEXT, telephone TEXT, statut TEXT,
      mot_de_passe_configure INTEGER NOT NULL DEFAULT 1,
      version_mot_de_passe INTEGER NOT NULL DEFAULT 1,
       mfa_secret TEXT NULL, mfa_actif INTEGER NOT NULL DEFAULT 0
     );
     CREATE TABLE utilisateur_roles (utilisateur_id INTEGER, role_id INTEGER);
     CREATE TABLE role_permissions (role_id INTEGER, permission_id INTEGER);
     CREATE TABLE permissions (id INTEGER PRIMARY KEY, nom TEXT);
     INSERT INTO permissions (id, nom) VALUES (1, 'tableau_bord.consulter');"
);
$hashAuthentification = password_hash('MotDePasse-Test-Admin-42', PASSWORD_DEFAULT);
$connexionAuthentification->exec(
    "INSERT INTO utilisateurs (id, nom, prenom, email, mot_de_passe, statut, mot_de_passe_configure)
     VALUES (4, 'Google', 'Client', 'google@example.test', NULL, 'actif', 0)"
);
$requeteUtilisateurTest = $connexionAuthentification->prepare(
    'INSERT INTO utilisateurs (id, nom, prenom, email, mot_de_passe, statut)
     VALUES (:id, :nom, :prenom, :email, :mot_de_passe, :statut)'
);
foreach ([
    [1, 'Admin', 'Actif', 'admin@example.test', 'actif'],
    [2, 'Client', 'Actif', 'client@example.test', 'actif'],
    [3, 'Admin', 'Suspendu', 'suspendu@example.test', 'suspendu'],
] as [$id, $nom, $prenom, $email, $statut]) {
    $requeteUtilisateurTest->execute([
        'id' => $id,
        'nom' => $nom,
        'prenom' => $prenom,
        'email' => $email,
        'mot_de_passe' => $hashAuthentification,
        'statut' => $statut,
    ]);
}
$connexionAuthentification->exec("UPDATE utilisateurs SET mfa_actif = 1, mfa_secret = 'SECRETTEST' WHERE id IN (1, 2)");
$connexionAuthentification->exec(
    "INSERT INTO utilisateur_roles (utilisateur_id, role_id) VALUES (1, 1), (2, 2), (3, 1);
     INSERT INTO role_permissions (role_id, permission_id) VALUES (1, 1);"
);
$authentification = new AuthentificationService($connexionAuthentification);
verifier(
    $authentification->verifier('admin@example.test', 'MotDePasse-Test-Admin-42', true)['authentifie'],
    'Un administrateur actif avec le bon mot de passe doit pouvoir se connecter.'
);
verifier(
    !$authentification->verifier('admin@example.test', 'MotDePasse-Incorrect', true)['authentifie'],
    'Un mot de passe incorrect doit être refusé.'
);
verifier(
    !$authentification->verifier('client@example.test', 'MotDePasse-Test-Admin-42', true)['authentifie']
        && $authentification->verifier('client@example.test', 'MotDePasse-Test-Admin-42')['authentifie'],
    'Un client doit être refusé sur la connexion admin sans perdre son accès client.'
);
$authentificationMfaClientTest = $authentification->verifier('client@example.test', 'MotDePasse-Test-Admin-42');
verifier(
    $authentificationMfaClientTest['authentifie']
        && (int) $authentificationMfaClientTest['utilisateur']['mfa_actif'] === 1
        && $authentificationMfaClientTest['utilisateur']['mfa_secret'] === 'SECRETTEST',
    'L’authentification client doit transmettre l’état MFA actif au parcours de connexion.'
);
verifier(
    !$authentification->verifier('suspendu@example.test', 'MotDePasse-Test-Admin-42', true)['authentifie']
        && !AdminAccess::estAdministrateur($connexionAuthentification, 0),
    'Un compte administrateur suspendu ou une session anonyme ne doit pas être autorisé.'
);
verifier(
    !$authentification->verifier('google@example.test', 'MotDePasse-Test-Admin-42')['authentifie'],
    'Un compte Google sans mot de passe configuré ne doit pas accepter une connexion par mot de passe.'
);
$_SESSION['utilisateur_id'] = 1;
$_SESSION['type_connexion'] = 'administrateur';
verifier(
    AdminAccess::exigerAdministrateur($connexionAuthentification) === 1,
    'Un administrateur actif doit pouvoir accéder aux réglages de son propre compte.'
);
$_SESSION['utilisateur_id'] = 2;
$accesClientRefuse = false;
try {
    AdminAccess::exigerAdministrateur($connexionAuthentification);
} catch (ErreurApplication $exception) {
    $accesClientRefuse = $exception->getCode() === 403;
}
unset($_SESSION['utilisateur_id'], $_SESSION['type_connexion']);
verifier($accesClientRefuse, 'Un compte client ne doit pas accéder aux réglages du compte administrateur.');

$connexionChangementMotDePasse = new PDO('sqlite::memory:');
$connexionChangementMotDePasse->exec(
    "CREATE TABLE utilisateurs (
       id INTEGER PRIMARY KEY,
      nom TEXT NOT NULL DEFAULT '',
       prenom TEXT NOT NULL,
       email TEXT NOT NULL,
       telephone TEXT NULL,
       mot_de_passe TEXT NULL,
       statut TEXT NOT NULL,
       mot_de_passe_configure INTEGER NOT NULL DEFAULT 1,
       version_mot_de_passe INTEGER NOT NULL DEFAULT 1
     )"
);
$connexionChangementMotDePasse->exec('CREATE TABLE email_automations (event_key TEXT PRIMARY KEY, actif INTEGER NOT NULL, delai_minutes INTEGER NOT NULL DEFAULT 0)');
$connexionChangementMotDePasse->exec('CREATE TABLE email_queue (
    id INTEGER PRIMARY KEY AUTOINCREMENT, utilisateur_id INTEGER NULL, campagne_id INTEGER NULL,
    destinataire TEXT NOT NULL, categorie TEXT NOT NULL, template_key TEXT NOT NULL,
    sujet_personnalise TEXT NULL, donnees TEXT NOT NULL, cle_idempotence TEXT NOT NULL UNIQUE,
    statut TEXT NOT NULL, tentatives INTEGER NOT NULL DEFAULT 0, tentatives_max INTEGER NOT NULL DEFAULT 3,
    disponible_le TEXT NOT NULL, verrouille_le TEXT NULL, jeton_verrou TEXT NULL,
    message_id_smtp TEXT NULL, envoye_le TEXT NULL, derniere_erreur TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
)');
$connexionChangementMotDePasse->exec('CREATE TABLE email_logs (
    id INTEGER PRIMARY KEY AUTOINCREMENT, queue_id INTEGER NULL, destinataire TEXT NOT NULL,
    sujet TEXT NOT NULL, categorie TEXT NOT NULL, template_key TEXT NOT NULL,
    tentative INTEGER NOT NULL DEFAULT 0, statut TEXT NOT NULL, code_erreur TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
)');
$motDePasseInitial = 'MotDePasse-Initial-42';
$connexionChangementMotDePasse->prepare(
    'INSERT INTO utilisateurs (id, prenom, email, mot_de_passe, statut) VALUES (1, \'Awa\', \'awa@example.test\', :mot_de_passe, \'actif\')'
)->execute(['mot_de_passe' => password_hash($motDePasseInitial, PASSWORD_DEFAULT)]);
$connexionChangementMotDePasse->exec(
    "INSERT INTO utilisateurs (id, prenom, email, mot_de_passe, statut, mot_de_passe_configure)
     VALUES (2, 'Koffi', 'google@example.test', NULL, 'actif', 0)"
);
$connexionChangementMotDePasse->exec(
    "CREATE TABLE oauth_accounts (
       user_id INTEGER NOT NULL,
       provider TEXT NOT NULL,
       provider_user_id TEXT NOT NULL,
       provider_email TEXT NOT NULL
     );
     INSERT INTO oauth_accounts (user_id, provider, provider_user_id, provider_email)
     VALUES (2, 'google', 'google-subject-2', 'google@example.test')"
);
$serviceChangementMotDePasse = new ChangementMotDePasseService($connexionChangementMotDePasse);
$ancienMotDePasseRefuse = false;
try {
    $serviceChangementMotDePasse->changer(
        1,
        'MotDePasse-Incorrect',
        'NouveauMotDePasse-Securise-84',
        'NouveauMotDePasse-Securise-84'
    );
} catch (ErreurApplication $exception) {
    $ancienMotDePasseRefuse = $exception->getCode() === 422;
}
$confirmationRefusee = false;
try {
    $serviceChangementMotDePasse->changer(
        1,
        $motDePasseInitial,
        'NouveauMotDePasse-Securise-84',
        'NouveauMotDePasse-Different-84'
    );
} catch (ErreurApplication $exception) {
    $confirmationRefusee = $exception->getCode() === 422;
}
$motDePasseIdentiqueRefuse = false;
try {
    $serviceChangementMotDePasse->changer(
        1,
        $motDePasseInitial,
        $motDePasseInitial,
        $motDePasseInitial
    );
} catch (ErreurApplication $exception) {
    $motDePasseIdentiqueRefuse = $exception->getCode() === 422;
}
$serviceChangementMotDePasse->changer(
    1,
    $motDePasseInitial,
    'NouveauMotDePasse-Securise-84',
    'NouveauMotDePasse-Securise-84'
);
$hashMotDePasseModifie = $connexionChangementMotDePasse->query(
    'SELECT mot_de_passe FROM utilisateurs WHERE id = 1'
)->fetchColumn();
verifier(
    $ancienMotDePasseRefuse
        && $confirmationRefusee
        && $motDePasseIdentiqueRefuse
        && password_verify('NouveauMotDePasse-Securise-84', $hashMotDePasseModifie)
        && !password_verify($motDePasseInitial, $hashMotDePasseModifie),
    'Le changement de mot de passe doit vérifier l’ancien secret, exiger la confirmation et enregistrer un nouveau hash.'
);
$motDePasseSeptCaracteresRefuse = false;
try {
    $serviceChangementMotDePasse->changer(
        1,
        'NouveauMotDePasse-Securise-84',
        'Abc1234',
        'Abc1234'
    );
} catch (ErreurApplication $exception) {
    $motDePasseSeptCaracteresRefuse = $exception->getCode() === 422;
}
$serviceChangementMotDePasse->changer(
    1,
    'NouveauMotDePasse-Securise-84',
    'Abc12345',
    'Abc12345'
);
$hashMotDePasseHuitCaracteres = $connexionChangementMotDePasse->query(
    'SELECT mot_de_passe FROM utilisateurs WHERE id = 1'
)->fetchColumn();
verifier(
    $motDePasseSeptCaracteresRefuse && password_verify('Abc12345', $hashMotDePasseHuitCaracteres),
    'Un changement de mot de passe doit refuser 7 caractères et accepter 8 caractères.'
);
$confirmationAjoutRefusee = false;
try {
    $serviceChangementMotDePasse->configurerOuChanger(
        2,
        null,
        'CompteGoogle-Securise-84',
        'Confirmation-Invalide-84'
    );
} catch (ErreurApplication $exception) {
    $confirmationAjoutRefusee = $exception->getCode() === 422;
}
$serviceChangementMotDePasse->configurerOuChanger(
    2,
    null,
    'CompteGoogle-Securise-84',
    'CompteGoogle-Securise-84'
);
$hashMotDePasseGoogle = $connexionChangementMotDePasse->query(
    'SELECT mot_de_passe FROM utilisateurs WHERE id = 2'
)->fetchColumn();
$versionMotDePasseGoogle = (int) $connexionChangementMotDePasse->query(
    'SELECT version_mot_de_passe FROM utilisateurs WHERE id = 2'
)->fetchColumn();
$motDePasseGoogleConfigure = (int) $connexionChangementMotDePasse->query(
    'SELECT mot_de_passe_configure FROM utilisateurs WHERE id = 2'
)->fetchColumn();
$liaisonGoogleConservee = $connexionChangementMotDePasse->query(
    "SELECT user_id FROM oauth_accounts
     WHERE provider = 'google' AND provider_user_id = 'google-subject-2'"
)->fetchColumn();
$connexionMotDePasseGoogle = (new AuthentificationService($connexionChangementMotDePasse))->verifier(
    'google@example.test',
    'CompteGoogle-Securise-84'
);
$ancienMotDePasseGoogleRefuse = false;
try {
    $serviceChangementMotDePasse->configurerOuChanger(
        2,
        'MauvaisMotDePasse',
        'AutreMotDePasse-Securise-84',
        'AutreMotDePasse-Securise-84'
    );
} catch (ErreurApplication $exception) {
    $ancienMotDePasseGoogleRefuse = $exception->getCode() === 422;
}
verifier(
    $confirmationAjoutRefusee
        && password_verify('CompteGoogle-Securise-84', $hashMotDePasseGoogle)
        && $hashMotDePasseGoogle !== 'CompteGoogle-Securise-84'
        && $motDePasseGoogleConfigure === 1
        && $versionMotDePasseGoogle === 2
        && (int) $liaisonGoogleConservee === 2
        && $connexionMotDePasseGoogle['authentifie']
        && (int) $connexionMotDePasseGoogle['utilisateur']['id'] === 2
        && $ancienMotDePasseGoogleRefuse,
    'Un compte Google peut ajouter un mot de passe sans ancien secret puis se connecter au même compte tout en conservant sa liaison Google.'
);

$statistiques = [
    'clients' => 1,
    'clients_periode' => 1,
    'clients_periode_precedente' => 0,
    'commandes' => 1,
    'commandes_periode' => 1,
    'commandes_periode_precedente' => 0,
    'revenu_periode' => 2500,
    'revenu_precedent' => 0,
    'revenu_simule_periode' => 0,
    'revenu_simule_precedent' => 0,
    'produits_disponibles' => 1,
    'produits_rupture' => 0,
    'commandes_en_attente' => 0,
    'formations' => 0,
    'inscriptions' => 0,
    'inscriptions_periode' => 0,
    'inscriptions_periode_precedente' => 0,
    'documents' => 0,
    'articles' => 0,
    'paiements_en_attente' => 0,
    'paiements_en_attente_periode' => 0,
    'paiements_en_attente_periode_precedente' => 0,
    'demandes_nouvelles' => 0,
    'demandes_assistance' => 0,
];
$periode = 'jour';
$libellePeriode = '05/12/2026';
$debutFormulaire = '2026-12-05';
$finFormulaire = '2026-12-05';
$ventes = [['libelle' => '<script>jour</script>', 'commandes' => 1, 'revenu' => 2500]];
$clients_et_inscriptions = ['clients' => [], 'inscriptions' => []];
$commandes_statuts = [['libelle' => 'Payée', 'total' => 1]];
$paiements_statuts = [];
$produits_categories = [];
$utilisateurs_profils = [];
$produits_vendus = [];
$formations_populaires = [];
$activites_recentes = [];
$adminContexte['menu'] = [];
ob_start();
require dirname(__DIR__) . '/views/administration/admin/tableau-de-bord-general.php';
$tableauDeBordTest = (string) ob_get_clean();
verifier(
    str_contains($tableauDeBordTest, 'data-dashboard-chart')
        && str_contains($tableauDeBordTest, 'Aucune donnée enregistrée pour cette période.')
        && str_contains($tableauDeBordTest, '&lt;script&gt;jour&lt;/script&gt;')
        && !str_contains($tableauDeBordTest, '<script>jour</script>'),
    'Le tableau de bord doit rendre les graphiques avec des états vides explicites et échapper les libellés de données.'
);

$connexionReinitialisation = new PDO('sqlite::memory:');
$connexionReinitialisation->exec(
    'CREATE TABLE utilisateurs (
        id INTEGER PRIMARY KEY,
        email TEXT NOT NULL,
        prenom TEXT NOT NULL,
        statut TEXT NOT NULL,
        mot_de_passe TEXT NULL,
        mot_de_passe_configure INTEGER NOT NULL DEFAULT 1,
        version_mot_de_passe INTEGER NOT NULL DEFAULT 1,
        updated_at TEXT NULL
    )'
);
$connexionReinitialisation->exec(
    'CREATE TABLE journaux_activites (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        utilisateur_id INTEGER NULL,
        action TEXT NOT NULL,
        module TEXT NOT NULL,
        description TEXT NOT NULL,
        adresse_ip TEXT NOT NULL,
        navigateur TEXT NOT NULL
    )'
);
$connexionReinitialisation->exec(
    'CREATE TABLE jetons_reinitialisation (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        utilisateur_id INTEGER NOT NULL,
        jeton_hash TEXT NOT NULL,
        expire_le TEXT NOT NULL,
        utilise_le TEXT NULL,
        tentatives INTEGER NOT NULL DEFAULT 0,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
    )'
);
$connexionReinitialisation->exec(
    "INSERT INTO utilisateurs (id, email, prenom, statut, mot_de_passe)
     VALUES (1, 'client@example.test', 'Awa', 'actif', 'ancien-hash')"
);
$_ENV['APP_URL'] = 'https://pharmacie-verte.example';
$corpsCourrielReinitialisation = '';
$nombreCourrielsReinitialisation = 0;
$envoyerCourrielReinitialisation = static function (string $destinataire, string $sujet, string $corps) use (
    &$corpsCourrielReinitialisation,
    &$nombreCourrielsReinitialisation
): bool {
    $corpsCourrielReinitialisation = $corps;
    $nombreCourrielsReinitialisation++;
    return $destinataire === 'client@example.test' && str_contains($sujet, 'Réinitialisation');
};
$serviceReinitialisation = new ReinitialisationMotDePasseService(
    $connexionReinitialisation,
    $envoyerCourrielReinitialisation
);
verifier(
    $serviceReinitialisation->demander('CLIENT@example.test'),
    'Une demande valide doit envoyer un code de réinitialisation.'
);
$correspondanceCodeOtp = [];
preg_match('/code de vérification à 6 chiffres est : ([0-9]{6})/u', $corpsCourrielReinitialisation, $correspondanceCodeOtp);
$codeOtpReinitialisation = $correspondanceCodeOtp[1] ?? '';
$jetonStocke = $connexionReinitialisation->query(
    'SELECT jeton_hash FROM jetons_reinitialisation WHERE utilisateur_id = 1'
)->fetchColumn();
verifier(
    preg_match('/^[0-9]{6}$/D', $codeOtpReinitialisation) === 1
        && $jetonStocke === hash('sha256', 'reset-otp|1|' . $codeOtpReinitialisation)
        && $jetonStocke !== $codeOtpReinitialisation,
    'Le courriel doit contenir un code OTP de 6 chiffres dont seul le hash est conservé en base.'
);
verifier(
    !$serviceReinitialisation->demander('client@example.test') && $nombreCourrielsReinitialisation === 1,
    'Une nouvelle demande doit être limitée pendant la fenêtre anti-abus.'
);
$motDePasseAvantOtp = $connexionReinitialisation->query(
    'SELECT mot_de_passe FROM utilisateurs WHERE id = 1'
)->fetchColumn();
$utilisateurOtpVerifie = $serviceReinitialisation->verifierCode('client@example.test', $codeOtpReinitialisation);
$motDePasseApresOtp = $connexionReinitialisation->query(
    'SELECT mot_de_passe FROM utilisateurs WHERE id = 1'
)->fetchColumn();
verifier(
    $utilisateurOtpVerifie === 1
        && $motDePasseApresOtp === $motDePasseAvantOtp
        && $serviceReinitialisation->verifierCode('client@example.test', $codeOtpReinitialisation) === null,
    'Un code valide est consommé une seule fois sans modifier le mot de passe avant sa réinitialisation.'
);
$connexionReinitialisation->exec(
    "INSERT INTO jetons_reinitialisation (utilisateur_id, jeton_hash, expire_le)
     VALUES (1, 'autre-jeton-actif', '" . gmdate('Y-m-d H:i:s', time() + 600) . "')"
);
(new ChangementMotDePasseService($connexionReinitialisation))->reinitialiser(
    1,
    'NouveauDepuisOtp-Securise-84',
    'NouveauDepuisOtp-Securise-84'
);
$hashApresReinitialisation = $connexionReinitialisation->query(
    'SELECT mot_de_passe FROM utilisateurs WHERE id = 1'
)->fetchColumn();
$jetonsEncoreActifs = (int) $connexionReinitialisation->query(
    'SELECT COUNT(*) FROM jetons_reinitialisation WHERE utilisateur_id = 1 AND utilise_le IS NULL'
)->fetchColumn();
verifier(
    password_verify('NouveauDepuisOtp-Securise-84', $hashApresReinitialisation)
        && $hashApresReinitialisation !== 'NouveauDepuisOtp-Securise-84'
        && $jetonsEncoreActifs === 0,
    'La réinitialisation doit enregistrer un hash et invalider les autres codes OTP encore ouverts.'
);
$codeExpire = '321654';
$connexionReinitialisation->prepare(
    'INSERT INTO jetons_reinitialisation (utilisateur_id, jeton_hash, expire_le)
     VALUES (1, :jeton_hash, :expire_le)'
)->execute([
    'jeton_hash' => hash('sha256', 'reset-otp|1|' . $codeExpire),
    'expire_le' => gmdate('Y-m-d H:i:s', time() - 60),
]);
verifier(
    $serviceReinitialisation->verifierCode('client@example.test', $codeExpire) === null,
    'Un code OTP expiré doit être refusé.'
);
$codeOtpBloque = '468210';
$connexionReinitialisation->prepare(
    'INSERT INTO jetons_reinitialisation (utilisateur_id, jeton_hash, expire_le)
     VALUES (1, :jeton_hash, :expire_le)'
)->execute([
    'jeton_hash' => hash('sha256', 'reset-otp|1|' . $codeOtpBloque),
    'expire_le' => gmdate('Y-m-d H:i:s', time() + 600),
]);
$essaisOtp = [];
for ($numeroEssaiOtp = 0; $numeroEssaiOtp < 5; $numeroEssaiOtp++) {
    $essaisOtp[] = $serviceReinitialisation->verifierCode('client@example.test', '000000');
}
$tentativesOtpEnregistrees = (int) $connexionReinitialisation->query(
    'SELECT tentatives FROM jetons_reinitialisation WHERE jeton_hash = ' .
    $connexionReinitialisation->quote(hash('sha256', 'reset-otp|1|' . $codeOtpBloque))
)->fetchColumn();
verifier(
    !in_array(true, $essaisOtp, true)
        && $tentativesOtpEnregistrees === 5
        && $serviceReinitialisation->verifierCode('client@example.test', $codeOtpBloque) === null,
    'Le code OTP doit être bloqué après 5 essais incorrects.'
);
unset($_ENV['APP_URL']);

$nombreArticlesPanier = 1;
$articlesPanier = [[
    'produit_id' => 5,
    'reference' => 'PROD-TEST',
    'type_produit' => 'physique',
    'ligne_id' => 10,
    'chemin_image' => null,
    'texte_alternatif' => null,
    'nom' => 'Produit de test',
    'prix_unitaire' => 2500,
    'total_ligne' => 2500,
    'stock_disponible' => 2,
    'quantite' => 1,
]];
$articlesLivresPanier = [];
$sousTotal = 2500;
$sousTotalLivres = 0;
$_SESSION['message_client'] = 'Paiement disponible en mode simulation.';
ob_start();
require dirname(__DIR__) . '/views/commandes/public/panier.php';
$panierFerme = (string) ob_get_clean();
verifier(
    str_contains((string) file_get_contents(dirname(__DIR__) . '/views/commandes/public/panier.php'), '/commande/creer')
        && str_contains((string) file_get_contents(dirname(__DIR__) . '/views/commandes/public/panier.php'), 'paiementLivraisonDisponible'),
    'Le panier doit proposer la commande à la livraison pour les produits physiques et conserver la modification du panier.'
);
verifier(
    !EtatCheckout::estOuvert(),
    'Les parcours qui exigent un paiement en ligne restent fermés sans connecteur Wave configuré.'
);
verifier(
    array_keys(SimulationPaiementService::methodes()) === ['wave']
        && array_keys(SimulationPaiementLivreService::methodes()) === ['wave'],
    'Les écrans de simulation ne doivent pas présenter de moyens de paiement sans connecteur.'
);
$horlogeWaveTest = 2_000_000_000;
$secretWebhookWaveTest = 'secret-webhook-local-test';
$corpsWebhookWaveTest = '{"id":"EV_test","type":"checkout.session.completed","data":{"id":"cos-test123"}}';
$signatureWebhookWaveTest = hash_hmac('sha256', (string) $horlogeWaveTest . $corpsWebhookWaveTest, $secretWebhookWaveTest);
verifier(
    WavePaiementService::signatureValide(
        $corpsWebhookWaveTest,
        't=' . $horlogeWaveTest . ',v1=' . $signatureWebhookWaveTest,
        $secretWebhookWaveTest,
        $horlogeWaveTest
    )
        && !WavePaiementService::signatureValide(
            $corpsWebhookWaveTest,
            't=' . $horlogeWaveTest . ',v1=' . str_repeat('0', 64),
            $secretWebhookWaveTest,
            $horlogeWaveTest
        )
        && !WavePaiementService::signatureValide(
            $corpsWebhookWaveTest,
            't=' . ($horlogeWaveTest - 301) . ',v1=' . hash_hmac('sha256', (string) ($horlogeWaveTest - 301) . $corpsWebhookWaveTest, $secretWebhookWaveTest),
            $secretWebhookWaveTest,
            $horlogeWaveTest
        )
        && !WavePaiementService::signatureValide(
            $corpsWebhookWaveTest,
            't=' . ($horlogeWaveTest + 31) . ',v1=' . hash_hmac('sha256', (string) ($horlogeWaveTest + 31) . $corpsWebhookWaveTest, $secretWebhookWaveTest),
            $secretWebhookWaveTest,
            $horlogeWaveTest
        ),
    'Le webhook Wave doit valider la signature HMAC et refuser les horodatages hors fenêtre.'
);
$secretMfaTest = TotpService::secret();
$codeMfaTest = TotpService::code($secretMfaTest);
$codeMfaInvalideTest = $codeMfaTest === '000000' ? '000001' : '000000';
verifier(
    preg_match('/^[A-Z2-7]{32}$/', $secretMfaTest) === 1
        && TotpService::verifier($secretMfaTest, $codeMfaTest)
        && !TotpService::verifier($secretMfaTest, $codeMfaInvalideTest),
    'La MFA TOTP doit valider le code courant et refuser un code invalide.'
);
$uriProvisionnementMfaTest = TotpService::provisioningUri($secretMfaTest, 'admin@example.test');
$parametresProvisionnementMfaTest = [];
parse_str((string) parse_url($uriProvisionnementMfaTest, PHP_URL_QUERY), $parametresProvisionnementMfaTest);
$qrMfaTest = TotpService::qrCodeDataUri($secretMfaTest, 'admin@example.test');
verifier(
    str_starts_with($uriProvisionnementMfaTest, 'otpauth://totp/')
        && ($parametresProvisionnementMfaTest['secret'] ?? null) === $secretMfaTest
        && ($parametresProvisionnementMfaTest['issuer'] ?? null) === 'La Pharmacie Verte'
        && ($parametresProvisionnementMfaTest['digits'] ?? null) === '6'
        && str_starts_with($qrMfaTest, 'data:image/png;base64,'),
    'L’enrôlement MFA doit générer un QR TOTP encodant l’issuer, le compte et le secret.'
);
$sourceConnexionAdminTest = (string) file_get_contents(dirname(__DIR__) . '/controllers/ClientAuthController.php');
$sourceAccesAdminTest = (string) file_get_contents(dirname(__DIR__) . '/app/Helpers/AdminAccess.php');
verifier(
    str_contains($sourceConnexionAdminTest, 'if ($administrateur)')
        && str_contains($sourceConnexionAdminTest, 'mfa_enrolement_initial')
        && str_contains($sourceConnexionAdminTest, '/admin/mfa'),
    'Toute connexion administrateur doit passer par le défi MFA ou son enrôlement obligatoire.'
);
verifier(
    str_contains($sourceAccesAdminTest, "(\$_SESSION['type_connexion'] ?? '') !== 'administrateur'")
        && str_contains($sourceAccesAdminTest, 'exigerMfaActive')
        && str_contains($sourceAccesAdminTest, 'SELECT mfa_actif, mfa_secret'),
    'Une session client, une session MFA incomplète ou une ancienne session admin non enrôlée doit être refusée.'
);
$configurationWaveAvantTest = [
    'PAYMENT_MODE' => $_ENV['PAYMENT_MODE'] ?? null,
    'PAYMENT_PROVIDER' => $_ENV['PAYMENT_PROVIDER'] ?? null,
    'WAVE_API_KEY' => $_ENV['WAVE_API_KEY'] ?? null,
    'WAVE_WEBHOOK_SECRET' => $_ENV['WAVE_WEBHOOK_SECRET'] ?? null,
];
$_ENV['PAYMENT_MODE'] = 'wave';
$_ENV['PAYMENT_PROVIDER'] = 'wave';
$_ENV['WAVE_API_KEY'] = 'secret-local-test-only';
$_ENV['WAVE_WEBHOOK_SECRET'] = 'secret-webhook-local-test';
verifier(ModePaiementService::estWave(), 'Wave ne doit être considéré connecté qu’avec son API et son secret webhook.');
unset($_ENV['WAVE_WEBHOOK_SECRET']);
verifier(!ModePaiementService::estWave(), 'Wave doit rester fermé sans secret de webhook.');
foreach ($configurationWaveAvantTest as $nomConfiguration => $valeurConfiguration) {
    if ($valeurConfiguration === null) {
        unset($_ENV[$nomConfiguration]);
    } else {
        $_ENV[$nomConfiguration] = $valeurConfiguration;
    }
}
$configurationCheckoutAvantTest = [];
foreach (['PAYMENT_MODE', 'PAYMENT_PROVIDER', 'WAVE_API_KEY', 'WAVE_WEBHOOK_SECRET'] as $nomConfiguration) {
    $configurationCheckoutAvantTest[$nomConfiguration] = $_ENV[$nomConfiguration] ?? null;
    $_ENV[$nomConfiguration] = '';
}
verifier(
    ModePaiementService::methodePourCheckout(true) === 'paiement_livraison'
        && ModePaiementService::methodePourCheckout(false) === null,
    'Sans Wave, seuls les paniers contenant un produit physique peuvent être réglés à la livraison.'
);
$_ENV['PAYMENT_MODE'] = 'wave';
$_ENV['PAYMENT_PROVIDER'] = 'wave';
$_ENV['WAVE_API_KEY'] = 'secret-local-test-only';
$_ENV['WAVE_WEBHOOK_SECRET'] = 'secret-webhook-local-test';
verifier(
    ModePaiementService::methodePourCheckout(false) === 'wave',
    'Un panier numérique conserve le paiement Wave lorsque le connecteur est configuré.'
);
foreach ($configurationCheckoutAvantTest as $nomConfiguration => $valeurConfiguration) {
    if ($valeurConfiguration === null) {
        unset($_ENV[$nomConfiguration]);
    } else {
        $_ENV[$nomConfiguration] = $valeurConfiguration;
    }
}
$connexionSuiviCommandesTest = new PDO('sqlite::memory:');
$connexionSuiviCommandesTest->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$connexionSuiviCommandesTest->exec(
    "CREATE TABLE commandes (
        id INTEGER PRIMARY KEY, utilisateur_id INTEGER, numero_commande TEXT, montant_total NUMERIC,
        devise TEXT, statut TEXT, statut_paiement TEXT, methode_paiement TEXT, created_at TEXT
     );
     CREATE TABLE livraisons (
        id INTEGER PRIMARY KEY, commande_id INTEGER, statut TEXT, numero_suivi TEXT
     );
     CREATE TABLE retours_commandes (id INTEGER PRIMARY KEY, commande_id INTEGER, statut TEXT);
     CREATE TABLE commande_articles (
        id INTEGER PRIMARY KEY, commande_id INTEGER, produit_id INTEGER, nom_produit TEXT,
        quantite INTEGER, prix_unitaire NUMERIC, total_ligne NUMERIC
     );
     CREATE TABLE produit_images (
        id INTEGER PRIMARY KEY, produit_id INTEGER, chemin_image TEXT, texte_alternatif TEXT,
        est_principale INTEGER, ordre INTEGER
     );
     INSERT INTO commandes VALUES
        (1, 7, 'CMD-TEST-1', 9500, 'XOF', 'expediee', 'en_attente', 'paiement_livraison', '2026-12-28'),
        (2, 8, 'CMD-TEST-2', 4000, 'XOF', 'en_attente', 'en_attente', 'paiement_livraison', '2026-12-27');
     INSERT INTO livraisons VALUES (1, 1, 'expediee', 'SUIVI-TEST');
     INSERT INTO commande_articles VALUES (1, 1, 11, 'Baume naturel', 2, 4500, 9000);
     INSERT INTO produit_images VALUES (1, 11, '/assets/images/baume.jpg', 'Pot de baume', 1, 0);"
);
$commandesSuiviTest = (new \App\Modules\Auth\Models\ClientRepository($connexionSuiviCommandesTest))
    ->chargerCommandes(7);
verifier(
    count($commandesSuiviTest) === 1
        && $commandesSuiviTest[0]['statut_livraison'] === 'expediee'
        && $commandesSuiviTest[0]['numero_suivi'] === 'SUIVI-TEST'
        && $commandesSuiviTest[0]['articles'][0]['nom_produit'] === 'Baume naturel'
        && $commandesSuiviTest[0]['articles'][0]['chemin_image'] === '/assets/images/baume.jpg',
    'Le tableau de bord doit charger le suivi et les articles uniquement pour les commandes du client connecté.'
);
$connexionLivraisonTest = new PDO('sqlite::memory:');
$connexionLivraisonTest->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$connexionLivraisonTest->exec('CREATE TABLE zones_livraison (
    id INTEGER PRIMARY KEY, pays TEXT, ville TEXT, commune TEXT, quartier TEXT,
    frais_fixes NUMERIC, frais_par_kg NUMERIC, statut INTEGER
)');
$connexionLivraisonTest->exec("INSERT INTO zones_livraison
    (id, pays, ville, commune, frais_fixes, frais_par_kg, statut)
    VALUES (1, 'Côte d’Ivoire', 'Abidjan', 'Cocody', 2000, 500, 1)");
$calculLivraisonTest = new CalculLivraisonService($connexionLivraisonTest);
$livraisonCalculeeTest = $calculLivraisonTest->calculer([
    ['type_produit' => 'physique', 'poids' => 0.5, 'quantite' => 2],
], 1, 'Cote d\'Ivoire', 'Abidjan', 'Cocody');
verifier(
    $livraisonCalculeeTest['frais'] === 2500.0
        && $calculLivraisonTest->calculer([['type_produit' => 'numerique', 'quantite' => 1]], null)['frais'] === 0.0,
    'La livraison doit appliquer le tarif de zone aux articles physiques et exclure les articles numériques.'
);
$poidsManquantBloqueTest = false;
try {
    $calculLivraisonTest->calculer([
        ['type_produit' => 'physique', 'quantite' => 1],
    ], 1, 'Cote d\'Ivoire', 'Abidjan', 'Cocody');
} catch (ErreurApplication $exception) {
    $poidsManquantBloqueTest = $exception->getCode() === 409;
}
verifier($poidsManquantBloqueTest, 'Un tarif au kilogramme doit exiger le poids positif de chaque produit physique.');
$zoneIncoherenteTest = false;
try {
    $calculLivraisonTest->calculer(
        [['type_produit' => 'physique', 'poids' => 1, 'quantite' => 1]],
        1,
        'Côte d’Ivoire',
        'Yamoussoukro',
        'Cocody'
    );
} catch (ErreurApplication $exception) {
    $zoneIncoherenteTest = $exception->getCode() === 409;
}
verifier($zoneIncoherenteTest, 'Le serveur doit refuser une localité qui ne correspond pas à la zone sélectionnée.');
$zonePhysiqueManquanteTest = false;
try {
    $calculLivraisonTest->calculer([['type_produit' => 'physique', 'poids' => 1, 'quantite' => 1]], null);
} catch (ErreurApplication $exception) {
    $zonePhysiqueManquanteTest = $exception->getCode() === 409;
}
verifier($zonePhysiqueManquanteTest, 'Une commande physique doit être bloquée si aucune zone tarifée n’est sélectionnée.');
$sourceCheckoutPoidsTest = (string) file_get_contents(dirname(__DIR__) . '/app/Services/CheckoutService.php');
$vueProduitPoidsTest = (string) file_get_contents(dirname(__DIR__) . '/views/boutique/admin/produits.php');
verifier(
    str_contains($sourceCheckoutPoidsTest, 'p.poids_kg AS poids')
        && str_contains($vueProduitPoidsTest, 'name="poids_kg"'),
    'Le calcul de livraison doit lire le poids enregistré par le formulaire produit.'
);
$routesAdminLivraisonTest = (string) file_get_contents(dirname(__DIR__) . '/routes/admin.php');
$controleurLivraisonTest = (string) file_get_contents(dirname(__DIR__) . '/controllers/LivraisonAdminController.php');
$vueLivraisonAdminTest = (string) file_get_contents(dirname(__DIR__) . '/views/livraison/admin/zones-livraison.php');
$migrationLivraisonTest = (string) file_get_contents(dirname(__DIR__) . '/database/migrations/023_gestion_zones_livraison.sql');
verifier(
    str_contains($routesAdminLivraisonTest, 'GET /admin/livraisons/zones')
        && str_contains($routesAdminLivraisonTest, 'POST /admin/livraisons/zones/enregistrer')
        && str_contains($controleurLivraisonTest, 'AdminAccess::exiger($connexion, [\'livraisons.gerer\'])')
        && str_contains($controleurLivraisonTest, 'JetonCsrf::estValide')
        && str_contains($vueLivraisonAdminTest, 'name="frais_fixes"')
        && str_contains($vueLivraisonAdminTest, 'name="frais_par_kg"')
        && str_contains($controleurLivraisonTest, "'frais_par_kg' => \$fraisParKg")
        && str_contains($migrationLivraisonTest, "('livraisons.gerer'"),
    'Les zones doivent avoir une administration protégée avec tarifs fixes et poids, et une permission dédiée.'
);
$routesClientRetourTest = (string) file_get_contents(dirname(__DIR__) . '/routes/client.php');
$routesAdminRetourTest = (string) file_get_contents(dirname(__DIR__) . '/routes/admin.php');
$controleurClientRetourTest = (string) file_get_contents(dirname(__DIR__) . '/controllers/RetourCommandeController.php');
$controleurAdminRetourTest = (string) file_get_contents(dirname(__DIR__) . '/controllers/RetourAdminController.php');
$migrationRetourTest = (string) file_get_contents(dirname(__DIR__) . '/database/migrations/024_parcours_retours_clients.sql');
verifier(
    str_contains($routesClientRetourTest, 'POST /client/commande/retour')
        && str_contains($routesAdminRetourTest, 'GET /admin/retours')
        && str_contains($routesAdminRetourTest, 'POST /admin/retours/traiter')
        && str_contains($controleurClientRetourTest, 'utilisateur_id = :utilisateur')
        && str_contains($controleurClientRetourTest, 'JetonCsrf::estValide')
        && str_contains($controleurAdminRetourTest, 'AdminAccess::exiger($connexion, [\'commandes.gerer\'])')
        && str_contains($controleurAdminRetourTest, 'date_reception = CASE')
        && str_contains($migrationRetourTest, 'decision_motif'),
    'Le parcours de retour doit contrôler la propriété client, le CSRF, les permissions et ses transitions administratives.'
);
$controleurRemboursementTest = (string) file_get_contents(dirname(__DIR__) . '/controllers/BoutiqueAdminController.php');
verifier(
    str_contains($controleurRemboursementTest, "VALUES (:paiement_id, :commande_id, :reference, :montant, :motif, 'en_attente', :utilisateur)")
        && str_contains($controleurRemboursementTest, 'commande_remboursement_en_attente')
        && str_contains($controleurRemboursementTest, "SET statut_paiement = 'partiel'")
        && str_contains($controleurRemboursementTest, 'Le cumul des remboursements dépasserait le total payé.'),
    'Un remboursement externe doit rester en attente de confirmation et le cumul ne doit pas dépasser le total payé.'
);
verifier(
    str_contains((string) file_get_contents(dirname(__DIR__) . '/views/academie/public/formation.php'), 'S’inscrire')
        && str_contains((string) file_get_contents(dirname(__DIR__) . '/views/evenements/public/evenement.php'), 'S’inscrire')
        && str_contains((string) file_get_contents(dirname(__DIR__) . '/views/abonnements/public/abonnements.php'), 'Souscrire'),
    'Les formations, événements et abonnements doivent proposer le parcours de checkout configuré.'
);
$sourceInscriptionFormation = (string) file_get_contents(dirname(__DIR__) . '/app/Services/InscriptionFormationService.php');
$sourceInscriptionFormationNormalisee = preg_replace('/\s+/', ' ', $sourceInscriptionFormation) ?? $sourceInscriptionFormation;
verifier(
    str_contains($sourceInscriptionFormationNormalisee, ':sous_total, 0, 0, :montant_total')
        && str_contains($sourceInscriptionFormationNormalisee, "'sous_total' => " . '$prix')
        && str_contains($sourceInscriptionFormationNormalisee, "'montant_total' => " . '$prix')
        && str_contains($sourceInscriptionFormationNormalisee, ':prix_unitaire, 0, :total_ligne')
        && str_contains($sourceInscriptionFormationNormalisee, "'prix_unitaire' => " . '$prix')
        && str_contains($sourceInscriptionFormationNormalisee, "'total_ligne' => " . '$prix'),
    'La commande de formation doit employer un nom de paramètre distinct pour chaque occurrence sous PDO MySQL.'
);

$connexionEmails = new PDO('sqlite::memory:');
$connexionEmails->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$connexionEmails->exec('CREATE TABLE email_automations (event_key TEXT PRIMARY KEY, actif INTEGER NOT NULL, delai_minutes INTEGER NOT NULL DEFAULT 0)');
$connexionEmails->exec('CREATE TABLE email_preferences (
    utilisateur_id INTEGER NULL, email TEXT NOT NULL, categorie TEXT NOT NULL, actif INTEGER NOT NULL,
    source TEXT NULL, version_consentement TEXT NULL, PRIMARY KEY (email, categorie)
)');
$connexionEmails->exec('CREATE TABLE newsletter (email TEXT PRIMARY KEY, nom TEXT NULL, statut TEXT NOT NULL)');
$connexionEmails->exec('CREATE TABLE utilisateurs (
    id INTEGER PRIMARY KEY, email TEXT NOT NULL, prenom TEXT NOT NULL, statut TEXT NOT NULL
)');
$connexionEmails->exec('CREATE TABLE email_consentements (
    id INTEGER PRIMARY KEY AUTOINCREMENT, utilisateur_id INTEGER NULL, email TEXT NOT NULL,
    categorie TEXT NOT NULL, accepte INTEGER NOT NULL, source TEXT NOT NULL, version_document TEXT NULL
)');
$connexionEmails->exec('CREATE TABLE email_queue (
    id INTEGER PRIMARY KEY AUTOINCREMENT, utilisateur_id INTEGER NULL, campagne_id INTEGER NULL,
    destinataire TEXT NOT NULL, categorie TEXT NOT NULL, template_key TEXT NOT NULL,
    sujet_personnalise TEXT NULL, donnees TEXT NOT NULL, cle_idempotence TEXT NOT NULL UNIQUE,
    statut TEXT NOT NULL, tentatives INTEGER NOT NULL DEFAULT 0, tentatives_max INTEGER NOT NULL DEFAULT 3,
    disponible_le TEXT NOT NULL, verrouille_le TEXT NULL, jeton_verrou TEXT NULL,
    message_id_smtp TEXT NULL, envoye_le TEXT NULL, derniere_erreur TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
)');
$connexionEmails->exec('CREATE TABLE email_logs (
    id INTEGER PRIMARY KEY AUTOINCREMENT, queue_id INTEGER NULL, destinataire TEXT NOT NULL,
    sujet TEXT NOT NULL, categorie TEXT NOT NULL, template_key TEXT NOT NULL,
    tentative INTEGER NOT NULL, statut TEXT NOT NULL, code_erreur TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
)');
$connexionEmails->exec('CREATE TABLE email_templates (
    template_key TEXT PRIMARY KEY, sujet TEXT NOT NULL, contenu_texte TEXT NOT NULL,
    actif INTEGER NOT NULL DEFAULT 1
)');
$connexionEmails->exec("INSERT INTO email_automations (event_key, actif, delai_minutes) VALUES
    ('bienvenue', 1, 0), ('nouveau_produit', 1, 0), ('profil_modifie', 0, 60)");
$connexionDestinatairesDirects = new PDO('sqlite::memory:');
$connexionDestinatairesDirects->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$connexionDestinatairesDirects->exec('CREATE TABLE utilisateurs (
    id INTEGER PRIMARY KEY, prenom TEXT NOT NULL, nom TEXT NOT NULL, email TEXT NOT NULL,
    statut TEXT NOT NULL, email_verifie_le TEXT NULL
)');
$connexionDestinatairesDirects->exec('CREATE TABLE email_preferences (
    utilisateur_id INTEGER NULL, email TEXT NOT NULL, categorie TEXT NOT NULL, actif INTEGER NOT NULL
)');
$connexionDestinatairesDirects->exec('CREATE TABLE newsletter (
    id INTEGER PRIMARY KEY, nom TEXT NULL, email TEXT NOT NULL, statut TEXT NOT NULL
)');
$connexionDestinatairesDirects->exec("INSERT INTO utilisateurs VALUES
    (1, 'Awa', 'Kone', 'awa@example.test', 'actif', '2026-01-01'),
    (2, 'Binta', 'Traore', 'binta@example.test', 'actif', '2026-01-01'),
    (3, 'Djeneba', 'Diallo', 'djeneba@example.test', 'actif', '2026-01-01'),
    (4, 'Non', 'Verifie', 'unverified@example.test', 'actif', NULL)");
$clientSupplementaire = $connexionDestinatairesDirects->prepare(
    "INSERT INTO utilisateurs VALUES (:id, 'Client', 'Test', :email, 'actif', '2026-01-01')"
);
for ($idClient = 100; $idClient < 601; $idClient++) {
    $clientSupplementaire->execute([
        'id' => $idClient,
        'email' => 'client' . $idClient . '@example.test',
    ]);
}
$connexionDestinatairesDirects->exec("INSERT INTO email_preferences VALUES
    (1, 'awa@example.test', 'newsletter', 1),
    (3, 'djeneba@example.test', 'newsletter', 0)");
$connexionDestinatairesDirects->exec("INSERT INTO newsletter VALUES
    (1, 'Awa Kone', 'awa@example.test', 'actif'),
    (2, 'Abonne', 'subscriber@example.test', 'actif'),
    (3, 'Djeneba Diallo', 'djeneba@example.test', 'actif')");
$methodeDestinatairesDirects = new ReflectionMethod(
    \App\Modules\Emails\Controllers\EmailAdminController::class,
    'listerDestinatairesDirects'
);
$destinatairesDirectsTest = $methodeDestinatairesDirects->invoke(
    (new ReflectionClass(\App\Modules\Emails\Controllers\EmailAdminController::class))->newInstanceWithoutConstructor(),
    $connexionDestinatairesDirects
);
$destinatairesParEmail = [];
foreach ($destinatairesDirectsTest as $destinataireDirect) {
    $destinatairesParEmail[$destinataireDirect['email']] = $destinataireDirect;
}
verifier(
    count($destinatairesDirectsTest) === 505
        && isset($destinatairesParEmail['awa@example.test'], $destinatairesParEmail['binta@example.test'], $destinatairesParEmail['djeneba@example.test'], $destinatairesParEmail['subscriber@example.test'])
        && !isset($destinatairesParEmail['unverified@example.test'])
        && $destinatairesParEmail['awa@example.test']['categories'] === ['newsletter']
        && $destinatairesParEmail['binta@example.test']['categories'] === []
        && $destinatairesParEmail['djeneba@example.test']['categories'] === [],
    'La liste directe doit inclure tous les comptes actifs vérifiés sans supprimer la protection par consentement ni les abonnés newsletter.'
);
$dateProgrammeTest = gmdate('Y-m-d H:i:s', time() + 3600);
$dateChampTest = gmdate('Y-m-d\TH:i', time() + 3600);
verifier(
    \App\Services\EmailDatePlanificationService::normaliser($dateChampTest) === str_replace('T', ' ', $dateChampTest) . ':00',
    'La date de programmation doit être interprétée en UTC et normalisée en DATETIME.'
);
try {
    \App\Services\EmailDatePlanificationService::normaliser(gmdate('Y-m-d\TH:i', time() - 3600));
    verifier(false, 'Une nouvelle programmation marketing ne doit pas accepter une date passée.');
} catch (RuntimeException) {
    verifier(true, 'Une nouvelle programmation marketing refuse une date passée.');
}
$fileEmails = new EmailQueueService($connexionEmails);
$cleEmailIdempotence = str_repeat('c', 64);
$emailEnFileUn = $fileEmails->mettreEnFile(
    'awa@example.test', 'bienvenue', ['prenom' => 'Awa'], 'transactionnel', 7, $cleEmailIdempotence
);
$emailEnFileDeux = $fileEmails->mettreEnFile(
    'awa@example.test', 'bienvenue', ['prenom' => 'Awa'], 'transactionnel', 7, $cleEmailIdempotence
);
verifier(
    $emailEnFileUn === $emailEnFileDeux
        && (int) $connexionEmails->query('SELECT COUNT(*) FROM email_queue')->fetchColumn() === 1
        && (int) $connexionEmails->query("SELECT COUNT(*) FROM email_logs WHERE statut = 'queued'")->fetchColumn() === 1,
    'La file d’e-mails doit appliquer l’idempotence et journaliser une seule mise en file.'
);
$notificationProfilId = $fileEmails->mettreEnFile(
    'awa@example.test',
    'profil_modifie',
    ['prenom' => 'Awa', 'lien_compte' => 'https://pharmacie.example.test/client'],
    'transactionnel',
    7
);
$notificationProfil = $connexionEmails->prepare('SELECT disponible_le FROM email_queue WHERE id = :id');
$notificationProfil->execute(['id' => $notificationProfilId]);
verifier(
    $notificationProfilId !== null
        && (string) $notificationProfil->fetchColumn() <= gmdate('Y-m-d H:i:s')
        && (int) $connexionEmails->query("SELECT actif FROM email_automations WHERE event_key = 'profil_modifie'")->fetchColumn() === 0,
    'Une notification transactionnelle de sécurité reste immédiate même si son automation est désactivée ou retardée.'
);
verifier(
    $fileEmails->mettreEnFile('awa@example.test', 'nouveau_produit', ['produit' => 'Test'], 'produits', 7) === null,
    'Un e-mail commercial ne doit pas être mis en file sans préférence active.'
);
$connexionEmails->exec("INSERT INTO email_preferences (email, categorie, actif) VALUES ('awa@example.test', 'produits', 1)");
verifier(
    $fileEmails->mettreEnFile('awa@example.test', 'nouveau_produit', ['produit' => 'Test'], 'produits', 7) !== null,
    'Un e-mail commercial doit être mis en file après consentement à sa catégorie.'
);
$connexionEmails->exec("INSERT INTO newsletter (email, nom, statut) VALUES
    ('abonne@example.test', 'Awa', 'actif'),
    ('desinscrit@example.test', 'Binta', 'desinscrit'),
    ('refuse@example.test', 'Djeneba', 'actif')");
$connexionEmails->exec("INSERT INTO email_preferences (email, categorie, actif) VALUES ('refuse@example.test', 'newsletter', 0)");
$connexionEmails->exec("INSERT INTO email_preferences (email, categorie, actif) VALUES ('desinscrit@example.test', 'newsletter', 1)");
$serviceCampagneEmail = new \App\Services\EmailCampaignService($connexionEmails);
$nombreNotificationsProduit = $serviceCampagneEmail->notifierPublication(
    'nouveau_produit',
    'newsletter',
    ['produit' => 'Savon naturel'],
    'produit:42'
);
$serviceCampagneEmail->notifierPublication(
    'nouveau_produit',
    'newsletter',
    ['produit' => 'Savon naturel'],
    'produit:42'
);
$serviceCampagneEmail->notifierPublication(
    'nouveau_produit',
    'newsletter',
    ['produit' => 'Produit programmé'],
    'produit:43',
    $dateProgrammeTest
);
$cleAbonneProduit42 = hash(
    'sha256',
    'publication:produit:42:nouveau_produit:abonne@example.test'
);
$cleProduitProgramme = hash(
    'sha256',
    'publication:produit:43:nouveau_produit:abonne@example.test'
);
$destinataireNouveauProduit = $connexionEmails->prepare(
    "SELECT destinataire FROM email_queue WHERE template_key = 'nouveau_produit' AND categorie = 'newsletter' AND cle_idempotence = :cle"
);
$destinataireNouveauProduit->execute(['cle' => $cleAbonneProduit42]);
$destinatairesNouveauProduit = $destinataireNouveauProduit->fetchAll(PDO::FETCH_COLUMN);
$dateProduitProgramme = $connexionEmails->prepare(
    'SELECT disponible_le FROM email_queue WHERE cle_idempotence = :cle'
);
$dateProduitProgramme->execute(['cle' => $cleProduitProgramme]);
verifier(
    $dateProduitProgramme->fetchColumn() === $dateProgrammeTest,
    'Une annonce marketing doit rester dans la file jusqu’à sa date/heure programmée.'
);
$nouvelleDateProgramme = gmdate('Y-m-d H:i:s', time() + 7200);
$serviceCampagneEmail->reprogrammerPublication(
    'nouveau_produit',
    'newsletter',
    'produit:43',
    $nouvelleDateProgramme
);
$dateProduitProgramme->execute(['cle' => $cleProduitProgramme]);
verifier(
    $dateProduitProgramme->fetchColumn() === $nouvelleDateProgramme,
    'Une annonce encore en attente doit pouvoir être reprogrammée sans créer de doublon.'
);
verifier(
    $nombreNotificationsProduit === 1
        && $destinatairesNouveauProduit === ['abonne@example.test'],
    'La notification doit cibler une seule fois les abonnés actifs et respecter les désabonnements et préférences.'
);
verifier(
    $fileEmails->mettreEnFile(
        'desinscrit@example.test',
        'nouveau_produit',
        ['produit' => 'Savon naturel'],
        'newsletter'
    ) === null
        && !$fileEmails->autorisationCommerciale('desinscrit@example.test', 'newsletter'),
    'Un désabonnement doit bloquer la mise en file et l’envoi même si une ancienne préférence est active.'
);
$connexionEmails->exec('CREATE TABLE produits (
    id INTEGER PRIMARY KEY, nom TEXT NOT NULL, slug TEXT NOT NULL, description TEXT NOT NULL,
    prix_vente NUMERIC NOT NULL, prix_promotionnel NUMERIC NULL, type_produit TEXT NOT NULL, statut TEXT NOT NULL,
    notification_programmee_le TEXT NULL
)');
$connexionEmails->exec('CREATE TABLE produit_images (
    id INTEGER PRIMARY KEY, produit_id INTEGER NOT NULL, chemin_image TEXT NOT NULL,
    est_principale INTEGER NOT NULL, ordre INTEGER NOT NULL DEFAULT 0
)');
$connexionEmails->exec('CREATE TABLE lots_produits (
    id INTEGER PRIMARY KEY, produit_id INTEGER NOT NULL, quantite_restante INTEGER NOT NULL,
    statut TEXT NOT NULL, date_peremption TEXT NULL
)');
$connexionEmails->exec("INSERT INTO produits VALUES
    (51, 'Brouillon', 'brouillon', 'Description', 1000, NULL, 'numerique', 'brouillon', NULL),
    (52, 'Sans stock', 'sans-stock', 'Description', 1000, NULL, 'physique', 'publie', NULL),
    (53, 'Savon nouveau', 'savon-nouveau', 'Description savon', 2000, 1500, 'physique', 'publie', '2030-05-01 09:00:00'),
    (54, 'Guide numérique', 'guide-numerique', 'Description guide', 1000, NULL, 'numerique', 'publie', NULL)");
$connexionEmails->exec("INSERT INTO produit_images VALUES (1, 53, '/uploads/produits/savon.jpg', 1, 0)");
$connexionEmails->exec("INSERT INTO lots_produits VALUES (1, 53, 5, 'disponible', NULL)");
$appUrlNotificationAvant = $_ENV['APP_URL'] ?? null;
$_ENV['APP_URL'] = 'https://pharmacie.example.test/essai';
$notificationProduit = new \App\Services\NotificationNouveauProduitService($connexionEmails);
verifier(
    $notificationProduit->notifierSiDisponible(51) === 0
        && $notificationProduit->notifierSiDisponible(52) === 0,
    'Un produit brouillon ou physique sans stock ne doit pas notifier la newsletter.'
);
$notificationProduit->notifierSiDisponible(53);
$notificationProduit->notifierSiDisponible(53);
$cleNotificationProduit = hash(
    'sha256',
    'publication:produit:53:nouveau_produit:abonne@example.test'
);
verifier(
    (int) $connexionEmails->query(
        "SELECT COUNT(*) FROM email_queue WHERE cle_idempotence = '$cleNotificationProduit'"
    )->fetchColumn() === 1,
    'La notification d’un produit disponible doit être mise en file une seule fois malgré un nouvel appel.'
);
$dateNotificationProduit = $connexionEmails->prepare(
    'SELECT disponible_le FROM email_queue WHERE cle_idempotence = :cle'
);
$dateNotificationProduit->execute(['cle' => $cleNotificationProduit]);
verifier(
    $dateNotificationProduit->fetchColumn() === '2030-05-01 09:00:00',
    'La notification produit doit reprendre la date/heure choisie dans le formulaire d’administration.'
);
verifier(
    $notificationProduit->notifierSiDisponible(54) === 1,
    'Un produit numérique publié est disponible sans stock physique.'
);
$_ENV['APP_URL'] = $appUrlNotificationAvant;
$appUrlAvantApercuEmail = $_ENV['APP_URL'] ?? null;
$_ENV['APP_URL'] = 'https://pharmacie.example.test/essai';
$apercuNouveauProduit = (new EmailTemplateService($connexionEmails))->rendre(
    'nouveau_produit',
    [
        'prenom' => 'Awa',
        'produit' => 'Savon & plante',
        'description' => 'Une formule naturelle.',
        'image_produit' => '/uploads/produits/test.jpg',
        'prix_actuel' => '1 500 FCFA',
        'ligne_promotion' => 'Prix promotionnel : 1 500 FCFA.',
        'lien_produit' => 'https://pharmacie.example.test/essai/produit/savon',
        'lien_boutique' => 'https://pharmacie.example.test/essai/boutique',
        'lien_desabonnement' => 'https://pharmacie.example.test/essai/desabonnement?jeton=test',
    ]
);
$_ENV['APP_URL'] = $appUrlAvantApercuEmail;
verifier(
    str_contains($apercuNouveauProduit['html'], 'src="cid:logo-pharmacie-verte"')
        && str_contains($apercuNouveauProduit['html'], 'src="cid:nouveau-produit-image"')
        && str_contains($apercuNouveauProduit['html'], 'DÉCOUVRIR LE PRODUIT')
        && str_contains($apercuNouveauProduit['html'], 'Visiter la boutique')
        && str_contains($apercuNouveauProduit['html'], 'Me désabonner de cette catégorie'),
    'Le modèle de notification produit doit afficher le logo, la photo, les liens produit/boutique et le désabonnement.'
);
$apercuProfilModifie = (new EmailTemplateService($connexionEmails))->rendre(
    'profil_modifie',
    ['prenom' => 'Awa', 'lien_compte' => 'https://pharmacie.example.test/client']
);
verifier(
    str_contains($apercuProfilModifie['subject'], 'profil')
        && str_contains($apercuProfilModifie['html'], 'https://pharmacie.example.test/client')
        && str_contains($apercuProfilModifie['text'], 'n’êtes pas à l’origine'),
    'La notification de modification du profil doit rendre son sujet, son lien de compte et son conseil de sécurité.'
);
$connexionReinscription = new PDO('sqlite::memory:');
$connexionReinscription->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$connexionReinscription->exec('CREATE TABLE newsletter (
    email TEXT PRIMARY KEY, statut TEXT NOT NULL, date_inscription TEXT NOT NULL, date_desinscription TEXT NULL
)');
$connexionReinscription->exec('CREATE TABLE email_preferences (
    utilisateur_id INTEGER NULL, email TEXT NOT NULL, categorie TEXT NOT NULL, actif INTEGER NOT NULL,
    source TEXT NOT NULL, version_consentement TEXT NULL, updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (email, categorie)
)');
$connexionReinscription->exec('CREATE TABLE email_consentements (
    id INTEGER PRIMARY KEY AUTOINCREMENT, utilisateur_id INTEGER NULL, email TEXT NOT NULL,
    categorie TEXT NOT NULL, accepte INTEGER NOT NULL, source TEXT NOT NULL, version_document TEXT NULL
)');
$connexionReinscription->exec("INSERT INTO newsletter VALUES ('awa@example.test', 'desinscrit', '2026-01-01', '2026-02-01')");
$connexionReinscription->exec("INSERT INTO email_preferences
    (email, categorie, actif, source) VALUES ('awa@example.test', 'newsletter', 0, 'lien_desabonnement')");
(new \App\Modules\Contenus\Models\NewsletterRepository($connexionReinscription))->inscrire('AWA@example.test');
verifier(
    $connexionReinscription->query("SELECT statut FROM newsletter WHERE email = 'awa@example.test'")->fetchColumn() === 'actif'
        && (int) $connexionReinscription->query("SELECT actif FROM email_preferences WHERE email = 'awa@example.test'")->fetchColumn() === 1
        && (int) $connexionReinscription->query("SELECT accepte FROM email_consentements WHERE email = 'awa@example.test'")->fetchColumn() === 1,
    'Une réinscription explicite à la newsletter doit réactiver son consentement aux e-mails.'
);
$apercuEmail = (new EmailTemplateService($connexionEmails))->rendre(
    'verification_confirmee',
    ['prenom' => '<script>alert(1)</script>', 'lien_compte' => 'https://example.test/client']
);
verifier(
    str_contains($apercuEmail['html'], '&lt;script&gt;alert(1)&lt;/script&gt;')
        && !str_contains($apercuEmail['html'], '<script>alert(1)</script>')
        && str_contains($apercuEmail['html'], 'https://example.test/client'),
    'Les variables du modèle HTML doivent être échappées et les liens valides rendus comme liens.'
);

$routesCommandeLivre = require dirname(__DIR__) . '/routes/web.php';
foreach ([
    'GET /commande-livre',
    'POST /commande-livre/identification',
    'GET /commande-livre/livraison',
    'POST /commande-livre/livraison',
    'GET /commande-livre/confirmation',
    'POST /commande-livre/creer',
    'GET /paiement-livre/{numero}',
    'POST /paiement-livre/{numero}/simuler',
    'GET /commande-invite/{jeton}/livre/{livreId}',
] as $routeCommandeLivre) {
    verifier(isset($routesCommandeLivre[$routeCommandeLivre]), 'La route de commande de livres doit exister : ' . $routeCommandeLivre);
}

$parametres = [];
$logo = '';
$telephone = '';
$telephoneLien = '';
$emailContact = '';
$lienWhatsApp = '';
$nombreArticlesPanier = 0;
$termeRecherche = '';
$pageCourante = 'bibliotheque';
$donnees = ['banniere' => null];
$jetonCsrf = 'jeton-test';
$etape = 3;
$titre = 'Livraison ou accès numérique';
$formatsCommande = ['12' => 'physique'];
$articlesLivres = [[
    'livre_id' => 12,
    'type_livre' => 'mixte',
    'a_fichier_numerique' => 1,
    'titre' => 'Livre de test',
    'auteur' => 'Autrice de test',
    'quantite' => 1,
    'total_ligne' => 2500,
    'prix' => 2500,
    'couverture' => null,
]];
$livraisonCommande = [];
$fraisLivraisonConfigure = 500;
$_SESSION = ['_jeton_csrf' => 'jeton-test'];
ob_start();
require dirname(__DIR__) . '/views/bibliotheque/public/commande-livre.php';
$vueLivraisonLivre = (string) ob_get_clean();
verifier(
    str_contains($vueLivraisonLivre, 'formats[12]')
        && str_contains($vueLivraisonLivre, 'data-book-format')
        && str_contains($vueLivraisonLivre, 'data-book-shipping-fields')
        && str_contains($vueLivraisonLivre, '/commande-livre/livraison'),
    'La commande doit afficher le choix numérique/physique et le formulaire de livraison.'
);

$commande = [
    'simulation' => null,
    'statut_paiement' => 'en_attente',
    'numero_commande' => 'LIV-TEST-123',
    'articles' => [[
        'format_livre' => 'physique',
        'nom_produit' => 'Livre de test',
        'quantite' => 1,
        'prix_unitaire' => 2500,
        'total_ligne' => 2500,
        'livre_id' => 12,
        'slug' => 'livre-test',
    ]],
    'devise' => 'XOF',
    'sous_total' => 2500,
    'montant_reduction' => 0,
    'frais_livraison' => 500,
    'montant_total' => 3000,
    'nom_client' => 'Awa Test',
    'email_client' => 'awa@example.test',
    'mode_livraison' => 'standard',
    'adresse_livraison' => 'Adresse test',
    'quartier_livraison' => 'Quartier test',
    'commune_livraison' => 'Commune test',
    'ville_livraison' => 'Ville test',
    'statut' => 'en_attente',
];
$methodesPaiement = \App\Services\SimulationPaiementLivreService::methodes();
$simulationActive = true;
$waveActive = false;
$simulationPossible = true;
$utilisateurConnecte = false;
$jetonInvite = null;
$cleSimulation = str_repeat('a', 64);
ob_start();
require dirname(__DIR__) . '/views/bibliotheque/public/paiement-livre-simulation.php';
$vuePaiementLivre = (string) ob_get_clean();
verifier(
    str_contains($vuePaiementLivre, 'Payer ')
        && str_contains($vuePaiementLivre, 'Wave')
        && str_contains($vuePaiementLivre, 'Simulation locale')
        && !str_contains($vuePaiementLivre, 'name="scenario"')
        && !str_contains($vuePaiementLivre, 'name="numero_carte"'),
    'Le paiement local doit suivre un parcours simplifié, rester clairement identifié comme test et ne pas recueillir de données de carte.'
);
$sourceRevenuAdminTest = (string) file_get_contents(dirname(__DIR__) . '/models/AdministrationTableauDeBordRepository.php');
$vueTableauDeBordAdminTest = (string) file_get_contents(dirname(__DIR__) . '/views/administration/admin/tableau-de-bord-general.php');
verifier(
    str_contains($sourceRevenuAdminTest, "mode = 'simulation' AND statut = 'simulated_success'")
        && str_contains($sourceRevenuAdminTest, "'revenu_simule_periode'")
        && str_contains($vueTableauDeBordAdminTest, 'exclues du chiffre d’affaires confirmé')
        && str_contains($vueTableauDeBordAdminTest, 'Chiffre d’affaires confirmé'),
    'Le revenu des paiements de test doit apparaître séparément du chiffre d’affaires confirmé.'
);

$connexionAccesSimule = new PDO('sqlite::memory:');
$connexionAccesSimule->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$connexionAccesSimule->exec('CREATE TABLE utilisateurs (id INTEGER PRIMARY KEY, statut TEXT NOT NULL)');
$connexionAccesSimule->exec('CREATE TABLE livres (
    id INTEGER PRIMARY KEY, titre TEXT NOT NULL, slug TEXT NOT NULL, auteur TEXT NOT NULL,
    couverture TEXT NULL, type_livre TEXT NOT NULL, fichier_numerique TEXT NULL, statut TEXT NOT NULL
)');
$connexionAccesSimule->exec('CREATE TABLE commandes (
    id INTEGER PRIMARY KEY, utilisateur_id INTEGER NOT NULL, statut_paiement TEXT NOT NULL
)');
$connexionAccesSimule->exec('CREATE TABLE droits_acces_livres (
    id INTEGER PRIMARY KEY, utilisateur_id INTEGER NOT NULL, livre_id INTEGER NOT NULL,
    commande_id INTEGER NULL, statut TEXT NOT NULL, date_debut TEXT NOT NULL, date_fin TEXT NULL
)');
$connexionAccesSimule->exec('CREATE TABLE simulations_paiement (
    id INTEGER PRIMARY KEY, commande_id INTEGER NOT NULL, statut TEXT NOT NULL
)');
$connexionAccesSimule->exec("INSERT INTO utilisateurs VALUES (1, 'actif')");
$connexionAccesSimule->exec("INSERT INTO livres VALUES (12, 'Livre test', 'livre-test', 'Autrice', NULL, 'numerique', 'livre.pdf', 'publie')");
$connexionAccesSimule->exec("INSERT INTO commandes VALUES (20, 1, 'simule')");
$connexionAccesSimule->exec(
    "INSERT INTO droits_acces_livres VALUES (1, 1, 12, 20, 'actif', datetime('now', '-1 hour'), NULL)"
);
$connexionAccesSimule->exec("INSERT INTO simulations_paiement VALUES (1, 20, 'simulated_success')");
$repositoryAccesSimule = new \App\Modules\Bibliotheque\Models\BibliothequeRepository($connexionAccesSimule);
verifier(
    $repositoryAccesSimule->aDroitActif(1, 12) && count($repositoryAccesSimule->livresAccessibles(1)) === 1,
    'Une simulation réussie doit accorder l’accès numérique à un livre.'
);
$connexionAccesSimule->exec("UPDATE simulations_paiement SET statut = 'simulated_failed'");
verifier(
    !$repositoryAccesSimule->aDroitActif(1, 12) && $repositoryAccesSimule->livresAccessibles(1) === [],
    'Une simulation échouée ne doit pas accorder l’accès numérique.'
);

$modePaiementAvantTest = $_ENV['PAYMENT_MODE'] ?? null;
$_ENV['PAYMENT_MODE'] = 'simulation';
$connexionCommandeLivre = new PDO('sqlite::memory:');
$connexionCommandeLivre->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$connexionCommandeLivre->exec('CREATE TABLE parametres (cle TEXT, valeur TEXT, groupe TEXT)');
$connexionCommandeLivre->exec("INSERT INTO parametres VALUES ('site.frais_livraison_livres', '500', 'site')");
$connexionCommandeLivre->exec('CREATE TABLE utilisateurs (
    id INTEGER PRIMARY KEY, nom TEXT NOT NULL, prenom TEXT NOT NULL,
    email TEXT NOT NULL, telephone TEXT NULL, statut TEXT NOT NULL
)');
$connexionCommandeLivre->exec('CREATE TABLE livres (
    id INTEGER PRIMARY KEY, titre TEXT NOT NULL, slug TEXT NOT NULL, auteur TEXT NOT NULL,
    couverture TEXT NULL, type_livre TEXT NOT NULL, prix NUMERIC NOT NULL,
    fichier_numerique TEXT NULL, statut TEXT NOT NULL
)');
$connexionCommandeLivre->exec('CREATE TABLE paniers_livres (
    id INTEGER PRIMARY KEY AUTOINCREMENT, utilisateur_id INTEGER NULL, identifiant_invite TEXT NULL,
    cle_proprietaire TEXT UNIQUE, statut TEXT NOT NULL DEFAULT \'actif\',
    created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP
)');
$connexionCommandeLivre->exec('CREATE TABLE panier_livres_articles (
    id INTEGER PRIMARY KEY AUTOINCREMENT, panier_id INTEGER NOT NULL, livre_id INTEGER NOT NULL,
    quantite INTEGER NOT NULL, UNIQUE (panier_id, livre_id)
)');
$connexionCommandeLivre->exec('CREATE TABLE commandes (
    id INTEGER PRIMARY KEY AUTOINCREMENT, utilisateur_id INTEGER NULL, numero_commande TEXT NOT NULL UNIQUE,
    nom_client TEXT NOT NULL, email_client TEXT NOT NULL, telephone_client TEXT NOT NULL,
    adresse_livraison TEXT NULL, ville_livraison TEXT NULL, commune_livraison TEXT NULL,
    quartier_livraison TEXT NULL, mode_livraison TEXT NULL, sous_total NUMERIC NOT NULL,
    montant_reduction NUMERIC NOT NULL, frais_livraison NUMERIC NOT NULL, montant_total NUMERIC NOT NULL,
    devise TEXT NOT NULL, statut TEXT NOT NULL, statut_paiement TEXT NOT NULL,
    cle_idempotence TEXT UNIQUE, notes TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP
)');
$connexionCommandeLivre->exec('CREATE TABLE commande_articles (
    id INTEGER PRIMARY KEY AUTOINCREMENT, commande_id INTEGER NOT NULL, produit_id INTEGER NULL,
    nom_produit TEXT NOT NULL, reference_produit TEXT NOT NULL, format_livre TEXT NULL,
    quantite INTEGER NOT NULL, prix_unitaire NUMERIC NOT NULL, remise NUMERIC NOT NULL,
    total_ligne NUMERIC NOT NULL
)');
$connexionCommandeLivre->exec('CREATE TABLE historique_commandes (
    id INTEGER PRIMARY KEY AUTOINCREMENT, commande_id INTEGER NOT NULL, ancien_statut TEXT NULL,
    nouveau_statut TEXT NOT NULL, commentaire TEXT, modifie_par INTEGER NULL
)');
$connexionCommandeLivre->exec('CREATE TABLE acces_invite_livres (
    id INTEGER PRIMARY KEY AUTOINCREMENT, commande_id INTEGER NOT NULL,
    jeton_hash TEXT UNIQUE, expire_le TEXT NOT NULL
)');
$connexionCommandeLivre->exec('CREATE TABLE simulations_paiement (
    id INTEGER PRIMARY KEY AUTOINCREMENT, commande_id INTEGER NOT NULL,
    reference_transaction TEXT UNIQUE, methode TEXT NOT NULL, montant NUMERIC NOT NULL,
    devise TEXT NOT NULL, mode TEXT NOT NULL, statut TEXT NOT NULL, cle_idempotence TEXT UNIQUE,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP
)');
$connexionCommandeLivre->exec('CREATE TABLE droits_acces_livres (
    id INTEGER PRIMARY KEY AUTOINCREMENT, utilisateur_id INTEGER NOT NULL, livre_id INTEGER NOT NULL,
    commande_id INTEGER NULL, statut TEXT NOT NULL, UNIQUE (commande_id, livre_id)
)');
$connexionCommandeLivre->exec('CREATE TABLE email_automations (event_key TEXT PRIMARY KEY, actif INTEGER, delai_minutes INTEGER)');
$connexionCommandeLivre->exec('CREATE TABLE email_queue (
    id INTEGER PRIMARY KEY AUTOINCREMENT, utilisateur_id INTEGER NULL, campagne_id INTEGER NULL,
    destinataire TEXT, categorie TEXT, template_key TEXT, sujet_personnalise TEXT NULL, donnees TEXT,
    cle_idempotence TEXT UNIQUE, disponible_le TEXT, statut TEXT
)');
$connexionCommandeLivre->exec('CREATE TABLE email_logs (
    id INTEGER PRIMARY KEY AUTOINCREMENT, queue_id INTEGER, destinataire TEXT, sujet TEXT,
    categorie TEXT, template_key TEXT, tentative INTEGER, statut TEXT
)');
$connexionCommandeLivre->exec("INSERT INTO livres VALUES (21, 'Livre physique', 'livre-physique', 'Auteur', NULL, 'physique', 2500, NULL, 'publie')");
$connexionCommandeLivre->exec("INSERT INTO livres VALUES (22, 'Livre numérique', 'livre-numerique', 'Auteur', NULL, 'numerique', 1500, 'test', 'publie')");
$identifiantInviteTest = str_repeat('b', 48);
$jetonInviteTest = str_repeat('c', 64);
$servicePanierCommande = new \App\Services\PanierLivreService($connexionCommandeLivre);
$serviceCommandeLivre = new \App\Services\CommandeLivreService($connexionCommandeLivre);
$serviceSimulationLivre = new \App\Services\SimulationPaiementLivreService($connexionCommandeLivre);
$servicePanierCommande->ajouter(21, null, $identifiantInviteTest);
$connexionCommandeLivre->exec('UPDATE panier_livres_articles SET quantite = 4');
verifier(
    $servicePanierCommande->compter(null, $identifiantInviteTest) === 1,
    'Le compteur du panier doit compter un livre une seule fois, quelle que soit sa quantité.'
);
$connexionCommandeLivre->exec('UPDATE panier_livres_articles SET quantite = 1');
$connexionCommandeLivre->exec('CREATE TABLE paniers (
    id INTEGER PRIMARY KEY, utilisateur_id INTEGER NULL, identifiant_invite TEXT NULL, statut TEXT NOT NULL
)');
$connexionCommandeLivre->exec('CREATE TABLE panier_articles (
    id INTEGER PRIMARY KEY, panier_id INTEGER NOT NULL, produit_id INTEGER NOT NULL, quantite INTEGER NOT NULL
)');
$connexionCommandeLivre->exec("INSERT INTO paniers VALUES (1, NULL, '$identifiantInviteTest', 'actif')");
$connexionCommandeLivre->exec('INSERT INTO panier_articles VALUES (1, 1, 5, 2)');
verifier(
    \App\Helpers\ContextePublic::compterArticlesPanier($connexionCommandeLivre, null, $identifiantInviteTest) === 2,
    'Le compteur global doit compter les références de produits et de livres, pas leurs quantités.'
);
$commandePhysiqueTest = $serviceCommandeLivre->creerDepuisPanier(
    null,
    $identifiantInviteTest,
    ['prenom' => 'Awa', 'nom' => 'Test', 'email' => 'awa@example.test', 'telephone' => '+22501020304'],
    ['ville' => 'Abidjan', 'commune' => 'Cocody', 'quartier' => 'Riviera', 'adresse' => 'Adresse test', 'mode' => 'standard'],
    ['21' => 'physique'],
    str_repeat('d', 64),
    $jetonInviteTest
);
verifier(
    (float) $commandePhysiqueTest['montant_total'] === 3000.0
        && (float) $connexionCommandeLivre->query('SELECT montant_total FROM commandes')->fetchColumn() === 3000.0,
    'Le prix du catalogue et le forfait configuré doivent déterminer le total physique côté serveur.'
);
$simulationEchecTest = $serviceSimulationLivre->simuler(
    $commandePhysiqueTest['numero_commande'],
    null,
    $jetonInviteTest,
    'wave',
    'failed',
    str_repeat('e', 64)
);
$simulationAnnulationTest = $serviceSimulationLivre->simuler(
    $commandePhysiqueTest['numero_commande'],
    null,
    $jetonInviteTest,
    'wave',
    'cancelled',
    str_repeat('f', 64)
);
verifier(
    $simulationEchecTest['statut'] === 'simulated_failed'
        && $simulationAnnulationTest['statut'] === 'simulated_cancelled'
        && $connexionCommandeLivre->query('SELECT statut_paiement FROM commandes')->fetchColumn() === 'en_attente',
    'Un refus ou une annulation de simulation ne doit pas confirmer la commande.'
);

$repertoireStockTest = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'livres';
$repertoireCreeTest = !is_dir($repertoireStockTest);
if ($repertoireCreeTest && !mkdir($repertoireStockTest, 0750, true) && !is_dir($repertoireStockTest)) {
    throw new RuntimeException('Impossible de préparer le fichier PDF temporaire de test.');
}
$fichierPdfTest = bin2hex(random_bytes(16)) . '.pdf';
$cheminPdfTest = $repertoireStockTest . DIRECTORY_SEPARATOR . $fichierPdfTest;
if (file_put_contents($cheminPdfTest, "%PDF-1.4\nTest\n") === false) {
    throw new RuntimeException('Impossible de créer le fichier PDF temporaire de test.');
}
try {
    $connexionCommandeLivre->prepare('UPDATE livres SET fichier_numerique = :fichier WHERE id = 22')
        ->execute(['fichier' => $fichierPdfTest]);
    $identifiantInviteNumeriqueTest = str_repeat('a', 48);
    $jetonInviteNumeriqueTest = str_repeat('9', 64);
    $servicePanierCommande->ajouter(22, null, $identifiantInviteNumeriqueTest);
    $commandeNumeriqueTest = $serviceCommandeLivre->creerDepuisPanier(
        null,
        $identifiantInviteNumeriqueTest,
        ['prenom' => 'Awa', 'nom' => 'Test', 'email' => 'awa@example.test', 'telephone' => '+22501020304'],
        [],
        ['22' => 'numerique'],
        str_repeat('8', 64),
        $jetonInviteNumeriqueTest
    );
    $accesAvantPaiementTest = false;
    try {
        $serviceSimulationLivre->fichierNumeriqueInvite($jetonInviteNumeriqueTest, 22);
    } catch (ErreurApplication $exception) {
        $accesAvantPaiementTest = $exception->getCode() === 403;
    }
    $paiementLivraisonNumeriqueRefuse = false;
    try {
        $serviceSimulationLivre->simuler(
            $commandeNumeriqueTest['numero_commande'],
            null,
            $jetonInviteNumeriqueTest,
            'paiement_livraison',
            'success',
            str_repeat('6', 64)
        );
    } catch (ErreurApplication $exception) {
        $paiementLivraisonNumeriqueRefuse = $exception->getCode() === 422;
    }
    $simulationReussieTest = $serviceSimulationLivre->simuler(
        $commandeNumeriqueTest['numero_commande'],
        null,
        $jetonInviteNumeriqueTest,
        'wave',
        'success',
        str_repeat('7', 64)
    );
    $rejeuSimulationTest = $serviceSimulationLivre->simuler(
        $commandeNumeriqueTest['numero_commande'],
        null,
        $jetonInviteNumeriqueTest,
        'wave',
        'failed',
        str_repeat('7', 64)
    );
    $fichierLivreInviteTest = $serviceSimulationLivre->fichierNumeriqueInvite($jetonInviteNumeriqueTest, 22);
    verifier(
        $accesAvantPaiementTest
            && $paiementLivraisonNumeriqueRefuse
            && (float) $commandeNumeriqueTest['montant_total'] === 1500.0
            && $simulationReussieTest['statut'] === 'simulated_success'
            && $rejeuSimulationTest['statut'] === 'simulated_success'
            && $connexionCommandeLivre->query('SELECT statut_paiement FROM commandes WHERE numero_commande = ' . $connexionCommandeLivre->quote($commandeNumeriqueTest['numero_commande']))->fetchColumn() === 'simule'
            && $fichierLivreInviteTest !== null,
        'Une simulation réussie doit être idempotente et débloquer seulement le livre numérique commandé.'
    );
} finally {
    if (is_file($cheminPdfTest)) {
        unlink($cheminPdfTest);
    }
    if ($repertoireCreeTest && is_dir($repertoireStockTest) && count(scandir($repertoireStockTest) ?: []) === 2) {
        rmdir($repertoireStockTest);
    }
    if ($modePaiementAvantTest === null) {
        unset($_ENV['PAYMENT_MODE']);
    } else {
        $_ENV['PAYMENT_MODE'] = $modePaiementAvantTest;
    }
}

$vueParametresAdmin = (string) file_get_contents(dirname(__DIR__) . '/views/contenus/admin/contenu-parametres.php');
$vueRaccourcisContenusAdmin = (string) file_get_contents(dirname(__DIR__) . '/views/contenus/admin/contenus.php');
$vueAchatsAdmin = (string) file_get_contents(dirname(__DIR__) . '/views/bibliotheque/admin/paiements-livres.php');
verifier(
    str_contains($vueParametresAdmin, 'name="frais_livraison_livres"')
        && str_contains($vueParametresAdmin, 'Frais de livraison des livres physiques')
        && str_contains($vueRaccourcisContenusAdmin, 'Paramètres du site et frais de livraison des livres')
        && str_contains($vueAchatsAdmin, 'Configurer les frais de livraison'),
    'L’administration doit rendre la configuration des frais clairement visible et accessible.'
);

$connexionFacturesTest = new PDO('sqlite::memory:');
$connexionFacturesTest->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$connexionFacturesTest->exec("CREATE TABLE commandes (
    id INTEGER PRIMARY KEY, utilisateur_id INTEGER NULL, numero_commande TEXT NOT NULL,
    nom_client TEXT NOT NULL, email_client TEXT NOT NULL, telephone_client TEXT NOT NULL,
    adresse_facturation TEXT NULL, sous_total REAL NOT NULL, montant_reduction REAL NOT NULL,
    frais_livraison REAL NOT NULL, montant_total REAL NOT NULL, devise TEXT NOT NULL,
    statut TEXT NOT NULL, statut_paiement TEXT NOT NULL, created_at TEXT NOT NULL
)");
$connexionFacturesTest->exec("CREATE TABLE commande_articles (
    id INTEGER PRIMARY KEY, commande_id INTEGER NOT NULL, nom_produit TEXT NOT NULL,
    reference_produit TEXT NULL, quantite INTEGER NOT NULL, prix_unitaire REAL NOT NULL,
    remise REAL NOT NULL, total_ligne REAL NOT NULL
)");
$connexionFacturesTest->exec("CREATE TABLE paiements (
    id INTEGER PRIMARY KEY, commande_id INTEGER NOT NULL, prestataire TEXT NOT NULL,
    methode TEXT NOT NULL, statut TEXT NOT NULL, date_paiement TEXT NULL, created_at TEXT NOT NULL
)");
$connexionFacturesTest->exec("CREATE TABLE factures (
    id INTEGER PRIMARY KEY AUTOINCREMENT, commande_id INTEGER NOT NULL, type_document TEXT NOT NULL,
    numero_facture TEXT NOT NULL UNIQUE, identifiant_public TEXT NULL UNIQUE, montant_ht REAL NULL,
    montant_taxes REAL NULL, montant_ttc REAL NOT NULL, date_facturation TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    statut TEXT NOT NULL DEFAULT 'emise', UNIQUE (commande_id, type_document)
)");
$connexionFacturesTest->exec("CREATE TABLE proformas (
    id INTEGER PRIMARY KEY AUTOINCREMENT, commande_id INTEGER NOT NULL UNIQUE,
    numero_proforma TEXT NOT NULL UNIQUE, identifiant_public TEXT NOT NULL UNIQUE,
    montant REAL NOT NULL, devise TEXT NOT NULL, date_emission TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
)");
$connexionFacturesTest->exec('CREATE TABLE parametres (cle TEXT NOT NULL, valeur TEXT NULL, groupe TEXT NOT NULL)');
$connexionFacturesTest->exec("INSERT INTO parametres (cle, valeur, groupe) VALUES
    ('contact.adresse', '12 rue des Plantes', 'contact'),
    ('contact.email', 'contact@example.test', 'contact'),
    ('contact.telephone', '+22501020304', 'contact')");
$connexionFacturesTest->exec("INSERT INTO commandes
    (id, utilisateur_id, numero_commande, nom_client, email_client, telephone_client, adresse_facturation,
     sous_total, montant_reduction, frais_livraison, montant_total, devise, statut, statut_paiement, created_at)
    VALUES
    (1, 4, 'FAC-TEST-001', 'Awa Test', 'awa@example.test', '+22501020304', 'Abidjan', 15000, 0, 0, 15000, 'XOF', 'payee', 'paye', '2026-12-09 10:00:00'),
    (2, 4, 'PRO-TEST-002', 'Awa Test', 'awa@example.test', '+22501020304', 'Abidjan', 9000, 0, 0, 9000, 'XOF', 'en_attente', 'en_attente', '2026-12-09 10:10:00'),
    (3, 4, 'REC-TEST-003', 'Awa Test', 'awa@example.test', '+22501020304', 'Abidjan', 5000, 0, 0, 5000, 'XOF', 'payee', 'simule', '2026-12-09 10:20:00')");
$connexionFacturesTest->exec("INSERT INTO commande_articles
    (commande_id, nom_produit, reference_produit, quantite, prix_unitaire, remise, total_ligne)
    VALUES (1, 'Formation plantes médicinales', 'FORMATION:15', 1, 15000, 0, 15000),
           (2, 'Livre de phytothérapie', 'LIVRE:28', 1, 9000, 0, 9000),
           (3, 'Savon naturel', 'PRODUIT:5', 1, 5000, 0, 5000)");
$connexionFacturesTest->exec("INSERT INTO paiements (commande_id, prestataire, methode, statut, date_paiement, created_at)
    VALUES (1, 'wave', 'wave', 'confirme', '2026-12-09 10:01:00', '2026-12-09 10:01:00')");
$baseUrlAvantFactureTest = $_ENV['APP_URL'] ?? null;
$_ENV['APP_URL'] = 'https://pharmacie.example.test';
try {
    $facturationTest = new FacturationService($connexionFacturesTest);
    $factureIdTest = $facturationTest->creerPourCommande(1);
    $factureIdRejeuTest = $facturationTest->creerPourCommande(1);
    $pdfFactureTest = $facturationTest->pdfFactureCommande(1);
    $ligneFactureTest = $connexionFacturesTest->query('SELECT * FROM factures WHERE id = ' . $factureIdTest)->fetch(PDO::FETCH_ASSOC);
    $verificationFactureTest = $facturationTest->verifierFacture((string) $ligneFactureTest['identifiant_public']);
    $pdfProformaTest = $facturationTest->pdfProformaCommande(2);
    $ligneProformaTest = $connexionFacturesTest->query('SELECT * FROM proformas WHERE commande_id = 2')->fetch(PDO::FETCH_ASSOC);
    $verificationProformaTest = $facturationTest->verifierProforma((string) $ligneProformaTest['identifiant_public']);
    $pdfJustificatifTest = $facturationTest->pdfFactureCommande(3);
    $ligneJustificatifTest = $connexionFacturesTest->query("SELECT * FROM factures WHERE commande_id = 3 AND type_document = 'justificatif_test'")->fetch(PDO::FETCH_ASSOC);
    $_ENV['APP_URL'] = 'localhost-non-configure';
    $urlDocumentInvalideRefusee = false;
    try {
        $facturationTest->pdfFactureCommande(1);
    } catch (ErreurApplication $exception) {
        $urlDocumentInvalideRefusee = $exception->getCode() === 503;
    }
    $_ENV['APP_ENV'] = 'production';
    $_ENV['APP_URL'] = 'http://localhost';
    $urlLocaleProductionRefusee = false;
    try {
        $facturationTest->pdfFactureCommande(1);
    } catch (ErreurApplication $exception) {
        $urlLocaleProductionRefusee = $exception->getCode() === 503;
    }
    $_ENV['APP_ENV'] = 'testing';
    $_ENV['APP_URL'] = 'https://pharmacie.example.test';
    $factureAvantPaiementRefuseeTest = false;
    try {
        $facturationTest->creerPourCommande(2);
    } catch (ErreurApplication $exception) {
        $factureAvantPaiementRefuseeTest = $exception->getCode() === 409;
    }
    verifier(
        $factureIdTest === $factureIdRejeuTest
            && str_starts_with($pdfFactureTest['contenu'], '%PDF-')
            && str_starts_with($pdfProformaTest['contenu'], '%PDF-')
            && str_starts_with($pdfJustificatifTest['contenu'], '%PDF-')
            && $ligneFactureTest['montant_ht'] === null
            && $ligneFactureTest['montant_taxes'] === null
            && $verificationFactureTest['type_document'] === 'facture'
            && $verificationProformaTest['type_document'] === 'proforma'
            && $ligneJustificatifTest['type_document'] === 'justificatif_test'
            && $factureAvantPaiementRefuseeTest
            && $urlDocumentInvalideRefusee
            && $urlLocaleProductionRefusee
            && count($facturationTest->listerDocumentsAdministration()) === 3,
        'Les PDFs facture, proforma et justificatif doivent inclure un QR vérifiable, respecter le statut de paiement et refuser une URL publique absente.'
    );
} finally {
    if ($baseUrlAvantFactureTest === null) {
        unset($_ENV['APP_URL']);
    } else {
        $_ENV['APP_URL'] = $baseUrlAvantFactureTest;
    }
}

$connexionEmails->exec('CREATE TABLE commandes (
    id INTEGER PRIMARY KEY, utilisateur_id INTEGER NULL, numero_commande TEXT NOT NULL,
    nom_client TEXT NOT NULL, email_client TEXT NOT NULL, montant_total REAL NOT NULL, devise TEXT NOT NULL
)');
$connexionEmails->exec('CREATE TABLE commande_articles (
    id INTEGER PRIMARY KEY, commande_id INTEGER NOT NULL, nom_produit TEXT NOT NULL,
    quantite INTEGER NOT NULL, prix_unitaire REAL NOT NULL
)');
$connexionEmails->exec('CREATE TABLE paiements (
    id INTEGER PRIMARY KEY, commande_id INTEGER NOT NULL, reference_paiement TEXT NOT NULL,
    reference_externe TEXT NULL, methode TEXT NOT NULL, montant REAL NOT NULL, devise TEXT NOT NULL,
    statut TEXT NOT NULL, date_paiement TEXT NULL
)');
$connexionEmails->exec("INSERT INTO commandes
    (id, utilisateur_id, numero_commande, nom_client, email_client, montant_total, devise)
    VALUES (50, 7, 'CMD-20261209-AB12', 'Awa Kone', 'awa@example.test', 11000, 'XOF')");
$connexionEmails->exec("INSERT INTO commande_articles (id, commande_id, nom_produit, quantite, prix_unitaire)
    VALUES (1, 50, 'Tisane naturelle', 2, 5500)");
$connexionEmails->exec("INSERT INTO paiements
    (id, commande_id, reference_paiement, reference_externe, methode, montant, devise, statut, date_paiement)
    VALUES (80, 50, 'PAY-LOCAL-80', 'TX-WAVE-80', 'wave', 11000, 'XOF', 'confirme', '2026-12-09 10:30:00'),
           (81, 50, 'PAY-WAITING-81', NULL, 'wave', 11000, 'XOF', 'en_attente', NULL)");
$emailPaiementConfirmeId = (new \App\Services\CommandeEmailNotificationService($connexionEmails))
    ->paiementConfirme(50, 80);
$emailPaiementConfirme = $connexionEmails->prepare('SELECT donnees FROM email_queue WHERE id = :id');
$emailPaiementConfirme->execute(['id' => $emailPaiementConfirmeId]);
$donneesPaiementConfirme = json_decode((string) $emailPaiementConfirme->fetchColumn(), true, 512, JSON_THROW_ON_ERROR);
$paiementEnAttenteRefuse = false;
try {
    (new \App\Services\CommandeEmailNotificationService($connexionEmails))->paiementConfirme(50, 81);
} catch (RuntimeException) {
    $paiementEnAttenteRefuse = true;
}
verifier(
    $donneesPaiementConfirme['reference_transaction'] === 'TX-WAVE-80'
        && $donneesPaiementConfirme['date_paiement'] === '09/12/2026 10:30'
        && $donneesPaiementConfirme['moyen_paiement'] === 'Wave'
        && $donneesPaiementConfirme['montant'] === '11 000 XOF'
        && $paiementEnAttenteRefuse,
    'Un e-mail de paiement confirmé doit utiliser les détails réels d’un paiement confirmé et refuser un paiement en attente.'
);
$apercuPaiementConfirme = (new EmailTemplateService($connexionEmails))->rendre(
    'paiement_confirme',
    $donneesPaiementConfirme
);
verifier(
    str_contains($apercuPaiementConfirme['text'], 'TX-WAVE-80')
        && str_contains($apercuPaiementConfirme['text'], '09/12/2026 10:30')
        && str_contains($apercuPaiementConfirme['text'], '11 000 XOF'),
    'Le courriel de paiement confirmé doit afficher la référence, la date et le montant réellement payé.'
);

echo "Tests ciblés réussis.\n";
