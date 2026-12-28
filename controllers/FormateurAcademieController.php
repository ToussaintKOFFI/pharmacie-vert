<?php

declare(strict_types=1);

namespace App\Modules\Academie\Controllers;

use App\Core\Database;
use App\Exceptions\ErreurApplication;
use App\Helpers\ContextePublic;
use App\Helpers\Html;
use PDO;

final class FormateurAcademieController
{
    public function index(): void
    {
        $utilisateurId = filter_var($_SESSION['utilisateur_id'] ?? null, FILTER_VALIDATE_INT);
        if ($utilisateurId === false || (int) $utilisateurId < 1) {
            header('Location: ' . Html::url('/client/connexion'), true, 303);
            exit;
        }

        $connexion = Database::connexion();
        $compte = $connexion->prepare("SELECT id FROM utilisateurs WHERE id = :id AND statut = 'actif'");
        $compte->execute(['id' => (int) $utilisateurId]);
        if (!$compte->fetchColumn()) {
            throw new ErreurApplication('Compte formateur requis.', 403);
        }

        $formations = $connexion->prepare(
            'SELECT f.id, f.titre, f.slug, f.statut,
                    COUNT(DISTINCT i.id) AS apprenants
             FROM formations f
             LEFT JOIN inscriptions_formations i
               ON i.formation_id = f.id AND i.statut IN (\'confirmee\',\'terminee\')
             WHERE f.formateur_id = :formateur_id
             GROUP BY f.id
             ORDER BY f.updated_at DESC'
        );
        $formations->execute(['formateur_id' => (int) $utilisateurId]);

        $sessions = $connexion->prepare(
            "SELECT s.id, s.nom, s.date_debut, s.statut, f.titre AS formation_titre
             FROM sessions_formation s
             INNER JOIN formations f ON f.id = s.formation_id
             WHERE f.formateur_id = :formateur_id
               AND s.date_fin >= UTC_TIMESTAMP()
             ORDER BY s.date_debut"
        );
        $sessions->execute(['formateur_id' => (int) $utilisateurId]);

        $this->rendre([
            'formationsAssignees' => $formations->fetchAll(PDO::FETCH_ASSOC),
            'sessionsAssignees' => $sessions->fetchAll(PDO::FETCH_ASSOC),
            'titre' => 'Espace formateur | Académie',
            'description' => 'Suivi des formations attribuées.',
        ]);
    }

    private function rendre(array $variables): void
    {
        $connexion = Database::connexion();
        extract(ContextePublic::charger($connexion), EXTR_SKIP);
        extract($variables, EXTR_SKIP);
        $pageCourante = 'client';
        $feuillesStyle = ['boutique.css', 'immersive.css', 'learning-pages.css'];
        $inclureAccueilJs = true;
        $inclureLearningPagesJs = true;
        $inclureScenesThree = false;
        $schemaOrg = null;
        ob_start();
        require dirname(__DIR__) . '/views/academie/public/formateur-academie.php';
        $contenu = (string) ob_get_clean();
        require dirname(__DIR__) . '/views/layouts/public.php';
    }
}
