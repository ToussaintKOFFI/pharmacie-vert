<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ErreurApplication;
use PDO;

final class AdministrationContexte
{
    public static function charger(PDO $connexion, int $utilisateurId): array
    {
        $utilisateur = $connexion->prepare(
            "SELECT id, prenom, nom, email, photo
             FROM utilisateurs
             WHERE id = :id AND statut = 'actif'"
        );
        $utilisateur->execute(['id' => $utilisateurId]);
        $profil = $utilisateur->fetch();
        if (!$profil) {
            throw new ErreurApplication('Compte administrateur introuvable.', 403);
        }

        $requetePermissions = $connexion->prepare(
            'SELECT DISTINCT permission.nom
             FROM utilisateur_roles utilisateur_role
             INNER JOIN role_permissions role_permission ON role_permission.role_id = utilisateur_role.role_id
             INNER JOIN permissions permission ON permission.id = role_permission.permission_id
             WHERE utilisateur_role.utilisateur_id = :id'
        );
        $requetePermissions->execute(['id' => $utilisateurId]);
        $permissions = array_fill_keys($requetePermissions->fetchAll(PDO::FETCH_COLUMN), true);

        $requeteRoles = $connexion->prepare(
            'SELECT role.nom
             FROM utilisateur_roles utilisateur_role
             INNER JOIN roles role ON role.id = utilisateur_role.role_id
             WHERE utilisateur_role.utilisateur_id = :id
             ORDER BY role.nom'
        );
        $requeteRoles->execute(['id' => $utilisateurId]);

        try {
            $serviceNotifications = new NotificationService($connexion);
            $notificationsListe = $serviceNotifications->lister($utilisateurId, 'non_lues', 5);
            $nombreNotificationsNonLues = $serviceNotifications->compterNonLues($utilisateurId);
        } catch (\Throwable) {
            // L’en-tête reste utilisable pendant la mise à niveau vers la migration 022.
            $notifications = $connexion->prepare(
                'SELECT id, titre, message, created_at FROM notifications
                 WHERE utilisateur_id = :id AND est_lue = 0 AND canal = \'interne\'
                 ORDER BY created_at DESC, id DESC LIMIT 5'
            );
            $notifications->execute(['id' => $utilisateurId]);
            $notificationsListe = $notifications->fetchAll(PDO::FETCH_ASSOC);
            $nombreNotificationsNonLues = self::compterNotificationsNonLues($connexion, $utilisateurId);
        }
        $dernierId = $connexion->prepare('SELECT COALESCE(MAX(id), 0) FROM notifications WHERE utilisateur_id = :id');
        $dernierId->execute(['id' => $utilisateurId]);

        return [
            'profil' => $profil,
            'roles' => $requeteRoles->fetchAll(PDO::FETCH_COLUMN),
            'permissions' => $permissions,
            'notifications' => $notificationsListe,
            'notifications_non_lues' => $nombreNotificationsNonLues,
            'notifications_dernier_id' => (int) $dernierId->fetchColumn(),
            'preferences_notifications' => (new NotificationPreferenceService($connexion))->charger($utilisateurId),
            'menu' => self::construireMenu($permissions),
        ];
    }

    private static function compterNotificationsNonLues(PDO $connexion, int $utilisateurId): int
    {
        $requete = $connexion->prepare(
            'SELECT COUNT(*) FROM notifications
             WHERE utilisateur_id = :id AND est_lue = 0 AND canal = \'interne\''
        );
        $requete->execute(['id' => $utilisateurId]);

        return (int) $requete->fetchColumn();
    }

