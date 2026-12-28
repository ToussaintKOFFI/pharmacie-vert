<?php

declare(strict_types=1);

namespace App\Modules\Commandes\Controllers;

use App\Core\Database;
use App\Exceptions\ErreurApplication;
use App\Helpers\Html;
use App\Services\FacturationService;
use PDO;

final class DocumentCommandeController
{
    public function facture(string $numero): void
    {
        $this->apercuDocument($numero, false);
    }

    public function pdfFacture(string $numero): never
    {
        $this->servirDocument($numero, false, false);
    }

    public function telechargerFacture(string $numero): never
    {
        $this->servirDocument($numero, false, true);
    }

    public function proforma(string $numero): void
    {
        $this->apercuDocument($numero, true);
    }

    public function pdfProforma(string $numero): never
    {
        $this->servirDocument($numero, true, false);
    }

    public function telechargerProforma(string $numero): never
    {
        $this->servirDocument($numero, true, true);
    }

    public function verifierFacture(string $identifiant): void
    {
        $this->afficherVerification((new FacturationService(Database::connexion()))->verifierFacture($identifiant));
    }

    public function verifierProforma(string $identifiant): void
    {
        $this->afficherVerification((new FacturationService(Database::connexion()))->verifierProforma($identifiant));
    }

    private function apercuDocument(string $numero, bool $proforma): void
    {
        $commande = $this->commandeAccessible(Database::connexion(), $numero);
        if (!$proforma && $commande['statut_paiement'] !== 'paye') {
            throw new ErreurApplication('Le document de paiement sera disponible après confirmation.', 409);
        }
        if ($proforma && $commande['statut'] === 'annulee') {
            throw new ErreurApplication('La proforma de cette commande annulée n’est plus disponible.', 409);
        }

        $racine = '/client/commande/' . rawurlencode($numero);
        $documentTitre = $proforma
            ? 'Facture proforma · ' . $numero
            : 'Facture · ' . $numero;
        $documentPdfUrl = $racine . ($proforma ? '/proforma/pdf' : '/facture/pdf');
        $documentTelechargementUrl = $racine . ($proforma ? '/proforma/telecharger' : '/facture/telecharger');
        $documentRetourUrl = '/client#mes-commandes';
        $documentRetourLibelle = 'Mon espace client';
        header_remove('X-Frame-Options');
        header('X-Frame-Options: SAMEORIGIN');
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: private, no-store, max-age=0');
        header('Referrer-Policy: no-referrer');
        require dirname(__DIR__) . '/views/partials/document-apercu.php';
        exit;
    }

    private function servirDocument(string $numero, bool $proforma, bool $telecharger): never
    {
        $connexion = Database::connexion();
        $commande = $this->commandeAccessible($connexion, $numero);
        $service = new FacturationService($connexion);
        $document = $proforma
            ? $service->pdfProformaCommande((int) $commande['id'])
            : $service->pdfFactureCommande((int) $commande['id']);

        header_remove('X-Frame-Options');
        header('X-Frame-Options: SAMEORIGIN');
        header('Content-Type: application/pdf');
        header('Content-Disposition: ' . ($telecharger ? 'attachment' : 'inline') . '; filename="' . $document['nom_fichier'] . '"');
        header('Content-Length: ' . strlen($document['contenu']));
        header('Cache-Control: private, no-store, max-age=0');
        header('Pragma: no-cache');
        header('X-Content-Type-Options: nosniff');
        echo $document['contenu'];
        exit;
    }

