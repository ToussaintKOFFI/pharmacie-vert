<?php

declare(strict_types=1);

namespace App\Services;

use App\Helpers\AdminAccess;
use PDO;
use Throwable;

final class NotificationService
{
    private const PERMISSIONS = [
        'commandes' => ['commandes.consulter', 'commandes.gerer'],
        'stocks' => ['stocks.gerer', 'produits.gerer'],
        'paiements' => ['paiements.consulter'],
        'academie' => ['formations.gerer', 'contenu.gerer'],
        'messages' => ['contact.demandes.consulter', 'contact.demandes.gerer'],
        'newsletter' => ['emails.gerer', 'contenu.gerer'],
        'securite' => ['audit.consulter', 'roles.gerer', 'utilisateurs.gerer'],
    ];

    public function __construct(private readonly PDO $connexion)
    {
    }

    /** Compatibilité avec les notifications historiques déjà émises par les autres modules. */
    public function creer(
        int $utilisateurId,
        string $titre,
        string $message,
        string $type = 'information',
        string $canal = 'interne'
    ): int {
        $insert = $this->connexion->prepare(
            "INSERT INTO notifications
             (utilisateur_id, titre, message, type, canal, est_lue)
             VALUES (:utilisateur_id, :titre, :message, :type, :canal, 0)"
        );
        $insert->execute([
            'utilisateur_id' => $utilisateurId,
            'titre' => $titre,
            'message' => $message,
            'type' => $type,
            'canal' => $canal,
        ]);

        return (int) $this->connexion->lastInsertId();
    }

    /** La notification ne doit jamais faire échouer la commande ou l’action métier qui l’a déclenchée. */
    public function notifierAdministrateurs(
        array $permissions,
        string $categorie,
        string $titre,
        string $message,
        string $urlInterne,
        string $cleEvenement,
        string $priorite = 'ordinaire',
        ?string $referenceType = null,
        ?int $referenceId = null,
        array $donnees = []
    ): int {
        try {
            if ($this->connexion->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') {
                return 0;
            }
            $categories = NotificationPreferenceService::CATEGORIES;
            if (!isset($categories[$categorie]) || !$this->urlInterneValide($urlInterne)
                || !in_array($priorite, ['ordinaire', 'importante', 'urgente'], true)
                || trim($cleEvenement) === '') {
                return 0;
            }
            $permissions = array_values(array_unique(array_filter($permissions, 'is_string')));
            if ($permissions === []) {
                return 0;
            }

            $marqueurs = implode(', ', array_fill(0, count($permissions), '?'));
            $destinataires = $this->connexion->prepare(
                "SELECT DISTINCT utilisateur.id
                 FROM utilisateurs utilisateur
                 INNER JOIN utilisateur_roles utilisateur_role ON utilisateur_role.utilisateur_id = utilisateur.id
                 INNER JOIN role_permissions role_permission ON role_permission.role_id = utilisateur_role.role_id
                 INNER JOIN permissions permission ON permission.id = role_permission.permission_id
                 WHERE utilisateur.statut = 'actif' AND permission.nom IN ({$marqueurs})"
            );
            $destinataires->execute($permissions);
            $utilisateurs = $destinataires->fetchAll(PDO::FETCH_COLUMN);
            if ($utilisateurs === []) {
                return 0;
            }

            $preferences = new NotificationPreferenceService($this->connexion);
            $cle = $categorie === 'stocks' && ($donnees['type'] ?? '') === 'rupture_stock'
                ? 'rupture_stock'
                : ($categorie === 'stocks' ? 'stock_faible' : $categorie);
            $requete = $this->connexion->prepare(
                'INSERT INTO notifications
                 (utilisateur_id, titre, message, type, canal, est_lue, categorie, priorite,
                  reference_type, reference_id, url_interne, donnees_json, cle_deduplication)
                 VALUES (:utilisateur, :titre, :message, :type, \'interne\', 0, :categorie, :priorite,
                         :reference_type, :reference_id, :url, :donnees, :cle)
                 ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)'
            );
            $nombre = 0;
            foreach ($utilisateurs as $utilisateurId) {
                $preferencesAdmin = $preferences->charger((int) $utilisateurId);
                if (!$preferencesAdmin['actif'] || empty($preferencesAdmin['categories'][$categorie])
                    || empty($preferencesAdmin['categories'][$cle])) {
                    continue;
                }
                $typeNotification = is_string($donnees['type'] ?? null) && $donnees['type'] !== ''
                    ? $donnees['type']
                    : ($categorie === 'stocks' ? $cle : $categorie);
                $donneesAvecType = $donnees + ['type' => $typeNotification];
                $json = json_encode($donneesAvecType, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                $requete->execute([
                    'utilisateur' => (int) $utilisateurId,
                    'titre' => function_exists('mb_substr') ? mb_substr($titre, 0, 200, 'UTF-8') : substr($titre, 0, 200),
                    'message' => $message,
                    'type' => $typeNotification,
                    'categorie' => $categorie,
                    'priorite' => $priorite,
                    'reference_type' => $referenceType,
                    'reference_id' => $referenceId,
                    'url' => $urlInterne,
                    'donnees' => $json === false ? null : $json,
                    'cle' => hash('sha256', $categorie . ':' . $cleEvenement . ':' . $utilisateurId),
                ]);
                $nombre++;
            }

            return $nombre;
        } catch (Throwable $exception) {
            error_log('Admin notification dispatch failed: ' . $exception::class);
            return 0;
        }
    }

