<?php

declare(strict_types=1);

namespace App\Modules\Commandes\Controllers;

use App\Core\Database;
use App\Exceptions\ErreurApplication;
use App\Helpers\Html;
use App\Helpers\JetonCsrf;
use App\Modules\Livraison\Models\AdresseLivraisonRepository;
use App\Modules\Auth\Models\ClientRepository;
use App\Services\CheckoutService;
use App\Services\PanierService;
use App\Services\AbonnementFideliteService;
use App\Services\ModePaiementService;
use App\Services\WavePaiementService;

final class CheckoutController
{
    public function formulaire(): void
    {
        $connexion = Database::connexion();
        $utilisateurId = filter_var($_SESSION['utilisateur_id'] ?? null, FILTER_VALIDATE_INT);
        $utilisateurId = $utilisateurId !== false && $utilisateurId > 0 ? (int) $utilisateurId : null;
        $estClientConnecte = $utilisateurId !== null && ($_SESSION['type_connexion'] ?? 'client') === 'client';
        $identifiantInvite = $_SESSION['identifiant_invite'] ?? null;
        if (!is_string($identifiantInvite) || preg_match('/^[a-f0-9]{48}$/', $identifiantInvite) !== 1) {
            $identifiantInvite = bin2hex(random_bytes(24));
            $_SESSION['identifiant_invite'] = $identifiantInvite;
        }
        $articlesPanier = (new PanierService($connexion))->chargerPourVisiteur($utilisateurId, $identifiantInvite);
        $livraisonRequise = (bool) array_filter(
            $articlesPanier,
            static fn(array $article): bool => ($article['type_produit'] ?? null) === 'physique'
        );
        $zones = $connexion->query(
            'SELECT id, pays, ville, commune, quartier, frais_fixes, delai_estime
             FROM zones_livraison WHERE statut = 1 ORDER BY pays, ville, commune, quartier'
        )->fetchAll(\PDO::FETCH_ASSOC);
        $profilClient = $estClientConnecte ? (new ClientRepository($connexion))->trouverProfil($utilisateurId) : null;
        $adressesLivraison = $estClientConnecte
            ? (new AdresseLivraisonRepository($connexion))->chargerPourUtilisateur($utilisateurId)
            : [];
        $variables = [
            'jetonCsrf' => JetonCsrf::obtenir(),
            'checkoutOuvert' => ModePaiementService::estDisponible() || $livraisonRequise,
            'waveActive' => ModePaiementService::estWave(),
            'zonesLivraison' => $zones,
            'livraisonRequise' => $livraisonRequise,
            'profilClient' => $profilClient,
            'adressesLivraison' => $adressesLivraison,
            'titre' => 'Finaliser la commande | La Pharmacie Verte',
            'description' => 'Finalisez votre commande avec le moyen de paiement disponible.',
        ];
        extract(\App\Helpers\ContextePublic::charger($connexion), \EXTR_SKIP);
        extract($variables, \EXTR_SKIP);
        $pageCourante = 'boutique';
        $feuillesStyle = ['boutique.css', 'panier.css'];
        $inclureAccueilJs = true;
        $inclureScenesThree = false;
        $schemaOrg = null;
        ob_start();
        require dirname(__DIR__) . '/views/commandes/public/commande.php';
        $contenu = (string) ob_get_clean();
        require dirname(__DIR__) . '/views/layouts/public.php';
    }

