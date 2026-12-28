<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Controllers;

use App\Core\Database;
use App\Exceptions\ErreurApplication;
use App\Helpers\AdminAccess;
use App\Helpers\JetonCsrf;
use App\Services\AdministrationAffichage;
use App\Services\NotificationPreferenceService;
use App\Services\NotificationService;
use InvalidArgumentException;

final class NotificationController
{
    public function centre(): void
    {
        $connexion = Database::connexion();
        $utilisateurId = AdminAccess::exigerAdministrateur($connexion);
        $filtre = $_GET['filtre'] ?? 'toutes';
        if (!is_string($filtre) || (!in_array($filtre, ['toutes', 'non_lues', 'archivees'], true)
            && !isset(NotificationPreferenceService::CATEGORIES[$filtre]))) {
            throw new ErreurApplication('Le filtre de notifications est invalide.', 422);
        }
        $service = new NotificationService($connexion);
        AdministrationAffichage::rendre(
            $connexion,
            $utilisateurId,
            'notifications-centre',
            [
                'notificationsCentre' => $service->lister($utilisateurId, $filtre, 100),
                'filtreNotifications' => $filtre,
                'notificationsCategories' => NotificationPreferenceService::CATEGORIES,
                'notificationsNonLuesCentre' => $service->compterNonLues($utilisateurId),
            ],
            'Centre de notifications',
            'Administration',
            module: 'Notifications'
        );
    }

    public function flux(): void
    {
        $connexion = Database::connexion();
        $utilisateurId = AdminAccess::exigerAdministrateur($connexion);
        $apres = filter_var($_GET['apres'] ?? 0, FILTER_VALIDATE_INT);
        if ($apres === false || $apres < 0) {
            throw new ErreurApplication('Le curseur du flux est invalide.', 422);
        }
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, private, max-age=0');
        header('X-Content-Type-Options: nosniff');
        echo json_encode([
            'notifications' => (new NotificationService($connexion))->flux($utilisateurId, $apres),
            'non_lues' => (new NotificationService($connexion))->compterNonLues($utilisateurId),
            'serveur' => gmdate('c'),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    public function agir(): void
    {
        $connexion = Database::connexion();
        $utilisateurId = AdminAccess::exigerAdministrateur($connexion);
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !JetonCsrf::estValide($_POST['_jeton_csrf'] ?? null)) {
            throw new ErreurApplication('Votre session a expiré. Rechargez la page puis réessayez.', 419);
        }
        $action = $_POST['action'] ?? '';
        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
        if (!is_string($action)) {
            throw new ErreurApplication('Action de notification invalide.', 422);
        }
        $service = new NotificationService($connexion);
        $ok = match ($action) {
            'lire' => $id !== false && $id !== null && $service->agir($utilisateurId, 'lire', (int) $id),
            'archiver' => $id !== false && $id !== null && $service->agir($utilisateurId, 'archiver', (int) $id),
            'tout_lire' => $service->agir($utilisateurId, 'tout_lire'),
            default => false,
        };
        if (!$ok && $action !== 'tout_lire') {
            throw new ErreurApplication('Cette notification est introuvable ou ne vous est pas accessible.', 404);
        }
        if ($this->accepteJson()) {
            $this->json(['succes' => true, 'non_lues' => $service->compterNonLues($utilisateurId)]);
            return;
        }
        header('Location: ' . \App\Helpers\Html::url('/admin/notifications'), true, 303);
    }

    public function parametres(): void
    {
        $connexion = Database::connexion();
        $utilisateurId = AdminAccess::exigerAdministrateur($connexion);
        AdministrationAffichage::rendre(
            $connexion,
            $utilisateurId,
            'notifications-parametres',
            [
                'preferencesNotifications' => (new NotificationPreferenceService($connexion))->charger($utilisateurId),
                'notificationsCategories' => NotificationPreferenceService::CATEGORIES,
            ],
            'Paramètres des notifications',
            'Administration',
            module: 'Notifications'
        );
    }

    public function enregistrerParametres(): void
    {
        $connexion = Database::connexion();
        $utilisateurId = AdminAccess::exigerAdministrateur($connexion);
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !JetonCsrf::estValide($_POST['_jeton_csrf'] ?? null)) {
            throw new ErreurApplication('Votre session a expiré. Rechargez la page puis réessayez.', 419);
        }
        try {
            $preferences = (new NotificationPreferenceService($connexion))->enregistrer($utilisateurId, $_POST);
        } catch (InvalidArgumentException $exception) {
            throw new ErreurApplication($exception->getMessage(), 422, $exception);
        }
        if ($this->accepteJson()) {
            $this->json(['succes' => true, 'preferences' => $preferences]);
            return;
        }
        $_SESSION['message_admin'] = 'Les préférences de notifications ont été enregistrées.';
        header('Location: ' . \App\Helpers\Html::url('/admin/notifications/parametres'), true, 303);
    }

    private function accepteJson(): bool
    {
        return str_contains(strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json')
            || strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
    }

    private function json(array $donnees): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, private, max-age=0');
        echo json_encode($donnees, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
