<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ErreurApplication;
use PDO;

final class CalculLivraisonService
{
    public function __construct(private readonly PDO $connexion)
    {
    }

    /** @return array{zone_id: ?int, frais: float} */
    public function calculer(
        array $articles,
        mixed $zoneId,
        ?string $pays = null,
        ?string $ville = null,
        ?string $commune = null,
        ?string $quartier = null
    ): array
    {
        $physiques = array_values(array_filter(
            $articles,
            static fn(array $article): bool => ($article['type_produit'] ?? null) === 'physique'
        ));
        if ($physiques === []) {
            return ['zone_id' => null, 'frais' => 0.0];
        }
        $zone = filter_var($zoneId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($zone === false) {
            throw new ErreurApplication('Sélectionnez une zone de livraison configurée avant le paiement.', 409);
        }
        $sql = 'SELECT id, pays, ville, commune, quartier, frais_fixes, frais_par_kg
                FROM zones_livraison WHERE id = :id AND statut = 1 LIMIT 1';
        if ($this->connexion->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'sqlite') {
            $sql .= ' FOR UPDATE';
        }
        $requete = $this->connexion->prepare($sql);
        $requete->execute(['id' => $zone]);
        $tarif = $requete->fetch(PDO::FETCH_ASSOC);
        if (!$tarif) {
            throw new ErreurApplication('Cette zone de livraison est indisponible.', 409);
        }
        if (self::normaliserLocalite($pays) !== self::normaliserLocalite((string) $tarif['pays'])) {
            throw new ErreurApplication('Le pays indiqué ne correspond pas à la zone de livraison sélectionnée.', 409);
        }
        if (($tarif['ville'] ?? null) !== null && trim((string) $tarif['ville']) !== ''
            && self::normaliserLocalite($ville) !== self::normaliserLocalite((string) $tarif['ville'])) {
            throw new ErreurApplication('La ville indiquée ne correspond pas à la zone de livraison sélectionnée.', 409);
        }
        if (($tarif['commune'] ?? null) !== null && trim((string) $tarif['commune']) !== ''
            && self::normaliserLocalite($commune) !== self::normaliserLocalite((string) $tarif['commune'])) {
            throw new ErreurApplication('La commune indiquée ne correspond pas à la zone de livraison sélectionnée.', 409);
        }
        if (($tarif['quartier'] ?? null) !== null && trim((string) $tarif['quartier']) !== ''
            && self::normaliserLocalite($quartier) !== self::normaliserLocalite((string) $tarif['quartier'])) {
            throw new ErreurApplication('Le quartier indiqué ne correspond pas à la zone de livraison sélectionnée.', 409);
        }
        $fraisFixes = (float) $tarif['frais_fixes'];
        $fraisParKg = (float) ($tarif['frais_par_kg'] ?? 0);
        if ($fraisFixes < 0 || $fraisFixes > 5_000_000
            || abs($fraisFixes - round($fraisFixes)) > 0.00001
            || $fraisParKg < 0 || $fraisParKg > 5_000_000
            || abs($fraisParKg - round($fraisParKg)) > 0.00001) {
            throw new ErreurApplication('Les frais configurés ne produisent pas un montant valide en XOF.', 409);
        }
        $poidsTotal = 0.0;
        foreach ($physiques as $article) {
            $quantite = filter_var($article['quantite'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $poidsBrut = $article['poids'] ?? null;
            $poids = $poidsBrut === null || $poidsBrut === '' ? 0.0 : (is_numeric($poidsBrut) ? (float) $poidsBrut : -1.0);
            if ($quantite === false || !is_finite($poids) || $poids < 0 || ($fraisParKg > 0 && $poids <= 0)) {
                throw new ErreurApplication('Le poids ou la quantité d’un article est invalide.', 409);
            }
            $poidsTotal += $poids * $quantite;
        }
        $frais = round($fraisFixes + ($poidsTotal * $fraisParKg));
        if (!is_finite($frais) || $frais > 5_000_000) {
            throw new ErreurApplication('Les frais configurés ne produisent pas un montant valide en XOF.', 409);
        }

        return ['zone_id' => (int) $tarif['id'], 'frais' => $frais];
    }

    private static function normaliserLocalite(?string $localite): string
    {
        $localite = trim((string) $localite);
        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $localite);
        $localite = strtolower($ascii === false ? $localite : $ascii);

        return preg_replace('/[^a-z0-9]+/', '', $localite) ?? '';
    }
}
