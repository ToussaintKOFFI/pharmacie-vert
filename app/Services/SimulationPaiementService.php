<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ErreurApplication;
use PDO;
use Throwable;

final class SimulationPaiementService
{
    private const METHODES = ['wave' => 'Wave'];

    public function __construct(private readonly PDO $connexion)
    {
    }

    public static function methodes(): array
    {
        return self::METHODES;
    }

    public function simuler(int $commandeId, string $methode, string $scenario, string $cleIdempotence): array
    {
        ModePaiementService::exigerSimulation();
        if (!isset(self::METHODES[$methode])
            || !in_array($scenario, ['success', 'failed', 'cancelled'], true)
            || preg_match('/^[a-f0-9]{64}$/', $cleIdempotence) !== 1) {
            throw new ErreurApplication('Les paramètres de la simulation sont invalides.', 422);
        }

        $this->connexion->beginTransaction();
        try {
            $requete = $this->connexion->prepare(
                'SELECT id, numero_commande, montant_total, devise, statut, statut_paiement
                 FROM commandes WHERE id = :id FOR UPDATE'
            );
            $requete->execute(['id' => $commandeId]);
            $commande = $requete->fetch(PDO::FETCH_ASSOC);
            if (!$commande) {
                throw new ErreurApplication('Commande introuvable.', 404);
            }

            $existante = $this->connexion->prepare(
                'SELECT * FROM simulations_paiement WHERE cle_idempotence = :cle LIMIT 1'
            );
            $existante->execute(['cle' => $cleIdempotence]);
            $simulation = $existante->fetch(PDO::FETCH_ASSOC);
            if ($simulation) {
                if ((int) $simulation['commande_id'] !== $commandeId) {
                    throw new ErreurApplication('Cette clé de simulation appartient à une autre commande.', 409);
                }
                $this->connexion->commit();
                return $simulation;
            }

            if (!in_array($commande['statut_paiement'], ['en_attente', 'echoue'], true)) {
                throw new ErreurApplication('Cette commande ne peut plus être simulée.', 409);
            }

            $statut = match ($scenario) {
                'success' => 'simulated_success',
                'failed' => 'simulated_failed',
                default => 'simulated_cancelled',
            };
            $reference = 'SIM-' . gmdate('Ymd') . '-' . strtoupper(bin2hex(random_bytes(6)));
            $insert = $this->connexion->prepare(
                "INSERT INTO simulations_paiement
                 (commande_id, reference_transaction, methode, montant, devise, mode, statut, cle_idempotence)
                 VALUES (:commande, :reference, :methode, :montant, :devise, 'simulation', :statut, :cle)"
            );
            $insert->execute([
                'commande' => $commandeId,
                'reference' => $reference,
                'methode' => $methode,
                'montant' => (float) $commande['montant_total'],
                'devise' => $commande['devise'],
                'statut' => $statut,
                'cle' => $cleIdempotence,
            ]);
            $simulationId = (int) $this->connexion->lastInsertId();

            if ($scenario === 'success') {
                $this->connexion->prepare(
                    "UPDATE commandes
                     SET statut = 'payee', statut_paiement = 'simule', updated_at = UTC_TIMESTAMP()
                     WHERE id = :id"
                )->execute(['id' => $commandeId]);

                (new FacturationService($this->connexion))->creerPourCommandeSimulee($commandeId);
                (new ReservationStockService($this->connexion))->confirmerPourCommande($commandeId);
                (new ProvisionnementPaiementService($this->connexion))->confirmerCommande(
                    $commandeId,
                    0
                );
                $articlesAbonnement = $this->connexion->prepare(
                    "SELECT reference_produit FROM commande_articles
                     WHERE commande_id = :commande
                       AND reference_produit LIKE 'ABONNEMENT:%'"
                );
                $articlesAbonnement->execute(['commande' => $commandeId]);
                foreach ($articlesAbonnement->fetchAll(PDO::FETCH_COLUMN) as $reference) {
                    if (preg_match('/^ABONNEMENT:(\d+)$/', (string) $reference, $match)) {
                        $this->connexion->prepare(
                            "UPDATE abonnements SET statut = 'actif'
                             WHERE id = :id AND statut = 'en_attente'"
                        )->execute(['id' => (int) $match[1]]);
                    }
                }

                $this->connexion->prepare(
                    "INSERT INTO historique_commandes
                     (commande_id, ancien_statut, nouveau_statut, commentaire)
                     VALUES (:commande, :ancien, 'payee', 'Paiement simulé réussi; aucun paiement réel effectué.')"
                )->execute([
                    'commande' => $commandeId,
                    'ancien' => $commande['statut'],
                ]);
            } elseif ($scenario === 'failed') {
                $this->connexion->prepare(
                    "UPDATE commandes SET statut_paiement = 'echoue', updated_at = UTC_TIMESTAMP() WHERE id = :id"
                )->execute(['id' => $commandeId]);
            }

            $this->connexion->commit();
            return [
                'id' => $simulationId,
                'commande_id' => $commandeId,
                'reference_transaction' => $reference,
                'methode' => $methode,
                'montant' => (float) $commande['montant_total'],
                'devise' => $commande['devise'],
                'statut' => $statut,
            ];
        } catch (Throwable $exception) {
            if ($this->connexion->inTransaction()) {
                $this->connexion->rollBack();
            }
            throw $exception;
        }
    }
}
