<?php

declare(strict_types=1);

namespace App\Modules\Academie\Controllers;

use App\Core\Database;
use App\Exceptions\ErreurApplication;
use App\Helpers\ContextePublic;
use App\Helpers\Html;
use App\Helpers\JetonCsrf;
use App\Services\ProgressionAcademieService;
use App\Services\AttestationAcademieService;
use PDO;

final class ApprenantAcademieController
{
    public function formation(string $slug): void
    {
        $utilisateurId = $this->exigerApprenant();
        $connexion = Database::connexion();
        $formation = $this->formationPubliee($connexion, $slug);
        $service = new ProgressionAcademieService($connexion);
        $inscription = $service->trouverInscription($utilisateurId, (int) $formation['id']);
        if (!$inscription) {
            throw new ErreurApplication('Cette formation n’est pas associée à votre compte actif.', 403);
        }

        $modules = $connexion->prepare(
            'SELECT m.*, COUNT(l.id) AS nombre_lecons
             FROM formation_modules m
             LEFT JOIN lecons l ON l.module_id = m.id
             WHERE m.formation_id = :formation_id
             GROUP BY m.id
             ORDER BY m.ordre, m.id'
        );
        $modules->execute(['formation_id' => (int) $formation['id']]);
        $modulesData = $modules->fetchAll(PDO::FETCH_ASSOC);
        foreach ($modulesData as &$module) {
            $lecons = $connexion->prepare(
                'SELECT l.*,
                        COALESCE(p.statut, \'non_commencee\') AS statut_progression
                 FROM lecons l
                 LEFT JOIN progression_lecons p
                   ON p.lecon_id = l.id AND p.inscription_id = :inscription_id
                 WHERE l.module_id = :module_id
                 ORDER BY l.ordre, l.id'
            );
            $lecons->execute([
                'inscription_id' => (int) $inscription['id'],
                'module_id' => (int) $module['id'],
            ]);
            $module['lecons'] = $lecons->fetchAll(PDO::FETCH_ASSOC);
        }
        unset($module);
        $evaluations = $connexion->prepare(
            'SELECT e.id, e.titre, e.note_minimale, e.note_maximale, e.duree_minutes
             FROM evaluations e
             INNER JOIN formation_modules m ON m.id = e.module_id
             WHERE m.formation_id = :formation_id
             ORDER BY e.created_at DESC, e.id DESC'
        );
        $evaluations->execute(['formation_id' => (int) $formation['id']]);

        $this->rendre('apprenant-formation', [
            'formation' => $formation,
            'inscription' => $inscription,
            'modulesCours' => $modulesData,
            'evaluationsCours' => $evaluations->fetchAll(PDO::FETCH_ASSOC),
            'progression' => $service->progression((int) $inscription['id']),
            'jetonCsrf' => JetonCsrf::obtenir(),
            'titre' => 'Formation · ' . $formation['titre'],
            'description' => 'Suivez votre formation depuis votre espace apprenant.',
        ]);
    }

    public function terminerLecon(string $slug, int $leconId): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
            || !JetonCsrf::estValide($_POST['_jeton_csrf'] ?? null)) {
            throw new ErreurApplication('La session a expiré. Actualisez la page puis réessayez.', 419);
        }
        $utilisateurId = $this->exigerApprenant();
        $connexion = Database::connexion();
        $formation = $this->formationPubliee($connexion, $slug);
        $service = new ProgressionAcademieService($connexion);
        $inscription = $service->trouverInscription($utilisateurId, (int) $formation['id']);
        if (!$inscription) {
            throw new ErreurApplication('Accès à cette formation refusé.', 403);
        }

        $appartient = $connexion->prepare(
            'SELECT l.id
             FROM lecons l
             INNER JOIN formation_modules m ON m.id = l.module_id
             WHERE l.id = :lecon_id AND m.formation_id = :formation_id'
        );
        $appartient->execute([
            'lecon_id' => $leconId,
            'formation_id' => (int) $formation['id'],
        ]);
        if (!$appartient->fetchColumn()) {
            throw new ErreurApplication('Leçon introuvable.', 404);
        }