    public function creer(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
            || !JetonCsrf::estValide($_POST['_jeton_csrf'] ?? null)) {
            throw new ErreurApplication('La session a expiré. Actualisez la page puis réessayez.', 419);
        }
        $adresse = [
            'nom' => trim((string) ($_POST['nom'] ?? '')),
            'email' => trim((string) ($_POST['email'] ?? '')),
            'telephone' => trim((string) ($_POST['telephone'] ?? '')),
            'adresse' => trim((string) ($_POST['adresse'] ?? '')),
            'pays' => trim((string) ($_POST['pays'] ?? '')),
            'ville' => trim((string) ($_POST['ville'] ?? '')),
            'commune' => trim((string) ($_POST['commune'] ?? '')),
            'quartier' => trim((string) ($_POST['quartier'] ?? '')),
            'zone_id' => $_POST['zone_id'] ?? null,
            'latitude' => $_POST['latitude'] ?? null,
            'longitude' => $_POST['longitude'] ?? null,
            'google_place_id' => trim((string) ($_POST['google_place_id'] ?? '')),
        ];
        $latitudeBrute = trim((string) ($adresse['latitude'] ?? ''));
        $longitudeBrute = trim((string) ($adresse['longitude'] ?? ''));
        if ($latitudeBrute === '' && $longitudeBrute === '') {
            $adresse['latitude'] = $adresse['longitude'] = null;
        } else {
            $latitude = filter_var($latitudeBrute, FILTER_VALIDATE_FLOAT);
            $longitude = filter_var($longitudeBrute, FILTER_VALIDATE_FLOAT);
            if ($latitude === false || $longitude === false
                || $latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
                throw new ErreurApplication('Les coordonnées de livraison sont invalides.', 422);
            }
            $adresse['latitude'] = (float) $latitude;
            $adresse['longitude'] = (float) $longitude;
        }
        $utilisateurId = filter_var($_SESSION['utilisateur_id'] ?? null, FILTER_VALIDATE_INT);
        $utilisateurId = $utilisateurId !== false && $utilisateurId > 0 ? (int) $utilisateurId : null;
        $estClientConnecte = $utilisateurId !== null && ($_SESSION['type_connexion'] ?? 'client') === 'client';
        $depotAdresses = new AdresseLivraisonRepository(Database::connexion());
        $adresseIdBrute = trim((string) ($_POST['adresse_id'] ?? ''));
        if ($estClientConnecte && $adresseIdBrute !== '' && $adresseIdBrute !== 'nouvelle') {
            $adresseId = filter_var($adresseIdBrute, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $adresseEnregistree = $adresseId !== false
                ? $depotAdresses->trouverPourUtilisateur($utilisateurId, (int) $adresseId)
                : null;
            if ($adresseEnregistree === null) {
                throw new ErreurApplication('Cette adresse n’est pas disponible dans votre compte.', 422);
            }
            $adresse['adresse_id'] = (int) $adresseEnregistree['id'];
            $adresse['nom'] = (string) $adresseEnregistree['nom_destinataire'];
            $adresse['telephone'] = (string) $adresseEnregistree['telephone'];
            $adresse['adresse'] = (string) $adresseEnregistree['adresse_complete'];
            $adresse['pays'] = (string) $adresseEnregistree['pays'];
            $adresse['ville'] = (string) $adresseEnregistree['ville'];
            $adresse['commune'] = (string) ($adresseEnregistree['commune'] ?? '');
            $adresse['quartier'] = (string) ($adresseEnregistree['quartier'] ?? '');
            $adresse['latitude'] = $adresseEnregistree['latitude'];
            $adresse['longitude'] = $adresseEnregistree['longitude'];
            $adresse['google_place_id'] = (string) ($adresseEnregistree['google_place_id'] ?? '');
        } elseif ($estClientConnecte && !empty($_POST['enregistrer_adresse'])) {
            if (strlen($adresse['nom']) < 2 || $adresse['telephone'] === ''
                || strlen($adresse['pays']) < 2 || strlen($adresse['ville']) < 2
                || strlen($adresse['commune']) < 2 || strlen($adresse['adresse']) < 5) {
                throw new ErreurApplication('Complétez le nom, le téléphone et l’adresse avant de l’enregistrer.', 422);
            }
            $adresse['adresse_id'] = $depotAdresses->enregistrer($utilisateurId, [
                'nom_destinataire' => $adresse['nom'],
                'telephone' => $adresse['telephone'],
                'pays' => $adresse['pays'],
                'ville' => $adresse['ville'],
                'commune' => $adresse['commune'],
                'quartier' => $adresse['quartier'],
                'adresse_complete' => $adresse['adresse'],
                'code_postal' => trim((string) ($_POST['code_postal'] ?? '')),
                'adresse_par_defaut' => !empty($_POST['adresse_par_defaut']),
                'latitude' => $adresse['latitude'] !== '' ? $adresse['latitude'] : null,
                'longitude' => $adresse['longitude'] !== '' ? $adresse['longitude'] : null,
                'google_place_id' => $adresse['google_place_id'],
            ]);
        }
        if ($estClientConnecte) {
            $profil = (new ClientRepository(Database::connexion()))->trouverProfil($utilisateurId);
            if ($profil !== null && $adresse['email'] === '') {
                $adresse['email'] = (string) $profil['email'];
            }
        }
        $identifiantInvite = (string) ($_SESSION['identifiant_invite'] ?? bin2hex(random_bytes(24)));
        $_SESSION['identifiant_invite'] = $identifiantInvite;
        $cle = hash('sha256', implode('|', [
            (string) ($utilisateurId ?? 0),
            $identifiantInvite,
            (string) ($adresse['pays'] ?? ''),
            (string) ($adresse['ville'] ?? ''),
            (string) ($adresse['commune'] ?? ''),
            json_encode($adresse, JSON_UNESCAPED_UNICODE),
        ]));
        $commande = (new CheckoutService(Database::connexion()))->creerCommande(
            $utilisateurId,
            $identifiantInvite,
            $adresse,
            $cle
        );
        header('Location: ' . Html::url('/commande/paiement/' . $commande['numero_commande']), true, 303);
        exit;
    }

