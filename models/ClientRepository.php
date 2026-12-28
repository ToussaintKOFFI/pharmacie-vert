<?php

declare(strict_types=1);

namespace App\Modules\Auth\Models;

use PDO;
use Throwable;

final class ClientRepository
{
    public function __construct(private readonly PDO $connexion)
    {
    }

    public function trouverParCourriel(string $courriel): ?array
    {
        $colonnesMfa = ', mfa_secret, mfa_actif';
        if ($this->connexion->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $colonnesUtilisateur = array_column(
                $this->connexion->query('PRAGMA table_info(utilisateurs)')->fetchAll(PDO::FETCH_ASSOC),
                'name'
            );
            if (!in_array('mfa_secret', $colonnesUtilisateur, true)
                || !in_array('mfa_actif', $colonnesUtilisateur, true)) {
                $colonnesMfa = '';
            }
        }
        $requete = $this->connexion->prepare(
            'SELECT id, nom, prenom, email, mot_de_passe, mot_de_passe_configure, telephone, statut' . $colonnesMfa . '
             FROM utilisateurs
             WHERE email = :email
             LIMIT 1'
        );
        $requete->execute(['email' => $courriel]);

        return $requete->fetch() ?: null;
    }

    public function creerClient(string $nom, string $prenom, string $courriel, string $telephone, string $hashMotDePasse): int
    {
        $this->connexion->beginTransaction();
        try {
            $requete = $this->connexion->prepare(
                "INSERT INTO utilisateurs (nom, prenom, email, telephone, mot_de_passe, statut)
                 VALUES (:nom, :prenom, :email, :telephone, :mot_de_passe, 'actif')"
            );
            $requete->execute([
                'nom' => $nom,
                'prenom' => $prenom,
                'email' => $courriel,
                'telephone' => $telephone !== '' ? $telephone : null,
                'mot_de_passe' => $hashMotDePasse,
            ]);
            $utilisateurId = (int) $this->connexion->lastInsertId();
            $role = $this->connexion->prepare(
                "INSERT INTO utilisateur_roles (utilisateur_id, role_id)
                 SELECT :utilisateur_id, id FROM roles WHERE nom = 'client'"
            );
            $role->execute(['utilisateur_id' => $utilisateurId]);
            if ($role->rowCount() !== 1) {
                throw new \RuntimeException('Le rôle client n’est pas configuré.');
            }
            $this->connexion->commit();

            return $utilisateurId;
        } catch (Throwable $exception) {
            if ($this->connexion->inTransaction()) {
                $this->connexion->rollBack();
            }
            throw $exception;
        }
    }

    public function tentativesEchouees(string $courriel, string $adresseIp): int
    {
        $requete = $this->connexion->prepare(
            "SELECT COUNT(*)
             FROM tentatives_connexion
             WHERE email = :email AND adresse_ip = :adresse_ip
               AND statut = 'echouee'
               AND created_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)"
        );
        $requete->execute(['email' => $courriel, 'adresse_ip' => $adresseIp]);

