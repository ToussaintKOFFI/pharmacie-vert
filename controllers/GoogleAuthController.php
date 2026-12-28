<?php

declare(strict_types=1);

namespace App\Modules\Auth\Controllers;

use App\Core\Database;
use App\Exceptions\ErreurApplication;
use App\Helpers\Html;
use App\Helpers\JetonCsrf;
use App\Modules\Auth\Models\ClientRepository;
use App\Modules\Auth\Models\GoogleOAuthRepository;
use App\Services\EmailQueueService;
use App\Services\GoogleOAuthService;
use PDOException;
use Throwable;

final class GoogleAuthController
{
    public function connexion(): void
    {
        try {
            $url = (new GoogleOAuthService())->demarrer('connexion');
            header('Location: ' . $url, true, 302);
        } catch (Throwable $exception) {
            error_log('Démarrage Google OAuth impossible (' . get_class($exception) . ').');
            $_SESSION['message_client'] = 'La connexion avec Google n’est pas disponible pour le moment.';
            $this->rediriger('/client/connexion');
        }
    }

    public function lier(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
            || !JetonCsrf::estValide($_POST['_jeton_csrf'] ?? null)) {
            throw new ErreurApplication('La session a expiré. Actualisez la page puis réessayez.', 419);
        }

        $utilisateurId = $this->utilisateurConnecteId();
        $connexion = Database::connexion();
        $depot = new GoogleOAuthRepository($connexion);
        if ($utilisateurId === null || ($_SESSION['type_connexion'] ?? '') !== 'client'
            || !$depot->estClientActif($utilisateurId)) {
            $_SESSION['message_client'] = 'Connectez-vous à votre compte client avant d’associer Google.';
            $this->rediriger('/client/connexion');
            return;
        }
        if ($depot->trouverAssociation($utilisateurId) !== null) {
            $_SESSION['message_client'] = 'Un compte Google est déjà associé à votre compte.';
            $this->rediriger('/client#securite-et-connexion');
            return;
        }

