<?php

declare(strict_types=1);

return [
    'POST /api/paiement/webhook' => [App\Modules\Paiements\Controllers\PaiementWebhookController::class, 'recevoirWave'],
    'POST /api/geolocalisation/adresse' => [App\Modules\Livraison\Controllers\GeolocalisationController::class, 'inverser'],
];