    private static function construireMenu(array $permissions): array
    {
        $possede = static fn(array $noms): bool => (bool) array_intersect_key($permissions, array_fill_keys($noms, true));
        $groupes = [];

        $pilotage = [];
        if ($possede(['tableau_bord.consulter'])) {
            $pilotage[] = ['titre' => 'Tableau de bord', 'url' => '/admin'];
        }
        if ($possede(['audit.consulter'])) {
            $pilotage[] = ['titre' => 'Audit', 'url' => '/admin/audit'];
        }
        if ($pilotage) {
            $groupes[] = ['titre' => 'Pilotage', 'liens' => $pilotage];
        }

        $boutique = [];
        if ($possede(['produits.gerer'])) {
            $boutique[] = ['titre' => 'Catégories', 'url' => '/admin/categories'];
            $boutique[] = ['titre' => 'Produits et stocks', 'url' => '/admin/produits'];
        }
        if ($possede(['stocks.gerer'])) {
            $boutique[] = ['titre' => 'Inventaires et alertes', 'url' => '/admin/inventaires'];
        }
        if ($possede(['commandes.consulter', 'commandes.gerer'])) {
            $boutique[] = ['titre' => 'Commandes', 'url' => '/admin/commandes'];
            $boutique[] = ['titre' => 'Retours', 'url' => '/admin/retours'];
        }
        if ($possede(['commandes.consulter', 'paiements.consulter'])) {
            $boutique[] = ['titre' => 'Factures et proformas', 'url' => '/admin/factures'];
        }
        if ($possede(['livraisons.gerer'])) {
            $boutique[] = ['titre' => 'Zones de livraison', 'url' => '/admin/livraisons/zones'];
        }
        if ($possede(['paiements.consulter'])) {
            $boutique[] = ['titre' => 'Achats de livres', 'url' => '/admin/bibliotheque/achats'];
        }
        if ($boutique) {
            $groupes[] = ['titre' => 'Boutique', 'liens' => $boutique];
        }

        $academie = [];
        if ($possede(['formations.gerer'])) {
            $academie[] = ['titre' => 'Sessions, modules et leçons', 'url' => '/admin/formations/lms'];
        }
        if ($possede(['contenu.gerer'])) {
            $academie[] = ['titre' => 'Formations publiques', 'url' => '/admin/contenus/formations'];
            $academie[] = ['titre' => 'Événements', 'url' => '/admin/evenements'];
            $academie[] = ['titre' => 'Abonnements', 'url' => '/admin/abonnements'];
        }
        if ($academie) {
            $groupes[] = ['titre' => 'Académie & événements', 'liens' => $academie];
        }

        $contenus = [];
        if ($possede(['sante_naturelle.gerer', 'sante_naturelle.verifier', 'sante_naturelle.publier'])) {
            $contenus[] = ['titre' => 'Vue d’ensemble santé', 'url' => '/admin/sante'];
        }
        if ($possede(['sante_naturelle.gerer'])) {
            $contenus[] = ['titre' => 'Présentation santé', 'url' => '/admin/sante/presentation'];
            $contenus[] = ['titre' => 'Catégories de plantes', 'url' => '/admin/sante/categories'];
            $contenus[] = ['titre' => 'Plantes et catégories', 'url' => '/admin/sante/plantes'];
            $contenus[] = ['titre' => 'Articles santé', 'url' => '/admin/sante/articles'];
        }
        if ($possede(['sante_naturelle.verifier'])) {
            $contenus[] = ['titre' => 'Sources documentaires', 'url' => '/admin/sante/sources'];
        }
        if ($possede(['contenu.gerer'])) {
            $contenus[] = ['titre' => 'Contenus du site', 'url' => '/admin/contenus'];
            $contenus[] = ['titre' => 'Livres publics', 'url' => '/admin/contenus/livres'];
            $contenus[] = ['titre' => 'Actualités publiques', 'url' => '/admin/contenus/actualites'];
            $contenus[] = ['titre' => 'Témoignages publics', 'url' => '/admin/contenus/temoignages'];
            $contenus[] = ['titre' => 'Médiathèque', 'url' => '/admin/medias'];
            $contenus[] = ['titre' => 'Newsletter', 'url' => '/admin/newsletter'];
        }
        if ($contenus) {
            $groupes[] = ['titre' => 'Santé & contenus', 'liens' => $contenus];
        }

        $relations = [];
        if ($possede(['utilisateurs.consulter', 'utilisateurs.gerer'])) {
            $relations[] = ['titre' => 'Utilisateurs', 'url' => '/admin/utilisateurs'];
        }
        if ($possede(['contact.demandes.consulter', 'contact.demandes.gerer'])) {
            $relations[] = ['titre' => 'Demandes de contact', 'url' => '/admin/contact'];
        }
        if ($possede(['contact.faq.gerer'])) {
            $relations[] = ['titre' => 'FAQ', 'url' => '/admin/contact/faq'];
        }
        if ($possede(['contact.coordonnees.gerer'])) {
            $relations[] = ['titre' => 'Coordonnées publiques', 'url' => '/admin/contact/coordonnees'];
        }
        if ($possede(['emails.gerer'])) {
            $relations[] = ['titre' => 'Gestion des e-mails', 'url' => '/admin/emails'];
        }
        if ($relations) {
            $groupes[] = ['titre' => 'Clients & assistance', 'liens' => $relations];
        }

        $administration = [
            ['titre' => 'Double authentification', 'url' => '/admin/mfa/configurer'],
        ];
        if ($possede(['roles.gerer'])) {
            $administration[] = ['titre' => 'Rôles et permissions', 'url' => '/admin/roles'];
        }
        if ($possede(['contenu.gerer'])) {
            $administration[] = ['titre' => 'Paramètres du site', 'url' => '/admin/contenus/parametres'];
        }
        if ($administration) {
            $groupes[] = ['titre' => 'Administration', 'liens' => $administration];
        }

        return $groupes;
    }
}