    public function categoriesAutorisees(int $utilisateurId): array
    {
        $requete = $this->connexion->prepare(
            'SELECT DISTINCT permission.nom
             FROM utilisateurs utilisateur
             INNER JOIN utilisateur_roles utilisateur_role ON utilisateur_role.utilisateur_id = utilisateur.id
             INNER JOIN role_permissions role_permission ON role_permission.role_id = utilisateur_role.role_id
             INNER JOIN permissions permission ON permission.id = role_permission.permission_id
             WHERE utilisateur.id = :id AND utilisateur.statut = \'actif\''
        );
        $requete->execute(['id' => $utilisateurId]);
        $permissions = array_fill_keys($requete->fetchAll(PDO::FETCH_COLUMN), true);
        $categories = [];
        foreach (self::PERMISSIONS as $categorie => $requises) {
            if (array_intersect_key($permissions, array_fill_keys($requises, true))) {
                $categories[] = $categorie;
            }
        }
        if (AdminAccess::estAdministrateur($this->connexion, $utilisateurId)) {
            $categories[] = 'autres';
        }

        return array_values(array_unique($categories));
    }

    public function lister(int $utilisateurId, string $filtre = 'toutes', int $limite = 50): array
    {
        $parametres = ['utilisateur' => $utilisateurId];
        $where = $this->conditionCategorie($utilisateurId, $parametres);
        $where .= ' AND notification.canal = \'interne\' AND notification.archivee_le '
            . ($filtre === 'archivees' ? 'IS NOT NULL' : 'IS NULL');
        if ($filtre === 'non_lues') {
            $where .= ' AND notification.est_lue = 0';
        } elseif (isset(NotificationPreferenceService::CATEGORIES[$filtre])) {
            $where .= ' AND notification.categorie = :filtre_categorie';
            $parametres['filtre_categorie'] = $filtre;
        }
        $limite = max(1, min(100, $limite));
        $requete = $this->connexion->prepare(
            'SELECT notification.id, notification.titre, notification.message, notification.type,
                    notification.categorie, notification.priorite, notification.url_interne,
                    notification.donnees_json, notification.est_lue, notification.date_lecture,
                    notification.archivee_le, notification.created_at
             FROM notifications notification WHERE ' . $where .
            ' ORDER BY notification.id DESC LIMIT ' . $limite
        );
        $requete->execute($parametres);
        return $this->normaliser($requete->fetchAll(PDO::FETCH_ASSOC));
    }