    private function commandeAccessible(PDO $connexion, string $numero): array
    {
        $requete = $connexion->prepare(
            'SELECT id, utilisateur_id, identifiant_invite_hash, statut, statut_paiement FROM commandes
             WHERE numero_commande = :numero LIMIT 1'
        );
        $requete->execute(['numero' => $numero]);
        $commande = $requete->fetch(PDO::FETCH_ASSOC);
        if (!$commande) {
            throw new ErreurApplication('Commande introuvable.', 404);
        }

        $utilisateurId = filter_var($_SESSION['utilisateur_id'] ?? null, FILTER_VALIDATE_INT);
        $clientConnecte = $utilisateurId !== false && $utilisateurId > 0
            && ($_SESSION['type_connexion'] ?? '') === 'client';
        if ($clientConnecte && (int) ($commande['utilisateur_id'] ?? 0) === (int) $utilisateurId) {
            return $commande;
        }

        $identifiantInvite = $_SESSION['identifiant_invite'] ?? null;
        if (!$clientConnecte && (int) ($commande['utilisateur_id'] ?? 0) === 0
            && is_string($identifiantInvite) && $identifiantInvite !== ''
            && is_string($commande['identifiant_invite_hash'])
            && hash_equals($commande['identifiant_invite_hash'], hash('sha256', $identifiantInvite))) {
            return $commande;
        }

        $jetonInvite = $_SESSION['jeton_commande_invite'] ?? null;
        if (!$clientConnecte && (int) ($commande['utilisateur_id'] ?? 0) === 0
            && is_string($jetonInvite) && $jetonInvite !== '') {
            $accesInvite = $connexion->prepare(
                'SELECT 1 FROM acces_invite_livres
                 WHERE commande_id = :commande AND jeton_hash = :jeton AND expire_le > UTC_TIMESTAMP()
                 LIMIT 1'
            );
            $accesInvite->execute([
                'commande' => (int) $commande['id'],
                'jeton' => hash('sha256', $jetonInvite),
            ]);
            if ($accesInvite->fetchColumn() !== false) {
                return $commande;
            }
        }

        throw new ErreurApplication('Commande introuvable.', 404);
    }

    private function afficherVerification(?array $document): void
    {
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store, max-age=0');
        header('X-Content-Type-Options: nosniff');
        if (!$document) {
            http_response_code(404);
        }
        $echapper = static fn (string $valeur): string => htmlspecialchars($valeur, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $existe = $document !== null;
        $annule = $existe && ($document['type_document'] ?? '') !== 'proforma'
            && ($document['statut'] ?? 'emise') !== 'emise';
        $valide = $existe && !$annule;
        $titre = !$existe ? 'Document introuvable' : ($annule
            ? 'Document annulé'
            : match ($document['type_document'] ?? '') {
                'proforma' => 'Proforma vérifiée',
                'justificatif_test' => 'Justificatif de paiement',
                default => 'Facture vérifiée',
            });
        echo '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>' . $echapper($titre) . ' | La Pharmacie Verte</title><style>'
            . 'body{font:16px system-ui,sans-serif;background:#f3f6f2;color:#20382e;margin:0;padding:8vh 18px}.card{max-width:620px;margin:auto;background:white;border:1px solid #d9e3db;border-radius:18px;padding:30px;box-shadow:0 14px 40px #173b2612}.mark{color:#286148;font-size:13px;font-weight:700;letter-spacing:.08em}h1{font-size:26px;margin:12px 0}dl{display:grid;grid-template-columns:1fr auto;gap:12px;border-top:1px solid #e6ece7;padding-top:16px}dt{color:#66756c}dd{margin:0;font-weight:650;text-align:right}.state{padding:12px;border-radius:10px;background:#edf5ee}.state.is-invalid{background:#fff0ed;color:#7e382b}'
            . '</style></head><body><main class="card"><div class="mark">LA PHARMACIE VERTE</div><h1>' . $echapper($titre) . '</h1>';
        if ($valide) {
            $message = $annule
                ? 'Ce document a été annulé par l’administration.'
                : (($document['type_document'] ?? '') === 'proforma'
                ? 'Proposition commerciale prévisionnelle. Elle ne confirme pas un paiement.'
                : (($document['type_document'] ?? '') === 'justificatif_test'
                    ? 'Enregistrement interne associé à cette commande. Aucun encaissement externe n’est confirmé; ce document n’est pas une facture fiscale.'
                    : 'Le document est enregistré dans le système de facturation.'));
            echo '<p class="state' . ($annule ? ' is-invalid' : '') . '">' . $echapper($message) . '</p><dl>'
                . '<dt>Référence</dt><dd>' . $echapper((string) $document['numero']) . '</dd>'
                . '<dt>Date</dt><dd>' . $echapper((string) $document['date_document']) . '</dd>'
                . '<dt>Montant</dt><dd>' . number_format((float) $document['montant'], 0, ',', ' ') . ' ' . $echapper((string) $document['devise']) . '</dd>'
                . '</dl>';
        } else {
            echo '<p>Le code QR ne correspond à aucun document connu.</p>';
        }
        echo '</main></body></html>';
    }
}
