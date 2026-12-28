<?php

declare(strict_types=1);

namespace App\Modules\Administration\Controllers;

use App\Core\Database;
use App\Exceptions\ErreurApplication;
use App\Helpers\AdminAccess;
use App\Helpers\Html;
use App\Helpers\JetonCsrf;
use App\Services\LivreFichierService;
use PDO;
use PDOException;
use Throwable;

final class SuppressionAdminController
{
    private const RESSOURCES = [
        'formation' => ['table' => 'formations', 'permission' => ['formations.gerer', 'contenu.gerer'], 'retour' => '/admin/contenus/formations', 'libelle' => 'formation'],
        'livre' => ['table' => 'livres', 'permission' => ['contenu.gerer'], 'retour' => '/admin/contenus/livres', 'libelle' => 'livre'],
        'actualite' => ['table' => 'articles', 'permission' => ['contenu.gerer'], 'retour' => '/admin/contenus/actualites', 'libelle' => 'article'],
        'temoignage' => ['table' => 'temoignages', 'permission' => ['contenu.gerer'], 'retour' => '/admin/contenus/temoignages', 'libelle' => 'témoignage'],
        'evenement' => ['table' => 'evenements', 'permission' => ['contenu.gerer'], 'retour' => '/admin/evenements', 'libelle' => 'événement'],
        'formule_abonnement' => ['table' => 'formules_abonnement', 'permission' => ['contenu.gerer'], 'retour' => '/admin/abonnements', 'libelle' => 'formule d’abonnement'],
        'campagne_email' => ['table' => 'campagnes_marketing', 'permission' => ['emails.gerer'], 'retour' => '/admin/emails/campagnes', 'libelle' => 'campagne e-mail'],
        'inventaire' => ['table' => 'inventaires', 'permission' => ['stocks.gerer'], 'retour' => '/admin/inventaires', 'libelle' => 'inventaire'],
        'retour_commande' => ['table' => 'retours_commandes', 'permission' => ['commandes.gerer'], 'retour' => '/admin/retours', 'libelle' => 'demande de retour'],
        'notification' => ['table' => 'notifications', 'permission' => null, 'retour' => '/admin/notifications', 'libelle' => 'notification'],
        'categorie_boutique' => ['table' => 'categories', 'permission' => ['produits.gerer'], 'retour' => '/admin/categories', 'libelle' => 'catégorie'],
        'produit' => ['table' => 'produits', 'permission' => ['produits.gerer'], 'retour' => '/admin/produits', 'libelle' => 'produit'],
        'zone_livraison' => ['table' => 'zones_livraison', 'permission' => ['livraisons.gerer'], 'retour' => '/admin/livraisons/zones', 'libelle' => 'zone de livraison'],
        'page' => ['table' => 'pages', 'permission' => ['contenu.gerer'], 'retour' => '/admin/contenus/pages', 'libelle' => 'page'],
        'banniere' => ['table' => 'bannieres', 'permission' => ['contenu.gerer'], 'retour' => '/admin/contenus/bannieres', 'libelle' => 'bannière'],
        'element_pharmacie' => ['table' => 'pharmacie_elements', 'permission' => ['contenu.gerer'], 'retour' => '/admin/contenus/elements', 'libelle' => 'élément'],
        'abonne_newsletter' => ['table' => 'newsletter', 'permission' => ['contenu.gerer'], 'retour' => '/admin/newsletter', 'libelle' => 'abonné'],
        'categorie_plante' => ['table' => 'categories_plantes', 'permission' => ['sante_naturelle.gerer'], 'retour' => '/admin/sante/categories', 'libelle' => 'catégorie de plante'],
        'plante' => ['table' => 'plantes', 'permission' => ['sante_naturelle.gerer'], 'retour' => '/admin/sante/plantes', 'libelle' => 'fiche de plante'],
        'categorie_article_sante' => ['table' => 'categories_sante', 'permission' => ['sante_naturelle.gerer'], 'retour' => '/admin/sante/categories', 'libelle' => 'catégorie santé'],
        'article_sante' => ['table' => 'articles', 'permission' => ['sante_naturelle.gerer'], 'retour' => '/admin/sante/articles', 'libelle' => 'article santé'],
        'source_documentaire' => ['table' => 'sources_documentaires', 'permission' => ['sante_naturelle.gerer'], 'retour' => '/admin/sante/sources', 'libelle' => 'source documentaire'],
        'demande_contact' => ['table' => 'demandes_contact', 'permission' => ['contact.demandes.gerer'], 'retour' => '/admin/contact', 'libelle' => 'demande de contact'],
        'faq' => ['table' => 'faq', 'permission' => ['contact.faq.gerer'], 'retour' => '/admin/contact/faq', 'libelle' => 'question fréquente'],
        'categorie_faq' => ['table' => 'categories_faq', 'permission' => ['contact.faq.gerer'], 'retour' => '/admin/contact/faq', 'libelle' => 'catégorie FAQ'],
        'categorie_academie' => ['table' => 'academie_categories', 'permission' => ['formations.gerer'], 'retour' => '/admin/formations/lms', 'libelle' => 'thématique académique'],
        'session_formation' => ['table' => 'sessions_formation', 'permission' => ['formations.gerer'], 'retour' => '/admin/formations/lms', 'libelle' => 'session de formation'],
        'module_formation' => ['table' => 'formation_modules', 'permission' => ['formations.gerer'], 'retour' => '/admin/formations/lms', 'libelle' => 'module de formation'],
        'chapitre_formation' => ['table' => 'academie_chapitres', 'permission' => ['formations.gerer'], 'retour' => '/admin/formations/lms', 'libelle' => 'chapitre'],
        'lecon_formation' => ['table' => 'lecons', 'permission' => ['formations.gerer'], 'retour' => '/admin/formations/lms', 'libelle' => 'leçon'],
        'evaluation_formation' => ['table' => 'evaluations', 'permission' => ['formations.gerer'], 'retour' => '/admin/formations/lms', 'libelle' => 'évaluation'],
        'classe_virtuelle' => ['table' => 'academie_classes_live', 'permission' => ['formations.gerer'], 'retour' => '/admin/formations/lms', 'libelle' => 'classe virtuelle'],
        'attente_formation' => ['table' => 'academie_liste_attente', 'permission' => ['formations.gerer'], 'retour' => '/admin/formations/lms', 'libelle' => 'inscription en liste d’attente'],
        'role' => ['table' => 'roles', 'permission' => ['roles.gerer'], 'retour' => '/admin/roles', 'libelle' => 'rôle'],
        'utilisateur' => ['table' => 'utilisateurs', 'permission' => ['utilisateurs.gerer'], 'retour' => '/admin/utilisateurs', 'libelle' => 'compte utilisateur'],
    ];