        $connexion->beginTransaction();
        $formationTerminee = false;
        try {
            $service->terminerLecon((int) $inscription['id'], $leconId);
            $progression = $service->progression((int) $inscription['id']);
            if ($progression['total'] > 0 && $progression['terminees'] >= $progression['total']) {
                $finaliser = $connexion->prepare(
                    "UPDATE inscriptions_formations SET statut = 'terminee'
                     WHERE id = :id AND utilisateur_id = :utilisateur AND statut = 'confirmee'"
                );
                $finaliser->execute(['id' => (int) $inscription['id'], 'utilisateur' => $utilisateurId]);
                $formationTerminee = $finaliser->rowCount() === 1;
            }
            $connexion->commit();
        } catch (\Throwable $exception) {
            if ($connexion->inTransaction()) {
                $connexion->rollBack();
            }
            throw $exception;
        }
        if ($formationTerminee) {
            $apprenant = $connexion->prepare('SELECT prenom, nom FROM utilisateurs WHERE id = :id LIMIT 1');
            $apprenant->execute(['id' => $utilisateurId]);
            $identite = $apprenant->fetch(PDO::FETCH_ASSOC) ?: [];
            (new \App\Services\NotificationEventDispatcher($connexion))->formationTerminee(
                (int) $inscription['id'],
                (string) $formation['titre'],
                trim((string) ($identite['prenom'] ?? '') . ' ' . (string) ($identite['nom'] ?? '')) ?: 'Un apprenant'
            );
        }
        $_SESSION['message_client'] = 'Leçon marquée comme terminée.';
        header('Location: ' . Html::url('/client/formation/' . rawurlencode($slug)), true, 303);
    }

    public function evaluation(string $slug, int $evaluationId): void
    {
        $utilisateurId = $this->exigerApprenant();
        $connexion = Database::connexion();
        $formation = $this->formationPubliee($connexion, $slug);
        $inscription = (new ProgressionAcademieService($connexion))->trouverInscription(
            $utilisateurId,
            (int) $formation['id']
        );
        if (!$inscription) {
            throw new ErreurApplication('Accès à cette évaluation refusé.', 403);
        }
        $evaluation = $connexion->prepare(
            'SELECT e.*
             FROM evaluations e
             INNER JOIN formation_modules m ON m.id = e.module_id
             WHERE e.id = :evaluation_id AND m.formation_id = :formation_id
             LIMIT 1'
        );
        $evaluation->execute([
            'evaluation_id' => $evaluationId,
            'formation_id' => (int) $formation['id'],
        ]);
        $donneesEvaluation = $evaluation->fetch(PDO::FETCH_ASSOC);
        if (!$donneesEvaluation) {
            throw new ErreurApplication('Évaluation introuvable.', 404);
        }

        $questions = $connexion->prepare(
            'SELECT id, question, type_question, points, ordre
             FROM questions
             WHERE evaluation_id = :evaluation_id
             ORDER BY ordre, id'
        );
        $questions->execute(['evaluation_id' => $evaluationId]);
        $questionsData = $questions->fetchAll(PDO::FETCH_ASSOC);
        foreach ($questionsData as &$question) {
            if ($question['type_question'] !== 'texte') {
                $possibles = $connexion->prepare(
                    'SELECT id, libelle
                     FROM reponses_possibles
                     WHERE question_id = :question_id
                     ORDER BY id'
                );
                $possibles->execute(['question_id' => (int) $question['id']]);
                $question['possibles'] = $possibles->fetchAll(PDO::FETCH_ASSOC);
            } else {
                $question['possibles'] = [];
            }
        }
        unset($question);

        $this->rendre('apprenant-evaluation', [
            'formation' => $formation,
            'evaluation' => $donneesEvaluation,
            'questionsEvaluation' => $questionsData,
            'jetonCsrf' => JetonCsrf::obtenir(),
            'titre' => 'Évaluation · ' . $donneesEvaluation['titre'],
            'description' => 'Passage sécurisé de l’évaluation.',
        ]);
    }

    public function soumettreEvaluation(string $slug, int $evaluationId): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
            || !JetonCsrf::estValide($_POST['_jeton_csrf'] ?? null)) {
            throw new ErreurApplication('La session a expiré. Actualisez la page puis réessayez.', 419);
        }
        $utilisateurId = $this->exigerApprenant();
        $connexion = Database::connexion();
        $formation = $this->formationPubliee($connexion, $slug);
        $inscription = (new ProgressionAcademieService($connexion))->trouverInscription(
            $utilisateurId,
            (int) $formation['id']
        );
        if (!$inscription) {
            throw new ErreurApplication('Accès à cette évaluation refusé.', 403);
        }

        $evaluation = $connexion->prepare(
            'SELECT e.*
             FROM evaluations e
             INNER JOIN formation_modules m ON m.id = e.module_id
             WHERE e.id = :evaluation_id AND m.formation_id = :formation_id
             LIMIT 1'
        );
        $evaluation->execute([
            'evaluation_id' => $evaluationId,
            'formation_id' => (int) $formation['id'],
        ]);
        $donneesEvaluation = $evaluation->fetch(PDO::FETCH_ASSOC);
        if (!$donneesEvaluation) {
            throw new ErreurApplication('Évaluation introuvable.', 404);
        }

        $connexion->beginTransaction();
        $correctionDemandee = false;
        try {
            $tentative = $connexion->prepare(
                "INSERT INTO tentatives_evaluations
                 (evaluation_id, inscription_id, statut)
                 VALUES (:evaluation_id, :inscription_id, 'en_cours')"
            );
            $tentative->execute([
                'evaluation_id' => $evaluationId,
                'inscription_id' => (int) $inscription['id'],
            ]);
            $tentativeId = (int) $connexion->lastInsertId();
            $note = 0.0;
            $questions = $connexion->prepare(
                'SELECT id, type_question, points FROM questions WHERE evaluation_id = :evaluation_id'
            );
            $questions->execute(['evaluation_id' => $evaluationId]);
            foreach ($questions->fetchAll(PDO::FETCH_ASSOC) as $question) {
                $questionId = (int) $question['id'];
                $type = (string) $question['type_question'];
                $points = (float) $question['points'];
                $estCorrecte = null;
                $pointsObtenus = 0.0;
                $reponsePossibleId = null;
                $reponseTexte = null;

                if ($type === 'texte') {
                    $correctionDemandee = true;
                    $reponseTexte = is_string($_POST['question_' . $questionId] ?? null)
                        ? trim((string) $_POST['question_' . $questionId])
                        : '';
                } else {
                    $choix = $_POST['question_' . $questionId] ?? null;
                    $choixIds = is_array($choix) ? $choix : ($choix !== null ? [$choix] : []);
                    $choixIds = array_values(array_filter(array_map('intval', $choixIds)));
                    $selectionnees = implode(',', $choixIds);
                    $correctes = $connexion->prepare(
                        'SELECT id FROM reponses_possibles
                         WHERE question_id = :question_id AND est_correcte = 1'
                    );
                    $correctes->execute(['question_id' => $questionId]);
                    $correctesIds = array_map('intval', $correctes->fetchAll(PDO::FETCH_COLUMN));
                    sort($choixIds);
                    sort($correctesIds);
                    $estCorrecte = $choixIds === $correctesIds;
                    if ($estCorrecte) {
                        $pointsObtenus = $points;
                    }
                    if (count($choixIds) === 1) {
                        $reponsePossibleId = $choixIds[0];
                    }
                }
                $insertReponse = $connexion->prepare(
                    'INSERT INTO reponses_apprenants
                     (tentative_id, question_id, reponse_texte, reponse_possible_id, est_correcte, points_obtenus)
                     VALUES (:tentative_id, :question_id, :reponse_texte, :reponse_possible_id, :est_correcte, :points)'
                );
                $insertReponse->execute([
                    'tentative_id' => $tentativeId,
                    'question_id' => $questionId,
                    'reponse_texte' => $reponseTexte,
                    'reponse_possible_id' => $reponsePossibleId,
                    'est_correcte' => $estCorrecte,
                    'points' => $pointsObtenus,
                ]);
                $note += $pointsObtenus;
            }
            $statut = $note >= (float) $donneesEvaluation['note_minimale'] ? 'reussie' : 'echouee';
            $finaliser = $connexion->prepare(
                "UPDATE tentatives_evaluations
                 SET note_obtenue = :note, statut = :statut, date_fin = UTC_TIMESTAMP()
                 WHERE id = :tentative_id"
            );
            $finaliser->execute([
                'note' => $note,
                'statut' => $statut,
                'tentative_id' => $tentativeId,
            ]);
            $connexion->commit();
        } catch (\Throwable $exception) {
            if ($connexion->inTransaction()) {
                $connexion->rollBack();
            }
            throw $exception;
        }

        if ($correctionDemandee) {
            $apprenant = $connexion->prepare('SELECT prenom, nom FROM utilisateurs WHERE id = :id LIMIT 1');
            $apprenant->execute(['id' => $utilisateurId]);
            $identite = $apprenant->fetch(PDO::FETCH_ASSOC) ?: [];
            (new \App\Services\NotificationEventDispatcher($connexion))->evaluationARevoir(
                $tentativeId,
                (string) $formation['titre'],
                (string) $donneesEvaluation['titre'],
                trim((string) ($identite['prenom'] ?? '') . ' ' . (string) ($identite['nom'] ?? '')) ?: 'Un apprenant'
            );
        }

        $_SESSION['message_client'] = 'Votre évaluation a été enregistrée.';
        header('Location: ' . Html::url('/client/formation/' . rawurlencode($slug)), true, 303);
    }

    public function attestation(string $slug): void
    {
        $utilisateurId = $this->exigerApprenant();
        $connexion = Database::connexion();
        $formation = $this->formationPubliee($connexion, $slug);
        $service = new ProgressionAcademieService($connexion);
        $inscription = $service->trouverInscription($utilisateurId, (int) $formation['id']);
        if (!$inscription) {
            throw new ErreurApplication('Accès à cette attestation refusé.', 403);
        }
        $attestation = (new AttestationAcademieService($connexion))->trouverOuCreer((int) $inscription['id']);
        $chemin = dirname(__DIR__) . DIRECTORY_SEPARATOR . (string) $attestation['chemin_pdf'];
        if (!is_file($chemin)) {
            throw new ErreurApplication('Le fichier PDF de l’attestation est indisponible.', 404);
        }
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . (string) $attestation['numero_attestation'] . '.pdf"');
        header('X-Content-Type-Options: nosniff');
        readfile($chemin);
    }

    private function formationPubliee(PDO $connexion, string $slug): array
    {
        $requete = $connexion->prepare(
            "SELECT * FROM formations WHERE slug = :slug AND statut = 'publie' AND slug NOT LIKE 'demo-%' LIMIT 1"
        );
        $requete->execute(['slug' => $slug]);
        $formation = $requete->fetch(PDO::FETCH_ASSOC);
        if (!$formation) {
            throw new ErreurApplication('Formation introuvable.', 404);
        }
        return $formation;
    }

    private function exigerApprenant(): int
    {
        $utilisateurId = filter_var($_SESSION['utilisateur_id'] ?? null, FILTER_VALIDATE_INT);
        if ($utilisateurId === false || (int) $utilisateurId < 1) {
            header('Location: ' . Html::url('/client/connexion'), true, 303);
            exit;
        }
        return (int) $utilisateurId;
    }

    private function rendre(string $vue, array $variables): void
    {
        $connexion = Database::connexion();
        extract(ContextePublic::charger($connexion), EXTR_SKIP);
        extract($variables, EXTR_SKIP);
        $pageCourante = 'client';
        $feuillesStyle = ['boutique.css', 'immersive.css', 'learning-pages.css', 'learning-reference.css'];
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
