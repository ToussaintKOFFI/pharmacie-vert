<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ErreurApplication;

final class EtatCheckout
{
    public static function estOuvert(): bool
    {
        return ModePaiementService::estDisponible();
    }

    public static function exigerOuvert(): void
    {
        if (!self::estOuvert()) {
            throw new ErreurApplication('Le paiement en ligne est momentanément indisponible. Votre panier est conservé.', 503);
        }
    }
}
