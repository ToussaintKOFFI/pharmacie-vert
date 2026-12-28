<?php

declare(strict_types=1);

namespace App\Modules\Auth\Controllers;

use App\Core\Database;
use App\Exceptions\ErreurApplication;
use App\Helpers\ContextePublic;
use App\Helpers\Html;
use App\Helpers\JetonCsrf;
use App\Helpers\AdminAccess;
use App\Modules\Bibliotheque\Models\BibliothequeRepository;
use App\Modules\Auth\Models\ClientRepository;
use App\Modules\Auth\Models\GoogleOAuthRepository;
use App\Services\AuthentificationService;
use App\Services\ChangementMotDePasseService;
use App\Services\EmailPreferenceService;
use App\Services\EmailQueueService;
use App\Services\EmailTrackingService;
use App\Services\EmailVerificationService;
use App\Services\PhotoProfilService;
use App\Services\ReinitialisationMotDePasseService;

final class ClientAuthController
{
    public function index(): void
    {
        $utilisateurId = $this->utilisateurConnecteId();
        if ($utilisateurId === null) {
            header('Location: ' . Html::url('/client/connexion'), true, 303);
            return;
        }

        $connexion = Database::connexion();
        $depot = new ClientRepository($connexion);
        $profil = $depot->trouverProfil($utilisateurId);
        if ($profil === null) {
            $this->deconnecterSession();
            header('Location: ' . Html::url('/client/connexion'), true, 303);
            return;
        }
        $preferencesEmail = (new EmailPreferenceService($connexion))->charger($utilisateurId, (string) $profil['email']);
        $depotGoogle = new GoogleOAuthRepository($connexion);
        $googleAssociation = $depotGoogle->trouverAssociation($utilisateurId);
        $motDePasseConfigure = $depotGoogle->motDePasseConfigure($utilisateurId);
        $commandes = $depot->chargerCommandes($utilisateurId);
        $livres = (new BibliothequeRepository($connexion))->livresAccessibles($utilisateurId);
        $favoris = $connexion->prepare(
            "SELECT type_cible, cible_id, created_at
             FROM favoris_utilisateurs
             WHERE utilisateur_id = :id
             ORDER BY created_at DESC
             LIMIT 100"
        );
        $favoris->execute(['id' => $utilisateurId]);
        $parrainage = $connexion->prepare(
            'SELECT code, statut, recompense_attribuee, created_at
             FROM parrainages
             WHERE parrain_id = :id
             ORDER BY created_at DESC
             LIMIT 20'
        );
        $parrainage->execute(['id' => $utilisateurId]);
        $rendezVous = $connexion->prepare(
            'SELECT evenement.titre, evenement.slug, evenement.lieu, evenement.date_debut,
                    inscription.statut AS statut_inscription, inscription.created_at
             FROM inscriptions_evenements inscription
             INNER JOIN evenements evenement ON evenement.id = inscription.evenement_id
             WHERE inscription.utilisateur_id = :id
             ORDER BY evenement.date_debut ASC
             LIMIT 50'
        );
        $rendezVous->execute(['id' => $utilisateurId]);
        $avis = $connexion->prepare(
            'SELECT produit.nom AS produit_nom, avis.note, avis.commentaire, avis.statut, avis.created_at
             FROM avis_produits avis
             INNER JOIN produits produit ON produit.id = avis.produit_id
             WHERE avis.utilisateur_id = :id
             ORDER BY avis.created_at DESC
             LIMIT 50'
        );
        $avis->execute(['id' => $utilisateurId]);
        $formationsInscrites = $connexion->prepare(
            'SELECT formation.titre, inscription.statut, inscription.date_inscription,
                    formation.slug, session.date_debut
             FROM inscriptions_formations inscription
             INNER JOIN formations formation ON formation.id = inscription.formation_id
             LEFT JOIN sessions_formation session ON session.id = inscription.session_id
             WHERE inscription.utilisateur_id = :id
             ORDER BY inscription.date_inscription DESC'
        );
        $formationsInscrites->execute(['id' => $utilisateurId]);
        $abonnements = $connexion->prepare(
            'SELECT formule.nom AS formule_nom, abonnement.date_debut, abonnement.date_fin, abonnement.statut
             FROM abonnements abonnement
             INNER JOIN formules_abonnement formule ON formule.id = abonnement.formule_id
             WHERE abonnement.utilisateur_id = :id
             ORDER BY abonnement.created_at DESC'
        );
        $abonnements->execute(['id' => $utilisateurId]);
        $attestations = $connexion->prepare(
            'SELECT attestation.numero_attestation, attestation.date_delivrance, attestation.statut,
                    formation.titre AS formation_titre
             FROM attestations attestation
             INNER JOIN inscriptions_formations inscription ON inscription.id = attestation.inscription_id
             INNER JOIN formations formation ON formation.id = inscription.formation_id
             WHERE inscription.utilisateur_id = :id
             ORDER BY attestation.date_delivrance DESC'
        );
        $attestations->execute(['id' => $utilisateurId]);
        $reclamations = $connexion->prepare(
            'SELECT sujet, statut, created_at
             FROM reclamations
             WHERE utilisateur_id = :id
             ORDER BY created_at DESC
             LIMIT 50'
        );
        $reclamations->execute(['id' => $utilisateurId]);
        $fidelite = $connexion->prepare(
            'SELECT solde_points FROM comptes_fidelite WHERE utilisateur_id = :id'
        );
        $fidelite->execute(['id' => $utilisateurId]);
        $adressesLivraison = (new \App\Modules\Livraison\Models\AdresseLivraisonRepository($connexion))
            ->chargerPourUtilisateur($utilisateurId);
        $this->afficher('tableau-de-bord', $connexion, [
            'profil' => $profil,
            'commandes' => $commandes,
            'livres' => $livres,
            'favoris' => $favoris->fetchAll(),
            'parrainages' => $parrainage->fetchAll(),
            'rendezVous' => $rendezVous->fetchAll(),
            'avisClient' => $avis->fetchAll(),
            'formationsInscrites' => $formationsInscrites->fetchAll(),
            'attestations' => $attestations->fetchAll(),
            'abonnementsClient' => $abonnements->fetchAll(),
            'reclamations' => $reclamations->fetchAll(),
            'pointsFidelite' => (int) ($fidelite->fetchColumn() ?: 0),
            'adressesLivraison' => $adressesLivraison,
            'preferencesEmail' => $preferencesEmail,
            'googleAssociation' => $googleAssociation,
            'motDePasseConfigure' => $motDePasseConfigure,
            'jetonCsrf' => JetonCsrf::obtenir(),
            'erreurSecurite' => (string) ($_SESSION['erreur_securite_client'] ?? ''),
            'erreurFormulaire' => '',
            'messageFormulaire' => '',
        ]);
        unset($_SESSION['erreur_securite_client']);
    }

    public function connexion(): void
    {
        $this->traiterConnexion(false);
    }

    public function connexionAdministrateur(): void
    {
        $this->traiterConnexion(true);
    }

