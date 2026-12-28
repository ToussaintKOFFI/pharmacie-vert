<?php

declare(strict_types=1);

namespace App\Modules\Academie\Controllers;

use App\Core\Database;
use App\Exceptions\ErreurApplication;
use App\Helpers\ContextePublic;
use App\Helpers\Html;
use App\Helpers\JetonCsrf;
use App\Services\InscriptionFormationService;
use App\Services\EtatCheckout;
use App\Services\AttestationAcademieService;
use PDO;

final class FormationController
{
    public function index(): void
    {
        $connexion = Database::connexion();
        $recherche = $_GET['q'] ?? '';
        $format = $_GET['format'] ?? '';
        $niveau = $_GET['niveau'] ?? '';
        $formats = [
            'en_ligne' => 'En ligne',
            'presentiel' => 'En présentiel',
            'hybride' => 'Hybride',
        ];
        if (!is_string($recherche) || strlen($recherche) > 200
            || !is_string($format) || !is_string($niveau) || strlen($niveau) > 80) {
            throw new ErreurApplication('Les filtres des formations sont invalides.', 422);
        }
        $recherche = trim($recherche);
        if ($format !== '' && !array_key_exists($format, $formats)) {
            throw new ErreurApplication('Le format sélectionné est invalide.', 422);
        }
        $niveaux = $connexion->query(
            "SELECT DISTINCT niveau FROM formations
             WHERE statut = 'publie' AND slug NOT LIKE 'demo-%'
               AND LOWER(description) NOT LIKE '%formation fictive de démonstration%'
               AND niveau IS NOT NULL AND niveau <> ''
             ORDER BY niveau"
        )->fetchAll(\PDO::FETCH_COLUMN);
        if ($niveau !== '' && !in_array($niveau, $niveaux, true)) {
            throw new ErreurApplication('Le niveau sélectionné est invalide.', 422);
        }
        $conditions = [
            "f.statut = 'publie'",
            "f.slug NOT LIKE 'demo-%'",
            "LOWER(f.description) NOT LIKE '%formation fictive de démonstration%'",
        ];
        $parametres = [];
        if ($recherche !== '') {
            $conditions[] = '(f.titre LIKE :titre OR f.description LIKE :description)';
            $motif = '%' . $recherche . '%';
            $parametres['titre'] = $motif;
            $parametres['description'] = $motif;
        }
        if ($format !== '') {
            $conditions[] = 'f.type_formation = :format';
            $parametres['format'] = $format;
        }
        if ($niveau !== '') {
            $conditions[] = 'f.niveau = :niveau';
            $parametres['niveau'] = $niveau;
        }
        $requete = $connexion->prepare(
            "SELECT f.id, f.titre, f.slug, f.description, f.image, f.type_formation,
                    f.niveau, f.duree_heures, f.prix,
                    (SELECT MIN(s.date_debut) FROM sessions_formation s
                     WHERE s.formation_id = f.id AND s.statut IN ('ouverte','planifiee')
                       AND s.date_debut >= NOW()) AS prochaine_session
             FROM formations f
             WHERE " . implode(' AND ', $conditions) . '
             ORDER BY f.created_at DESC, f.id DESC'
        );
        $requete->execute($parametres);
        $formations = $requete->fetchAll();
        $sessions = $connexion->query(
            "SELECT s.id, s.nom, s.date_debut, s.lieu, s.capacite,
                    f.titre AS formation_titre, f.slug AS formation_slug, f.image AS formation_image,
                    (SELECT COUNT(*) FROM inscriptions_formations i
                     WHERE i.session_id = s.id AND i.statut IN ('en_attente','confirmee','terminee')) AS places_reservees
             FROM sessions_formation s
             INNER JOIN formations f ON f.id = s.formation_id AND f.statut = 'publie'
               AND f.slug NOT LIKE 'demo-%'
               AND LOWER(f.description) NOT LIKE '%formation fictive de démonstration%'
             WHERE s.statut IN ('ouverte','planifiee') AND s.date_debut >= NOW()
             ORDER BY s.date_debut LIMIT 3"
        )->fetchAll();
        $this->rendre('formations', [
            'formations' => $formations,
            'sessionsAVenir' => $sessions,
            'formatsFormation' => $formats,
            'niveauxFormation' => $niveaux,
            'formatSelectionne' => $format,
            'niveauSelectionne' => $niveau,
            'recherche' => $recherche,
            'jetonCsrf' => JetonCsrf::obtenir(),
            'titre' => 'Formations | La Pharmacie Verte',
            'description' => 'Découvrez nos formations en présentiel, en ligne et hybrides.',
        ]);
    }

