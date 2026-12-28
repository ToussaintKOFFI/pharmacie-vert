<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ErreurApplication;
use PDO;

final class ProgressionAcademieService
{
    public function __construct(private readonly PDO $connexion)
    {
    }

    public function trouverInscription(int $utilisateurId, int $formationId): ?array
    {
        $requete = $this->connexion->prepare(
            "SELECT *
             FROM inscriptions_formations
             WHERE utilisateur_id = :utilisateur_id
               AND formation_id = :formation_id
               AND statut IN ('confirmee','terminee')
             ORDER BY date_inscription DESC
             LIMIT 1"
        );
        $requete->execute([
            'utilisateur_id' => $utilisateurId,
            'formation_id' => $formationId,
        ]);

        return $requete->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function leconEstDebloquee(int $inscriptionId, int $leconId): bool
    {
        $lecon = $this->connexion->prepare(
            'SELECT l.id, l.module_id, m.formation_id, m.ordre
             FROM lecons l
             INNER JOIN formation_modules m ON m.id = l.module_id
             INNER JOIN inscriptions_formations i ON i.formation_id = m.formation_id
             WHERE l.id = :lecon_id AND i.id = :inscription_id
             LIMIT 1'
        );
        $lecon->execute(['lecon_id' => $leconId, 'inscription_id' => $inscriptionId]);
        $courant = $lecon->fetch(PDO::FETCH_ASSOC);
        if (!$courant) {
            return false;
        }

        $prerequis = $this->connexion->prepare(
            'SELECT prerequis_module_id
             FROM academie_module_prerequis
             WHERE module_id = :module_id'
        );
        $prerequis->execute(['module_id' => (int) $courant['module_id']]);
        foreach ($prerequis->fetchAll(PDO::FETCH_COLUMN) as $modulePrerequisId) {
            $termine = $this->connexion->prepare(
                "SELECT COUNT(*)
                 FROM lecons l
                 LEFT JOIN progression_lecons p
                   ON p.lecon_id = l.id AND p.inscription_id = :inscription_id
                 WHERE l.module_id = :module_id
                   AND l.obligatoire = 1
                   AND (p.statut IS NULL OR p.statut <> 'terminee')"
            );
            $termine->execute([
                'inscription_id' => $inscriptionId,
                'module_id' => (int) $modulePrerequisId,
            ]);
            if ((int) $termine->fetchColumn() > 0) {
                return false;
            }
        }

        return true;
    }

    public function terminerLecon(int $inscriptionId, int $leconId): void
    {
        if (!$this->leconEstDebloquee($inscriptionId, $leconId)) {
            throw new ErreurApplication('Cette leçon est verrouillée par les prérequis.', 403);
        }
        $requete = $this->connexion->prepare(
            "INSERT INTO progression_lecons
             (inscription_id, lecon_id, statut, progression, date_fin)
             VALUES (:inscription_id, :lecon_id, 'terminee', 100, UTC_TIMESTAMP())
             ON DUPLICATE KEY UPDATE statut = 'terminee', progression = 100, date_fin = UTC_TIMESTAMP()"
        );
        $requete->execute([
            'inscription_id' => $inscriptionId,
            'lecon_id' => $leconId,
        ]);
    }

    public function progression(int $inscriptionId): array
    {
        $total = $this->connexion->prepare(
            'SELECT COUNT(l.id)
             FROM inscriptions_formations i
             INNER JOIN formation_modules m ON m.formation_id = i.formation_id
             INNER JOIN lecons l ON l.module_id = m.id
             WHERE i.id = :inscription_id AND l.obligatoire = 1'
        );
        $total->execute(['inscription_id' => $inscriptionId]);
        $nombreTotal = (int) $total->fetchColumn();

        $terminees = $this->connexion->prepare(
            "SELECT COUNT(*)
             FROM progression_lecons
             WHERE inscription_id = :inscription_id
               AND statut = 'terminee'"
        );
        $terminees->execute(['inscription_id' => $inscriptionId]);
        $nombreTerminees = (int) $terminees->fetchColumn();

        return [
            'total' => $nombreTotal,
            'terminees' => $nombreTerminees,
            'pourcentage' => $nombreTotal > 0
                ? (int) round($nombreTerminees * 100 / $nombreTotal)
                : 0,
        ];
    }
}