    public function motDePasseOublie(): void
    {
        header('Cache-Control: no-store, private');
        header('Referrer-Policy: no-referrer');
        $connexion = Database::connexion();
        $messageFormulaire = '';
        $erreurFormulaire = '';
        $emailReinitialisation = '';
        $utilisateurConnecteId = $this->utilisateurConnecteId();
        if ($utilisateurConnecteId !== null && ($_SESSION['type_connexion'] ?? '') === 'client') {
            $profilClient = (new ClientRepository($connexion))->trouverProfil($utilisateurConnecteId);
            $emailReinitialisation = is_string($profilClient['email'] ?? null)
                ? (string) $profilClient['email']
                : '';
        }
        $afficherReinitialisation = $this->autorisationReinitialisationValide();
        $afficherCodeOtp = !$afficherReinitialisation
            && ($_GET['verifier'] ?? '') === '1'
            && $this->courriel($_SESSION['courriel_otp_reinitialisation'] ?? null) !== null;
        if ($afficherReinitialisation) {
            $erreurFormulaire = (string) ($_SESSION['erreur_reinitialisation_client'] ?? '');
            unset($_SESSION['erreur_reinitialisation_client']);
        } elseif (isset($_SESSION['otp_reinitialisation_client'])) {
            unset($_SESSION['otp_reinitialisation_client']);
        } elseif (!$afficherCodeOtp) {
            unset($_SESSION['courriel_otp_reinitialisation']);
        }

        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            if (!JetonCsrf::estValide($_POST['_jeton_csrf'] ?? null)) {
                throw new ErreurApplication('La session a expiré. Actualisez la page puis réessayez.', 419);
            }

            $courriel = $this->courriel($_POST['email'] ?? null);
            if ($courriel !== null) {
                $emailReinitialisation = $courriel;
                $_SESSION['courriel_otp_reinitialisation'] = $courriel;
                (new ReinitialisationMotDePasseService($connexion))->demander($courriel);
                $afficherCodeOtp = true;
            } else {
                unset($_SESSION['courriel_otp_reinitialisation']);
                $erreurFormulaire = 'Saisissez une adresse courriel valide.';
            }
        }

