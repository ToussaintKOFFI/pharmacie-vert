<?php

declare(strict_types=1);

namespace App\Modules\Evenements\Controllers;

use App\Core\Database;
use App\Exceptions\ErreurApplication;
use App\Helpers\ContextePublic;
use App\Helpers\CategoriesEvenements;
use App\Helpers\Html;
use App\Helpers\JetonCsrf;
use Throwable;

final class EvenementController
{
    public function index(): void
    {
        $categories = CategoriesEvenements::options();
        $recherche = $_GET['q'] ?? '';
        $categorie = $_GET['categorie'] ?? '';
        $dateDebut = $_GET['du'] ?? '';
        $dateFin = $_GET['au'] ?? '';
        if (!is_string($recherche) || strlen($recherche) > 200
            || !is_string($categorie) || !is_string($dateDebut) || !is_string($dateFin)) {
            throw new ErreurApplication('Les filtres des événements sont invalides.', 422);
        }
        $recherche = trim($recherche);
        if ($categorie !== '' && !array_key_exists($categorie, $categories)) {
            throw new ErreurApplication('La catégorie sélectionnée est invalide.', 422);
        }
        $dateDebut = $this->normaliserDateFiltre($dateDebut);
        $dateFin = $this->normaliserDateFiltre($dateFin);
        if ($dateDebut !== null && $dateFin !== null && $dateFin < $dateDebut) {
            throw new ErreurApplication('La période sélectionnée est invalide.', 422);
        }

        $conditions = ["evenement.statut = 'publie'", 'evenement.date_debut >= NOW()'];
        $parametres = [];
        if ($recherche !== '') {
            $conditions[] = '(evenement.titre LIKE :recherche_titre
                OR evenement.description LIKE :recherche_description
                OR evenement.lieu LIKE :recherche_lieu)';
            $motif = '%' . $recherche . '%';
            $parametres += [
                'recherche_titre' => $motif,
                'recherche_description' => $motif,
                'recherche_lieu' => $motif,
            ];
        }
        if ($categorie !== '') {
            $conditions[] = 'evenement.categorie = :categorie';
            $parametres['categorie'] = $categorie;
        }
        if ($dateDebut !== null) {
            $conditions[] = 'evenement.date_debut >= :date_debut';
            $parametres['date_debut'] = $dateDebut . ' 00:00:00';
        }
        if ($dateFin !== null) {
            $conditions[] = 'evenement.date_debut <= :date_fin';
            $parametres['date_fin'] = $dateFin . ' 23:59:59';
        }
        $requete = Database::connexion()->prepare(
            "SELECT evenement.id, evenement.titre, evenement.slug, evenement.description,
                    evenement.image, evenement.lieu, evenement.categorie,
                    evenement.date_debut, evenement.date_fin, evenement.prix, evenement.capacite,
                    (SELECT COUNT(*) FROM inscriptions_evenements inscription
                     WHERE inscription.evenement_id = evenement.id
                       AND inscription.statut IN ('en_attente','confirme','present')) AS places_reservees
             FROM evenements evenement
             WHERE " . implode(' AND ', $conditions) . '
             ORDER BY evenement.date_debut'
        );
        $requete->execute($parametres);
        $this->rendre('evenements', [
            'evenements' => $requete->fetchAll(),
            'categoriesEvenements' => $categories,
            'categorieSelectionnee' => $categorie,
            'recherche' => $recherche,
            'dateDebutFiltre' => $dateDebut ?? '',
            'dateFinFiltre' => $dateFin ?? '',
            'jetonCsrf' => JetonCsrf::obtenir(),
        ]);
    }

    public function evenement(string $slug): void
    {
        $connexion = Database::connexion();
        $requete = $connexion->prepare(
            "SELECT * FROM evenements
             WHERE slug = :slug AND statut = 'publie'
             LIMIT 1"
        );
        $requete->execute(['slug' => $slug]);
        $evenement = $requete->fetch();
        if (!$evenement) {
            throw new ErreurApplication('Événement introuvable.', 404);
        }
        $places = $connexion->prepare(
            "SELECT COUNT(*) FROM inscriptions_evenements
             WHERE evenement_id = :id AND statut IN ('en_attente','confirme','present')"
        );
        $places->execute(['id' => $evenement['id']]);
        $placesReservees = (int) $places->fetchColumn();
        $this->rendre('evenement', [
            'evenement' => $evenement,
            'placesReservees' => $placesReservees,
            'jetonCsrf' => JetonCsrf::obtenir(),
        ]);
    }

    public function inscrire(string $slug): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
            || !JetonCsrf::estValide($_POST['_jeton_csrf'] ?? null)) {
            throw new ErreurApplication('La session a expiré. Actualisez la page puis réessayez.', 419);
        }
        $nom = trim((string) ($_POST['nom'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $telephone = trim((string) ($_POST['telephone'] ?? ''));
        if (strlen($nom) > 150 || strlen($nom) < 2
            || strlen($email) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new ErreurApplication('Les informations d’inscription sont invalides.', 422);
        }

        $connexion = Database::connexion();
        $connexion->beginTransaction();
        $commandeNumero = null;
        try {
            $requete = $connexion->prepare(
                "SELECT id, titre, capacite, prix FROM evenements
                 WHERE slug = :slug AND statut = 'publie'
                 FOR UPDATE"
            );
            $requete->execute(['slug' => $slug]);
            $evenement = $requete->fetch();
            if (!$evenement) {
                throw new ErreurApplication('Événement introuvable.', 404);
            }
            if ((float) $evenement['prix'] > 0) {
                \App\Services\EtatCheckout::exigerOuvert();
                $sessionUtilisateur = filter_var($_SESSION['utilisateur_id'] ?? null, FILTER_VALIDATE_INT);
                if ($sessionUtilisateur === false || $sessionUtilisateur < 1) {
                    $connexion->rollBack();
                    $_SESSION['retour_apres_auth'] = '/evenement/' . $slug;
                    header('Location: ' . Html::url('/client/connexion'), true, 303);
                    return;
                }
            }

            $existante = $connexion->prepare(
                'SELECT id FROM inscriptions_evenements
                 WHERE evenement_id = :evenement_id AND email = :email
                 LIMIT 1
                 FOR UPDATE'
            );
            $existante->execute([
                'evenement_id' => $evenement['id'],
                'email' => $email,
            ]);
            $inscriptionExistante = $existante->fetchColumn();
            if ($inscriptionExistante !== false) {
                $miseAJour = $connexion->prepare(
                    'UPDATE inscriptions_evenements
                     SET nom = :nom, telephone = :telephone
                     WHERE id = :id'
                );
                $miseAJour->execute([
                    'nom' => $nom,
                    'telephone' => $telephone !== '' ? $telephone : null,
                    'id' => $inscriptionExistante,
                ]);
                $connexion->commit();
                $_SESSION['message_public'] = 'Votre inscription à l’événement est déjà enregistrée.';
                header('Location: ' . Html::url('/evenement/' . $slug), true, 303);
                return;
            }

            $places = $connexion->prepare(
                "SELECT COUNT(*) FROM inscriptions_evenements
                 WHERE evenement_id = :id AND statut IN ('en_attente','confirme','present')
                 FOR UPDATE"
            );
            $places->execute(['id' => $evenement['id']]);
            $reservees = (int) $places->fetchColumn();
            if ($evenement['capacite'] !== null && $reservees >= (int) $evenement['capacite']) {
                throw new ErreurApplication('Toutes les places sont réservées.', 409);
            }
            $utilisateurId = filter_var($_SESSION['utilisateur_id'] ?? null, FILTER_VALIDATE_INT);
            $insert = $connexion->prepare(
                "INSERT INTO inscriptions_evenements
                 (evenement_id, utilisateur_id, nom, email, telephone, statut)
                 VALUES (:evenement_id, :utilisateur_id, :nom, :email, :telephone, 'en_attente')
                 ON DUPLICATE KEY UPDATE telephone = VALUES(telephone)"
            );
            $insert->execute([
                'evenement_id' => $evenement['id'],
                'utilisateur_id' => $utilisateurId !== false && $utilisateurId > 0 ? $utilisateurId : null,
                'nom' => $nom,
                'email' => $email,
                'telephone' => $telephone !== '' ? $telephone : null,
            ]);
            $inscriptionId = (int) $connexion->lastInsertId();
            $commandeId = null;
            if ((float) $evenement['prix'] > 0) {
                $numero = 'EVT-' . gmdate('Ymd') . '-' . strtoupper(bin2hex(random_bytes(5)));
                $commande = $connexion->prepare(
                    "INSERT INTO commandes
                     (utilisateur_id, numero_commande, nom_client, email_client, telephone_client,
                      sous_total, montant_reduction, frais_livraison, montant_total, devise,
                      statut, statut_paiement)
                     VALUES (:utilisateur_id, :numero, :nom, :email, :telephone,
                             :prix, 0, 0, :prix, 'XOF', 'en_attente', 'en_attente')"
                );
                $commande->execute([
                    'utilisateur_id' => $utilisateurId !== false && $utilisateurId > 0 ? $utilisateurId : null,
                    'numero' => $numero,
                    'nom' => $nom,
                    'email' => $email,
                    'telephone' => $telephone,
                    'prix' => (float) $evenement['prix'],
                ]);
                $commandeNumero = $numero;
                $commandeId = (int) $connexion->lastInsertId();
                $ligne = $connexion->prepare(
                    'INSERT INTO commande_articles
                     (commande_id, produit_id, nom_produit, reference_produit, quantite,
                      prix_unitaire, remise, total_ligne)
                     VALUES (:commande_id, NULL, :nom, :reference, 1, :prix, 0, :prix)'
                );
                $ligne->execute([
                    'commande_id' => $commandeId,
                    'nom' => (string) $evenement['titre'],
                    'reference' => 'EVENEMENT:' . (int) $evenement['id'],
                    'prix' => (float) $evenement['prix'],
                ]);
                $connexion->prepare(
                    'UPDATE inscriptions_evenements SET commande_id = :commande_id WHERE id = :id'
                )->execute(['commande_id' => $commandeId, 'id' => $inscriptionId]);
            }
            $connexion->commit();
        } catch (Throwable $exception) {
            if ($connexion->inTransaction()) {
                $connexion->rollBack();
            }
            throw $exception;
        }

        (new \App\Services\NotificationEventDispatcher($connexion))->inscriptionEvenement(
            $inscriptionId,
            (int) $evenement['id'],
            (string) $evenement['titre'],
            $nom,
            $email
        );
        if ($commandeId !== null) {
            (new \App\Services\NotificationEventDispatcher($connexion))->nouvelleCommande([
                'id' => $commandeId,
                'numero_commande' => (string) $commandeNumero,
                'nom_client' => $nom,
                'montant_total' => (float) $evenement['prix'],
                'statut' => 'en_attente',
                'devise' => 'XOF',
            ]);
        }

        if ($commandeNumero !== null) {
            header('Location: ' . Html::url('/commande/paiement/' . rawurlencode($commandeNumero)), true, 303);
            exit;
        }
        $_SESSION['message_public'] = 'Votre inscription à l’événement a été enregistrée.';
        header('Location: ' . Html::url('/evenement/' . $slug), true, 303);
    }

    private function rendre(string $vue, array $variables): void
    {
        $connexion = Database::connexion();
        extract(ContextePublic::charger($connexion), EXTR_SKIP);
        extract($variables, EXTR_SKIP);
        $pageCourante = 'evenements';
        $titre = 'Événements | La Pharmacie Verte';
        $description = 'Découvrez les événements de La Pharmacie Verte.';
        $donnees = ['banniere' => null];
        $feuillesStyle = ['boutique.css', 'immersive.css', 'programme.css', 'learning-pages.css', 'learning-reference.css'];
        $inclureAccueilJs = true;
        $inclureLearningPagesJs = true;
        $inclureScenesThree = false;
        $schemaOrg = null;
        ob_start();
        require dirname(__DIR__) . '/views/evenements/public/' . $vue . '.php';
        $contenu = (string) ob_get_clean();
        require dirname(__DIR__) . '/views/layouts/public.php';
    }

    private function normaliserDateFiltre(string $date): ?string
    {
        if ($date === '') {
            return null;
        }
        $dateValidee = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        $erreurs = \DateTimeImmutable::getLastErrors();
        if (!$dateValidee || ($erreurs !== false && ($erreurs['warning_count'] > 0 || $erreurs['error_count'] > 0))
            || $dateValidee->format('Y-m-d') !== $date) {
            throw new ErreurApplication('Une date de filtre est invalide.', 422);
        }

        return $dateValidee->format('Y-m-d');
    }
}
