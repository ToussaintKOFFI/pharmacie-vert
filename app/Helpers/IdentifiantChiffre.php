<?php

declare(strict_types=1);

namespace App\Helpers;

final class IdentifiantChiffre
{
    public static function chiffrer(int $identifiant): string
    {
        if ($identifiant < 1) {
            throw new \InvalidArgumentException('L’identifiant doit être positif.');
        }

        $iv = random_bytes(12);
        $tag = '';
        $chiffre = openssl_encrypt(
            'u:' . $identifiant,
            'aes-256-gcm',
            self::cle(),
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            'utilisateur',
            16
        );
        if ($chiffre === false) {
            throw new \RuntimeException('Impossible de chiffrer l’identifiant.');
        }

        return 'v1.' . self::base64UrlEncode($iv . $chiffre . $tag);
    }

    public static function dechiffrer(mixed $valeur): ?int
    {
        if (!is_string($valeur) || !str_starts_with($valeur, 'v1.') || strlen($valeur) > 512) {
            return null;
        }

        $donnees = self::base64UrlDecode(substr($valeur, 3));
        if ($donnees === null || strlen($donnees) < 29) {
            return null;
        }

        $iv = substr($donnees, 0, 12);
        $tag = substr($donnees, -16);
        $chiffre = substr($donnees, 12, -16);
        $clair = openssl_decrypt(
            $chiffre,
            'aes-256-gcm',
            self::cle(),
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            'utilisateur'
        );
        if (!is_string($clair) || !preg_match('/^u:([1-9][0-9]*)$/', $clair, $correspondances)) {
            return null;
        }

        $identifiant = filter_var($correspondances[1], FILTER_VALIDATE_INT);
        return $identifiant !== false && $identifiant > 0 ? $identifiant : null;
    }

    private static function cle(): string
    {
        $valeur = $_ENV['APP_KEY'] ?? getenv('APP_KEY');
        if (!is_string($valeur) || $valeur === '') {
            $valeur = implode('|', [
                (string) ($_ENV['APP_URL'] ?? ''),
                (string) ($_ENV['DB_DATABASE'] ?? ''),
                (string) ($_ENV['SESSION_NAME'] ?? ''),
            ]);
        }

        if (str_starts_with($valeur, 'base64:')) {
            $decodee = base64_decode(substr($valeur, 7), true);
            if (is_string($decodee) && strlen($decodee) >= 32) {
                return substr(hash('sha256', $decodee, true), 0, 32);
            }
        }

        return hash('sha256', $valeur, true);
    }

    private static function base64UrlEncode(string $valeur): string
    {
        return rtrim(strtr(base64_encode($valeur), '+/', '-_'), '=');
    }

    private static function base64UrlDecode(string $valeur): ?string
    {
        if ($valeur === '' || preg_match('/^[A-Za-z0-9_-]+$/', $valeur) !== 1) {
            return null;
        }

        $decodee = base64_decode(strtr($valeur, '-_', '+/') . str_repeat('=', (4 - strlen($valeur) % 4) % 4), true);
        return is_string($decodee) ? $decodee : null;
    }
}
