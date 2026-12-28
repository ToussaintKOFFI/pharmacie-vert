<?php

declare(strict_types=1);

namespace App\Modules\Paiements\Controllers;

use App\Core\Database;
use App\Exceptions\ErreurApplication;
use App\Services\WavePaiementService;
use App\Services\ModePaiementService;

final class PaiementWebhookController
{
    public function recevoirWave(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            throw new ErreurApplication('Méthode non autorisée.', 405);
        }
        if (!ModePaiementService::estWave()) {
            throw new ErreurApplication('Le webhook Wave n’est pas configuré.', 503);
        }
        $payload = file_get_contents('php://input');
        if (!is_string($payload)) {
            throw new ErreurApplication('Corps du webhook illisible.', 400);
        }
        (new WavePaiementService(Database::connexion()))->recevoirWebhook(
            $payload,
            (string) ($_SERVER['HTTP_WAVE_SIGNATURE'] ?? '')
        );
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['succes' => true], JSON_UNESCAPED_UNICODE);
    }
}