        return (int) $requete->fetchColumn();
    }

    public function enregistrerTentative(string $courriel, string $adresseIp, bool $reussie): void
    {
        $requete = $this->connexion->prepare(
            'INSERT INTO tentatives_connexion (email, adresse_ip, statut)
             VALUES (:email, :adresse_ip, :statut)'
        );
        $requete->execute([
            'email' => $courriel,
            'adresse_ip' => $adresseIp,
            'statut' => $reussie ? 'reussie' : 'echouee',
        ]);
    }

    public function enregistrerConnexion(int $utilisateurId): void
    {
        $requete = $this->connexion->prepare(
            'UPDATE utilisateurs SET derniere_connexion = NOW() WHERE id = :id AND statut = \'actif\''
        );
        $requete->execute(['id' => $utilisateurId]);
    }

    public function versionMotDePasse(int $utilisateurId): int
    {
        $requete = $this->connexion->prepare(
            "SELECT version_mot_de_passe
             FROM utilisateurs
             WHERE id = :id AND statut = 'actif'
             LIMIT 1"
        );
        $requete->execute(['id' => $utilisateurId]);
        $version = $requete->fetchColumn();
        if ($version === false) {
            throw new \RuntimeException('Impossible de charger la version de sécurité du compte client.');
        }

        return (int) $version;
    }

    public function trouverProfil(int $utilisateurId): ?array
    {
        $requete = $this->connexion->prepare(
            'SELECT id, nom, prenom, email, telephone, photo, email_verifie_le, mfa_actif
             FROM utilisateurs
             WHERE id = :id AND statut = \'actif\'
             LIMIT 1'
        );
        $requete->execute(['id' => $utilisateurId]);

        return $requete->fetch() ?: null;
    }

    public function chargerCommandes(int $utilisateurId): array
    {
        $requete = $this->connexion->prepare(
            'SELECT commande.id, commande.numero_commande, commande.montant_total, commande.devise,
                    commande.statut, commande.statut_paiement, commande.methode_paiement, commande.created_at,
                    livraison.id AS livraison_id, livraison.statut AS statut_livraison,
                    livraison.numero_suivi,
                    (SELECT retour.statut FROM retours_commandes retour
                     WHERE retour.commande_id = commande.id
                     ORDER BY retour.id DESC LIMIT 1) AS statut_retour
             FROM commandes commande
             LEFT JOIN livraisons livraison ON livraison.commande_id = commande.id
             WHERE commande.utilisateur_id = :utilisateur_id
             ORDER BY commande.created_at DESC, commande.id DESC
             LIMIT 50'
        );
        $requete->execute(['utilisateur_id' => $utilisateurId]);
        $commandes = $requete->fetchAll(PDO::FETCH_ASSOC);
        if (!$commandes) {
            return [];
        }

        $identifiants = array_map(static fn(array $commande): int => (int) $commande['id'], $commandes);
        $marqueurs = implode(',', array_fill(0, count($identifiants), '?'));
        $articles = $this->connexion->prepare(
            'SELECT ligne.commande_id, ligne.nom_produit, ligne.quantite, ligne.prix_unitaire,
                    ligne.total_ligne,
                    (SELECT image.chemin_image FROM produit_images image
                     WHERE image.produit_id = ligne.produit_id
                     ORDER BY image.est_principale DESC, image.ordre, image.id LIMIT 1) AS chemin_image,
                    (SELECT image.texte_alternatif FROM produit_images image
                     WHERE image.produit_id = ligne.produit_id
                     ORDER BY image.est_principale DESC, image.ordre, image.id LIMIT 1) AS texte_alternatif
             FROM commande_articles ligne
             WHERE ligne.commande_id IN (' . $marqueurs . ')
             ORDER BY ligne.commande_id DESC, ligne.id'
        );
        $articles->execute($identifiants);
        $articlesParCommande = [];
        foreach ($articles->fetchAll(PDO::FETCH_ASSOC) as $article) {
            $articlesParCommande[(int) $article['commande_id']][] = $article;
        }
        foreach ($commandes as &$commande) {
            $commande['articles'] = $articlesParCommande[(int) $commande['id']] ?? [];
        }
        unset($commande);

        return $commandes;
    }

    public function journaliser(?int $utilisateurId, string $action, string $description): void
    {
        $requete = $this->connexion->prepare(
            "INSERT INTO journaux_activites
             (utilisateur_id, action, module, description, adresse_ip, navigateur)
             VALUES (:utilisateur_id, :action, 'authentification', :description, :adresse_ip, :navigateur)"
        );
        $requete->execute([
            'utilisateur_id' => $utilisateurId,
            'action' => $action,
            'description' => $description,
            'adresse_ip' => self::adresseIp(),
            'navigateur' => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 1000),
        ]);
    }

    public static function adresseIp(): string
    {
        $adresseIp = $_SERVER['REMOTE_ADDR'] ?? '';

        return is_string($adresseIp) && filter_var($adresseIp, FILTER_VALIDATE_IP)
            ? $adresseIp
            : '0.0.0.0';
    }
}
