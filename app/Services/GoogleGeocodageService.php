<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ErreurApplication;

final class GoogleGeocodageService
{
    public function inverser(float $latitude, float $longitude): array
    {
        if ($latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
            throw new ErreurApplication('La position reçue est invalide.', 422);
        }

        $cleApi = trim((string) ($_ENV['GOOGLE_MAPS_API_KEY'] ?? getenv('GOOGLE_MAPS_API_KEY') ?: ''));
        if ($cleApi === '') {
            throw new ErreurApplication(
                'La clé Google Maps n’est pas configurée. Vous pouvez continuer en renseignant l’adresse manuellement.',
                503
            );
        }
        if (!function_exists('curl_init')) {
            throw new ErreurApplication('Le service de localisation est momentanément indisponible.', 503);
        }

        $url = 'https://maps.googleapis.com/maps/api/geocode/json?' . http_build_query(
            [
                'latlng' => number_format($latitude, 7, '.', '') . ',' . number_format($longitude, 7, '.', ''),
                'key' => $cleApi,
                'language' => 'fr',
                'region' => 'ci',
            ],
            '',
            '&',
            PHP_QUERY_RFC3986
        );
        $requete = curl_init($url);
        if ($requete === false) {
            throw new ErreurApplication('Le service de localisation est momentanément indisponible.', 503);
        }

        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
            CURLOPT_USERAGENT => 'LaPharmacieVerte/1.0',
        ];
        $bundleCa = trim((string) ($_ENV['GOOGLE_CA_BUNDLE'] ?? getenv('GOOGLE_CA_BUNDLE') ?: ''));
        if ($bundleCa !== '' && is_file($bundleCa)) {
            $options[CURLOPT_CAINFO] = $bundleCa;
        }
        curl_setopt_array($requete, $options);
        $reponse = curl_exec($requete);
        $codeHttp = (int) curl_getinfo($requete, CURLINFO_RESPONSE_CODE);
        curl_close($requete);

        if (!is_string($reponse) || $reponse === '' || $codeHttp < 200 || $codeHttp >= 300) {
            throw new ErreurApplication('Google Maps n’a pas pu retrouver cette position. Vous pouvez corriger l’adresse manuellement.', 502);
        }

        $donnees = json_decode($reponse, true);
        if (!is_array($donnees) || ($donnees['status'] ?? null) !== 'OK' || empty($donnees['results'][0])) {
            $statut = (string) ($donnees['status'] ?? 'UNKNOWN_ERROR');
            $message = match ($statut) {
                'ZERO_RESULTS' => 'Aucune adresse n’a été trouvée à cet emplacement. Complétez les champs manuellement.',
                'OVER_QUERY_LIMIT', 'OVER_DAILY_LIMIT' => 'Le quota Google Maps est atteint. Complétez les champs manuellement.',
                'REQUEST_DENIED' => 'La clé Google Maps ou son autorisation Geocoding doit être vérifiée.',
                default => 'Google Maps n’a pas pu retrouver cette position. Vous pouvez corriger l’adresse manuellement.',
            };
            throw new ErreurApplication($message, $statut === 'ZERO_RESULTS' ? 404 : 502);
        }

        $resultat = $donnees['results'][0];
        $composants = [];
        foreach (($resultat['address_components'] ?? []) as $composant) {
            foreach (($composant['types'] ?? []) as $type) {
                if (is_string($type) && !isset($composants[$type])) {
                    $composants[$type] = (string) ($composant['long_name'] ?? '');
                }
            }
        }
        $obtenir = static function (array $types) use ($composants): string {
            foreach ($types as $type) {
                if (!empty($composants[$type])) {
                    return $composants[$type];
                }
            }
            return '';
        };

        $ville = $obtenir(['locality', 'administrative_area_level_2', 'administrative_area_level_1']);
        $commune = $obtenir([
            'sublocality_level_1',
            'sublocality',
            'administrative_area_level_2',
            'neighborhood',
            'locality',
        ]);
        $quartier = $obtenir(['neighborhood', 'sublocality_level_2', 'sublocality_level_3']);
        $rue = trim(implode(' ', array_filter([
            $obtenir(['street_number']),
            $obtenir(['route']),
        ])));
        $adresse = $rue !== '' ? $rue : (string) ($resultat['formatted_address'] ?? '');

        return [
            'adresse_complete' => $adresse,
            'adresse_formatee' => (string) ($resultat['formatted_address'] ?? $adresse),
            'pays' => $obtenir(['country']) ?: 'Côte d’Ivoire',
            'ville' => $ville,
            'commune' => $commune,
            'quartier' => $quartier,
            'code_postal' => $obtenir(['postal_code']),
            'google_place_id' => (string) ($resultat['place_id'] ?? ''),
            'latitude' => $latitude,
            'longitude' => $longitude,
            'google_maps_url' => 'https://www.google.com/maps/search/?api=1&query='
                . rawurlencode(number_format($latitude, 7, '.', '') . ',' . number_format($longitude, 7, '.', '')),
        ];
    }
}
