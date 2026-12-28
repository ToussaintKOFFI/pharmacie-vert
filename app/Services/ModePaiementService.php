<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ErreurApplication;

final class ModePaiementService
{
    public static function estSimulation(): bool
    {
        return false;
    }

    public static function estWave(): bool
    {
        return self::mode() === 'wave'
            && self::provider() === 'wave'
            && self::secret('WAVE_API_KEY') !== ''
            && self::secret('WAVE_WEBHOOK_SECRET') !== '';
    }

    public static function estDisponible(): bool
    {
        return self::estWave();
    }

    public static function methodePourCheckout(bool $contientPhysique): ?string
    {
        if (self::estWave()) {
            return 'wave';
        }

        return $contientPhysique ? 'paiement_livraison' : null;
    }

    public static function exigerSimulation(): void
    {
        throw new ErreurApplication('Le paiement doit être confirmé par Wave.', 503);
    }

    public static function mode(): string
    {
        $mode = $_ENV['PAYMENT_MODE'] ?? getenv('PAYMENT_MODE');
        if (is_string($mode) && trim($mode) !== '') {
            return strtolower(trim($mode));
        }

        return 'ferme';
    }

    public static function provider(): string
    {
        $provider = $_ENV['PAYMENT_PROVIDER'] ?? getenv('PAYMENT_PROVIDER');
        return is_string($provider) ? strtolower(trim($provider)) : '';
    }

    public static function secret(string $nom): string
    {
        $secret = $_ENV[$nom] ?? getenv($nom);
        return is_string($secret) ? trim($secret) : '';
    }

}