        $this->afficher('mot-de-passe-oublie', $connexion, [
            'profil' => null,
            'commandes' => [],
            'jetonCsrf' => JetonCsrf::obtenir(),
            'erreurFormulaire' => $erreurFormulaire,
            'messageFormulaire' => $messageFormulaire,
            'afficherCodeOtp' => $afficherCodeOtp,
            'afficherReinitialisation' => $afficherReinitialisation,
            'emailReinitialisation' => $emailReinitialisation,
        ]);
    }

    public function verifierCodeOtp(): void
    {
        header('Cache-Control: no-store, private');
        header('Referrer-Policy: no-referrer');
        $connexion = Database::connexion();
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
            || !JetonCsrf::estValide($_POST['_jeton_csrf'] ?? null)) {
            throw new ErreurApplication('La session a expiré. Actualisez la page puis réessayez.', 419);
        }

        $courriel = $this->courriel($_SESSION['courriel_otp_reinitialisation'] ?? null);
        $codes = $_POST['code_otp'] ?? null;
        if (is_array($codes)) {
            $codeOtp = implode('', array_map(static fn ($chiffre): string => is_string($chiffre) ? $chiffre : '', $codes));
        } else {
            $codeOtp = is_string($codes) ? $codes : '';
        }

        $erreurFormulaire = '';
        if ($courriel === null) {
            $erreurFormulaire = 'Votre demande a expiré. Demandez un nouveau code.';
        } elseif (!preg_match('/^[0-9]{6}$/D', $codeOtp)) {
            $erreurFormulaire = 'Saisissez les 6 chiffres du code reçu.';
        } else {
            $utilisateurId = (new ReinitialisationMotDePasseService($connexion))->verifierCode($courriel, $codeOtp);
            if ($utilisateurId !== null && (new GoogleOAuthRepository($connexion))->estClientActif($utilisateurId)) {
                session_regenerate_id(true);
                unset($_SESSION['utilisateur_id'], $_SESSION['type_connexion']);
                unset($_SESSION['courriel_otp_reinitialisation']);
                $_SESSION['otp_reinitialisation_client'] = [
                    'utilisateur_id' => $utilisateurId,
                    'expire_le' => time() + 600,
                ];
                $_SESSION['_jeton_csrf'] = bin2hex(random_bytes(32));
                header('Location: ' . Html::url('/client/mot-de-passe-oublie?reinitialiser=1'), true, 303);
                return;
            }
            $erreurFormulaire = 'Le code est invalide, expiré ou bloqué. Demandez un nouveau code.';
        }

        $this->afficher('mot-de-passe-oublie', $connexion, [
            'profil' => null,
            'commandes' => [],
            'jetonCsrf' => JetonCsrf::obtenir(),
            'erreurFormulaire' => $erreurFormulaire,
            'messageFormulaire' => '',
            'afficherCodeOtp' => $courriel !== null,
            'afficherReinitialisation' => false,
        ]);
    }

    public function ajouterOuModifierMotDePasse(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
            || !JetonCsrf::estValide($_POST['_jeton_csrf'] ?? null)) {
            throw new ErreurApplication('La session a expiré. Actualisez la page puis réessayez.', 419);
        }
        $utilisateurId = $this->utilisateurConnecteId();
        $connexion = Database::connexion();
        if ($utilisateurId === null || ($_SESSION['type_connexion'] ?? '') !== 'client'
            || !(new GoogleOAuthRepository($connexion))->estClientActif($utilisateurId)) {
            throw new ErreurApplication('Connectez-vous à votre compte client pour gérer votre mot de passe.', 403);
        }

        try {
            (new ChangementMotDePasseService($connexion))->configurerOuChanger(
                $utilisateurId,
                $_POST['mot_de_passe_actuel'] ?? null,
                $_POST['nouveau_mot_de_passe'] ?? null,
                $_POST['confirmation_mot_de_passe'] ?? null
            );
        } catch (ErreurApplication $exception) {
            $_SESSION['erreur_securite_client'] = $exception->getMessage();
            header('Location: ' . Html::url('/client#securite-et-connexion'), true, 303);
            return;
        }

        (new ClientRepository($connexion))->journaliser(
            $utilisateurId,
            'mot_de_passe_modifie',
            'Ajout ou modification du mot de passe client.'
        );
        session_regenerate_id(true);
        $_SESSION['version_mot_de_passe_session'] = (new ClientRepository($connexion))->versionMotDePasse($utilisateurId);
        $_SESSION['_jeton_csrf'] = bin2hex(random_bytes(32));
        $_SESSION['message_client'] = 'Votre mot de passe a été enregistré avec succès.';
        header('Location: ' . Html::url('/client#securite-et-connexion'), true, 303);
    }

    public function reinitialiserMotDePasse(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
            || !JetonCsrf::estValide($_POST['_jeton_csrf'] ?? null)) {
            throw new ErreurApplication('La session a expiré. Actualisez la page puis réessayez.', 419);
        }
        $autorisation = $_SESSION['otp_reinitialisation_client'] ?? null;
        $utilisateurId = is_array($autorisation)
            ? filter_var($autorisation['utilisateur_id'] ?? null, FILTER_VALIDATE_INT)
            : false;
        if (!$this->autorisationReinitialisationValide()
            || $utilisateurId === false || $utilisateurId === null || $utilisateurId < 1) {
            unset($_SESSION['otp_reinitialisation_client']);
            $_SESSION['message_client'] = 'La demande de réinitialisation a expiré. Demandez un nouveau code.';
            header('Location: ' . Html::url('/client/mot-de-passe-oublie'), true, 303);
            return;
        }

        $connexion = Database::connexion();
        if (!(new GoogleOAuthRepository($connexion))->estClientActif((int) $utilisateurId)) {
            unset($_SESSION['otp_reinitialisation_client']);
            throw new ErreurApplication('Ce compte client est actuellement indisponible.', 403);
        }
        try {
            (new ChangementMotDePasseService($connexion))->reinitialiser(
                (int) $utilisateurId,
                $_POST['nouveau_mot_de_passe'] ?? null,
                $_POST['confirmation_mot_de_passe'] ?? null
            );
        } catch (ErreurApplication $exception) {
            $_SESSION['erreur_reinitialisation_client'] = $exception->getMessage();
            header('Location: ' . Html::url('/client/mot-de-passe-oublie?reinitialiser=1'), true, 303);
            return;
        }

        (new ClientRepository($connexion))->journaliser(
            (int) $utilisateurId,
            'mot_de_passe_reinitialise',
            'Réinitialisation du mot de passe après validation du code OTP.'
        );
        unset($_SESSION['otp_reinitialisation_client']);
        unset($_SESSION['courriel_otp_reinitialisation']);
        $_SESSION['_jeton_csrf'] = bin2hex(random_bytes(32));
        $_SESSION['message_client'] = 'Votre mot de passe a été réinitialisé. Vous pouvez maintenant vous connecter.';
        header('Location: ' . Html::url('/client/connexion'), true, 303);
    }

    public function verifierEmail(): void
    {
        header('Cache-Control: no-store, private');
        header('Referrer-Policy: no-referrer');
        $jeton = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'
            ? ($_POST['jeton'] ?? '')
            : ($_GET['jeton'] ?? '');
        $jeton = is_string($jeton) ? $jeton : '';
        $erreurFormulaire = '';
        $messageFormulaire = '';
        if (!preg_match('/^[a-f0-9]{64}$/', $jeton)) {
            $erreurFormulaire = 'Ce lien de vérification est invalide ou a expiré.';
            $jeton = '';
        } elseif (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            if (!JetonCsrf::estValide($_POST['_jeton_csrf'] ?? null)) {
                throw new ErreurApplication('La session a expiré. Actualisez la page puis réessayez.', 419);
            }
            if ((new EmailVerificationService(Database::connexion()))->verifier($jeton)) {
                $messageFormulaire = 'Votre adresse e-mail est maintenant vérifiée.';
                $jeton = '';
            } else {
                $erreurFormulaire = 'Ce lien de vérification est invalide ou a expiré.';
                $jeton = '';
            }
        }

        $this->afficher('verification-email', Database::connexion(), [
            'profil' => null,
            'commandes' => [],
            'jetonCsrf' => JetonCsrf::obtenir(),
            'erreurFormulaire' => $erreurFormulaire,
            'messageFormulaire' => $messageFormulaire,
            'jetonVerification' => $jeton,
        ]);
    }

    public function modifierPreferencesCommunication(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !JetonCsrf::estValide($_POST['_jeton_csrf'] ?? null)) {
            throw new ErreurApplication('La session a expiré. Actualisez la page puis réessayez.', 419);
        }
        $utilisateurId = $this->utilisateurConnecteId();
        if ($utilisateurId === null) {
            throw new ErreurApplication('Veuillez vous connecter.', 403);
        }
        $connexion = Database::connexion();
        $profil = (new ClientRepository($connexion))->trouverProfil($utilisateurId);
        if ($profil === null) {
            throw new ErreurApplication('Compte client introuvable.', 404);
        }
        (new EmailPreferenceService($connexion))->enregistrer(
            $utilisateurId,
            (string) $profil['email'],
            is_array($_POST['preferences'] ?? null) ? $_POST['preferences'] : []
        );
        $_SESSION['message_client'] = 'Vos préférences de communication ont été enregistrées.';
        header('Location: ' . Html::url('/client#preferences-communication'), true, 303);
    }

    public function genererParrainage(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
            || !JetonCsrf::estValide($_POST['_jeton_csrf'] ?? null)) {
            throw new ErreurApplication('La session a expiré. Actualisez la page puis réessayez.', 419);
        }
        $utilisateurId = $this->utilisateurConnecteId();
        if ($utilisateurId === null) {
            throw new ErreurApplication('Veuillez vous connecter.', 403);
        }
        $connexion = Database::connexion();
        $existant = $connexion->prepare(
            "SELECT code FROM parrainages
             WHERE parrain_id = :id AND statut = 'invite'
             ORDER BY created_at DESC LIMIT 1"
        );
        $existant->execute(['id' => $utilisateurId]);
        $code = $existant->fetchColumn();
        if ($code === false) {
            $code = 'PV-' . strtoupper(bin2hex(random_bytes(5)));
            $insert = $connexion->prepare(
                "INSERT INTO parrainages (parrain_id, code, statut)
                 VALUES (:parrain_id, :code, 'invite')"
            );
            $insert->execute(['parrain_id' => $utilisateurId, 'code' => $code]);
        }
        $_SESSION['message_client'] = 'Votre code de parrainage est ' . $code . '.';
        header('Location: ' . Html::url('/client'), true, 303);
        exit;
    }

    public function modifierFavori(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
            || !JetonCsrf::estValide($_POST['_jeton_csrf'] ?? null)) {
            throw new ErreurApplication('La session a expiré. Actualisez la page puis réessayez.', 419);
        }
        $utilisateurId = $this->utilisateurConnecteId();
        if ($utilisateurId === null) {
            throw new ErreurApplication('Veuillez vous connecter.', 403);
        }
        $type = (string) ($_POST['type_cible'] ?? '');
        $cibleId = filter_var($_POST['cible_id'] ?? null, FILTER_VALIDATE_INT);
        if (!in_array($type, ['produit','formation','livre','article','plante'], true)
            || $cibleId === false || (int) $cibleId < 1) {
            throw new ErreurApplication('Favori invalide.', 422);
        }
        $connexion = Database::connexion();
        $select = $connexion->prepare(
            'SELECT 1 FROM favoris_utilisateurs
             WHERE utilisateur_id = :utilisateur_id
               AND type_cible = :type_cible
               AND cible_id = :cible_id'
        );
        $select->execute([
            'utilisateur_id' => $utilisateurId,
            'type_cible' => $type,
            'cible_id' => (int) $cibleId,
        ]);
        if ($select->fetchColumn() !== false) {
            $delete = $connexion->prepare(
                'DELETE FROM favoris_utilisateurs
                 WHERE utilisateur_id = :utilisateur_id
                   AND type_cible = :type_cible
                   AND cible_id = :cible_id'
            );
            $delete->execute([
                'utilisateur_id' => $utilisateurId,
                'type_cible' => $type,
                'cible_id' => (int) $cibleId,
            ]);
            $_SESSION['message_client'] = 'Favori retiré.';
        } else {
            $insert = $connexion->prepare(
                'INSERT INTO favoris_utilisateurs
                 (utilisateur_id, type_cible, cible_id)
                 VALUES (:utilisateur_id, :type_cible, :cible_id)'
            );
            $insert->execute([
                'utilisateur_id' => $utilisateurId,
                'type_cible' => $type,
                'cible_id' => (int) $cibleId,
            ]);
            $_SESSION['message_client'] = 'Favori ajouté.';
        }
        $retour = (string) ($_POST['retour'] ?? '/client');
        if (!str_starts_with($retour, '/') || str_starts_with($retour, '//')) {
            $retour = '/client';
        }
        header('Location: ' . Html::url($retour), true, 303);
        exit;
    }

    public function desabonnement(): void
    {
        header('Cache-Control: no-store, private');
        header('Referrer-Policy: no-referrer');
        $connexion = Database::connexion();
        $jeton = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'
            ? ($_POST['jeton'] ?? '')
            : ($_GET['jeton'] ?? '');
        $jeton = is_string($jeton) ? $jeton : '';
        $suivi = new EmailTrackingService($connexion);
        $erreurFormulaire = '';
        $messageFormulaire = '';
        $preference = null;
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            if (!JetonCsrf::estValide($_POST['_jeton_csrf'] ?? null)) {
                throw new ErreurApplication('La session a expiré. Actualisez la page puis réessayez.', 419);
            }
            if ($suivi->desabonner($jeton)) {
                $messageFormulaire = 'Votre désabonnement a été enregistré.';
                $jeton = '';
            } else {
                $erreurFormulaire = 'Ce lien de désabonnement est invalide ou a déjà été utilisé.';
                $jeton = '';
            }
        } else {
            $preference = $suivi->validerJetonDesabonnement($jeton);
            if ($preference === null) {
                $erreurFormulaire = 'Ce lien de désabonnement est invalide ou a expiré.';
                $jeton = '';
            }
        }
        $this->afficher('desabonnement-email', $connexion, [
            'profil' => null,
            'commandes' => [],
            'jetonCsrf' => JetonCsrf::obtenir(),
            'erreurFormulaire' => $erreurFormulaire,
            'messageFormulaire' => $messageFormulaire,
            'jetonDesabonnement' => $jeton,
            'preferenceDesabonnement' => $preference,
        ]);
    }

    private function traiterConnexion(bool $administrateur): void
    {
        $connexion = Database::connexion();
        $depot = new ClientRepository($connexion);
        if (!$administrateur && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
            $destinationRetour = match ($_GET['retour'] ?? '') {
                'panier' => '/panier',
                'commande-livre' => '/commande-livre',
                default => null,
            };
            if ($destinationRetour !== null) {
                $_SESSION['retour_apres_auth'] = $destinationRetour;
            }
        }
        if (!$administrateur && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
            $utilisateurId = $this->utilisateurConnecteId();
            if ($utilisateurId !== null) {
                if ($depot->trouverProfil($utilisateurId) === null) {
                    $this->deconnecterSession();
                } else {
                    header('Location: ' . Html::url($this->destinationApresConnexion('/client')), true, 303);
                    return;
                }
            }
        }
        if ($administrateur && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
            $utilisateurId = $this->utilisateurConnecteId();
            if ($utilisateurId !== null && ($_SESSION['type_connexion'] ?? '') === 'administrateur') {
                if ($depot->trouverProfil($utilisateurId) === null) {
                    $this->deconnecterSession();
                } elseif (AdminAccess::estAdministrateur($connexion, $utilisateurId)) {
                    header('Location: ' . Html::url('/admin'), true, 303);
                    return;
                } else {
                    $destination = $this->destinationApresConnexion('/client');
                    header('Location: ' . Html::url($destination), true, 303);
                    return;
                }
            }
        }

        $erreurFormulaire = '';
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            if (!JetonCsrf::estValide($_POST['_jeton_csrf'] ?? null)) {
                throw new ErreurApplication('La session a expiré. Actualisez la page puis réessayez.', 419);
            }
            \App\Services\ClientMfaService::effacerDefiConnexion();
            $courriel = $this->courriel($_POST['email'] ?? null);
            $motDePasse = $_POST['mot_de_passe'] ?? null;
            if ($courriel === null || !is_string($motDePasse) || $motDePasse === ''
                || ($administrateur && strlen($motDePasse) > 200)) {
                $erreurFormulaire = 'Adresse courriel ou mot de passe invalide.';
            } else {
                $adresseIp = ClientRepository::adresseIp();
                if ($depot->tentativesEchouees($courriel, $adresseIp) >= 8) {
                    $erreurFormulaire = 'Trop de tentatives. Réessayez dans quelques minutes.';
                    http_response_code(429);
                } else {
                    $resultat = (new AuthentificationService($connexion))->verifier(
                        $courriel,
                        $motDePasse,
                        $administrateur
                    );
                    $utilisateur = $resultat['utilisateur'];
                    $authentifie = $resultat['authentifie'];
                    $depot->enregistrerTentative($courriel, $adresseIp, $authentifie);
                    if ($authentifie) {
                        $utilisateurId = (int) $utilisateur['id'];
                        if ($administrateur) {
                            session_regenerate_id(true);
                            $_SESSION['pending_admin_id'] = $utilisateurId;
                            $_SESSION['pending_admin_email'] = (string) $utilisateur['email'];
                            $_SESSION['pending_admin_ip'] = $adresseIp;
                            $mfaActive = (int) ($utilisateur['mfa_actif'] ?? 0) === 1
                                && is_string($utilisateur['mfa_secret'] ?? null)
                                && $utilisateur['mfa_secret'] !== '';
                            $_SESSION['mfa_enrolement_initial'] = !$mfaActive;
                            if (!$mfaActive) {
                                $_SESSION['mfa_secret_temporaire'] = \App\Services\TotpService::secret();
                            } else {
                                unset($_SESSION['mfa_secret_temporaire']);
                            }
                            $_SESSION['_jeton_csrf'] = bin2hex(random_bytes(32));
                            header('Location: ' . Html::url('/admin/mfa'), true, 303);
                            return;
                        }
                        if (\App\Services\ClientMfaService::estActive($utilisateur)) {
                            \App\Services\ClientMfaService::demarrerDefiConnexion(
                                $utilisateurId,
                                (string) $utilisateur['email'],
                                $adresseIp,
                                'mot_de_passe'
                            );
                            header('Location: ' . Html::url('/client/mfa'), true, 303);
                            return;
                        }
                        if (!$administrateur) {
                            $this->associerPanierInvite($connexion, $utilisateurId);
                        }
                        $depot->enregistrerConnexion($utilisateurId);
                        $depot->journaliser(
                            $utilisateurId,
                            $administrateur ? 'connexion_admin_reussie' : 'connexion_reussie',
                            $administrateur ? 'Connexion administrateur réussie.' : 'Connexion client réussie.'
                        );
                        session_regenerate_id(true);
                        $_SESSION['utilisateur_id'] = $utilisateurId;
                        $_SESSION['type_connexion'] = $administrateur ? 'administrateur' : 'client';
                        if (!$administrateur) {
                            $_SESSION['version_mot_de_passe_session'] = $depot->versionMotDePasse($utilisateurId);
                        }
                        $_SESSION['_jeton_csrf'] = bin2hex(random_bytes(32));
                        if ($administrateur) {
                            $_SESSION['transition_connexion_admin'] = true;
                        }
                        $destination = $administrateur
                            ? '/admin'
                            : $this->destinationApresConnexion('/client');
                        header('Location: ' . Html::url($destination), true, 303);
                        return;
                    }
                    $depot->journaliser(
                        $utilisateur !== null ? (int) $utilisateur['id'] : null,
                        $administrateur ? 'connexion_admin_echouee' : 'connexion_echouee',
                        $administrateur
                            ? 'Une tentative de connexion administrateur a échoué.'
                            : 'Une tentative de connexion a échoué.'
                    );
                    $erreurFormulaire = 'Adresse courriel ou mot de passe invalide.';
                }
            }
        }

        if ($administrateur) {
            $this->afficherConnexionAdministrateur($erreurFormulaire);
            return;
        }

        $this->afficher('connexion', $connexion, [
            'profil' => null,
            'commandes' => [],
            'jetonCsrf' => JetonCsrf::obtenir(),
            'erreurFormulaire' => $erreurFormulaire,
            'messageFormulaire' => '',
        ]);
    }

    public function mfaClient(): void
    {
        header('Cache-Control: no-store, private');
        header('Referrer-Policy: no-referrer');
        $connexion = Database::connexion();
        $depot = new ClientRepository($connexion);
        $pendingId = filter_var($_SESSION['pending_client_id'] ?? null, FILTER_VALIDATE_INT);
        $startedAt = filter_var($_SESSION['pending_client_started_at'] ?? null, FILTER_VALIDATE_INT);
        if ($pendingId === false || $pendingId === null || $pendingId < 1
            || $startedAt === false || $startedAt === null || $startedAt + 600 < time()) {
            \App\Services\ClientMfaService::effacerDefiConnexion();
            $_SESSION['message_client'] = 'La vérification a expiré. Connectez-vous de nouveau.';
            header('Location: ' . Html::url('/client/connexion'), true, 303);
            return;
        }

        $selection = $connexion->prepare(
            "SELECT id, email, statut, mfa_secret, mfa_actif
             FROM utilisateurs WHERE id = :id LIMIT 1"
        );
        $selection->execute(['id' => (int) $pendingId]);
        $utilisateur = $selection->fetch(\PDO::FETCH_ASSOC);
        if (!$utilisateur || $utilisateur['statut'] !== 'actif'
            || !\App\Services\ClientMfaService::estActive($utilisateur)) {
            \App\Services\ClientMfaService::effacerDefiConnexion();
            $_SESSION['message_client'] = 'La connexion n’a pas pu être terminée. Recommencez.';
            header('Location: ' . Html::url('/client/connexion'), true, 303);
            return;
        }

        $email = (string) $utilisateur['email'];
        $adresseIp = ClientRepository::adresseIp();
        if ($depot->tentativesEchouees($email, $adresseIp) >= 8) {
            \App\Services\ClientMfaService::effacerDefiConnexion();
            $_SESSION['message_client'] = 'Trop de tentatives. Réessayez dans quelques minutes.';
            header('Location: ' . Html::url('/client/connexion'), true, 303);
            return;
        }

        $erreurFormulaire = '';
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            if (!JetonCsrf::estValide($_POST['_jeton_csrf'] ?? null)) {
                throw new ErreurApplication('La session a expiré. Actualisez la page puis réessayez.', 419);
            }
            $code = $_POST['code'] ?? null;
            $code = is_string($code) ? trim($code) : '';
            if (!\App\Services\TotpService::verifier((string) $utilisateur['mfa_secret'], $code)) {
                $depot->enregistrerTentative($email, $adresseIp, false);
                $depot->journaliser((int) $pendingId, 'mfa_client_echec', 'Échec de vérification MFA lors d’une connexion client.');
                $erreurFormulaire = 'Le code est invalide. Réessayez.';
            } else {
                $depot->enregistrerTentative($email, $adresseIp, true);
                $this->associerPanierInvite($connexion, (int) $pendingId);
                $depot->enregistrerConnexion((int) $pendingId);
                $depot->journaliser(
                    (int) $pendingId,
                    'connexion_reussie',
                    'Connexion client réussie après validation MFA.'
                );
                session_regenerate_id(true);
                \App\Services\ClientMfaService::effacerDefiConnexion();
                $_SESSION['utilisateur_id'] = (int) $pendingId;
                $_SESSION['type_connexion'] = 'client';
                $_SESSION['version_mot_de_passe_session'] = $depot->versionMotDePasse((int) $pendingId);
                $_SESSION['_jeton_csrf'] = bin2hex(random_bytes(32));
                header('Location: ' . Html::url($this->destinationApresConnexion('/client')), true, 303);
                return;
            }
        }

        $this->afficher('mfa-client', $connexion, [
            'profil' => null,
            'commandes' => [],
            'jetonCsrf' => JetonCsrf::obtenir(),
            'erreurFormulaire' => $erreurFormulaire,
            'messageFormulaire' => '',
        ]);
    }

    public function demarrerConfigurationMfaClient(): void
    {
        header('Cache-Control: no-store, private');
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
            || !JetonCsrf::estValide($_POST['_jeton_csrf'] ?? null)) {
            throw new ErreurApplication('La session a expiré. Actualisez la page puis réessayez.', 419);
        }
        $utilisateurId = $this->utilisateurConnecteId();
        if ($utilisateurId === null || ($_SESSION['type_connexion'] ?? '') !== 'client') {
            throw new ErreurApplication('Connectez-vous à votre compte client pour configurer cette protection.', 403);
        }
        $connexion = Database::connexion();
        $profil = (new ClientRepository($connexion))->trouverProfil($utilisateurId);
        if ($profil === null) {
            throw new ErreurApplication('Le compte client est introuvable.', 403);
        }
        if ((int) ($profil['mfa_actif'] ?? 0) === 1) {
            $_SESSION['message_client'] = 'La double authentification est déjà activée.';
            header('Location: ' . Html::url('/client#securite-et-connexion'), true, 303);
            return;
        }

        $_SESSION['configuration_mfa_client'] = [
            'utilisateur_id' => $utilisateurId,
            'secret' => \App\Services\TotpService::secret(),
            'expire_le' => time() + 600,
        ];
        header('Location: ' . Html::url('/client/securite/mfa'), true, 303);
    }

    public function configurationMfaClient(): void
    {
        header('Cache-Control: no-store, private');
        header('Referrer-Policy: no-referrer');
        $utilisateurId = $this->utilisateurConnecteId();
        if ($utilisateurId === null || ($_SESSION['type_connexion'] ?? '') !== 'client') {
            throw new ErreurApplication('Connectez-vous à votre compte client pour configurer cette protection.', 403);
        }
        $connexion = Database::connexion();
        $profil = (new ClientRepository($connexion))->trouverProfil($utilisateurId);
        if ($profil === null) {
            throw new ErreurApplication('Le compte client est introuvable.', 403);
        }
        if ((int) ($profil['mfa_actif'] ?? 0) === 1) {
            $_SESSION['message_client'] = 'La double authentification est déjà activée.';
            header('Location: ' . Html::url('/client#securite-et-connexion'), true, 303);
            return;
        }
        $configuration = $this->configurationMfaClientSession($utilisateurId);
        if ($configuration === null) {
            $_SESSION['message_client'] = 'La configuration a expiré. Relancez-la depuis votre profil.';
            header('Location: ' . Html::url('/client#securite-et-connexion'), true, 303);
            return;
        }

        $erreurFormulaire = (string) ($_SESSION['erreur_configuration_mfa_client'] ?? '');
        unset($_SESSION['erreur_configuration_mfa_client']);
        $this->afficher('configuration-mfa-client', $connexion, [
            'profil' => null,
            'commandes' => [],
            'jetonCsrf' => JetonCsrf::obtenir(),
            'erreurFormulaire' => $erreurFormulaire,
            'messageFormulaire' => '',
            'secretMfaClient' => $configuration['secret'],
            'qrMfaClient' => \App\Services\TotpService::qrCodeDataUri($configuration['secret'], (string) $profil['email']),
        ]);
    }

    public function activerMfaClient(): void
    {
        header('Cache-Control: no-store, private');
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
            || !JetonCsrf::estValide($_POST['_jeton_csrf'] ?? null)) {
            throw new ErreurApplication('La session a expiré. Actualisez la page puis réessayez.', 419);
        }
        $utilisateurId = $this->utilisateurConnecteId();
        if ($utilisateurId === null || ($_SESSION['type_connexion'] ?? '') !== 'client') {
            throw new ErreurApplication('Connectez-vous à votre compte client pour configurer cette protection.', 403);
        }
        $configuration = $this->configurationMfaClientSession($utilisateurId);
        if ($configuration === null) {
            $_SESSION['message_client'] = 'La configuration a expiré. Relancez-la depuis votre profil.';
            header('Location: ' . Html::url('/client#securite-et-connexion'), true, 303);
            return;
        }

        $connexion = Database::connexion();
        $depot = new ClientRepository($connexion);
        $profil = $depot->trouverProfil($utilisateurId);
        if ($profil === null) {
            unset($_SESSION['configuration_mfa_client']);
            throw new ErreurApplication('Le compte client est introuvable.', 403);
        }
        if ((int) ($profil['mfa_actif'] ?? 0) === 1) {
            unset($_SESSION['configuration_mfa_client']);
            $_SESSION['message_client'] = 'La double authentification est déjà activée.';
            header('Location: ' . Html::url('/client#securite-et-connexion'), true, 303);
            return;
        }

        $code = $_POST['code'] ?? null;
        $code = is_string($code) ? trim($code) : '';
        if (!\App\Services\TotpService::verifier($configuration['secret'], $code)) {
            $_SESSION['erreur_configuration_mfa_client'] = 'Le code est invalide. Réessayez.';
            header('Location: ' . Html::url('/client/securite/mfa'), true, 303);
            return;
        }

        $miseAJour = $connexion->prepare(
            "UPDATE utilisateurs SET mfa_secret = :secret, mfa_actif = 1
             WHERE id = :id AND statut = 'actif' AND mfa_actif = 0"
        );
        $miseAJour->execute(['secret' => $configuration['secret'], 'id' => $utilisateurId]);
        if ($miseAJour->rowCount() !== 1) {
            unset($_SESSION['configuration_mfa_client']);
            throw new ErreurApplication('La configuration MFA a changé. Rechargez votre profil et réessayez.', 409);
        }

        $depot->journaliser($utilisateurId, 'mfa_client_activee', 'Activation de la double authentification client.');
        unset($_SESSION['configuration_mfa_client'], $_SESSION['erreur_configuration_mfa_client']);
        session_regenerate_id(true);
        $_SESSION['_jeton_csrf'] = bin2hex(random_bytes(32));
        $_SESSION['message_client'] = 'La double authentification est activée. Elle sera demandée à vos prochaines connexions.';
        header('Location: ' . Html::url('/client#securite-et-connexion'), true, 303);
    }

    public function inscription(): void
    {
        $connexion = Database::connexion();
        $erreurFormulaire = '';
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            if (!JetonCsrf::estValide($_POST['_jeton_csrf'] ?? null)) {
                throw new ErreurApplication('La session a expiré. Actualisez la page puis réessayez.', 419);
            }
            $nom = $this->texte($_POST['nom'] ?? null, 100);
            $prenom = $this->texte($_POST['prenom'] ?? null, 100);
            $courriel = $this->courriel($_POST['email'] ?? null);
            $telephone = $this->texte($_POST['telephone'] ?? '', 30, true);
            $motDePasse = $_POST['mot_de_passe'] ?? null;
            $longueurMotDePasse = is_string($motDePasse) ? preg_match_all('/./us', $motDePasse) : false;
            if ($nom === null || $prenom === null || $courriel === null || $telephone === null
                || $longueurMotDePasse === false || $longueurMotDePasse < 8 || strlen($motDePasse) > 200
                || ($telephone !== '' && !preg_match('/^\+?[0-9\s().-]{6,30}$/', $telephone))) {
                $erreurFormulaire = 'Vérifiez les informations saisies. Le mot de passe doit comporter au moins 8 caractères.';
            } elseif ((new ClientRepository($connexion))->trouverParCourriel($courriel) !== null) {
                $erreurFormulaire = 'Cette adresse courriel est déjà associée à un compte.';
            } else {
                $depot = new ClientRepository($connexion);
                try {
                    $utilisateurId = $depot->creerClient(
                        $nom,
                        $prenom,
                        $courriel,
                        $telephone,
                        password_hash($motDePasse, PASSWORD_DEFAULT)
                    );
                } catch (\PDOException $exception) {
                    if ($exception->getCode() !== '23000') {
                        throw $exception;
                    }
                    $erreurFormulaire = 'Cette adresse courriel est déjà associée à un compte.';
                    $utilisateurId = null;
                }
                if ($utilisateurId !== null) {
                    $this->associerPanierInvite($connexion, $utilisateurId);
                    $depot->journaliser($utilisateurId, 'compte_cree', 'Création d’un compte client.');
                    try {
                        (new EmailVerificationService($connexion))->programmerEmailsBienvenue($utilisateurId);
                    } catch (\Throwable $exception) {
                        error_log('Les e-mails de bienvenue et de vérification n’ont pas été mis en file.');
                    }
                    session_regenerate_id(true);
                    $_SESSION['utilisateur_id'] = $utilisateurId;
                    $_SESSION['type_connexion'] = 'client';
                    $_SESSION['version_mot_de_passe_session'] = $depot->versionMotDePasse($utilisateurId);
                    $_SESSION['_jeton_csrf'] = bin2hex(random_bytes(32));
                    header('Location: ' . Html::url($this->destinationApresConnexion('/client')), true, 303);
                    return;
                }
            }
        }

        $this->afficher('inscription', $connexion, [
            'profil' => null,
            'commandes' => [],
            'jetonCsrf' => JetonCsrf::obtenir(),
            'erreurFormulaire' => $erreurFormulaire,
            'messageFormulaire' => '',
        ]);
    }

    public function modifierProfil(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
            || !JetonCsrf::estValide($_POST['_jeton_csrf'] ?? null)) {
            throw new ErreurApplication('La session a expiré. Actualisez la page puis réessayez.', 419);
        }
        $utilisateurId = $this->utilisateurConnecteId();
        if ($utilisateurId === null) {
            throw new ErreurApplication('Veuillez vous connecter.', 403);
        }
        $nom = $this->texte($_POST['nom'] ?? null, 100);
        $prenom = $this->texte($_POST['prenom'] ?? null, 100);
        $telephone = $this->texte($_POST['telephone'] ?? '', 30, true);
        if ($nom === null || $prenom === null || $telephone === null) {
            throw new ErreurApplication('Les informations du profil sont invalides.', 422);
        }
        $photo = (new PhotoProfilService())->televerser($_FILES['photo'] ?? null);
        $connexion = Database::connexion();
        $profilAvantRequete = $connexion->prepare(
            'SELECT nom, prenom, telephone, photo, email FROM utilisateurs WHERE id = :id AND statut = \'actif\' LIMIT 1'
        );
        $profilAvantRequete->execute(['id' => $utilisateurId]);
        $profilAvant = $profilAvantRequete->fetch(\PDO::FETCH_ASSOC);
        if (!$profilAvant) {
            throw new ErreurApplication('Compte client introuvable.', 404);
        }
        $update = $connexion->prepare(
            'UPDATE utilisateurs
             SET nom = :nom, prenom = :prenom, telephone = :telephone, photo = COALESCE(:photo, photo)
             WHERE id = :id AND statut = "actif"'
        );
        $update->execute([
            'nom' => $nom,
            'prenom' => $prenom,
            'telephone' => $telephone !== '' ? $telephone : null,
            'photo' => $photo,
            'id' => $utilisateurId,
        ]);
        if ($profilAvant['nom'] !== $nom || $profilAvant['prenom'] !== $prenom
            || (string) ($profilAvant['telephone'] ?? '') !== $telephone
            || ($photo !== null && $profilAvant['photo'] !== $photo)) {
            try {
                (new EmailQueueService($connexion))->mettreEnFile(
                    (string) $profilAvant['email'],
                    'profil_modifie',
                    [
                        'prenom' => $prenom,
                        'lien_compte' => rtrim((string) ($_ENV['APP_URL'] ?? getenv('APP_URL') ?: ''), '/') . '/client',
                    ],
                    'transactionnel',
                    $utilisateurId,
                    hash('sha256', 'profil:' . $utilisateurId . ':' . bin2hex(random_bytes(12)))
                );
            } catch (\Throwable $exception) {
                error_log('La confirmation de modification du profil n’a pas été mise en file.');
            }
        }
        (new ClientRepository($connexion))->journaliser(
            $utilisateurId,
            'profil_modifie',
            $photo !== null ? 'Modification du profil client et de sa photo.' : 'Modification du profil client.'
        );
        $_SESSION['message_client'] = $photo !== null
            ? 'Votre profil et votre photo ont été mis à jour.'
            : 'Votre profil a été mis à jour.';
        header('Location: ' . Html::url('/client'), true, 303);
    }

    public function enregistrerAdresseLivraison(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
            || !JetonCsrf::estValide($_POST['_jeton_csrf'] ?? null)) {
            throw new ErreurApplication('La session a expiré. Actualisez la page puis réessayez.', 419);
        }
        if (($_SESSION['type_connexion'] ?? 'client') !== 'client') {
            throw new ErreurApplication('Veuillez vous connecter avec un compte client.', 403);
        }
        $utilisateurId = $this->utilisateurConnecteId();
        if ($utilisateurId === null) {
            throw new ErreurApplication('Veuillez vous connecter.', 403);
        }

        $adresseIdBrute = trim((string) ($_POST['adresse_id'] ?? ''));
        $adresseId = $adresseIdBrute === '' ? null : filter_var(
            $adresseIdBrute,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        if ($adresseId === false) {
            throw new ErreurApplication('L’adresse sélectionnée est invalide.', 422);
        }

        $nom = $this->texte($_POST['nom_destinataire'] ?? null, 150);
        $telephone = $this->texte($_POST['telephone'] ?? null, 30);
        $pays = $this->texte($_POST['pays'] ?? null, 100);
        $ville = $this->texte($_POST['ville'] ?? null, 100);
        $commune = $this->texte($_POST['commune'] ?? null, 100);
        $quartier = $this->texte($_POST['quartier'] ?? '', 150, true);
        $adresseComplete = $this->texte($_POST['adresse_complete'] ?? null, 2000);
        $codePostal = $this->texte($_POST['code_postal'] ?? '', 20, true);
        $googlePlaceId = $this->texte($_POST['google_place_id'] ?? '', 255, true);
        if ($nom === null || $telephone === null || $pays === null || $ville === null
            || $commune === null || $quartier === null || $adresseComplete === null
            || $codePostal === null || $googlePlaceId === null) {
            throw new ErreurApplication('Vérifiez les champs obligatoires de cette adresse.', 422);
        }

        $latitudeBrute = trim((string) ($_POST['latitude'] ?? ''));
        $longitudeBrute = trim((string) ($_POST['longitude'] ?? ''));
        $latitude = $latitudeBrute === '' ? null : filter_var($latitudeBrute, FILTER_VALIDATE_FLOAT);
        $longitude = $longitudeBrute === '' ? null : filter_var($longitudeBrute, FILTER_VALIDATE_FLOAT);
        if (($latitude === null) !== ($longitude === null)
            || $latitude === false || $longitude === false
            || ($latitude !== null && ((float) $latitude < -90 || (float) $latitude > 90))
            || ($longitude !== null && ((float) $longitude < -180 || (float) $longitude > 180))) {
            throw new ErreurApplication('Les coordonnées de cette adresse sont invalides.', 422);
        }

        $depotAdresses = new \App\Modules\Livraison\Models\AdresseLivraisonRepository(Database::connexion());
        if ($adresseId !== null && $depotAdresses->trouverPourUtilisateur($utilisateurId, (int) $adresseId) === null) {
            throw new ErreurApplication('Cette adresse n’appartient pas à votre compte.', 404);
        }
        $depotAdresses->enregistrer($utilisateurId, [
            'nom_destinataire' => $nom,
            'telephone' => $telephone,
            'pays' => $pays,
            'ville' => $ville,
            'commune' => $commune,
            'quartier' => $quartier,
            'adresse_complete' => $adresseComplete,
            'code_postal' => $codePostal,
            'adresse_par_defaut' => ($_POST['adresse_par_defaut'] ?? '') === '1',
            'latitude' => $latitude === null ? null : (float) $latitude,
            'longitude' => $longitude === null ? null : (float) $longitude,
            'google_place_id' => $googlePlaceId,
        ], $adresseId === null ? null : (int) $adresseId);

        $_SESSION['message_client'] = 'Votre adresse de livraison a été enregistrée.';
        header('Location: ' . Html::url('/client#mes-adresses'), true, 303);
        exit;
    }

    public function supprimerAdresseLivraison(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
            || !JetonCsrf::estValide($_POST['_jeton_csrf'] ?? null)) {
            throw new ErreurApplication('La session a expiré. Actualisez la page puis réessayez.', 419);
        }
        if (($_SESSION['type_connexion'] ?? 'client') !== 'client') {
            throw new ErreurApplication('Veuillez vous connecter avec un compte client.', 403);
        }
        $utilisateurId = $this->utilisateurConnecteId();
        $adresseId = filter_var($_POST['adresse_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($utilisateurId === null || $adresseId === false) {
            throw new ErreurApplication('L’adresse sélectionnée est invalide.', 422);
        }
        if (!(new \App\Modules\Livraison\Models\AdresseLivraisonRepository(Database::connexion()))
            ->supprimer($utilisateurId, (int) $adresseId)) {
            throw new ErreurApplication('Cette adresse n’appartient pas à votre compte.', 404);
        }

        $_SESSION['message_client'] = 'L’adresse de livraison a été supprimée.';
        header('Location: ' . Html::url('/client#mes-adresses'), true, 303);
        exit;
    }

    public function deconnexion(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !JetonCsrf::estValide($_POST['_jeton_csrf'] ?? null)) {
            throw new ErreurApplication('La session a expiré. Actualisez la page puis réessayez.', 419);
        }
        $utilisateurId = $this->utilisateurConnecteId();
        $connexion = Database::connexion();
        $estAdministrateur = ($_SESSION['type_connexion'] ?? '') === 'administrateur'
            || ($utilisateurId !== null && AdminAccess::estAdministrateur($connexion, $utilisateurId));
        if ($utilisateurId !== null) {
            (new ClientRepository($connexion))->journaliser(
                $utilisateurId,
                'deconnexion',
                'Déconnexion.'
            );
        }
        $this->deconnecterSession();
        header('Location: ' . Html::url($estAdministrateur ? '/admin/connexion' : '/client/connexion'), true, 303);
    }

    private function afficherConnexionAdministrateur(string $erreurFormulaire): void
    {
        $jetonCsrf = JetonCsrf::obtenir();
        ob_start();
        require dirname(__DIR__) . '/views/auth/connexion-administrateur.php';
        echo (string) ob_get_clean();
    }

    private function afficher(string $mode, \PDO $connexion, array $donneesPage): void
    {
        [
            'parametres' => $parametres,
            'logo' => $logo,
            'telephone' => $telephone,
            'telephoneLien' => $telephoneLien,
            'emailContact' => $emailContact,
            'lienWhatsApp' => $lienWhatsApp,
            'nombreArticlesPanier' => $nombreArticlesPanier,
            'termeRecherche' => $termeRecherche,
        ] = ContextePublic::charger($connexion);
        $donnees = ['banniere' => null];
        $titre = match ($mode) {
            'inscription' => 'Créer un compte | La Pharmacie Verte',
            'tableau-de-bord' => 'Mon espace client | La Pharmacie Verte',
            'mfa-client' => 'Double authentification | La Pharmacie Verte',
            'configuration-mfa-client' => 'Configurer la double authentification | La Pharmacie Verte',
            'mot-de-passe-oublie' => 'Récupérer mon compte | La Pharmacie Verte',
            'verification-email' => 'Vérifier mon adresse | La Pharmacie Verte',
            'desabonnement-email' => 'Préférences e-mail | La Pharmacie Verte',
            default => 'Connexion | La Pharmacie Verte',
        };
        $description = 'Accédez à votre espace client La Pharmacie Verte.';
        $pageCourante = 'client';
        $feuillesStyle = match (true) {
            $mode === 'tableau-de-bord' => ['immersive.css', 'boutique.css', 'client-dashboard.css'],
            in_array($mode, ['mfa-client', 'configuration-mfa-client'], true) => ['boutique.css', 'client-dashboard.css'],
            $mode === 'mot-de-passe-oublie' && !empty($donneesPage['afficherReinitialisation']) => ['boutique.css', 'client-dashboard.css'],
            default => ['boutique.css'],
        };
        $inclureAccueilJs = true;
        $inclureOtpJs = $mode === 'mot-de-passe-oublie' && !empty($donneesPage['afficherCodeOtp']);
        $inclureClientSecurityJs = $mode === 'tableau-de-bord'
            || ($mode === 'mot-de-passe-oublie' && !empty($donneesPage['afficherReinitialisation']));
        $inclureClientDashboardJs = $mode === 'tableau-de-bord';
        $inclureScenesThree = $mode === 'tableau-de-bord';
        if (isset($_SESSION['message_client'])) {
            $donneesPage['messageFormulaire'] = (string) $_SESSION['message_client'];
            unset($_SESSION['message_client']);
        }
        extract($donneesPage, EXTR_SKIP);

        ob_start();
        require dirname(__DIR__) . '/views/auth/public/client.php';
        $contenu = (string) ob_get_clean();
        require dirname(__DIR__) . '/views/layouts/public.php';
    }

    private function configurationMfaClientSession(int $utilisateurId): ?array
    {
        $configuration = $_SESSION['configuration_mfa_client'] ?? null;
        if (!is_array($configuration)
            || filter_var($configuration['utilisateur_id'] ?? null, FILTER_VALIDATE_INT) !== $utilisateurId
            || !is_string($configuration['secret'] ?? null)
            || preg_match('/^[A-Z2-7]{32}$/D', $configuration['secret']) !== 1) {
            unset($_SESSION['configuration_mfa_client']);
            return null;
        }
        $expiration = filter_var($configuration['expire_le'] ?? null, FILTER_VALIDATE_INT);
        if ($expiration === false || $expiration === null || $expiration < time()) {
            unset($_SESSION['configuration_mfa_client']);
            return null;
        }

        return [
            'utilisateur_id' => $utilisateurId,
            'secret' => $configuration['secret'],
            'expire_le' => $expiration,
        ];
    }

    private function courriel(mixed $valeur): ?string
    {
        if (!is_string($valeur) || strlen($valeur) > 150) {
            return null;
        }
        $courriel = strtolower(trim($valeur));

        return filter_var($courriel, FILTER_VALIDATE_EMAIL) ? $courriel : null;
    }

    private function texte(mixed $valeur, int $longueurMax, bool $facultatif = false): ?string
    {
        if (!is_string($valeur)) {
            return null;
        }
        $texte = trim($valeur);
        if ($texte === '' && $facultatif) {
            return '';
        }
        $longueur = preg_match_all('/./us', $texte);

        return $texte !== '' && $longueur !== false && $longueur <= $longueurMax ? $texte : null;
    }

    private function utilisateurConnecteId(): ?int
    {
        $identifiant = filter_var($_SESSION['utilisateur_id'] ?? null, FILTER_VALIDATE_INT);

        return $identifiant !== false && $identifiant > 0 ? $identifiant : null;
    }

    private function autorisationReinitialisationValide(): bool
    {
        $autorisation = $_SESSION['otp_reinitialisation_client'] ?? null;
        if (!is_array($autorisation)) {
            return false;
        }
        $utilisateurId = filter_var($autorisation['utilisateur_id'] ?? null, FILTER_VALIDATE_INT);
        $expiration = filter_var($autorisation['expire_le'] ?? null, FILTER_VALIDATE_INT);

        return $utilisateurId !== false && $utilisateurId !== null && $utilisateurId > 0
            && $expiration !== false && $expiration !== null && $expiration >= time();
    }

    private function destinationApresConnexion(string $destinationParDefaut): string
    {
        $destination = $_SESSION['retour_apres_auth'] ?? null;
        unset($_SESSION['retour_apres_auth']);
        $destinationValide = is_string($destination)
            && (
                preg_match('#^/livre/[A-Za-z0-9-]+$#', $destination) === 1
                || preg_match('#^/paiement/LIV-[A-Za-z0-9-]+$#', $destination) === 1
                || in_array($destination, ['/panier', '/commande-livre'], true)
            );
        if (!$destinationValide) {
            return $destinationParDefaut;
        }

        return (string) $destination;
    }

    private function associerPanierInvite(\PDO $connexion, int $utilisateurId): void
    {
        $identifiantInvite = $_SESSION['identifiant_invite'] ?? '';
        if (is_string($identifiantInvite) && $identifiantInvite !== '') {
            (new \App\Services\PanierService($connexion))->associerInviteAuClient($utilisateurId, $identifiantInvite);
        }
    }

    private function deconnecterSession(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $parametres = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $parametres['path'], $parametres['domain'], $parametres['secure'], $parametres['httponly']);
        }
        session_destroy();
    }
}