    public function formation(string $slug): void
    {
        $connexion = Database::connexion();
        $requete = $connexion->prepare(
            "SELECT * FROM formations WHERE slug = :slug AND statut = 'publie'
             AND slug NOT LIKE 'demo-%'
             AND LOWER(description) NOT LIKE '%formation fictive de démonstration%' LIMIT 1"
        );
        $requete->execute(['slug' => $slug]);
        $formation = $requete->fetch();
        if (!$formation) {
            throw new ErreurApplication('Formation introuvable.', 404);
        }

        $sessions = $connexion->prepare(
            "SELECT s.*,
                    (SELECT COUNT(*) FROM inscriptions_formations i
                     WHERE i.session_id = s.id AND i.statut IN ('en_attente','confirmee','terminee')) AS places_reservees
             FROM sessions_formation s
             WHERE s.formation_id = :formation_id
               AND s.statut IN ('planifiee','ouverte')
             ORDER BY s.date_debut"
        );
        $sessions->execute(['formation_id' => $formation['id']]);

        $modules = $connexion->prepare(
            "SELECT m.*, COUNT(l.id) AS nombre_lecons
             FROM formation_modules m
             LEFT JOIN lecons l ON l.module_id = m.id
             WHERE m.formation_id = :formation_id
             GROUP BY m.id
             ORDER BY m.ordre, m.id"
        );
        $modules->execute(['formation_id' => $formation['id']]);

        $this->rendre('formation', [
            'formation' => $formation,
            'checkoutOuvert' => EtatCheckout::estOuvert(),
            'sessions' => $sessions->fetchAll(),
            'modules' => $modules->fetchAll(),
            'jetonCsrf' => JetonCsrf::obtenir(),
            'titre' => $formation['titre'] . ' | Académie',
            'description' => Html::extrait((string) $formation['description'], 160),
        ]);
    }