    public function paiement(string $numero): void
    {
        $connexion = Database::connexion();
        $commande = $this->chargerCommandeAutorisee($connexion, $numero);
        $paiementWave = ($commande['methode_paiement'] ?? null) === 'wave';
        if ($paiementWave && ModePaiementService::estWave()
            && in_array($commande['statut_paiement'], ['en_attente', 'echoue'], true)) {
            try {
                (new WavePaiementService($connexion))->actualiserCommande((int) $commande['id']);
                $commande = $this->chargerCommandeAutorisee($connexion, $numero);
            } catch (ErreurApplication) {
                // La page d'état reste disponible si l'API de statut est momentanément inaccessible.
            }
        }

        $variables = [
            'commande' => $commande,
            'jetonCsrf' => JetonCsrf::obtenir(),
            'waveActive' => $paiementWave && ModePaiementService::estWave(),
            'titre' => 'Paiement de la commande | La Pharmacie Verte',
            'description' => 'Suivi du paiement de votre commande.',
        ];
        extract(\App\Helpers\ContextePublic::charger($connexion), \EXTR_SKIP);
        extract($variables, \EXTR_SKIP);
        $pageCourante = 'boutique';
        $feuillesStyle = ['boutique.css', 'panier.css', 'paiement-simulation.css'];
        $inclureAccueilJs = true;
        $inclureScenesThree = false;
        $schemaOrg = null;
        ob_start();
        require dirname(__DIR__) . '/views/paiements/public/paiement-simulation.php';
        $contenu = (string) ob_get_clean();
        require dirname(__DIR__) . '/views/layouts/public.php';
    }

    public function payerAvecWave(string $numero): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
            || !JetonCsrf::estValide($_POST['_jeton_csrf'] ?? null)) {
            throw new ErreurApplication('La session a expiré. Actualisez la page puis réessayez.', 419);
        }
        $connexion = Database::connexion();
        $commande = $this->chargerCommandeAutorisee($connexion, $numero);
        if (($commande['methode_paiement'] ?? null) !== 'wave' || !ModePaiementService::estWave()) {
            throw new ErreurApplication('Le paiement Wave n’est pas disponible pour cette commande.', 409);
        }
        $lien = (new WavePaiementService($connexion))->demarrer($numero);
        header('Location: ' . $lien, true, 303);
        exit;
    }

    public function appliquerCoupon(string $numero): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
            || !\App\Helpers\JetonCsrf::estValide($_POST['_jeton_csrf'] ?? null)) {
            throw new ErreurApplication('La session a expiré. Actualisez la page puis réessayez.', 419);
        }
        $utilisateurId = filter_var($_SESSION['utilisateur_id'] ?? null, FILTER_VALIDATE_INT);
        if ($utilisateurId === false || (int) $utilisateurId < 1) {
            throw new ErreurApplication('Veuillez vous connecter pour utiliser un bon de réduction.', 403);
        }
        $code = (string) ($_POST['code'] ?? '');
        $connexion = Database::connexion();
        $commande = $this->chargerCommandeAutorisee($connexion, $numero);
        (new AbonnementFideliteService($connexion))->appliquerCoupon(
            (int) $commande['id'],
            (int) $utilisateurId,
            $code
        );
        $_SESSION['message_client'] = 'Le code promotionnel a été appliqué.';
        header('Location: ' . Html::url('/commande/paiement/' . rawurlencode($numero)), true, 303);
        exit;
    }

    private function redirigerVersPanier(): void
    {
        $_SESSION['message_client'] = 'La finalisation de commande est temporairement fermée. Votre panier est conservé; aucune commande ni aucun paiement ne sera créé.';
        header('Location: ' . Html::url('/panier'), true, 303);
    }

    private function chargerCommandeAutorisee(\PDO $connexion, string $numero): array
    {
        $requete = $connexion->prepare(
            'SELECT id, utilisateur_id, identifiant_invite_hash, numero_commande, montant_total,
                    devise, statut, statut_paiement, methode_paiement
             FROM commandes WHERE numero_commande = :numero LIMIT 1'
        );
        $requete->execute(['numero' => $numero]);
        $commande = $requete->fetch(\PDO::FETCH_ASSOC);
        if (!$commande) {
            throw new ErreurApplication('Commande introuvable.', 404);
        }
        $utilisateurId = filter_var($_SESSION['utilisateur_id'] ?? null, FILTER_VALIDATE_INT);
        if ($utilisateurId !== false && $utilisateurId !== null && $utilisateurId > 0
            && $commande['utilisateur_id'] !== null
            && (int) $commande['utilisateur_id'] === $utilisateurId) {
            return $commande;
        }
        $identifiantInvite = $_SESSION['identifiant_invite'] ?? null;
        if (is_string($identifiantInvite) && $identifiantInvite !== ''
            && is_string($commande['identifiant_invite_hash'])
            && hash_equals($commande['identifiant_invite_hash'], hash('sha256', $identifiantInvite))) {
            return $commande;
        }
        throw new ErreurApplication('Commande introuvable.', 404);
    }
}
