<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ErreurApplication;
use PDO;
use Throwable;

final class CheckoutService
{
    private array $capacitesGeolocalisation = [];

    public function __construct(private readonly PDO $connexion)
    {
    }

    public function creerCommande(
        ?int $utilisateurId,
        string $identifiantInvite,
        array $adresse,
        string $cleIdempotence
    ): array {
        if (preg_match('/^[a-f0-9]{64}$/', $cleIdempotence) !== 1) {
            throw new ErreurApplication('La clé de commande est invalide.', 422);
        }
        $this->connexion->beginTransaction();
        try {
            $panier = $this->trouverPanier($utilisateurId, $identifiantInvite);
            if (!$panier) {
                throw new ErreurApplication('Votre panier est vide.', 409);
            }

            $commandeExistante = $this->commandeParCle($cleIdempotence);
            if ($commandeExistante !== null) {
                $this->connexion->commit();
                return $commandeExistante;
            }

            $articles = $this->connexion->prepare(
                'SELECT pa.produit_id, pa.quantite, pa.prix_unitaire,
                        p.nom, p.reference, p.type_produit, p.poids_kg AS poids
                 FROM panier_articles pa
                 INNER JOIN produits p ON p.id = pa.produit_id
                 WHERE pa.panier_id = :panier_id
                 FOR UPDATE'
            );
            $articles->execute(['panier_id' => $panier['id']]);
            $articlesData = $articles->fetchAll();
            if (!$articlesData) {
                throw new ErreurApplication('Votre panier est vide.', 409);
            }

            $nomClient = trim((string) ($adresse['nom'] ?? ''));
            $emailClient = strtolower(trim((string) ($adresse['email'] ?? '')));
            $telephoneClient = trim((string) ($adresse['telephone'] ?? ''));
            $adresseLivraison = trim((string) ($adresse['adresse'] ?? ''));
            $paysLivraison = trim((string) ($adresse['pays'] ?? ''));
            $villeLivraison = trim((string) ($adresse['ville'] ?? ''));
            $communeLivraison = trim((string) ($adresse['commune'] ?? ''));
            $quartierLivraison = trim((string) ($adresse['quartier'] ?? ''));
            $adresseEnregistreeId = filter_var($adresse['adresse_id'] ?? null, FILTER_VALIDATE_INT);
            if ($adresseEnregistreeId !== false && $adresseEnregistreeId !== null) {
                if ($utilisateurId === null) {
                    throw new ErreurApplication('Connectez-vous pour utiliser une adresse enregistrée.', 403);
                }
                $champsCoordonnees = $this->geolocalisationDisponible('adresses')
                    ? 'latitude, longitude, google_place_id'
                    : 'NULL AS latitude, NULL AS longitude, NULL AS google_place_id';
                $adresseEnregistree = $this->connexion->prepare(
                    'SELECT nom_destinataire, telephone, pays, ville, commune, quartier,
                            adresse_complete, ' . $champsCoordonnees . '
                     FROM adresses WHERE id = :id AND utilisateur_id = :utilisateur_id LIMIT 1'
                );
                $adresseEnregistree->execute([
                    'id' => (int) $adresseEnregistreeId,
                    'utilisateur_id' => $utilisateurId,
                ]);
                $adresseEnregistreeData = $adresseEnregistree->fetch(PDO::FETCH_ASSOC);
                if (!$adresseEnregistreeData) {
                    throw new ErreurApplication('Cette adresse n’est pas disponible dans votre compte.', 422);
                }
                $nomClient = trim((string) $adresseEnregistreeData['nom_destinataire']);
                $telephoneClient = trim((string) $adresseEnregistreeData['telephone']);
                $adresseLivraison = trim((string) $adresseEnregistreeData['adresse_complete']);
                $paysLivraison = trim((string) $adresseEnregistreeData['pays']);
                $villeLivraison = trim((string) $adresseEnregistreeData['ville']);
                $communeLivraison = trim((string) ($adresseEnregistreeData['commune'] ?? ''));
                $quartierLivraison = trim((string) ($adresseEnregistreeData['quartier'] ?? ''));
                $adresse['latitude'] = $adresseEnregistreeData['latitude'];
                $adresse['longitude'] = $adresseEnregistreeData['longitude'];
                $adresse['google_place_id'] = $adresseEnregistreeData['google_place_id'];
            } else {
                $adresseEnregistreeId = null;
            }
            $contientPhysique = (bool) array_filter(
                $articlesData,
                static fn(array $article): bool => ($article['type_produit'] ?? null) === 'physique'
            );
            $methodePaiement = ModePaiementService::methodePourCheckout($contientPhysique);
            if ($methodePaiement === null) {
                throw new ErreurApplication('Le paiement en ligne est momentanément indisponible. Votre panier est conservé.', 503);
            }
            if (strlen($nomClient) < 2 || strlen($nomClient) > 150
                || !filter_var($emailClient, FILTER_VALIDATE_EMAIL)
                || strlen($telephoneClient) > 30
                || ($contientPhysique && strlen($adresseLivraison) < 5)
                || ($contientPhysique && (strlen($paysLivraison) < 2 || strlen($paysLivraison) > 100
                    || strlen($villeLivraison) < 2 || strlen($villeLivraison) > 120
                    || strlen($communeLivraison) < 2 || strlen($communeLivraison) > 120))) {
                throw new ErreurApplication('Les informations de livraison sont incomplètes.', 422);
            }
            if ($contientPhysique) {
                $adresseLivraison .= "\n"
                    . ($quartierLivraison !== '' ? "Quartier : {$quartierLivraison}\n" : '')
                    . "Commune : {$communeLivraison}\nVille : {$villeLivraison}\nPays : {$paysLivraison}";
            }
            $latitude = filter_var($adresse['latitude'] ?? null, FILTER_VALIDATE_FLOAT);
            $longitude = filter_var($adresse['longitude'] ?? null, FILTER_VALIDATE_FLOAT);
            $latitude = $latitude !== false && $latitude >= -90 && $latitude <= 90 ? $latitude : null;
            $longitude = $longitude !== false && $longitude >= -180 && $longitude <= 180 ? $longitude : null;
            if (($latitude === null) !== ($longitude === null)) {
                $latitude = $longitude = null;
            }

            $sousTotal = 0.0;
            foreach ($articlesData as $article) {
                $quantite = (int) $article['quantite'];
                $sousTotal += (float) $article['prix_unitaire'] * $quantite;
            }
            $livraison = (new CalculLivraisonService($this->connexion))->calculer(
                $articlesData,
                $adresse['zone_id'] ?? null,
                $paysLivraison,
                $villeLivraison,
                $communeLivraison,
                $quartierLivraison
            );
            $montantTotal = $sousTotal + $livraison['frais'];

            $numero = 'CMD-' . gmdate('Ymd') . '-' . strtoupper(bin2hex(random_bytes(5)));
            $commande = $this->connexion->prepare(
                "INSERT INTO commandes
                 (utilisateur_id, adresse_id, numero_commande, nom_client, email_client, telephone_client,
                  adresse_livraison, sous_total, montant_reduction, frais_livraison,
                  montant_total, devise, statut, statut_paiement, methode_paiement,
                  cle_idempotence, identifiant_invite_hash)
                 VALUES
                 (:utilisateur_id, :adresse_id, :numero, :nom_client, :email_client, :telephone_client,
                  :adresse_livraison, :sous_total, 0, :frais_livraison,
                  :montant_total, 'XOF', 'en_attente', 'en_attente', :methode_paiement,
                  :cle_idempotence, :invite_hash)"
            );
            $commande->execute([
                'utilisateur_id' => $utilisateurId,
                'adresse_id' => $adresseEnregistreeId,
                'numero' => $numero,
                'nom_client' => $nomClient,
                'email_client' => $emailClient,
                'telephone_client' => $telephoneClient,
                'adresse_livraison' => $adresseLivraison,
                'sous_total' => $sousTotal,
                'frais_livraison' => $livraison['frais'],
                'montant_total' => $montantTotal,
                'methode_paiement' => $methodePaiement,
                'cle_idempotence' => $cleIdempotence,
                'invite_hash' => $utilisateurId === null ? hash('sha256', $identifiantInvite) : null,
            ]);
            $commandeId = (int) $this->connexion->lastInsertId();

            if ($livraison['zone_id'] !== null) {
                $geolocalisationLivraisonDisponible = $this->geolocalisationDisponible('livraisons');
                $requeteLivraison = $geolocalisationLivraisonDisponible
                    ? "INSERT INTO livraisons
                       (commande_id, zone_id, adresse_livraison, latitude, longitude, statut, frais)
                       VALUES (:commande, :zone, :adresse, :latitude, :longitude, 'en_attente', :frais)"
                    : "INSERT INTO livraisons (commande_id, zone_id, adresse_livraison, statut, frais)
                       VALUES (:commande, :zone, :adresse, 'en_attente', :frais)";
                $parametresLivraison = [
                    'commande' => $commandeId,
                    'zone' => $livraison['zone_id'],
                    'adresse' => $adresseLivraison,
                    'frais' => $livraison['frais'],
                ];
                if ($geolocalisationLivraisonDisponible) {
                    $parametresLivraison['latitude'] = $latitude;
                    $parametresLivraison['longitude'] = $longitude;
                }
                $this->connexion->prepare($requeteLivraison)->execute($parametresLivraison);
            }

            $ligne = $this->connexion->prepare(
                'INSERT INTO commande_articles
                 (commande_id, produit_id, nom_produit, reference_produit, quantite,
                  prix_unitaire, remise, total_ligne)
                 VALUES (:commande_id, :produit_id, :nom, :reference, :quantite,
                         :prix, 0, :total)'
            );
            foreach ($articlesData as $article) {
                $total = (float) $article['prix_unitaire'] * (int) $article['quantite'];
                $ligne->execute([
                    'commande_id' => $commandeId,
                    'produit_id' => $article['type_produit'] === 'numerique' ? null : (int) $article['produit_id'],
                    'nom' => $article['nom'],
                    'reference' => $article['reference'],
                    'quantite' => (int) $article['quantite'],
                    'prix' => (float) $article['prix_unitaire'],
                    'total' => $total,
                ]);
            }

            (new ReservationStockService($this->connexion))->reserverPourPanier((int) $panier['id'], 35);

            $this->connexion->prepare(
                "UPDATE reservations_stock SET commande_id = :commande_id
                 WHERE panier_id = :panier_id AND statut = 'active'"
            )->execute([
                'commande_id' => $commandeId,
                'panier_id' => $panier['id'],
            ]);
            $this->connexion->prepare(
                "UPDATE paniers SET statut = 'converti' WHERE id = :id"
            )->execute(['id' => $panier['id']]);
            $this->connexion->prepare(
                "INSERT INTO historique_commandes
                 (commande_id, ancien_statut, nouveau_statut, commentaire, modifie_par)
                 VALUES (:commande_id, NULL, 'en_attente', 'Commande créée depuis le panier.', :utilisateur_id)"
            )->execute([
                'commande_id' => $commandeId,
                'utilisateur_id' => $utilisateurId,
            ]);

            $this->connexion->commit();
            $resultat = [
                'id' => $commandeId,
                'numero_commande' => $numero,
                'montant_total' => $montantTotal,
            ];
            (new NotificationEventDispatcher($this->connexion))->nouvelleCommande([
                'id' => $commandeId,
                'numero_commande' => $numero,
                'nom_client' => $nomClient,
                'montant_total' => $montantTotal,
                'statut' => 'en_attente',
                'devise' => 'XOF',
            ]);
            return $resultat;
        } catch (Throwable $exception) {
            if ($this->connexion->inTransaction()) {
                $this->connexion->rollBack();
            }
            throw $exception;
        }
    }

