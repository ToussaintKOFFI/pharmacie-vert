<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

final class ClientMfaService
{
    public static function estActive(?array $utilisateur): bool
    {
        return is_array($utilisateur)
            && (int) ($utilisateur['mfa_actif'] ?? 0) === 1
            && is_string($utilisateur['mfa_secret'] ?? null)
            && $utilisateur['mfa_secret'] !== '';
    }

    public static function demarrerDefiConnexion(int $utilisateurId, string $email, string $adresseIp, string $methode): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            throw new RuntimeException('Une session active est nécessaire pour démarrer la vérification MFA client.');
        }
        session_regenerate_id(true);
        unset(
            $_SESSION['utilisateur_id'],
            $_SESSION['type_connexion'],
            $_SESSION['version_mot_de_passe_session'],
            $_SESSION['pending_admin_id'],
            $_SESSION['pending_admin_email'],
            $_SESSION['pending_admin_ip'],
            $_SESSION['mfa_enrolement_initial'],
            $_SESSION['mfa_secret_temporaire']
        );
        $_SESSION['pending_client_id'] = $utilisateurId;
        $_SESSION['pending_client_email'] = $email;
        $_SESSION['pending_client_ip'] = $adresseIp;
        $_SESSION['pending_client_methode'] = $methode;
        $_SESSION['pending_client_started_at'] = time();
        $_SESSION['_jeton_csrf'] = bin2hex(random_bytes(32));
    }

    public static function effacerDefiConnexion(): void
    {
        unset(
            $_SESSION['pending_client_id'],
            $_SESSION['pending_client_email'],
            $_SESSION['pending_client_ip'],
            $_SESSION['pending_client_methode'],
            $_SESSION['pending_client_started_at']
        );
    }
}
