<?php

declare(strict_types=1);

namespace App\Modules\Commandes\Controllers;

use App\Core\Database;
use App\Exceptions\ErreurApplication;
use App\Helpers\Html;
use App\Helpers\JetonCsrf;
use App\Modules\Auth\Models\ClientRepository;
use App\Services\NotificationEventDispatcher;
use Throwable;

final class RetourCommandeController
{
    public function demander(): void
    {
        $utilisateurId = filter_var($_SESSION['utilisateur_id'] ?? null, FILTER_VALIDATE_INT);
        if ($utilisateurId === false || $utilisateurId < 1 || ($_SESSION['type_connexion'] ?? '') !== 'client') {
            header('Location: ' . Html::url('/client/connexion'), true, 303);
            return;
        }
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
            || !JetonCsrf::estValide($_POST['_jeton_csrf'] ?? null)) {
            throw new ErreurApplication('La session a expiré. Actualisez la page puis réessayez.', 419);
        }

        $numero = $_POST['numero_commande'] ?? null;
        $motif = $_POST['motif'] ?? null;
        $tailleMotif = is_string($motif) ? preg_match_all('/./us', trim($motif)) : false;
        if (!is_string($numero) || strlen($numero) > 50 || trim($numero) === ''
            || !is_string($motif) || $tailleMotif === false || $tailleMotif < 5 || $tailleMotif > 3000) {
            throw new ErreurApplication('La référence de commande ou le motif de retour est invalide.', 422);
        }

        $connexion = Database::connexion();
        $connexion->beginTransaction();
        try {
            $commandeRequete = $connexion->prepare(
                'SELECT id, numero_commande, nom_client, statut, statut_paiement, montant_total, devise
                 FROM commandes
                 WHERE numero_commande = :numero AND utilisateur_id = :utilisateur
                 FOR UPDATE'
            );
            $commandeRequete->execute(['numero' => trim($numero), 'utilisateur' => (int) $utilisateurId]);
            $commande = $commandeRequete->fetch();
            if (!$commande) {
                throw new ErreurApplication('Commande introuvable dans votre compte.', 404);
            }
            if ($commande['statut'] !== 'livree' || $commande['statut_paiement'] !== 'paye') {
                throw new ErreurApplication('Une demande de retour peut être déposée après la livraison d’une commande payée.', 409);
            }

            $active = $connexion->prepare(
                "SELECT id FROM retours_commandes
                 WHERE commande_id = :commande AND statut IN ('demande', 'valide', 'recu')
                 ORDER BY id DESC LIMIT 1"
            );
            $active->execute(['commande' => (int) $commande['id']]);
            if ($active->fetchColumn() !== false) {
                throw new ErreurApplication('Une demande de retour pour cette commande est déjà en cours.', 409);
            }

            $insert = $connexion->prepare(
                "INSERT INTO retours_commandes (commande_id, motif, statut)
                 VALUES (:commande, :motif, 'demande')"
            );
            $insert->execute(['commande' => (int) $commande['id'], 'motif' => trim($motif)]);
            $retourId = (int) $connexion->lastInsertId();
            (new ClientRepository($connexion))->journaliser(
                (int) $utilisateurId,
                'demande_retour_commande',
                'Demande de retour pour ' . $commande['numero_commande'] . ' (référence retour ' . $retourId . ').'
            );
            $connexion->commit();

            (new NotificationEventDispatcher($connexion))->nouveauRetourCommande($commande, $retourId);
        } catch (Throwable $exception) {
            if ($connexion->inTransaction()) {
                $connexion->rollBack();
            }
            throw $exception;
        }

        $_SESSION['message_client'] = 'Votre demande de retour a été transmise. Elle reste en attente d’examen.';
        header('Location: ' . Html::url('/client#mes-commandes'), true, 303);
    }
}