        try {
            $url = (new GoogleOAuthService())->demarrer('liaison', $utilisateurId);
            header('Location: ' . $url, true, 302);
        } catch (Throwable $exception) {
            error_log('Démarrage de la liaison Google impossible (' . get_class($exception) . ').');
            $_SESSION['message_client'] = 'La liaison avec Google n’est pas disponible pour le moment.';
            $this->rediriger('/client#securite-et-connexion');
        }
    }

    public function callback(): void
    {
        header('Cache-Control: no-store, private');
        header('Referrer-Policy: no-referrer');
        header('X-Robots-Tag: noindex, nofollow');

        $contexte = GoogleOAuthService::consommerContexte($_GET['state'] ?? null);
        if ($contexte === null) {
            $_SESSION['message_client'] = 'La demande Google a expiré ou n’est plus valide. Réessayez.';
            $this->rediriger($this->utilisateurConnecteId() === null ? '/client/connexion' : '/client#securite-et-connexion');
            return;
        }
        if (isset($_GET['error'])) {
            $_SESSION['message_client'] = 'La connexion Google a été annulée. Vous pouvez réessayer.';
            $this->rediriger($contexte['mode'] === 'liaison' ? '/client#securite-et-connexion' : '/client/connexion');
            return;
        }

        try {
            $code = $_GET['code'] ?? null;
            if (!is_string($code)) {
                throw new ErreurApplication('Google n’a pas renvoyé de code de connexion.', 422);
            }
            $identite = (new GoogleOAuthService())->echangerEtVerifier($code, $contexte['nonce']);
            if ($contexte['mode'] === 'liaison') {
                $this->traiterLiaison($contexte, $identite);
                return;
            }
            $this->traiterConnexionGoogle($identite);
        } catch (ErreurApplication $exception) {
            $_SESSION['message_client'] = $exception->getMessage();
            $this->rediriger($contexte['mode'] === 'liaison' ? '/client#securite-et-connexion' : '/client/connexion');
        } catch (Throwable $exception) {
            $erreurBase = $this->trouverErreurPdo($exception);
            if ($erreurBase !== null) {
                $info = $erreurBase->errorInfo;
                $etatSql = is_array($info) && is_string($info[0] ?? null)
                    ? $info[0]
                    : (string) $erreurBase->getCode();
                $codePilote = is_array($info) && isset($info[1]) && is_scalar($info[1])
                    ? (string) $info[1]
                    : 'inconnu';
                error_log('Retour Google OAuth : échec de stockage du compte (SQLSTATE '
                    . $etatSql . ', code ' . $codePilote . ').');
                $_SESSION['message_client'] = 'Google a validé votre identité, mais l’application n’a pas pu charger votre compte depuis MySQL. Vérifiez l’état du serveur et la configuration de la base, puis réessayez.';
            } else {
                $diagnostic = $this->diagnosticEchecOAuth($exception);
                error_log('Retour Google OAuth en échec (' . $diagnostic . ').');
                $_SESSION['message_client'] = $this->messageEchecOAuth($diagnostic);
            }
            $this->rediriger($contexte['mode'] === 'liaison' ? '/client#securite-et-connexion' : '/client/connexion');
        }
    }

    public function delier(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
            || !JetonCsrf::estValide($_POST['_jeton_csrf'] ?? null)) {
            throw new ErreurApplication('La session a expiré. Actualisez la page puis réessayez.', 419);
        }
        $utilisateurId = $this->utilisateurConnecteId();
        if ($utilisateurId === null || ($_SESSION['type_connexion'] ?? '') !== 'client') {
            $_SESSION['message_client'] = 'Connectez-vous pour gérer les connexions de votre compte.';
            $this->rediriger('/client/connexion');
            return;
        }

        $connexion = Database::connexion();
        try {
            $depot = new GoogleOAuthRepository($connexion);
            $profil = $depot->delierCompte($utilisateurId);
            if ($profil === null) {
                $_SESSION['message_client'] = 'Aucun compte Google n’est associé à ce compte.';
                $this->rediriger('/client#securite-et-connexion');
                return;
            }
            (new ClientRepository($connexion))->journaliser(
                $utilisateurId,
                'compte_google_delie',
                'Dissociation du compte Google ' . $profil['provider_email'] . '.'
            );
            $this->mettreEnFileNotification($connexion, $utilisateurId, $profil, 'google_compte_delie');
            $_SESSION['message_client'] = 'Votre compte Google a été dissocié. Vous pouvez toujours vous connecter avec votre mot de passe.';
        } catch (ErreurApplication $exception) {
            $_SESSION['message_client'] = $exception->getMessage();
        }
        $this->rediriger('/client#securite-et-connexion');
    }

    private function traiterLiaison(array $contexte, array $identite): void
    {
        $utilisateurId = $this->utilisateurConnecteId();
        $idInitie = filter_var($contexte['user_id'] ?? null, FILTER_VALIDATE_INT);
        if ($utilisateurId === null || $idInitie === false || $idInitie !== $utilisateurId
            || ($_SESSION['type_connexion'] ?? '') !== 'client') {
            throw new ErreurApplication('Reconnectez-vous à votre compte client puis recommencez la liaison Google.', 403);
        }

        $connexion = Database::connexion();
        $depot = new GoogleOAuthRepository($connexion);
        $compteParEmail = (new ClientRepository($connexion))->trouverParCourriel((string) $identite['email']);
        if ($compteParEmail !== null && (int) $compteParEmail['id'] !== $utilisateurId) {
            throw new ErreurApplication(
                'Cette adresse Google appartient à un autre compte client. Connectez-vous à ce compte puis associez Google depuis son espace client.',
                409
            );
        }
        $nouvelleLiaison = $depot->lierCompte($utilisateurId, $identite);
        if ($nouvelleLiaison) {
            $depotClient = new ClientRepository($connexion);
            $depotClient->journaliser(
                $utilisateurId,
                'compte_google_lie',
                'Association d’un compte Google vérifié à un compte client.'
            );
            $emailLocal = $connexion->prepare('SELECT prenom, email FROM utilisateurs WHERE id = :id LIMIT 1');
            $emailLocal->execute(['id' => $utilisateurId]);
            $profilLocal = $emailLocal->fetch(\PDO::FETCH_ASSOC) ?: [];
            $profil = [
                'prenom' => (string) ($profilLocal['prenom'] ?? 'Client'),
                'email' => (string) ($profilLocal['email'] ?? ''),
                'provider_email' => (string) $identite['email'],
            ];
            $this->mettreEnFileNotification($connexion, $utilisateurId, $profil, 'google_compte_lie');
        }

        $_SESSION['message_client'] = $nouvelleLiaison
            ? 'Votre compte Google est maintenant associé à votre compte client.'
            : 'Ce compte Google était déjà associé à votre compte client.';
        $this->rediriger('/client#securite-et-connexion');
    }

    private function traiterConnexionGoogle(array $identite): void
    {
        $connexion = Database::connexion();
        $google = new GoogleOAuthRepository($connexion);
        $compte = $google->trouverParSubject((string) $identite['sub']);
        $nouveauCompte = false;
        $liaisonAutomatique = false;

        if ($compte !== null) {
            if ($compte['statut'] !== 'actif' || !$google->estClientActif((int) $compte['id'])) {
                throw new ErreurApplication('Ce compte client est actuellement indisponible.', 403);
            }
            $utilisateurId = (int) $compte['id'];
            $courriel = (string) $compte['email'];
            $google->actualiserAdresseGoogle($utilisateurId, $identite);
        } else {
            $local = (new ClientRepository($connexion))->trouverParCourriel((string) $identite['email']);
            if ($local !== null) {
                $utilisateurId = (int) $local['id'];
                if (($local['statut'] ?? null) !== 'actif' || !$google->estClientActif($utilisateurId)) {
                    throw new ErreurApplication('Ce compte client est actuellement indisponible.', 403);
                }
                $google->lierCompte($utilisateurId, $identite);
                $compte = $google->trouverParSubject((string) $identite['sub']);
                if ($compte === null) {
                    throw new ErreurApplication('Le compte Google n’a pas pu être associé au compte client.', 409);
                }
                $courriel = (string) $local['email'];
                $liaisonAutomatique = true;
            } else {
                try {
                    $utilisateurId = $google->creerCompte($identite);
                    $nouveauCompte = true;
                    $courriel = (string) $identite['email'];
                    $this->mettreEnFileBienvenue($connexion, $utilisateurId, $identite);
                } catch (PDOException $exception) {
                    if ($exception->getCode() !== '23000') {
                        throw $exception;
                    }
                    $compte = $google->trouverParSubject((string) $identite['sub']);
                    if ($compte !== null && $compte['statut'] === 'actif') {
                        $utilisateurId = (int) $compte['id'];
                        $courriel = (string) $compte['email'];
                    } else {
                        throw new ErreurApplication(
                            'Un compte existe déjà avec cette adresse. Connectez-vous puis réessayez avec Google.',
                            409
                        );
                    }
                }
            }
        }

        $google->actualiserProfilGoogle($utilisateurId, $identite);
        $depotClient = new ClientRepository($connexion);
        if ($liaisonAutomatique && $compte !== null) {
            $depotClient->journaliser(
                $utilisateurId,
                'compte_google_lie',
                'Association automatique après validation de la même adresse e-mail par Google.'
            );
            $this->mettreEnFileNotification($connexion, $utilisateurId, [
                'prenom' => (string) ($compte['prenom'] ?? 'Client'),
                'email' => (string) ($compte['email'] ?? $courriel),
                'provider_email' => (string) $identite['email'],
            ], 'google_compte_lie');
        }
        $adresseIp = ClientRepository::adresseIp();
        $depotClient->enregistrerTentative($courriel, $adresseIp, true);
        if (\App\Services\ClientMfaService::estActive($compte)) {
            \App\Services\ClientMfaService::demarrerDefiConnexion(
                $utilisateurId,
                $courriel,
                $adresseIp,
                'google'
            );
            $this->rediriger('/client/mfa');
            return;
        }
        \App\Services\ClientMfaService::effacerDefiConnexion();
        $depotClient->enregistrerConnexion($utilisateurId);
        $depotClient->journaliser(
            $utilisateurId,
            $nouveauCompte ? 'compte_google_cree' : 'connexion_google_reussie',
            $nouveauCompte ? 'Création d’un compte client via Google.' : 'Connexion client avec un compte Google associé.'
        );
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION['utilisateur_id'] = $utilisateurId;
        $_SESSION['type_connexion'] = 'client';
        $_SESSION['version_mot_de_passe_session'] = $depotClient->versionMotDePasse($utilisateurId);
        $_SESSION['_jeton_csrf'] = bin2hex(random_bytes(32));
        $identifiantInvite = $_SESSION['identifiant_invite'] ?? '';
        if (is_string($identifiantInvite) && $identifiantInvite !== '') {
            (new \App\Services\PanierService($connexion))->associerInviteAuClient($utilisateurId, $identifiantInvite);
        }
        $this->rediriger($this->destinationApresConnexion());
    }

    private function mettreEnFileBienvenue(\PDO $connexion, int $utilisateurId, array $identite): void
    {
        try {
            (new EmailQueueService($connexion))->mettreEnFile(
                (string) $identite['email'],
                'bienvenue',
                [
                    'prenom' => (string) ($identite['given_name'] ?: 'Client'),
                    'lien_compte' => rtrim((string) ($_ENV['APP_URL'] ?? getenv('APP_URL') ?: ''), '/') . '/client',
                ],
                'transactionnel',
                $utilisateurId,
                hash('sha256', 'bienvenue|' . $utilisateurId)
            );
        } catch (Throwable $exception) {
            error_log('L’e-mail de bienvenue Google n’a pas été mis en file (' . get_class($exception) . ').');
        }
    }

    private function mettreEnFileNotification(\PDO $connexion, int $utilisateurId, array $profil, string $modele): void
    {
        try {
            (new EmailQueueService($connexion))->mettreEnFile(
                (string) $profil['email'],
                $modele,
                [
                    'prenom' => (string) $profil['prenom'],
                    'adresse_google' => (string) $profil['provider_email'],
                    'lien_compte' => rtrim((string) ($_ENV['APP_URL'] ?? getenv('APP_URL') ?: ''), '/') . '/client#securite-et-connexion',
                ],
                'transactionnel',
                $utilisateurId,
                hash('sha256', $modele . '|' . $utilisateurId . '|' . bin2hex(random_bytes(12)))
            );
        } catch (Throwable $exception) {
            error_log('La notification de sécurité Google n’a pas été mise en file (' . get_class($exception) . ').');
        }
    }

    private function utilisateurConnecteId(): ?int
    {
        $id = filter_var($_SESSION['utilisateur_id'] ?? null, FILTER_VALIDATE_INT);

        return $id !== false && $id !== null && $id > 0 ? $id : null;
    }

    private function destinationApresConnexion(): string
    {
        $destination = $_SESSION['retour_apres_auth'] ?? null;
        unset($_SESSION['retour_apres_auth']);
        if (!is_string($destination)) {
            return '/client';
        }
        if (preg_match('#^/livre/[A-Za-z0-9-]+$#', $destination) === 1
            || preg_match('#^/paiement/LIV-[A-Za-z0-9-]+$#', $destination) === 1
            || in_array($destination, ['/panier', '/commande-livre'], true)) {
            return $destination;
        }

        return '/client';
    }

    private function trouverErreurPdo(Throwable $exception): ?PDOException
    {
        for ($cause = $exception; $cause !== null; $cause = $cause->getPrevious()) {
            if ($cause instanceof PDOException) {
                return $cause;
            }
        }

        return null;
    }

    private function diagnosticEchecOAuth(Throwable $exception): string
    {
        for ($cause = $exception; $cause !== null; $cause = $cause->getPrevious()) {
            if ($cause instanceof \GuzzleHttp\Exception\ConnectException) {
                return 'connexion_tls_ou_reseau';
            }
            if ($cause instanceof \GuzzleHttp\Exception\RequestException) {
                $reponse = $cause->getResponse();
                return $reponse === null
                    ? 'requete_http_sans_reponse'
                    : 'reponse_http_' . $reponse->getStatusCode();
            }
            if ($cause instanceof \UnexpectedValueException) {
                if (preg_match('/Google OAuth token exchange failed \(([a-z][a-z0-9_]{0,39})\)\./', $cause->getMessage(), $match) === 1) {
                    return 'fournisseur_' . $match[1];
                }

                if ($cause instanceof \Firebase\JWT\BeforeValidException) {
                    return 'horodatage_jwt_en_avance';
                }
                if ($cause instanceof \Firebase\JWT\ExpiredException) {
                    return 'jeton_jwt_expire';
                }
                if ($cause instanceof \Firebase\JWT\SignatureInvalidException) {
                    return 'signature_jwt_invalide';
                }
                $message = strtolower($cause->getMessage());
                if (str_contains($message, 'audience') || str_contains($message, 'destiné à cette application')) {
                    return 'audience_oauth_invalide';
                }
                if (str_contains($message, 'issuer') || str_contains($message, 'émetteur')) {
                    return 'emetteur_oauth_invalide';
                }
                if (str_contains($message, 'nonce') || str_contains($message, 'sécurité google')) {
                    return 'nonce_oauth_invalide';
                }
                if (str_contains($message, 'email') || str_contains($message, 'e-mail')) {
                    return 'email_google_non_verifie';
                }
                return 'jeton_ou_identite_non_valide';
            }
            if ($cause instanceof \RuntimeException) {
                $codeHttp = (int) $cause->getCode();
                if ($codeHttp >= 100 && $codeHttp <= 599) {
                    return 'certificats_google_http_' . $codeHttp;
                }
                if (str_contains($cause->getMessage(), 'phpseclib/phpseclib v3')) {
                    return 'dependance_signature_google_absente';
                }
                if (str_starts_with($cause->getMessage(), 'Failed to retrieve verification certificates')) {
                    return 'certificats_google_reponse_invalide';
                }

                return match ($cause->getMessage()) {
                    'La connexion Google n’est pas encore configurée.' => 'configuration_oauth_incomplete',
                    'Aucun fichier d’autorités de certification lisible n’est configuré pour la connexion Google.' => 'bundle_ca_absent',
                    'Le fichier de certificats GOOGLE_CA_BUNDLE est introuvable ou illisible.' => 'bundle_ca_inaccessible',
                    default => 'configuration_ou_echange_invalide',
                };
            }
        }

        return 'erreur_oauth_interne';
    }

    private function messageEchecOAuth(string $diagnostic): string
    {
        if (preg_match('/^certificats_google_http_(3[0-9]{2})$/', $diagnostic, $match) === 1) {
            return 'Le service de certificats Google a répondu par une redirection inattendue (HTTP '
                . $match[1] . '). Vérifiez que les redirections HTTPS du serveur sont autorisées.';
        }
        if (preg_match('/^certificats_google_http_(4[0-9]{2})$/', $diagnostic, $match) === 1) {
            return 'Google refuse le téléchargement de ses certificats de sécurité (HTTP '
                . $match[1] . '). Vérifiez que le réseau du serveur autorise l’accès HTTPS à Google.';
        }
        if (preg_match('/^certificats_google_http_(5[0-9]{2})$/', $diagnostic, $match) === 1) {
            return 'Le service de certificats Google est momentanément indisponible (HTTP '
                . $match[1] . '). Réessayez dans quelques instants.';
        }

        return match ($diagnostic) {
            'horodatage_jwt_en_avance' => 'L’horloge du serveur semble décalée de plus d’une minute. Vérifiez l’heure de Windows, puis relancez la connexion Google.',
            'jeton_jwt_expire', 'fournisseur_invalid_grant' => 'La demande Google a expiré ou a déjà été utilisée. Recommencez depuis le bouton « Continuer avec Google ».',
            'signature_jwt_invalide' => 'La vérification de sécurité Google a échoué. Recommencez la connexion depuis le site.',
            'audience_oauth_invalide', 'fournisseur_invalid_client', 'fournisseur_unauthorized_client' => 'La configuration Google de cette application ne correspond pas. Vérifiez le Client ID et l’URL de retour OAuth.',
            'emetteur_oauth_invalide', 'nonce_oauth_invalide', 'email_google_non_verifie', 'jeton_ou_identite_non_valide' => 'Google n’a pas pu valider les informations de cette connexion. Recommencez depuis le bouton du site.',
            'connexion_tls_ou_reseau', 'requete_http_sans_reponse' => 'Le serveur ne parvient pas à joindre Google. Vérifiez la connexion Internet, puis réessayez.',
            'certificats_google_reponse_invalide', 'configuration_ou_echange_invalide' => 'Le serveur n’a pas pu récupérer les certificats nécessaires pour vérifier Google. Vérifiez son accès HTTPS au service de certificats Google.',
            'dependance_signature_google_absente' => 'La dépendance nécessaire à la vérification de la signature Google est absente du serveur. Réinstallez les dépendances Composer puis réessayez.',
            'bundle_ca_absent', 'bundle_ca_inaccessible' => 'Le certificat CA configuré sur ce serveur est absent ou illisible.',
            'configuration_oauth_incomplete' => 'La configuration OAuth de Google est incomplète sur ce serveur.',
            default => str_starts_with($diagnostic, 'reponse_http_5')
                ? 'Le service Google est momentanément indisponible. Réessayez dans quelques instants.'
                : 'La connexion Google a échoué. Recommencez depuis le bouton du site.'
        };
    }

    private function rediriger(string $destination): void
    {
        header('Location: ' . Html::url($destination), true, 303);
    }
}
