<?php

declare(strict_types=1);

namespace App\Modules\Commandes\Controllers;

use App\Core\Database;
use App\Exceptions\ErreurApplication;
use App\Helpers\AdminAccess;
use App\Services\AdministrationAffichage;
use App\Services\FacturationService;

final class FactureAdminController
{
    public function index(): void
    {
        $connexion = Database::connexion();
        $utilisateurId = AdminAccess::exiger($connexion, ['commandes.consulter', 'paiements.consulter']);
        $documents = (new FacturationService($connexion))->listerDocumentsAdministration();
        AdministrationAffichage::rendre(
            $connexion,
            $utilisateurId,
            'factures',
            compact('documents'),
            'Factures et proformas',
            'Gestion commerciale',
            ['factures.css'],
            module: 'Commandes'
        );
    }

    public function proformaCommande(string $id): void
    {
        $commandeId = $this->identifiantAutorise($id, 'Commande introuvable.');
        $this->apercu(
            'Proforma · commande ' . $commandeId,
            '/admin/commandes/' . $commandeId . '/proforma/pdf',
            '/admin/commandes/' . $commandeId . '/proforma/telecharger',
            '/admin/commandes'
        );
    }

    public function pdfProformaCommande(string $id): never
    {
        $connexion = Database::connexion();
        AdminAccess::exiger($connexion, ['commandes.consulter', 'paiements.consulter']);
        $commandeId = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($commandeId === false) {
            throw new ErreurApplication('Commande introuvable.', 404);
        }
        $this->envoyerPdf((new FacturationService($connexion))->pdfProformaCommande((int) $commandeId), false);
    }

    public function telechargerProformaCommande(string $id): never
    {
        $connexion = Database::connexion();
        AdminAccess::exiger($connexion, ['commandes.consulter', 'paiements.consulter']);
        $commandeId = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($commandeId === false) {
            throw new ErreurApplication('Commande introuvable.', 404);
        }
        $this->envoyerPdf((new FacturationService($connexion))->pdfProformaCommande((int) $commandeId), true);
    }

    public function facture(string $id): void
    {
        $documentId = $this->identifiantAutorise($id, 'Document introuvable.');
        $this->apercu(
            'Facture · document ' . $documentId,
            '/admin/factures/' . $documentId . '/contenu',
            '/admin/factures/' . $documentId . '/telecharger',
            '/admin/factures'
        );
    }

    public function pdfFacture(string $id): never
    {
        $connexion = Database::connexion();
        AdminAccess::exiger($connexion, ['commandes.consulter', 'paiements.consulter']);
        $documentId = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($documentId === false) {
            throw new ErreurApplication('Document introuvable.', 404);
        }
        $this->envoyerPdf((new FacturationService($connexion))->pdfFactureAdmin((int) $documentId), false);
    }

    public function telechargerFacture(string $id): never
    {
        $connexion = Database::connexion();
        AdminAccess::exiger($connexion, ['commandes.consulter', 'paiements.consulter']);
        $documentId = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($documentId === false) {
            throw new ErreurApplication('Document introuvable.', 404);
        }
        $this->envoyerPdf((new FacturationService($connexion))->pdfFactureAdmin((int) $documentId), true);
    }

    public function proforma(string $id): void
    {
        $documentId = $this->identifiantAutorise($id, 'Proforma introuvable.');
        $this->apercu(
            'Proforma · document ' . $documentId,
            '/admin/proformas/' . $documentId . '/contenu',
            '/admin/proformas/' . $documentId . '/telecharger',
            '/admin/factures'
        );
    }

    public function pdfProforma(string $id): never
    {
        $connexion = Database::connexion();
        AdminAccess::exiger($connexion, ['commandes.consulter', 'paiements.consulter']);
        $documentId = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($documentId === false) {
            throw new ErreurApplication('Proforma introuvable.', 404);
        }
        $this->envoyerPdf((new FacturationService($connexion))->pdfProformaAdmin((int) $documentId), false);
    }

    public function telechargerProforma(string $id): never
    {
        $connexion = Database::connexion();
        AdminAccess::exiger($connexion, ['commandes.consulter', 'paiements.consulter']);
        $documentId = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($documentId === false) {
            throw new ErreurApplication('Proforma introuvable.', 404);
        }
        $this->envoyerPdf((new FacturationService($connexion))->pdfProformaAdmin((int) $documentId), true);
    }

    private function envoyerPdf(array $document, bool $telecharger): never
    {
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

    private function identifiantAutorise(string $id, string $message): int
    {
        $connexion = Database::connexion();
        AdminAccess::exiger($connexion, ['commandes.consulter', 'paiements.consulter']);
        $identifiant = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($identifiant === false) {
            throw new ErreurApplication($message, 404);
        }
        return (int) $identifiant;
    }

    private function apercu(string $titre, string $pdfUrl, string $telechargementUrl, string $retourUrl): never
    {
        $documentTitre = $titre;
        $documentPdfUrl = $pdfUrl;
        $documentTelechargementUrl = $telechargementUrl;
        $documentRetourUrl = $retourUrl;
        $documentRetourLibelle = $retourUrl === '/admin/commandes' ? 'Retour aux commandes' : 'Retour aux factures';
        header_remove('X-Frame-Options');
        header('X-Frame-Options: SAMEORIGIN');
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: private, no-store, max-age=0');
        header('Referrer-Policy: no-referrer');
        require dirname(__DIR__) . '/views/partials/document-apercu.php';
        exit;
    }
}
