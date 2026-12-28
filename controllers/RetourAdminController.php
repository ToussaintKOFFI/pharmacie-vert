<?php

declare(strict_types=1);

namespace App\Modules\Commandes\Controllers;

use App\Core\Database;
use App\Exceptions\ErreurApplication;
use App\Helpers\AdminAccess;
use App\Helpers\JetonCsrf;
use App\Services\AdministrationAffichage;
use PDO;
use Throwable;

final class RetourAdminController
{
    public function index(): void
    {
        $connexion = Database::connexion();
        $utilisateurId = AdminAccess::exiger($connexion, ['commandes.consulter']);
        $peutGerer = AdminAccess::aUnePermission($connexion, $utilisateurId, ['commandes.gerer']);
        $retours = $connexion->query(
            'SELECT retour.id, retour.commande_id, retour.motif, retour.statut,
                    retour.decision_motif, retour.montant_rembourse, retour.created_at,
                    retour.updated_at, retour.decision_at, retour.date_reception,
                    commande.numero_commande, commande.nom_client, commande.montant_total,
                    commande.devise, commande.statut_paiement,
                    operateur.prenom AS operateur_prenom, operateur.nom AS operateur_nom,
                    (SELECT CASE WHEN paiement.prestataire = \'wave\' THEN remboursement.statut
                                 ELSE CONCAT(\'À rapprocher — \', remboursement.statut) END
                     FROM remboursements remboursement
                     INNER JOIN paiements paiement ON paiement.id = remboursement.paiement_id
                     WHERE remboursement.commande_id = commande.id
                     ORDER BY remboursement.id DESC LIMIT 1) AS statut_remboursement
             FROM retours_commandes retour
             INNER JOIN commandes commande ON commande.id = retour.commande_id
             LEFT JOIN utilisateurs operateur ON operateur.id = retour.traite_par
             ORDER BY FIELD(retour.statut, \'demande\', \'valide\', \'recu\', \'refuse\', \'rembourse\'),
                      retour.created_at DESC, retour.id DESC
             LIMIT 200'
        )->fetchAll(PDO::FETCH_ASSOC);

        AdministrationAffichage::rendre(
            $connexion,
            $utilisateurId,
            'retours',
            ['utilisateurId' => $utilisateurId, 'retours' => $retours, 'jetonCsrf' => JetonCsrf::obtenir(), 'peutGerer' => $peutGerer],
            'Retours',
            'Gestion commerciale',
            module: 'Commandes'
        );
    }

    public function traiter(): void
    {
        $connexion = Database::connexion();
        $utilisateurId = AdminAccess::exiger($connexion, ['commandes.gerer']);
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
            || !JetonCsrf::estValide($_POST['_jeton_csrf'] ?? null)) {
            throw new ErreurApplication('La session a expiré. Actualisez la page puis réessayez.', 419);
        }
        $retourId = filter_var($_POST['retour_id'] ?? null, FILTER_VALIDATE_INT);
        $nouveauStatut = $_POST['statut'] ?? null;
        $decision = $_POST['decision_motif'] ?? '';
        $tailleDecision = is_string($decision) ? preg_match_all('/./us', trim($decision)) : false;
        if ($retourId === false || $retourId < 1 || !is_string($nouveauStatut)
            || !in_array($nouveauStatut, ['valide', 'refuse', 'recu'], true)
            || !is_string($decision) || $tailleDecision === false || $tailleDecision > 3000
            || ($nouveauStatut === 'refuse' && trim($decision) === '')) {
            throw new ErreurApplication('La décision ou sa justification est invalide.', 422);
        }

        $connexion->beginTransaction();
        try {
            $requete = $connexion->prepare(
                'SELECT id, commande_id, statut FROM retours_commandes WHERE id = :id FOR UPDATE'
            );
            $requete->execute(['id' => (int) $retourId]);
            $retour = $requete->fetch(PDO::FETCH_ASSOC);
            if (!$retour) {
                throw new ErreurApplication('Demande de retour introuvable.', 404);
            }
            $transitions = [
                'demande' => ['valide', 'refuse'],
                'valide' => ['refuse', 'recu'],
                'recu' => [],
                'refuse' => [],
                'rembourse' => [],
            ];
            if (!in_array($nouveauStatut, $transitions[$retour['statut']] ?? [], true)) {
                throw new ErreurApplication('Cette transition de statut n’est pas autorisée.', 409);
            }

            $maj = $connexion->prepare(
                'UPDATE retours_commandes
                 SET statut = :statut, decision_motif = :decision, traite_par = :operateur,
                     decision_at = UTC_TIMESTAMP(),
                     date_reception = CASE WHEN :statut_recu = \'recu\' THEN UTC_TIMESTAMP() ELSE date_reception END,
                     updated_at = UTC_TIMESTAMP()
                 WHERE id = :id'
            );
            $maj->execute([
                'statut' => $nouveauStatut,
                'decision' => trim($decision) !== '' ? trim($decision) : null,
                'operateur' => $utilisateurId,
                'statut_recu' => $nouveauStatut,
                'id' => (int) $retourId,
            ]);
            $journal = $connexion->prepare(
                'INSERT INTO journaux_activites
                 (utilisateur_id, action, module, description, adresse_ip, navigateur)
                 VALUES (:utilisateur, :action, \'boutique\', :description, :ip, :navigateur)'
            );
            $journal->execute([
                'utilisateur' => $utilisateurId,
                'action' => 'retour_commande_' . $nouveauStatut,
                'description' => 'Décision sur la demande de retour #' . (int) $retourId
                    . ' de la commande #' . (int) $retour['commande_id'] . '.',
                'ip' => $this->adresseIp(),
                'navigateur' => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 1000),
            ]);
            $connexion->commit();
        } catch (Throwable $exception) {
            if ($connexion->inTransaction()) {
                $connexion->rollBack();
            }
            throw $exception;
        }

        $_SESSION['message_admin'] = 'La décision sur le retour a été enregistrée.';
        header('Location: ' . \App\Helpers\Html::url('/admin/retours'), true, 303);
    }

    private function adresseIp(): string
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        return is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
    }
}