    public function supprimer(): void
    {
        $connexion = Database::connexion();
        $ressource = $_POST['ressource'] ?? null;
        if (!is_string($ressource) || !isset(self::RESSOURCES[$ressource])) {
            throw new ErreurApplication('Le type de donnée à supprimer est invalide.', 422);
        }
        $configuration = self::RESSOURCES[$ressource];
        $utilisateurId = $ressource === 'notification'
            ? AdminAccess::exigerAdministrateur($connexion)
            : AdminAccess::exiger($connexion, $configuration['permission']);
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
            || !JetonCsrf::estValide($_POST['_jeton_csrf'] ?? null)) {
            throw new ErreurApplication('La session a expiré. Actualisez la page puis réessayez.', 419);
        }
        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            throw new ErreurApplication('La donnée sélectionnée est invalide.', 422);
        }
        if ($ressource === 'utilisateur' && (int) ($_SESSION['utilisateur_id'] ?? 0) === (int) $id) {
            throw new ErreurApplication('Votre compte connecté ne peut pas être supprimé depuis cette session.', 409);
        }
        if ($ressource === 'role') {
            $role = $connexion->prepare('SELECT nom FROM roles WHERE id = :id LIMIT 1');
            $role->execute(['id' => $id]);
            if ($role->fetchColumn() === 'super_administrateur') {
                throw new ErreurApplication('Le rôle super-administrateur est protégé.', 409);
            }
        }

        if ($ressource === 'campagne_email') {
            $campagne = $connexion->prepare('SELECT statut FROM campagnes_marketing WHERE id = :id AND canal = \'email\' LIMIT 1');
            $campagne->execute(['id' => $id]);
            $statutCampagne = $campagne->fetchColumn();
            if ($statutCampagne === false) {
                throw new ErreurApplication('La campagne sélectionnée est introuvable.', 404);
            }
            if (in_array($statutCampagne, ['programme', 'en_file'], true)) {
                throw new ErreurApplication('Annulez d’abord la campagne avant de la supprimer.', 409);
            }
        }

        $fichiersLivre = null;
        if ($ressource === 'livre') {
            $lecture = $connexion->prepare('SELECT fichier_numerique, extrait_gratuit FROM livres WHERE id = :id LIMIT 1');
            $lecture->execute(['id' => $id]);
            $fichiersLivre = $lecture->fetch(PDO::FETCH_ASSOC);
            if (!$fichiersLivre) {
                throw new ErreurApplication('Le livre sélectionné est introuvable.', 404);
            }
        }

        try {
            $connexion->beginTransaction();
            $conditionUtilisateur = $ressource === 'notification' ? ' AND utilisateur_id = :utilisateur_id' : '';
            $suppression = $connexion->prepare('DELETE FROM `' . $configuration['table'] . '` WHERE id = :id' . $conditionUtilisateur);
            $parametresSuppression = ['id' => $id];
            if ($ressource === 'notification') {
                $parametresSuppression['utilisateur_id'] = $utilisateurId;
            }
            $suppression->execute($parametresSuppression);
            if ($suppression->rowCount() !== 1) {
                throw new ErreurApplication('La donnée sélectionnée est introuvable.', 404);
            }
            $journal = $connexion->prepare(
                'INSERT INTO journaux_activites (utilisateur_id, action, module, description)
                 VALUES (:utilisateur_id, :action, :module, :description)'
            );
            $journal->execute([
                'utilisateur_id' => $utilisateurId,
                'action' => 'enregistrement_supprime',
                'module' => 'administration',
                'description' => ucfirst($configuration['libelle']) . ' #' . (int) $id . ' supprimé depuis le panneau.',
            ]);
            $connexion->commit();
        } catch (PDOException $exception) {
            if ($connexion->inTransaction()) {
                $connexion->rollBack();
            }
            if (str_starts_with((string) $exception->getCode(), '23')) {
                $_SESSION['message_admin'] = 'Suppression bloquée : cette donnée est encore utilisée. Supprimez d’abord les éléments associés ou archivez-la.';
                $this->rediriger($configuration['retour']);
            }
            throw $exception;
        } catch (Throwable $exception) {
            if ($connexion->inTransaction()) {
                $connexion->rollBack();
            }
            throw $exception;
        }

        if ($ressource === 'livre' && is_array($fichiersLivre)) {
            $fichiers = new LivreFichierService();
            try {
                $fichiers->supprimer(is_string($fichiersLivre['fichier_numerique']) ? $fichiersLivre['fichier_numerique'] : null);
                $fichiers->supprimer(is_string($fichiersLivre['extrait_gratuit']) ? $fichiersLivre['extrait_gratuit'] : null);
            } catch (Throwable $exception) {
                error_log('Un fichier privé associé à un livre supprimé n’a pas pu être effacé.');
            }
        }

        $_SESSION['message_admin'] = 'La donnée a été supprimée.';
        $this->rediriger($configuration['retour']);
    }

    private function rediriger(string $url): never
    {
        header('Location: ' . Html::url($url), true, 303);
        exit;
    }
}
