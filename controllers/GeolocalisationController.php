<?php

declare(strict_types=1);

namespace App\Modules\Livraison\Controllers;

use App\Exceptions\ErreurApplication;
use App\Helpers\JetonCsrf;
use App\Services\GoogleGeocodageService;
use Throwable;

final class GeolocalisationController
{
    public function inverser(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, private');
        header('Referrer-Policy: no-referrer');

        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            $this->repondre(['succes' => false, 'erreur' => 'Méthode non autorisée.'], 405);
            return;
        }

        $jeton = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['_jeton_csrf'] ?? null);
        if (!JetonCsrf::estValide($jeton)) {
            $this->repondre(['succes' => false, 'erreur' => 'La session a expiré. Actualisez la page puis réessayez.'], 419);
            return;
        }

        $latitude = filter_var($_POST['latitude'] ?? null, FILTER_VALIDATE_FLOAT);
        $longitude = filter_var($_POST['longitude'] ?? null, FILTER_VALIDATE_FLOAT);
        if ($latitude === false || $longitude === false) {
            $this->repondre(['succes' => false, 'erreur' => 'La position reçue est invalide.'], 422);
            return;
        }

        $fenetre = intdiv(time(), 60);
        $quota = $_SESSION['geocodage_google'] ?? ['fenetre' => $fenetre, 'nombre' => 0];
        if (!is_array($quota) || (int) ($quota['fenetre'] ?? -1) !== $fenetre) {
            $quota = ['fenetre' => $fenetre, 'nombre' => 0];
        }
        if ((int) ($quota['nombre'] ?? 0) >= 8) {
            $this->repondre(['succes' => false, 'erreur' => 'Trop de demandes de position. Réessayez dans une minute.'], 429);
            return;
        }
        $quota['nombre'] = (int) $quota['nombre'] + 1;
        $_SESSION['geocodage_google'] = $quota;

        try {
            $adresse = (new GoogleGeocodageService())->inverser((float) $latitude, (float) $longitude);
            $this->repondre(['succes' => true, 'adresse' => $adresse]);
        } catch (ErreurApplication $exception) {
            $statut = (int) $exception->getCode();
            $this->repondre(
                ['succes' => false, 'erreur' => $exception->getMessage()],
                $statut >= 400 && $statut <= 599 ? $statut : 502
            );
        } catch (Throwable) {
            error_log('Échec du géocodage inversé Google.');
            $this->repondre(
                ['succes' => false, 'erreur' => 'La position n’a pas pu être convertie. Vous pouvez saisir l’adresse manuellement.'],
                502
            );
        }
    }

    private function repondre(array $donnees, int $statut = 200): void
    {
        http_response_code($statut);
        echo json_encode($donnees, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
