<?php

declare(strict_types=1);

namespace App\Modules\Livraison\Models;

use PDO;
use Throwable;

final class AdresseLivraisonRepository
{
    private ?bool $geolocalisationDisponible = null;

    public function __construct(private readonly PDO $connexion)
    {
    }

    public function chargerPourUtilisateur(int $utilisateurId): array
    {
        $champsGeolocalisation = $this->geolocalisationDisponible()
            ? 'latitude, longitude, google_place_id'
            : 'NULL AS latitude, NULL AS longitude, NULL AS google_place_id';
        $requete = $this->connexion->prepare(
            'SELECT id, nom_destinataire, telephone, pays, ville, commune, quartier,
                    adresse_complete, code_postal, adresse_par_defaut,
                    ' . $champsGeolocalisation . '
             FROM adresses
             WHERE utilisateur_id = :utilisateur_id
             ORDER BY adresse_par_defaut DESC, id DESC'
        );
        $requete->execute(['utilisateur_id' => $utilisateurId]);

        return $requete->fetchAll(PDO::FETCH_ASSOC);
    }

    public function trouverPourUtilisateur(int $utilisateurId, int $adresseId): ?array
    {
        $champsGeolocalisation = $this->geolocalisationDisponible()
            ? 'latitude, longitude, google_place_id'
            : 'NULL AS latitude, NULL AS longitude, NULL AS google_place_id';
        $requete = $this->connexion->prepare(
            'SELECT id, utilisateur_id, nom_destinataire, telephone, pays, ville, commune, quartier,
                    adresse_complete, code_postal, adresse_par_defaut,
                    ' . $champsGeolocalisation . '
             FROM adresses
             WHERE id = :id AND utilisateur_id = :utilisateur_id
             LIMIT 1'
        );
        $requete->execute(['id' => $adresseId, 'utilisateur_id' => $utilisateurId]);

        return $requete->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function enregistrer(int $utilisateurId, array $adresse, ?int $adresseId = null): int
    {
        $this->connexion->beginTransaction();
        try {
            $geolocalisationDisponible = $this->geolocalisationDisponible();
            $existe = false;
            if ($adresseId !== null) {
                $existe = $this->trouverPourUtilisateur($utilisateurId, $adresseId) !== null;
                if (!$existe) {
                    throw new \DomainException('Adresse introuvable dans ce compte.');
                }
            }

            $estDefaut = (bool) ($adresse['adresse_par_defaut'] ?? false);
            if (!$existe) {
                $compte = $this->connexion->prepare(
                    'SELECT COUNT(*) FROM adresses WHERE utilisateur_id = :utilisateur_id'
                );
                $compte->execute(['utilisateur_id' => $utilisateurId]);
                $estDefaut = $estDefaut || (int) $compte->fetchColumn() === 0;
            }
            if ($estDefaut) {
                $this->connexion->prepare(
                    'UPDATE adresses SET adresse_par_defaut = 0 WHERE utilisateur_id = :utilisateur_id'
                )->execute(['utilisateur_id' => $utilisateurId]);
            }

            $parametres = [
                'utilisateur_id' => $utilisateurId,
                'nom_destinataire' => $adresse['nom_destinataire'],
                'telephone' => $adresse['telephone'],
                'pays' => $adresse['pays'],
                'ville' => $adresse['ville'],
                'commune' => $adresse['commune'] !== '' ? $adresse['commune'] : null,
                'quartier' => $adresse['quartier'] !== '' ? $adresse['quartier'] : null,
                'adresse_complete' => $adresse['adresse_complete'],
                'code_postal' => $adresse['code_postal'] !== '' ? $adresse['code_postal'] : null,
                'adresse_par_defaut' => $estDefaut ? 1 : 0,
            ];
            if ($geolocalisationDisponible) {
                $parametres += [
                    'latitude' => $adresse['latitude'],
                    'longitude' => $adresse['longitude'],
                    'google_place_id' => $adresse['google_place_id'] !== '' ? $adresse['google_place_id'] : null,
                ];
            }

            if ($existe) {
                $parametres['id'] = $adresseId;
                $champsSupplementaires = $geolocalisationDisponible
                    ? ', latitude = :latitude, longitude = :longitude, google_place_id = :google_place_id'
                    : '';
                $this->connexion->prepare(
                    'UPDATE adresses
                     SET nom_destinataire = :nom_destinataire, telephone = :telephone,
                         pays = :pays, ville = :ville, commune = :commune, quartier = :quartier,
                         adresse_complete = :adresse_complete, code_postal = :code_postal,
                         adresse_par_defaut = :adresse_par_defaut' . $champsSupplementaires . '
                     WHERE id = :id AND utilisateur_id = :utilisateur_id'
                )->execute($parametres);
                $idEnregistre = $adresseId;
            } else {
                $colonnesSupplementaires = $geolocalisationDisponible
                    ? ', latitude, longitude, google_place_id'
                    : '';
                $valeursSupplementaires = $geolocalisationDisponible
                    ? ', :latitude, :longitude, :google_place_id'
                    : '';
                $this->connexion->prepare(
                    'INSERT INTO adresses
                     (utilisateur_id, nom_destinataire, telephone, pays, ville, commune, quartier,
                      adresse_complete, code_postal, adresse_par_defaut' . $colonnesSupplementaires . ')
                     VALUES
                     (:utilisateur_id, :nom_destinataire, :telephone, :pays, :ville, :commune, :quartier,
                      :adresse_complete, :code_postal, :adresse_par_defaut' . $valeursSupplementaires . ')'
                )->execute($parametres);
                $idEnregistre = (int) $this->connexion->lastInsertId();
            }

            if (!$estDefaut) {
                $defaut = $this->connexion->prepare(
                    'SELECT id FROM adresses
                     WHERE utilisateur_id = :utilisateur_id AND adresse_par_defaut = 1
                     LIMIT 1'
                );
                $defaut->execute(['utilisateur_id' => $utilisateurId]);
                if ($defaut->fetchColumn() === false) {
                    $this->connexion->prepare(
                        'UPDATE adresses SET adresse_par_defaut = 1
                         WHERE id = :id AND utilisateur_id = :utilisateur_id'
                    )->execute(['id' => $idEnregistre, 'utilisateur_id' => $utilisateurId]);
                }
            }

            $this->connexion->commit();

            return $idEnregistre;
        } catch (Throwable $exception) {
            if ($this->connexion->inTransaction()) {
                $this->connexion->rollBack();
            }
            throw $exception;
        }
    }

    public function supprimer(int $utilisateurId, int $adresseId): bool
    {
        $this->connexion->beginTransaction();
        try {
            $adresse = $this->trouverPourUtilisateur($utilisateurId, $adresseId);
            if ($adresse === null) {
                $this->connexion->rollBack();
                return false;
            }

            $this->connexion->prepare(
                'DELETE FROM adresses WHERE id = :id AND utilisateur_id = :utilisateur_id'
            )->execute(['id' => $adresseId, 'utilisateur_id' => $utilisateurId]);

            if ((bool) $adresse['adresse_par_defaut']) {
                $prochaine = $this->connexion->prepare(
                    'SELECT id FROM adresses WHERE utilisateur_id = :utilisateur_id
                     ORDER BY id DESC LIMIT 1'
                );
                $prochaine->execute(['utilisateur_id' => $utilisateurId]);
                $prochaineId = $prochaine->fetchColumn();
                if ($prochaineId !== false) {
                    $this->connexion->prepare(
                        'UPDATE adresses SET adresse_par_defaut = 1
                         WHERE id = :id AND utilisateur_id = :utilisateur_id'
                    )->execute(['id' => (int) $prochaineId, 'utilisateur_id' => $utilisateurId]);
                }
            }

            $this->connexion->commit();
            return true;
        } catch (Throwable $exception) {
            if ($this->connexion->inTransaction()) {
                $this->connexion->rollBack();
            }
            throw $exception;
        }
    }

    private function geolocalisationDisponible(): bool
    {
        if ($this->geolocalisationDisponible !== null) {
            return $this->geolocalisationDisponible;
        }

        try {
            $requete = $this->connexion->query(
                "SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'adresses'
                   AND COLUMN_NAME IN ('latitude', 'longitude', 'google_place_id')"
            );
            $this->geolocalisationDisponible = (int) $requete->fetchColumn() === 3;
        } catch (\Throwable) {
            $this->geolocalisationDisponible = false;
        }

        return $this->geolocalisationDisponible;
    }
}
