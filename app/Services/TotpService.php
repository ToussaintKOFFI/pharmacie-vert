<?php

declare(strict_types=1);

namespace App\Services;

use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\PngWriter;

final class TotpService
{
    public static function secret(int $octets = 20): string
    {
        return self::base32Encode(random_bytes($octets));
    }

    public static function code(string $secret, ?int $temps = null): string
    {
        $temps ??= time();
        $compteur = intdiv($temps, 30);
        $bin = pack('N*', 0, $compteur);
        $hash = hash_hmac('sha1', $bin, self::base32Decode($secret), true);
        $offset = ord(substr($hash, -1)) & 0x0f;
        $nombre = ((ord($hash[$offset]) & 0x7f) << 24)
            | ((ord($hash[$offset + 1]) & 0xff) << 16)
            | ((ord($hash[$offset + 2]) & 0xff) << 8)
            | (ord($hash[$offset + 3]) & 0xff);
        return str_pad((string) ($nombre % 1000000), 6, '0', STR_PAD_LEFT);
    }

    public static function verifier(string $secret, string $code, int $fenetre = 1): bool
    {
        if (!preg_match('/^\d{6}$/', $code)) {
            return false;
        }
        $instant = time();
        for ($decalage = -$fenetre; $decalage <= $fenetre; $decalage++) {
            if (hash_equals(self::code($secret, $instant + $decalage * 30), $code)) {
                return true;
            }
        }
        return false;
    }

    private static function base32Encode(string $data): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $bits = '';
        foreach (str_split($data) as $octet) {
            $bits .= str_pad(decbin(ord($octet)), 8, '0', STR_PAD_LEFT);
        }
        $sortie = '';
        for ($i = 0; $i < strlen($bits); $i += 5) {
            $bloc = substr($bits, $i, 5);
            $sortie .= $alphabet[bindec(str_pad($bloc, 5, '0', STR_PAD_RIGHT))];
        }
        return rtrim($sortie, '=');
    }

    public static function provisioningUri(string $secret, string $account, string $issuer = 'La Pharmacie Verte'): string
    {
        $label = rawurlencode($issuer . ':' . $account);
        $parameters = http_build_query([
            'secret' => $secret,
            'issuer' => $issuer,
            'algorithm' => 'SHA1',
            'digits' => 6,
            'period' => 30,
        ], '', '&', PHP_QUERY_RFC3986);

        return 'otpauth://totp/' . $label . '?' . $parameters;
    }

    public static function qrCodeDataUri(string $secret, string $account, string $issuer = 'La Pharmacie Verte'): string
    {
        $qrCode = new QrCode(self::provisioningUri($secret, $account, $issuer), size: 240, margin: 10);

        return (new PngWriter())->write($qrCode)->getDataUri();
    }

    private static function base32Decode(string $secret): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $secret = strtoupper(rtrim(preg_replace('/[^A-Z2-7]/', '', $secret), '='));
        $bits = '';
        foreach (str_split($secret) as $caractere) {
            $position = strpos($alphabet, $caractere);
            if ($position === false) {
                continue;
            }
            $bits .= str_pad(decbin($position), 5, '0', STR_PAD_LEFT);
        }
        $sortie = '';
        for ($i = 0; $i + 8 <= strlen($bits); $i += 8) {
            $sortie .= chr(bindec(substr($bits, $i, 8)));
        }
        return $sortie;
    }
}