    public function flux(int $utilisateurId, int $apresId, int $limite = 30): array
    {
        $parametres = ['utilisateur' => $utilisateurId, 'apres' => $apresId];
        $where = $this->conditionCategorie($utilisateurId, $parametres)
            . ' AND notification.canal = \'interne\' AND notification.archivee_le IS NULL'
            . ' AND notification.est_lue = 0 AND notification.id > :apres';
        $requete = $this->connexion->prepare(
            'SELECT notification.id, notification.titre, notification.message, notification.type,
                    notification.categorie, notification.priorite, notification.url_interne,
                    notification.donnees_json, notification.est_lue, notification.date_lecture, notification.created_at
             FROM notifications notification WHERE ' . $where . ' ORDER BY notification.id ASC LIMIT ' . max(1, min(50, $limite))
        );
        $requete->execute($parametres);
        return $this->normaliser($requete->fetchAll(PDO::FETCH_ASSOC));
    }

    public function compterNonLues(int $utilisateurId): int
    {
        $parametres = ['utilisateur' => $utilisateurId];
        $where = $this->conditionCategorie($utilisateurId, $parametres)
            . ' AND notification.canal = \'interne\' AND notification.archivee_le IS NULL AND notification.est_lue = 0';
        $requete = $this->connexion->prepare('SELECT COUNT(*) FROM notifications notification WHERE ' . $where);
        $requete->execute($parametres);
        return (int) $requete->fetchColumn();
    }

    public function agir(int $utilisateurId, string $action, ?int $notificationId = null): bool
    {
        if (!in_array($action, ['lire', 'archiver', 'tout_lire'], true)) {
            return false;
        }
        $parametres = ['utilisateur' => $utilisateurId];
        $where = $this->conditionCategorie($utilisateurId, $parametres)
            . ' AND notification.canal = \'interne\' AND notification.archivee_le IS NULL';
        if ($action === 'tout_lire') {
            $requete = $this->connexion->prepare(
                'UPDATE notifications notification SET est_lue = 1,
                    date_lecture = COALESCE(date_lecture, UTC_TIMESTAMP()) WHERE ' . $where . ' AND est_lue = 0'
            );
            $requete->execute($parametres);
            return true;
        }
        if ($notificationId === null || $notificationId < 1) {
            return false;
        }
        $where .= ' AND notification.id = :notification_id';
        $parametres['notification_id'] = $notificationId;
        $sql = $action === 'lire'
            ? 'UPDATE notifications notification SET est_lue = 1, date_lecture = COALESCE(date_lecture, UTC_TIMESTAMP()) WHERE ' . $where
            : 'UPDATE notifications notification SET archivee_le = UTC_TIMESTAMP(), est_lue = 1, date_lecture = COALESCE(date_lecture, UTC_TIMESTAMP()) WHERE ' . $where;
        $requete = $this->connexion->prepare($sql);
        $requete->execute($parametres);
        return $requete->rowCount() > 0;
    }

    private function conditionCategorie(int $utilisateurId, array &$parametres): string
    {
        $categories = $this->categoriesAutorisees($utilisateurId);
        if ($categories === []) {
            return 'notification.utilisateur_id = :utilisateur AND 1 = 0';
        }
        $marqueurs = [];
        foreach ($categories as $index => $categorie) {
            $cle = 'categorie_autorisee_' . $index;
            $marqueurs[] = ':' . $cle;
            $parametres[$cle] = $categorie;
        }
        return 'notification.utilisateur_id = :utilisateur AND notification.categorie IN (' . implode(', ', $marqueurs) . ')';
    }

    private function normaliser(array $notifications): array
    {
        foreach ($notifications as &$notification) {
            $donnees = json_decode((string) ($notification['donnees_json'] ?? ''), true);
            $notification['donnees'] = is_array($donnees) ? $donnees : [];
            unset($notification['donnees_json']);
            $notification['est_lue'] = (bool) $notification['est_lue'];
            $notification['url_interne'] = $this->urlInterneValide((string) ($notification['url_interne'] ?? ''))
                ? (string) $notification['url_interne'] : '/admin';
        }
        unset($notification);
        return $notifications;
    }

    private function urlInterneValide(string $url): bool
    {
        return str_starts_with($url, '/admin/') && !str_starts_with($url, '//')
            && !str_contains($url, '..') && !str_contains($url, "\r") && !str_contains($url, "\n")
            && !str_contains($url, '\\')
            && parse_url($url, PHP_URL_HOST) === null;
    }
}