    private function trouverPanier(?int $utilisateurId, string $identifiantInvite): ?array
    {
        if ($utilisateurId !== null) {
            $requete = $this->connexion->prepare(
                "SELECT id FROM paniers
                 WHERE utilisateur_id = :utilisateur_id AND statut = 'actif'
                 ORDER BY id DESC LIMIT 1 FOR UPDATE"
            );
            $requete->execute(['utilisateur_id' => $utilisateurId]);
        } else {
            $requete = $this->connexion->prepare(
                "SELECT id FROM paniers
                 WHERE identifiant_invite = :invite AND statut = 'actif'
                 ORDER BY id DESC LIMIT 1 FOR UPDATE"
            );
            $requete->execute(['invite' => $identifiantInvite]);
        }
        return $requete->fetch() ?: null;
    }

    private function commandeParCle(string $cle): ?array
    {
        $requete = $this->connexion->prepare(
            'SELECT id, numero_commande, montant_total
             FROM commandes
             WHERE cle_idempotence = :cle
             LIMIT 1'
        );
        $requete->execute(['cle' => $cle]);
        $commande = $requete->fetch();
        if (!$commande) {
            return null;
        }
        return [
            'id' => (int) $commande['id'],
            'numero_commande' => $commande['numero_commande'],
            'montant_total' => (float) $commande['montant_total'],
        ];
    }

    private function geolocalisationDisponible(string $table): bool
    {
        if (!in_array($table, ['adresses', 'livraisons'], true)) {
            return false;
        }
        if (array_key_exists($table, $this->capacitesGeolocalisation)) {
            return $this->capacitesGeolocalisation[$table];
        }

        $colonnes = $table === 'adresses'
            ? ['latitude', 'longitude', 'google_place_id']
            : ['latitude', 'longitude'];
        $espaces = implode(',', array_fill(0, count($colonnes), '?'));
        try {
            $requete = $this->connexion->prepare(
                "SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME IN ({$espaces})"
            );
            $requete->execute([$table, ...$colonnes]);
            $this->capacitesGeolocalisation[$table] = (int) $requete->fetchColumn() === count($colonnes);
        } catch (\Throwable) {
            $this->capacitesGeolocalisation[$table] = false;
        }

        return $this->capacitesGeolocalisation[$table];
    }
}
