<?php

declare(strict_types=1);

namespace App\Services;

use App\Helpers\JetonCsrf;
use PDO;

final class AdministrationAffichage
{
    public static function rendre(
        PDO $connexion,
        int $utilisateurId,
        string $vue,
        array $variables,
        string $titre,
        string $espace,
        array $feuillesStyle = [],
        string $module = 'Administration'
    ): void {
        $jetonCsrf = JetonCsrf::obtenir();
        $messageAdmin = $variables['messageAdmin'] ?? $_SESSION['message_admin'] ?? '';
        unset($_SESSION['message_admin']);
        $adminContexte = AdministrationContexte::charger($connexion, $utilisateurId);
        $titrePageAdmin = $titre;
        $espaceAdmin = $espace;
        $feuillesStyleAdmin = $feuillesStyle;
        extract($variables, EXTR_SKIP);

        if (str_starts_with($vue, 'contact/')) {
            $vue = substr($vue, strlen('contact/'));
        } elseif (str_starts_with($vue, 'sante/')) {
            $vue = substr($vue, strlen('sante/'));
        } elseif (str_starts_with($vue, 'emails/')) {
            $vue = substr($vue, strlen('emails/'));
        }
        if (preg_match('/\A[A-Z][A-Za-z0-9]*\z/D', $module) !== 1) {
            throw new \LogicException('Le module de vue d’administration est invalide.');
        }
        $moduleVue = strtolower((string) preg_replace('/(?<!^)[A-Z]/', '-$0', $module));
        $repertoire = dirname(__DIR__, 2) . '/views/' . $moduleVue . '/admin';
        $repertoireReel = realpath($repertoire);
        $fichierVue = realpath($repertoire . '/' . $vue . '.php');
        if ($repertoireReel === false || $fichierVue === false
            || !str_starts_with($fichierVue, $repertoireReel . DIRECTORY_SEPARATOR)) {
            throw new \RuntimeException('La vue d’administration demandée est introuvable.');
        }

        ob_start();
        require $fichierVue;
        $contenu = (string) ob_get_clean();
        require dirname(__DIR__, 2) . '/views/layouts/administration.php';
    }
}