    public function inscrire(string $slug): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
            || !JetonCsrf::estValide($_POST['_jeton_csrf'] ?? null)) {
            throw new ErreurApplication('La session a expiré. Actualisez la page puis réessayez.', 419);
        }
        $utilisateurId = filter_var($_SESSION['utilisateur_id'] ?? null, FILTER_VALIDATE_INT);
        if ($utilisateurId === false || $utilisateurId < 1) {
            $_SESSION['retour_apres_auth'] = '/formation/' . $slug;
            header('Location: ' . Html::url('/client/connexion'), true, 303);
            return;
        }

        $connexion = Database::connexion();
        $formation = $connexion->prepare(
            "SELECT id FROM formations WHERE slug = :slug AND statut = 'publie'
             AND slug NOT LIKE 'demo-%'
             AND LOWER(description) NOT LIKE '%formation fictive de démonstration%'"
        );
        $formation->execute(['slug' => $slug]);
        $formationId = $formation->fetchColumn();
        if ($formationId === false) {
            throw new ErreurApplication('Formation introuvable.', 404);
        }
        $sessionId = filter_var($_POST['session_id'] ?? null, FILTER_VALIDATE_INT);
        $inscriptionId = (new InscriptionFormationService($connexion))->inscrire(
            (int) $utilisateurId,
            (int) $formationId,
            $sessionId !== false ? (int) $sessionId : null
        );

        $detailsInscription = $connexion->prepare(
            'SELECT inscription.commande_id, formation.titre, utilisateur.prenom, utilisateur.nom
             FROM inscriptions_formations inscription
             INNER JOIN formations formation ON formation.id = inscription.formation_id
             INNER JOIN utilisateurs utilisateur ON utilisateur.id = inscription.utilisateur_id
             WHERE inscription.id = :id AND inscription.utilisateur_id = :utilisateur LIMIT 1'
        );
        $detailsInscription->execute(['id' => $inscriptionId, 'utilisateur' => (int) $utilisateurId]);
        $detail = $detailsInscription->fetch(PDO::FETCH_ASSOC);
        if ($detail) {
            (new \App\Services\NotificationEventDispatcher($connexion))->inscriptionAcademie(
                $inscriptionId,
                (string) $detail['titre'],
                trim((string) $detail['prenom'] . ' ' . (string) $detail['nom'])
            );
            if (!empty($detail['commande_id'])) {
                $commandeAlerte = $connexion->prepare(
                    'SELECT id, numero_commande, nom_client, montant_total, statut, devise FROM commandes WHERE id = :id LIMIT 1'
                );
                $commandeAlerte->execute(['id' => (int) $detail['commande_id']]);
                $commandeCreee = $commandeAlerte->fetch(\PDO::FETCH_ASSOC);
                if ($commandeCreee) {
                    (new \App\Services\NotificationEventDispatcher($connexion))->nouvelleCommande($commandeCreee);
                }
            }
        }

        $inscription = $connexion->prepare(
            'SELECT commande_id FROM inscriptions_formations WHERE id = :id LIMIT 1'
        );
        $inscription->execute(['id' => $inscriptionId]);
        $commandeId = $inscription->fetchColumn();
        if ($commandeId !== false && $commandeId !== null) {
            $commande = $connexion->prepare(
                'SELECT numero_commande FROM commandes WHERE id = :id LIMIT 1'
            );
            $commande->execute(['id' => (int) $commandeId]);
            $numeroCommande = $commande->fetchColumn();
            if ($numeroCommande !== false) {
                header('Location: ' . Html::url('/commande/paiement/' . rawurlencode((string) $numeroCommande)), true, 303);
                return;
            }
        }
        $_SESSION['message_client'] = 'Votre inscription a été enregistrée.';
        header('Location: ' . Html::url('/client'), true, 303);
    }

    public function listeAttente(string $slug): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
            || !JetonCsrf::estValide($_POST['_jeton_csrf'] ?? null)) {
            throw new ErreurApplication('La session a expiré. Actualisez la page puis réessayez.', 419);
        }
        $utilisateurId = filter_var($_SESSION['utilisateur_id'] ?? null, FILTER_VALIDATE_INT);
        if ($utilisateurId === false || (int) $utilisateurId < 1) {
            $_SESSION['retour_apres_auth'] = '/formation/' . $slug;
            header('Location: ' . Html::url('/client/connexion'), true, 303);
            return;
        }
        $sessionId = filter_var($_POST['session_id'] ?? null, FILTER_VALIDATE_INT);
        if ($sessionId === false || (int) $sessionId < 1) {
            throw new ErreurApplication('Session invalide.', 422);
        }
        $connexion = Database::connexion();
        $session = $connexion->prepare(
            "SELECT s.id
             FROM sessions_formation s
             INNER JOIN formations f ON f.id = s.formation_id
             WHERE s.id = :session_id AND f.slug = :slug
               AND f.slug NOT LIKE 'demo-%'
               AND LOWER(f.description) NOT LIKE '%formation fictive de démonstration%'
             LIMIT 1"
        );
        $session->execute(['session_id' => (int) $sessionId, 'slug' => $slug]);
        if (!$session->fetchColumn()) {
            throw new ErreurApplication('Session introuvable.', 404);
        }
        $insert = $connexion->prepare(
            "INSERT INTO academie_liste_attente (session_id, utilisateur_id, statut)
             VALUES (:session_id, :utilisateur_id, 'en_attente')
             ON DUPLICATE KEY UPDATE statut = 'en_attente'"
        );
        $insert->execute(['session_id' => (int) $sessionId, 'utilisateur_id' => (int) $utilisateurId]);
        $_SESSION['message_client'] = 'Vous avez été ajouté à la liste d’attente.';
        header('Location: ' . Html::url('/client'), true, 303);
        exit;
    }

    public function verifierAttestation(string $identifiant): void
    {
        $connexion = Database::connexion();
        $attestation = (new AttestationAcademieService($connexion))->verifierIdentifiant($identifiant);
        $this->rendre('attestation-verification', [
            'attestation' => $attestation,
            'titre' => 'Vérification d’attestation | Académie',
            'description' => 'Page publique de vérification d’une attestation de formation.',
        ]);
    }

    private function rendre(string $vue, array $variables): void
    {
        $connexion = Database::connexion();
        extract(ContextePublic::charger($connexion), EXTR_SKIP);
        extract($variables, EXTR_SKIP);
        $pageCourante = 'academie';
        $donnees = ['banniere' => null];
        $feuillesStyle = ['boutique.css', 'immersive.css', 'programme.css', 'learning-pages.css', 'learning-reference.css'];
        $inclureAccueilJs = true;
        $inclureLearningPagesJs = true;
        $inclureScenesThree = false;
        $schemaOrg = null;
        ob_start();
        require dirname(__DIR__) . '/views/academie/public/' . $vue . '.php';
        $contenu = (string) ob_get_clean();
        require dirname(__DIR__) . '/views/layouts/public.php';
    }
}
