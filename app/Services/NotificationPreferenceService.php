<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use PDOException;

final class NotificationPreferenceService
{
    public const CATEGORIES = [
        'commandes' => 'Commandes',
        'stocks' => 'Stocks',
        'stock_faible' => 'Stock faible',
        'rupture_stock' => 'Ruptures de stock',
        'paiements' => 'Paiements et remboursements',
        'academie' => 'Académie et formations',
        'messages' => 'Messages et assistance',
        'newsletter' => 'Newsletter',
        'securite' => 'Sécurité',
    ];

    public function __construct(private readonly PDO $connexion)
    {
    }

    public function valeursParDefaut(): array
    {
        return [
            'actif' => true,
            'sons' => false,
            'volume' => 70,
            'natives' => false,
            'categories' => array_fill_keys(array_keys(self::CATEGORIES), true),
        ];
    }

    public function charger(int $utilisateurId): array
    {
        $defaut = $this->valeursParDefaut();
        if ($this->connexion->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') {
            return $defaut;
        }
        try {
            $requete = $this->connexion->prepare(
                'SELECT notifications_actives, sons_actifs, volume_son, notifications_natives, categories_json
                 FROM preferences_notifications WHERE utilisateur_id = :utilisateur LIMIT 1'
            );
            $requete->execute(['utilisateur' => $utilisateurId]);
            $ligne = $requete->fetch(PDO::FETCH_ASSOC);
            if (!$ligne) {
                return $defaut;
            }
            $categories = json_decode((string) ($ligne['categories_json'] ?? ''), true);
            if (!is_array($categories)) {
                $categories = [];
            }
            foreach ($defaut['categories'] as $cle => $valeur) {
                if (array_key_exists($cle, $categories)) {
                    $defaut['categories'][$cle] = (bool) $categories[$cle];
                }
            }

            return [
                'actif' => (bool) $ligne['notifications_actives'],
                'sons' => (bool) $ligne['sons_actifs'],
                'volume' => max(0, min(100, (int) $ligne['volume_son'])),
                'natives' => (bool) $ligne['notifications_natives'],
                'categories' => $defaut['categories'],
            ];
        } catch (PDOException $exception) {
            error_log('Notification preferences unavailable: ' . $exception::class);
            return $defaut;
        }
    }

    public function enregistrer(int $utilisateurId, array $entree): array
    {
        $defaut = $this->valeursParDefaut();
        $categoriesEntree = is_array($entree['categories'] ?? null) ? $entree['categories'] : [];
        $categories = [];
        foreach ($defaut['categories'] as $cle => $_) {
            $categories[$cle] = $this->estCoche($categoriesEntree[$cle] ?? false);
        }
        $volume = filter_var($entree['volume'] ?? 70, FILTER_VALIDATE_INT);
        if ($volume === false || $volume < 0 || $volume > 100) {
            throw new \InvalidArgumentException('Le volume doit être compris entre 0 et 100.');
        }
        $preferences = [
            'actif' => $this->estCoche($entree['actif'] ?? false),
            'sons' => $this->estCoche($entree['sons'] ?? false),
            'volume' => $volume,
            'natives' => $this->estCoche($entree['natives'] ?? false),
            'categories' => $categories,
        ];
        $json = json_encode($categories, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $requete = $this->connexion->prepare(
            'INSERT INTO preferences_notifications
             (utilisateur_id, notifications_actives, sons_actifs, volume_son, notifications_natives, categories_json)
             VALUES (:utilisateur, :actif, :sons, :volume, :natives, :categories)
             ON DUPLICATE KEY UPDATE notifications_actives = VALUES(notifications_actives),
                sons_actifs = VALUES(sons_actifs), volume_son = VALUES(volume_son),
                notifications_natives = VALUES(notifications_natives), categories_json = VALUES(categories_json),
                updated_at = CURRENT_TIMESTAMP'
        );
        $requete->execute([
            'utilisateur' => $utilisateurId,
            'actif' => (int) $preferences['actif'],
            'sons' => (int) $preferences['sons'],
            'volume' => $preferences['volume'],
            'natives' => (int) $preferences['natives'],
            'categories' => $json,
        ]);

        return $preferences;
    }

    private function estCoche(mixed $valeur): bool
    {
        return $valeur === true || $valeur === 1 || $valeur === '1' || $valeur === 'on';
    }
}
