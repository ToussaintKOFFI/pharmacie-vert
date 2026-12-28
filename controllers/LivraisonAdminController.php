<?php

declare(strict_types=1);

namespace App\Modules\Livraison\Controllers;

use App\Core\Database;
use App\Exceptions\ErreurApplication;
use App\Helpers\AdminAccess;
use App\Helpers\Html;
use App\Helpers\JetonCsrf;
use App\Services\AdministrationAffichage;
use PDO;
use Throwable;

final class LivraisonAdminController
{
    public function zones(): void
    {
        $connexion = Database::connexion();
        $utilisateurId = AdminAccess::exiger($connexion, ['livraisons.gerer']);
        $zones = $connexion->query(
            'SELECT id, nom, pays, ville, commune, quartier, frais_fixes, frais_par_kg,
                    delai_estime, statut
             FROM zones_livraison
             ORDER BY statut DESC, pays, ville, commune, nom, id'
        )->fetchAll(PDO::FETCH_ASSOC);

        $zoneModification = null;
        if (array_key_exists('id', $_GET)) {
            $id = filter_var($_GET['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id === false) {
                throw new ErreurApplication('La zone demandée est invalide.', 422);
            }
            $requete = $connexion->prepare(
                'SELECT id, nom, pays, ville, commune, quartier, frais_fixes, frais_par_kg,
                        delai_estime, statut
                 FROM zones_livraison WHERE id = :id LIMIT 1'
            );
            $requete->execute(['id' => $id]);
            $zoneModification = $requete->fetch(PDO::FETCH_ASSOC) ?: null;
            if ($zoneModification === null) {
                throw new ErreurApplication('Zone de livraison introuvable.', 404);
            }
        }

        AdministrationAffichage::rendre(
            $connexion,
            $utilisateurId,
            'zones-livraison',
            compact('zones', 'zoneModification'),
            'Zones de livraison',
            'Gestion commerciale',
            module: 'Livraison'
        );
    }

    public function enregistrerZone(): void
    {
        $connexion = Database::connexion();
        $utilisateurId = AdminAccess::exiger($connexion, ['livraisons.gerer']);
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !JetonCsrf::estValide($_POST['_jeton_csrf'] ?? null)) {
            throw new ErreurApplication('La session a expiré. Actualisez la page puis réessayez.', 419);
        }

        $id = null;
        if (($_POST['id'] ?? '') !== '') {
            $id = filter_var($_POST['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id === false) {
                throw new ErreurApplication('La zone à modifier est invalide.', 422);
            }
            $existante = $connexion->prepare('SELECT id FROM zones_livraison WHERE id = :id LIMIT 1');
            $existante->execute(['id' => $id]);
            if ($existante->fetchColumn() === false) {
                throw new ErreurApplication('Zone de livraison introuvable.', 404);
            }
            $id = (int) $id;
        }

        $pays = $this->texte($_POST['pays'] ?? null, 100, 'pays', true);
        $ville = $this->texte($_POST['ville'] ?? null, 100, 'ville');
        $commune = $this->texte($_POST['commune'] ?? null, 100, 'commune');
        $quartier = $this->texte($_POST['quartier'] ?? null, 150, 'quartier');
        if ($commune !== null && $ville === null) {
            throw new ErreurApplication('Renseignez la ville lorsque la zone précise une commune.', 422);
        }
        if ($quartier !== null && $commune === null) {
            throw new ErreurApplication('Renseignez la commune lorsque la zone précise un quartier.', 422);
        }
        $fraisFixes = $this->montantXof($_POST['frais_fixes'] ?? null, 'forfait');
        $fraisParKg = $this->montantXof($_POST['frais_par_kg'] ?? '0', 'kilogramme');
        $delai = $this->texte($_POST['delai_estime'] ?? null, 120, 'délai estimé', true);
        // Le schéma existant conserve un nom technique obligatoire, généré depuis la localité.
        $nom = $quartier ?? $commune ?? $ville ?? ('Zone nationale · ' . $pays);

        $valeurs = [
            'nom' => $nom,
            'pays' => $pays,
            'ville' => $ville,
            'commune' => $commune,
            'quartier' => $quartier,
            'frais_fixes' => $fraisFixes,
            'frais_par_kg' => $fraisParKg,
            'delai_estime' => $delai,
            'conditions_particulieres' => null,
            'restrictions' => null,
            'statut' => 0,
        ];

        $connexion->beginTransaction();
        try {
            if ($id === null) {
                $requete = $connexion->prepare(
                    'INSERT INTO zones_livraison
                     (nom, pays, ville, commune, quartier, frais_fixes, frais_par_kg,
                      delai_estime, conditions_particulieres, restrictions, statut)
                     VALUES (:nom, :pays, :ville, :commune, :quartier, :frais_fixes, :frais_par_kg,
                             :delai_estime, :conditions_particulieres, :restrictions, :statut)'
                );
                $requete->execute($valeurs);
                $id = (int) $connexion->lastInsertId();
                $action = 'zone_livraison_creee';
            } else {
                $valeurs['id'] = $id;
                $requete = $connexion->prepare(
                    'UPDATE zones_livraison
                     SET nom = :nom, pays = :pays, ville = :ville, commune = :commune,
                         quartier = :quartier,
                         frais_fixes = :frais_fixes, frais_par_kg = :frais_par_kg,
                         delai_estime = :delai_estime,
                         conditions_particulieres = :conditions_particulieres,
                         restrictions = :restrictions, statut = :statut
                     WHERE id = :id'
                );
                $requete->execute($valeurs);
                $action = 'zone_livraison_modifiee';
            }
            $this->journaliser($connexion, $utilisateurId, $action, 'Zone #' . $id . ' enregistrée.');
            $connexion->commit();
        } catch (Throwable $exception) {
            if ($connexion->inTransaction()) {
                $connexion->rollBack();
            }
            throw $exception;
        }

        $_SESSION['message_admin'] = 'La zone a été enregistrée inactive. Vérifiez sa couverture, son tarif et son délai, puis activez-la depuis la liste.';
        header('Location: ' . Html::url('/admin/livraisons/zones'), true, 303);
        exit;
    }

    public function basculerStatutZone(): void
    {
        $connexion = Database::connexion();
        $utilisateurId = AdminAccess::exiger($connexion, ['livraisons.gerer']);
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !JetonCsrf::estValide($_POST['_jeton_csrf'] ?? null)) {
            throw new ErreurApplication('La session a expiré. Actualisez la page puis réessayez.', 419);
        }
        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            throw new ErreurApplication('La zone demandée est invalide.', 422);
        }
        $requete = $connexion->prepare(
            'SELECT pays, delai_estime, statut FROM zones_livraison WHERE id = :id LIMIT 1'
        );
        $requete->execute(['id' => $id]);
        $zone = $requete->fetch(PDO::FETCH_ASSOC);
        if (!$zone) {
            throw new ErreurApplication('Zone de livraison introuvable.', 404);
        }
        $activer = (int) $zone['statut'] !== 1;
        if ($activer && (trim((string) $zone['pays']) === '' || trim((string) ($zone['delai_estime'] ?? '')) === '')) {
            throw new ErreurApplication('Renseignez le pays et le délai avant d’activer cette zone.', 422);
        }
        $miseAJour = $connexion->prepare('UPDATE zones_livraison SET statut = :statut WHERE id = :id');
        $miseAJour->execute(['statut' => $activer ? 1 : 0, 'id' => $id]);
        $this->journaliser(
            $connexion,
            $utilisateurId,
            $activer ? 'zone_livraison_activee' : 'zone_livraison_desactivee',
            'Zone #' . $id . ($activer ? ' activée.' : ' désactivée.')
        );
        $_SESSION['message_admin'] = $activer ? 'La zone est maintenant active.' : 'La zone est maintenant inactive.';
        header('Location: ' . Html::url('/admin/livraisons/zones'), true, 303);
        exit;
    }

    private function texte(mixed $valeur, int $maximum, string $champ, bool $obligatoire = false): ?string
    {
        if (!is_string($valeur)) {
            throw new ErreurApplication('Le champ « ' . $champ . ' » est invalide.', 422);
        }
        $texte = trim($valeur);
        $longueur = preg_match_all('/./us', $texte);
        if ($longueur === false || $longueur > $maximum || ($obligatoire && $texte === '')) {
            throw new ErreurApplication('Le champ « ' . $champ . ' » est invalide.', 422);
        }

        return $texte === '' ? null : $texte;
    }

    private function montantXof(mixed $valeur, string $champ): int
    {
        $montant = filter_var($valeur, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 5000000]]);
        if ($montant === false) {
            throw new ErreurApplication('Le montant du ' . $champ . ' doit être un nombre entier de 0 à 5 000 000 XOF.', 422);
        }

        return (int) $montant;
    }

    private function journaliser(PDO $connexion, int $utilisateurId, string $action, string $description): void
    {
        $requete = $connexion->prepare(
            "INSERT INTO journaux_activites
             (utilisateur_id, action, module, description, adresse_ip, navigateur)
             VALUES (:utilisateur_id, :action, 'livraisons', :description, :adresse_ip, :navigateur)"
        );
        $requete->execute([
            'utilisateur_id' => $utilisateurId,
            'action' => $action,
            'description' => $description,
            'adresse_ip' => \App\Modules\Auth\Models\ClientRepository::adresseIp(),
            'navigateur' => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 1000),
        ]);
    }
}
