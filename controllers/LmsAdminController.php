<?php

declare(strict_types=1);

namespace App\Modules\Academie\Controllers;

use App\Core\Database;
use App\Exceptions\ErreurApplication;
use App\Helpers\AdminAccess;
use App\Helpers\Html;
use App\Helpers\JetonCsrf;
use App\Services\AdministrationAffichage;
use PDO;

final class LmsAdminController
{
    public function index(): void
    {
        $connexion = Database::connexion();
        $utilisateurId = AdminAccess::exiger($connexion, ['formations.gerer']);
        $formations = $connexion->query(
            'SELECT id, titre, statut FROM formations ORDER BY titre'
        )->fetchAll();
        $formationId = filter_var($_GET['formation_id'] ?? null, FILTER_VALIDATE_INT);
        $formationId = $formationId !== false ? (int) $formationId : null;
        $sessions = [];
        $modules = [];
        $lecons = [];
        $evaluations = [];
        $categories = $connexion->query(
            'SELECT * FROM academie_categories ORDER BY ordre_affichage, nom'
        )->fetchAll();
        $participants = [];
        $classesLive = [];
        $chapitres = [];
        $listeAttente = [];
        if ($formationId !== null) {
            $requete = $connexion->prepare('SELECT * FROM sessions_formation WHERE formation_id = :id ORDER BY date_debut');
            $requete->execute(['id' => $formationId]);
            $sessions = $requete->fetchAll();
            $requete = $connexion->prepare(
                'SELECT m.*, (
                    SELECT COUNT(*) FROM lecons l WHERE l.module_id = m.id
                 ) AS nombre_lecons
                 FROM formation_modules m
                 WHERE m.formation_id = :id
                 ORDER BY m.ordre, m.id'
            );
            $requete->execute(['id' => $formationId]);
            $modules = $requete->fetchAll();
            $requete = $connexion->prepare(
                'SELECT l.id, l.titre, l.type_contenu, m.titre AS module_titre
                 FROM lecons l
                 INNER JOIN formation_modules m ON m.id = l.module_id
                 WHERE m.formation_id = :id
                 ORDER BY m.ordre, l.ordre, l.id'
            );
            $requete->execute(['id' => $formationId]);
            $lecons = $requete->fetchAll();
            $requete = $connexion->prepare(
                'SELECT e.* FROM evaluations e
                 INNER JOIN formation_modules m ON m.id = e.module_id
                 WHERE m.formation_id = :id
                 ORDER BY e.created_at DESC'
            );
            $requete->execute(['id' => $formationId]);
            $evaluations = $requete->fetchAll();
            $requete = $connexion->prepare(
                'SELECT i.id, i.session_id, u.nom, u.prenom, u.email, i.statut
                 FROM inscriptions_formations i
                 INNER JOIN utilisateurs u ON u.id = i.utilisateur_id
                 WHERE i.formation_id = :id
                 ORDER BY i.date_inscription DESC'
            );
            $requete->execute(['id' => $formationId]);
            $participants = $requete->fetchAll();
            $requete = $connexion->prepare(
                'SELECT * FROM academie_classes_live
                 WHERE formation_id = :id
                 ORDER BY date_debut DESC'
            );
            $requete->execute(['id' => $formationId]);
            $classesLive = $requete->fetchAll();
            $requete = $connexion->prepare(
                'SELECT c.*, m.titre AS module_titre
                 FROM academie_chapitres c
                 INNER JOIN formation_modules m ON m.id = c.module_id
                 WHERE m.formation_id = :id
                 ORDER BY m.ordre, c.ordre, c.id'
            );
            $requete->execute(['id' => $formationId]);
            $chapitres = $requete->fetchAll();
            $requete = $connexion->prepare(
                'SELECT attente.*, u.nom, u.prenom, u.email, s.nom AS session_nom
                 FROM academie_liste_attente attente
                 INNER JOIN utilisateurs u ON u.id = attente.utilisateur_id
                 INNER JOIN sessions_formation s ON s.id = attente.session_id
                 WHERE s.formation_id = :id
                 ORDER BY attente.created_at'
            );
            $requete->execute(['id' => $formationId]);
            $listeAttente = $requete->fetchAll();
        }
        AdministrationAffichage::rendre(
            $connexion,
            $utilisateurId,
            'lms',
            compact('formations', 'formationId', 'sessions', 'modules', 'lecons', 'evaluations', 'categories', 'participants', 'classesLive', 'chapitres', 'listeAttente'),
            'LMS',
            'Académie',
            module: 'Academie'
        );
    }

    public function enregistrerSession(): void
    {
        $connexion = Database::connexion();
        $utilisateurId = AdminAccess::exiger($connexion, ['formations.gerer']);
        $this->verifierPost();
        $formationId = $this->entier($_POST['formation_id'] ?? null);
        $nom = $this->texte($_POST['nom'] ?? null, 150);
        $dateDebut = $this->datetime($_POST['date_debut'] ?? null);
        $dateFin = $this->datetime($_POST['date_fin'] ?? null);
        $lieu = $this->texte($_POST['lieu'] ?? '', 255, true);
        $capacite = ($_POST['capacite'] ?? '') !== '' ? $this->entier($_POST['capacite']) : null;
        $prix = $this->decimal($_POST['prix'] ?? '0');
        $statut = $_POST['statut'] ?? 'planifiee';
        if (!in_array($statut, ['planifiee','ouverte','complete','terminee','annulee'], true)) {
            throw new ErreurApplication('Statut de session invalide.', 422);
        }
        if ($dateFin < $dateDebut) {
            throw new ErreurApplication('La date de fin précède la date de début.', 422);
        }
        $requete = $connexion->prepare(
            "INSERT INTO sessions_formation
             (formation_id, nom, date_debut, date_fin, lieu, capacite, prix, statut)
             VALUES (:formation_id, :nom, :date_debut, :date_fin, :lieu, :capacite, :prix, :statut)"
        );
        $requete->execute([
            'formation_id' => $formationId,
            'nom' => $nom,
            'date_debut' => $dateDebut->format('Y-m-d H:i:s'),
            'date_fin' => $dateFin->format('Y-m-d H:i:s'),
            'lieu' => $lieu,
            'capacite' => $capacite,
            'prix' => $prix,
            'statut' => $statut,
        ]);
        $this->journaliser($connexion, $utilisateurId, 'session_creation', 'Création d’une session LMS.');
        $this->rediriger('/admin/formations/lms?formation_id=' . $formationId);
    }

    public function enregistrerModule(): void
    {
        $connexion = Database::connexion();
        $utilisateurId = AdminAccess::exiger($connexion, ['formations.gerer']);
        $this->verifierPost();
        $formationId = $this->entier($_POST['formation_id'] ?? null);
        $titre = $this->texte($_POST['titre'] ?? null, 200);
        $description = $this->texte($_POST['description'] ?? '', 10000, true);
        $ordre = $this->entier($_POST['ordre'] ?? '0');
        $insert = $connexion->prepare(
            'INSERT INTO formation_modules (formation_id, titre, description, ordre)
             VALUES (:formation_id, :titre, :description, :ordre)'
        );
        $insert->execute([
            'formation_id' => $formationId,
            'titre' => $titre,
            'description' => $description,
            'ordre' => $ordre,
        ]);
        $this->journaliser($connexion, $utilisateurId, 'module_creation', 'Création d’un module LMS.');
        $this->rediriger('/admin/formations/lms?formation_id=' . $formationId);
    }

    public function enregistrerLecon(): void
    {
        $connexion = Database::connexion();
        $utilisateurId = AdminAccess::exiger($connexion, ['formations.gerer']);
        $this->verifierPost();
        $moduleId = $this->entier($_POST['module_id'] ?? null);
        $formationId = $this->entier($_POST['formation_id'] ?? null);
        $titre = $this->texte($_POST['titre'] ?? null, 200);
        $type = $_POST['type_contenu'] ?? '';
        if (!in_array($type, ['video','texte','audio','pdf','document'], true)) {
            throw new ErreurApplication('Type de contenu invalide.', 422);
        }
        $contenu = $this->texte($_POST['contenu'] ?? '', 100000, true);
        $duree = $this->entier($_POST['duree_minutes'] ?? '0');
        $ordre = $this->entier($_POST['ordre'] ?? '0');
        $insert = $connexion->prepare(
            'INSERT INTO lecons
             (module_id, titre, description, type_contenu, contenu, duree_minutes, ordre)
             VALUES (:module_id, :titre, :description, :type_contenu, :contenu, :duree, :ordre)'
        );
        $insert->execute([
            'module_id' => $moduleId,
            'titre' => $titre,
            'description' => $contenu,
            'type_contenu' => $type,
            'contenu' => $contenu,
            'duree' => $duree,
            'ordre' => $ordre,
        ]);
        $this->journaliser($connexion, $utilisateurId, 'lecon_creation', 'Création d’une leçon LMS.');
        $this->rediriger('/admin/formations/lms?formation_id=' . $formationId);
    }

    public function enregistrerEvaluation(): void
    {
        $connexion = Database::connexion();
        $utilisateurId = AdminAccess::exiger($connexion, ['formations.gerer']);
        $this->verifierPost();
        $moduleId = $this->entier($_POST['module_id'] ?? null);
        $formationId = $this->entier($_POST['formation_id'] ?? null);
        $titre = $this->texte($_POST['titre'] ?? null, 200);
        $description = $this->texte($_POST['description'] ?? '', 10000, true);
        $noteMax = $this->decimal($_POST['note_maximale'] ?? '20');
        $noteMin = $this->decimal($_POST['note_minimale'] ?? '10');
        if ((float) $noteMin > (float) $noteMax) {
            throw new ErreurApplication('La note minimale dépasse la note maximale.', 422);
        }
        $insert = $connexion->prepare(
            'INSERT INTO evaluations
             (module_id, titre, description, note_maximale, note_minimale, duree_minutes)
             VALUES (:module_id, :titre, :description, :note_max, :note_min, :duree)'
        );
        $insert->execute([
            'module_id' => $moduleId,
            'titre' => $titre,
            'description' => $description,
            'note_max' => $noteMax,
            'note_min' => $noteMin,
            'duree' => ($_POST['duree_minutes'] ?? '') !== '' ? $this->entier($_POST['duree_minutes']) : null,
        ]);
        $this->journaliser($connexion, $utilisateurId, 'evaluation_creation', 'Création d’une évaluation LMS.');
        $this->rediriger('/admin/formations/lms?formation_id=' . $formationId);
    }

    public function enregistrerCategorie(): void
    {
        $connexion = Database::connexion();
        $utilisateurId = AdminAccess::exiger($connexion, ['formations.gerer']);
        $this->verifierPost();
        $nom = $this->texte($_POST['nom'] ?? null, 150);
        $description = $this->texte($_POST['description'] ?? '', 5000, true);
        $presentation = $this->texte($_POST['presentation'] ?? '', 10000, true);
        $image = $this->texte($_POST['image'] ?? '', 255, true);
        $ordre = $this->entier($_POST['ordre_affichage'] ?? '0');
        $statut = ($_POST['statut'] ?? '1') === '1' ? 1 : 0;
        $slug = $this->slugUnique($connexion, $nom);

        $insert = $connexion->prepare(
            'INSERT INTO academie_categories
             (nom, slug, description, presentation, image, statut, ordre_affichage)
             VALUES (:nom, :slug, :description, :presentation, :image, :statut, :ordre)'
        );
        $insert->execute([
            'nom' => $nom,
            'slug' => $slug,
            'description' => $description,
            'presentation' => $presentation,
            'image' => $image,
            'statut' => $statut,
            'ordre' => $ordre,
        ]);
        $this->journaliser($connexion, $utilisateurId, 'categorie_academie_creation', 'Création d’une thématique Académie.');
        $this->rediriger('/admin/formations/lms');
    }

    private function slugUnique(PDO $connexion, string $texte): string
    {
        $base = function_exists('mb_strtolower') ? mb_strtolower(trim($texte), 'UTF-8') : strtolower(trim($texte));
        $base = strtr($base, [
            'à'=>'a','â'=>'a','ä'=>'a','ç'=>'c','é'=>'e','è'=>'e','ê'=>'e','ë'=>'e',
            'î'=>'i','ï'=>'i','ô'=>'o','ö'=>'o','ù'=>'u','û'=>'u','ü'=>'u','ÿ'=>'y',
        ]);
        $base = preg_replace('/[^a-z0-9]+/', '-', $base) ?: 'thematique';
        $base = trim($base, '-');
        $slug = $base;
        $numero = 2;
        while (true) {
            $requete = $connexion->prepare('SELECT COUNT(*) FROM academie_categories WHERE slug = :slug');
            $requete->execute(['slug' => $slug]);
            if ((int) $requete->fetchColumn() === 0) {
                return $slug;
            }
            $slug = $base . '-' . $numero++;
        }
    }

    public function modifierStatutSession(): void
    {
        $connexion = Database::connexion();
        $utilisateurId = AdminAccess::exiger($connexion, ['formations.gerer']);
        $this->verifierPost();
        $sessionId = $this->entier($_POST['session_id'] ?? null);
        $statut = (string) ($_POST['statut'] ?? '');
        if (!in_array($statut, ['planifiee','ouverte','complete','terminee','annulee'], true)) {
            throw new ErreurApplication('Statut de session invalide.', 422);
        }
        $session = $connexion->prepare(
            'SELECT id, formation_id FROM sessions_formation WHERE id = :id'
        );
        $session->execute(['id' => $sessionId]);
        $data = $session->fetch();
        if (!$data) {
            throw new ErreurApplication('Session introuvable.', 404);
        }
        $connexion->prepare(
            'UPDATE sessions_formation SET statut = :statut WHERE id = :id'
        )->execute(['statut' => $statut, 'id' => $sessionId]);
        $this->journaliser($connexion, $utilisateurId, 'session_statut_modifie', 'Statut LMS modifié.');
        $this->rediriger('/admin/formations/lms?formation_id=' . (int) $data['formation_id']);
    }

    public function enregistrerPresence(): void
    {
        $connexion = Database::connexion();
        $utilisateurId = AdminAccess::exiger($connexion, ['formations.gerer']);
        $this->verifierPost();
        $inscriptionId = $this->entier($_POST['inscription_id'] ?? null);
        $sessionId = $this->entier($_POST['session_id'] ?? null);
        $dateSeance = (string) ($_POST['date_seance'] ?? '');
        $statut = (string) ($_POST['statut'] ?? '');
        $commentaire = $this->texte($_POST['commentaire'] ?? '', 1000, true);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateSeance)
            || !in_array($statut, ['present','absent','excuse'], true)) {
            throw new ErreurApplication('Présence invalide.', 422);
        }
        $insert = $connexion->prepare(
            "INSERT INTO presences
             (inscription_id, session_id, date_seance, statut, commentaire)
             VALUES (:inscription_id, :session_id, :date_seance, :statut, :commentaire)
             ON DUPLICATE KEY UPDATE statut = VALUES(statut), commentaire = VALUES(commentaire)"
        );
        $insert->execute([
            'inscription_id' => $inscriptionId,
            'session_id' => $sessionId,
            'date_seance' => $dateSeance,
            'statut' => $statut,
            'commentaire' => $commentaire,
        ]);
        $this->journaliser($connexion, $utilisateurId, 'presence_enregistree', 'Présence LMS enregistrée.');
        $session = $connexion->prepare('SELECT formation_id FROM sessions_formation WHERE id = :id');
        $session->execute(['id' => $sessionId]);
        $formationId = $session->fetchColumn();
        $this->rediriger('/admin/formations/lms?formation_id=' . (int) $formationId);
    }

    public function enregistrerClasseLive(): void
    {
        $connexion = Database::connexion();
        $utilisateurId = AdminAccess::exiger($connexion, ['formations.gerer']);
        $this->verifierPost();
        $formationId = $this->entier($_POST['formation_id'] ?? null);
        $sessionId = ($_POST['session_id'] ?? '') !== '' ? $this->entier($_POST['session_id']) : null;
        $titre = $this->texte($_POST['titre'] ?? null, 200);
        $dateDebut = $this->datetime($_POST['date_debut'] ?? null);
        $dateFin = ($_POST['date_fin'] ?? '') !== '' ? $this->datetime($_POST['date_fin']) : null;
        $lien = $this->texte($_POST['lien_visioconference'] ?? '', 500, true);
        if ($lien === '') {
            throw new ErreurApplication('Un lien de visioconférence réel doit être saisi.', 422);
        }
        if (!preg_match('#^https://#i', $lien)) {
            throw new ErreurApplication('Le lien de visioconférence doit utiliser HTTPS.', 422);
        }
        if ($dateFin !== null && $dateFin < $dateDebut) {
            throw new ErreurApplication('La fin de la classe précède son début.', 422);
        }
        $insert = $connexion->prepare(
            'INSERT INTO academie_classes_live
             (formation_id, session_id, titre, date_debut, date_fin, lien_visioconference, informations, statut)
             VALUES (:formation_id, :session_id, :titre, :date_debut, :date_fin, :lien, :informations, "planifiee")'
        );
        $insert->execute([
            'formation_id' => $formationId,
            'session_id' => $sessionId,
            'titre' => $titre,
            'date_debut' => $dateDebut->format('Y-m-d H:i:s'),
            'date_fin' => $dateFin?->format('Y-m-d H:i:s'),
            'lien' => $lien,
            'informations' => $this->texte($_POST['informations'] ?? '', 10000, true),
        ]);
        $this->journaliser($connexion, $utilisateurId, 'classe_live_creee', 'Classe virtuelle LMS créée.');
        $this->rediriger('/admin/formations/lms?formation_id=' . $formationId);
    }

    public function enregistrerChapitre(): void
    {
        $connexion = Database::connexion();
        $utilisateurId = AdminAccess::exiger($connexion, ['formations.gerer']);
        $this->verifierPost();
        $moduleId = $this->entier($_POST['module_id'] ?? null);
        $formationId = $this->entier($_POST['formation_id'] ?? null);
        $titre = $this->texte($_POST['titre'] ?? null, 200);
        $description = $this->texte($_POST['description'] ?? '', 10000, true);
        $ordre = $this->entier($_POST['ordre'] ?? '0');
        $module = $connexion->prepare(
            'SELECT id FROM formation_modules WHERE id = :id AND formation_id = :formation_id'
        );
        $module->execute(['id' => $moduleId, 'formation_id' => $formationId]);
        if (!$module->fetchColumn()) {
            throw new ErreurApplication('Module introuvable.', 404);
        }
        $insert = $connexion->prepare(
            'INSERT INTO academie_chapitres (module_id, titre, description, ordre)
             VALUES (:module_id, :titre, :description, :ordre)'
        );
        $insert->execute([
            'module_id' => $moduleId,
            'titre' => $titre,
            'description' => $description,
            'ordre' => $ordre,
        ]);
        $this->journaliser($connexion, $utilisateurId, 'chapitre_creation', 'Création d’un chapitre LMS.');
        $this->rediriger('/admin/formations/lms?formation_id=' . $formationId);
    }

    public function modifierListeAttente(): void
    {
        $connexion = Database::connexion();
        $utilisateurId = AdminAccess::exiger($connexion, ['formations.gerer']);
        $this->verifierPost();
        $attenteId = $this->entier($_POST['attente_id'] ?? null);
        $statut = (string) ($_POST['statut'] ?? '');
        if (!in_array($statut, ['en_attente','notifie','confirme','annule'], true)) {
            throw new ErreurApplication('Statut de liste d’attente invalide.', 422);
        }
        $update = $connexion->prepare(
            'UPDATE academie_liste_attente attente
             INNER JOIN sessions_formation s ON s.id = attente.session_id
             SET attente.statut = :statut
             WHERE attente.id = :id'
        );
        $update->execute(['statut' => $statut, 'id' => $attenteId]);
        $this->journaliser($connexion, $utilisateurId, 'liste_attente_modifiee', 'Liste d’attente LMS modifiée.');
        $formationId = filter_var($_POST['formation_id'] ?? null, FILTER_VALIDATE_INT);
        $this->rediriger('/admin/formations/lms' . ($formationId !== false ? '?formation_id=' . (int) $formationId : ''));
    }

    private function verifierPost(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
            || !JetonCsrf::estValide($_POST['_jeton_csrf'] ?? null)) {
            throw new ErreurApplication('La session a expiré. Actualisez la page puis réessayez.', 419);
        }
    }

    private function entier(mixed $valeur): int
    {
        $entier = filter_var($valeur, FILTER_VALIDATE_INT);
        if ($entier === false || $entier < 0) {
            throw new ErreurApplication('Une valeur numérique est invalide.', 422);
        }
        return (int) $entier;
    }

    private function texte(mixed $valeur, int $maximum, bool $facultatif = false): string
    {
        if (!is_string($valeur)) {
            throw new ErreurApplication('Une valeur texte est invalide.', 422);
        }
        $texte = trim($valeur);
        if (!$facultatif && $texte === '') {
            throw new ErreurApplication('Ce champ est obligatoire.', 422);
        }
        if (strlen($texte) > $maximum) {
            throw new ErreurApplication('Ce champ est trop long.', 422);
        }
        return $texte;
    }

    private function decimal(mixed $valeur): string
    {
        if (!is_string($valeur) || !preg_match('/^\d+(?:\.\d{1,2})?$/', $valeur)) {
            throw new ErreurApplication('Un montant ou une note est invalide.', 422);
        }
        return $valeur;
    }

    private function datetime(mixed $valeur): \DateTimeImmutable
    {
        if (!is_string($valeur)) {
            throw new ErreurApplication('Une date est invalide.', 422);
        }
        $date = \DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $valeur);
        $erreurs = \DateTimeImmutable::getLastErrors();
        if (!$date || ($erreurs !== false && ($erreurs['warning_count'] > 0 || $erreurs['error_count'] > 0))) {
            throw new ErreurApplication('Une date est invalide.', 422);
        }
        return $date;
    }

    private function journaliser(PDO $connexion, int $utilisateurId, string $action, string $description): void
    {
        $insert = $connexion->prepare(
            "INSERT INTO journaux_activites
             (utilisateur_id, action, module, description)
             VALUES (:utilisateur_id, :action, 'academie', :description)"
        );
        $insert->execute([
            'utilisateur_id' => $utilisateurId,
            'action' => $action,
            'description' => $description,
        ]);
    }

    private function rediriger(string $chemin): never
    {
        header('Location: ' . Html::url($chemin), true, 303);
        exit;
    }
}
