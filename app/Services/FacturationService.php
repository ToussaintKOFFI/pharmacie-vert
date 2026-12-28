<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ErreurApplication;
use App\Modules\Contenus\Models\SiteRepository;
use Dompdf\Dompdf;
use Dompdf\Options;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\PngWriter;
use PDO;
use PDOException;

final class FacturationService
{
    public function __construct(private readonly PDO $connexion)
    {
    }

    /** Crée une facture uniquement après confirmation réelle du paiement. */
    public function creerPourCommande(int $commandeId): int
    {
        $existante = $this->idDocumentFacture($commandeId, 'facture');
        if ($existante !== null) {
            return $existante;
        }

        $commande = $this->chargerCommande($commandeId);
        if ($commande['statut_paiement'] !== 'paye') {
            throw new ErreurApplication('Une facture ne peut être émise qu’après confirmation du paiement.', 409);
        }

        return $this->insererDocumentFacture($commande, 'facture');
    }

    /** Crée un justificatif explicitement non fiscal pour les paiements locaux de test. */
    public function creerPourCommandeSimulee(int $commandeId): int
    {
        $existante = $this->idDocumentFacture($commandeId, 'justificatif_test');
        if ($existante !== null) {
            return $existante;
        }

        $commande = $this->chargerCommande($commandeId);
        if ($commande['statut_paiement'] !== 'simule') {
            throw new ErreurApplication('Ce justificatif est réservé aux paiements de test confirmés.', 409);
        }

        return $this->insererDocumentFacture($commande, 'justificatif_test');
    }

    /** @return array{nom_fichier:string, contenu:string, type:string} */
    public function pdfFactureCommande(int $commandeId): array
    {
        $commande = $this->chargerCommande($commandeId);
        $type = match ($commande['statut_paiement']) {
            'paye' => 'facture',
            'simule' => 'justificatif_test',
            default => throw new ErreurApplication('La facture sera disponible après confirmation du paiement.', 409),
        };
        if ($type === 'facture') {
            $this->creerPourCommande($commandeId);
        } else {
            $this->creerPourCommandeSimulee($commandeId);
        }

        return $this->rendrePdf($this->donneesDocumentFacture($commandeId, $type), false);
    }

    /** @return array{nom_fichier:string, contenu:string, type:string} */
    public function pdfFactureAdmin(int $factureId): array
    {
        $requete = $this->connexion->prepare(
            'SELECT commande_id, type_document FROM factures WHERE id = :id LIMIT 1'
        );
        $requete->execute(['id' => $factureId]);
        $document = $requete->fetch(PDO::FETCH_ASSOC);
        if (!$document) {
            throw new ErreurApplication('Document introuvable.', 404);
        }
        $commandeId = (int) $document['commande_id'];
        if ($document['type_document'] === 'facture') {
            $this->creerPourCommande($commandeId);
        }

        return $this->rendrePdf(
            $this->donneesDocumentFacture($commandeId, (string) $document['type_document']),
            false
        );
    }

    /** @return array{nom_fichier:string, contenu:string, type:string} */
    public function pdfProformaCommande(int $commandeId): array
    {
        $commande = $this->chargerCommande($commandeId);
        $selection = $this->connexion->prepare('SELECT id FROM proformas WHERE commande_id = :commande LIMIT 1');
        $selection->execute(['commande' => $commandeId]);
        $proformaExistante = $selection->fetchColumn() !== false;
        if ($commande['statut'] === 'annulee'
            || (!$proformaExistante && in_array($commande['statut_paiement'], ['paye', 'simule', 'rembourse'], true))) {
            throw new ErreurApplication('Cette commande est déjà réglée; sa proforma n’est plus disponible.', 409);
        }
        $proforma = $this->assurerProforma($commande);

        return $this->rendrePdf($this->donneesDocumentProforma($commande, $proforma), true);
    }

    /** @return array{nom_fichier:string, contenu:string, type:string} */
    public function pdfProformaAdmin(int $proformaId): array
    {
        $selection = $this->connexion->prepare('SELECT commande_id FROM proformas WHERE id = :id LIMIT 1');
        $selection->execute(['id' => $proformaId]);
        $commandeId = $selection->fetchColumn();
        if ($commandeId === false) {
            throw new ErreurApplication('Proforma introuvable.', 404);
        }

        return $this->pdfProformaCommande((int) $commandeId);
    }

    public function listerDocumentsAdministration(): array
    {
        return $this->connexion->query(
            "SELECT document.id AS document_id, document.type_document AS type_document,
                    CASE WHEN document.type_document = 'justificatif_test'
                        THEN REPLACE(document.numero_facture, 'REC-TEST-', 'REC-NF-')
                        ELSE document.numero_facture END AS numero_document,
                    commande.numero_commande,
                    commande.nom_client, document.montant_ttc AS montant, commande.devise,
                    document.date_facturation AS date_document, commande.statut_paiement
             FROM factures document
             INNER JOIN commandes commande ON commande.id = document.commande_id
             UNION ALL
             SELECT proforma.id AS document_id, 'proforma' AS type_document,
                    proforma.numero_proforma AS numero_document, commande.numero_commande,
                    commande.nom_client, proforma.montant AS montant, proforma.devise,
                    proforma.date_emission AS date_document, commande.statut_paiement
             FROM proformas proforma
             INNER JOIN commandes commande ON commande.id = proforma.commande_id
             ORDER BY date_document DESC LIMIT 200"
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    public function verifierFacture(string $identifiant): ?array
    {
        $requete = $this->connexion->prepare(
            "SELECT CASE WHEN factures.type_document = 'justificatif_test'
                        THEN REPLACE(factures.numero_facture, 'REC-TEST-', 'REC-NF-')
                        ELSE factures.numero_facture END AS numero,
                    factures.type_document,
                    factures.montant_ttc AS montant, commande.devise,
                    factures.date_facturation AS date_document, factures.statut
             FROM factures
             INNER JOIN commandes commande ON commande.id = factures.commande_id
             WHERE factures.identifiant_public = :identifiant LIMIT 1"
        );
        $requete->execute(['identifiant' => $identifiant]);
        return $requete->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function verifierProforma(string $identifiant): ?array
    {
        $requete = $this->connexion->prepare(
            "SELECT numero_proforma AS numero, montant, devise, date_emission AS date_document,
                    'proforma' AS type_document
             FROM proformas WHERE identifiant_public = :identifiant LIMIT 1"
        );
        $requete->execute(['identifiant' => $identifiant]);
        return $requete->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    private function insererDocumentFacture(array $commande, string $type): int
    {
        $date = gmdate('Ymd');
        $numero = $type === 'facture'
            ? 'FAC-' . $date . '-' . strtoupper(bin2hex(random_bytes(5)))
            : 'REC-NF-' . $date . '-' . strtoupper(bin2hex(random_bytes(5)));
        $identifiant = bin2hex(random_bytes(32));
        $requete = $this->connexion->prepare(
            'INSERT INTO factures
             (commande_id, type_document, numero_facture, identifiant_public,
              montant_ht, montant_taxes, montant_ttc, statut)
             VALUES (:commande_id, :type, :numero, :identifiant, NULL, NULL, :montant, "emise")'
        );
        try {
            $requete->execute([
                'commande_id' => (int) $commande['id'],
                'type' => $type,
                'numero' => $numero,
                'identifiant' => $identifiant,
                'montant' => (float) $commande['montant_total'],
            ]);
            return (int) $this->connexion->lastInsertId();
        } catch (PDOException $exception) {
            if ($exception->getCode() !== '23000' && (int) ($exception->errorInfo[1] ?? 0) !== 1062) {
                throw $exception;
            }
            $existante = $this->idDocumentFacture((int) $commande['id'], $type);
            if ($existante === null) {
                throw $exception;
            }
            return $existante;
        }
    }

    private function idDocumentFacture(int $commandeId, string $type): ?int
    {
        $requete = $this->connexion->prepare(
            'SELECT id FROM factures WHERE commande_id = :commande AND type_document = :type LIMIT 1'
        );
        $requete->execute(['commande' => $commandeId, 'type' => $type]);
        $id = $requete->fetchColumn();
        return $id === false ? null : (int) $id;
    }

    private function chargerCommande(int $commandeId): array
    {
        $requete = $this->connexion->prepare(
            "SELECT commande.*,
                    (SELECT paiement.prestataire FROM paiements paiement
                     WHERE paiement.commande_id = commande.id AND paiement.statut = 'confirme'
                     ORDER BY COALESCE(paiement.date_paiement, paiement.created_at) DESC, paiement.id DESC
                     LIMIT 1) AS prestataire_paiement,
                    (SELECT paiement.methode FROM paiements paiement
                     WHERE paiement.commande_id = commande.id AND paiement.statut = 'confirme'
                     ORDER BY COALESCE(paiement.date_paiement, paiement.created_at) DESC, paiement.id DESC
                     LIMIT 1) AS methode_paiement,
                    (SELECT paiement.date_paiement FROM paiements paiement
                     WHERE paiement.commande_id = commande.id AND paiement.statut = 'confirme'
                     ORDER BY COALESCE(paiement.date_paiement, paiement.created_at) DESC, paiement.id DESC
                     LIMIT 1) AS date_paiement
             FROM commandes commande WHERE commande.id = :id LIMIT 1"
        );
        $requete->execute(['id' => $commandeId]);
        $commande = $requete->fetch(PDO::FETCH_ASSOC);
        if (!$commande) {
            throw new ErreurApplication('Commande introuvable.', 404);
        }
        $articles = $this->connexion->prepare(
            'SELECT nom_produit, reference_produit, quantite, prix_unitaire, remise, total_ligne
             FROM commande_articles WHERE commande_id = :id ORDER BY id'
        );
        $articles->execute(['id' => $commandeId]);
        $commande['articles'] = $articles->fetchAll(PDO::FETCH_ASSOC);
        return $commande;
    }

    private function donneesDocumentFacture(int $commandeId, string $type): array
    {
        $commande = $this->chargerCommande($commandeId);
        $requete = $this->connexion->prepare(
            "SELECT id,
                    CASE WHEN type_document = 'justificatif_test'
                        THEN REPLACE(numero_facture, 'REC-TEST-', 'REC-NF-')
                        ELSE numero_facture END AS numero_facture,
                    identifiant_public, montant_ttc, date_facturation, statut
             FROM factures WHERE commande_id = :commande AND type_document = :type LIMIT 1"
        );
        $requete->execute(['commande' => $commandeId, 'type' => $type]);
        $document = $requete->fetch(PDO::FETCH_ASSOC);
        if (!$document) {
            throw new ErreurApplication('Document de paiement introuvable.', 404);
        }
        $token = $this->assurerIdentifiantFacture($document);
        return [
            'commande' => $commande,
            'numero' => (string) $document['numero_facture'],
            'date' => (string) $document['date_facturation'],
            'statut' => (string) $document['statut'],
            'type' => $type,
            'qr_url' => $this->baseUrl() . '/facture/verifier/' . rawurlencode($token),
            'parametres' => (new SiteRepository($this->connexion))->chargerParametres(),
        ];
    }

    private function donneesDocumentProforma(array $commande, array $proforma): array
    {
        return [
            'commande' => $commande,
            'numero' => (string) $proforma['numero_proforma'],
            'date' => (string) $proforma['date_emission'],
            'statut' => 'proforma',
            'type' => 'proforma',
            'qr_url' => $this->baseUrl() . '/proforma/verifier/' . rawurlencode((string) $proforma['identifiant_public']),
            'parametres' => (new SiteRepository($this->connexion))->chargerParametres(),
        ];
    }

    private function assurerIdentifiantFacture(array $document): string
    {
        if (is_string($document['identifiant_public']) && $document['identifiant_public'] !== '') {
            return $document['identifiant_public'];
        }
        $identifiant = bin2hex(random_bytes(32));
        $miseAJour = $this->connexion->prepare(
            'UPDATE factures SET identifiant_public = :identifiant WHERE id = :id AND identifiant_public IS NULL'
        );
        $miseAJour->execute(['identifiant' => $identifiant, 'id' => $document['id']]);
        $selection = $this->connexion->prepare('SELECT identifiant_public FROM factures WHERE id = :id');
        $selection->execute(['id' => $document['id']]);
        return (string) $selection->fetchColumn();
    }

    private function assurerProforma(array $commande): array
    {
        $requete = $this->connexion->prepare('SELECT * FROM proformas WHERE commande_id = :commande LIMIT 1');
        $requete->execute(['commande' => $commande['id']]);
        $proforma = $requete->fetch(PDO::FETCH_ASSOC);
        if ($proforma) {
            return $proforma;
        }
        $proforma = [
            'commande_id' => (int) $commande['id'],
            'numero_proforma' => 'PRO-' . gmdate('Ymd') . '-' . strtoupper(bin2hex(random_bytes(5))),
            'identifiant_public' => bin2hex(random_bytes(32)),
            'montant' => (float) $commande['montant_total'],
            'devise' => (string) $commande['devise'],
        ];
        try {
            $insert = $this->connexion->prepare(
                'INSERT INTO proformas (commande_id, numero_proforma, identifiant_public, montant, devise)
                 VALUES (:commande, :numero, :identifiant, :montant, :devise)'
            );
            $insert->execute([
                'commande' => $proforma['commande_id'],
                'numero' => $proforma['numero_proforma'],
                'identifiant' => $proforma['identifiant_public'],
                'montant' => $proforma['montant'],
                'devise' => $proforma['devise'],
            ]);
            $selection = $this->connexion->prepare('SELECT * FROM proformas WHERE id = :id');
            $selection->execute(['id' => (int) $this->connexion->lastInsertId()]);
            return $selection->fetch(PDO::FETCH_ASSOC) ?: $proforma;
        } catch (PDOException $exception) {
            if ($exception->getCode() !== '23000' && (int) ($exception->errorInfo[1] ?? 0) !== 1062) {
                throw $exception;
            }
            $requete->execute(['commande' => $commande['id']]);
            return $requete->fetch(PDO::FETCH_ASSOC) ?: throw $exception;
        }
    }

    private function rendrePdf(array $donnees, bool $proforma): array
    {
        $commande = $donnees['commande'];
        $documentNonFiscal = $donnees['type'] === 'justificatif_test';
        $parametres = $donnees['parametres'];
        $nomLegal = $this->env('INVOICE_SELLER_LEGAL_NAME');
        $identifiantFiscal = $this->env('INVOICE_SELLER_TAX_ID');
        $immatriculation = $this->env('INVOICE_SELLER_REGISTRATION');
        $nomEmetteur = $nomLegal !== '' ? $nomLegal : 'La Pharmacie Verte';
        $cheminLogo = dirname(__DIR__, 2) . '/public/assets/images/logo-email-pharmacie-verte.png';
        $logoDataUri = is_file($cheminLogo)
            ? 'data:image/png;base64,' . base64_encode((string) file_get_contents($cheminLogo))
            : '';
        $coordonnees = array_filter([
            (string) ($parametres['contact.adresse'] ?? ''),
            (string) ($parametres['contact.ville'] ?? ''),
            (string) ($parametres['contact.telephone'] ?? ''),
            (string) ($parametres['contact.email'] ?? ''),
            $identifiantFiscal !== '' ? 'Identifiant fiscal : ' . $identifiantFiscal : '',
            $immatriculation !== '' ? 'Immatriculation : ' . $immatriculation : '',
        ], static fn (string $valeur): bool => trim($valeur) !== '');

        $titre = $proforma ? 'FACTURE PROFORMA' : ($documentNonFiscal ? 'JUSTIFICATIF DE PAIEMENT' : 'FACTURE');
        $mentionDocument = $proforma
            ? 'Document prévisionnel. Il ne confirme pas le paiement.'
            : ($documentNonFiscal
                ? 'Justificatif interne · document non fiscal. Il ne prouve pas un encaissement auprès d’un prestataire de paiement.'
                : 'Paiement confirmé. Ce document récapitule la transaction enregistrée.');
        $configurationIncomplete = !$proforma && !$documentNonFiscal
            && ($nomLegal === '' || $identifiantFiscal === '' || $immatriculation === '');

        $lignes = '';
        foreach ($commande['articles'] as $article) {
            $lignes .= '<tr><td>' . $this->echapper((string) $article['nom_produit']);
            if (!empty($article['reference_produit'])) {
                $lignes .= '<small>Réf. ' . $this->echapper((string) $article['reference_produit']) . '</small>';
            }
            $lignes .= '</td><td class="num">' . (int) $article['quantite'] . '</td>'
                . '<td class="num">' . $this->montant((float) $article['prix_unitaire'], (string) $commande['devise']) . '</td>'
                . '<td class="num">' . $this->montant((float) $article['total_ligne'], (string) $commande['devise']) . '</td></tr>';
        }
        if ($lignes === '') {
            $lignes = '<tr><td>Commande ' . $this->echapper((string) $commande['numero_commande'])
                . '</td><td class="num">1</td><td class="num">'
                . $this->montant((float) $commande['montant_total'], (string) $commande['devise'])
                . '</td><td class="num">' . $this->montant((float) $commande['montant_total'], (string) $commande['devise']) . '</td></tr>';
        }

        $adresse = trim((string) ($commande['adresse_facturation'] ?? ''));
        $adresseHtml = $adresse !== '' ? '<br>' . nl2br($this->echapper($adresse)) : '';
        $paiement = $proforma
            ? 'En attente de règlement'
            : ($documentNonFiscal
                ? 'Paiement enregistré dans l’application · non fiscal'
                : 'Paiement accepté' . (!empty($commande['prestataire_paiement'])
                    ? ' · ' . ucfirst($this->echapper((string) $commande['prestataire_paiement']))
                    : ''));
        $datePaiement = !$proforma && !$documentNonFiscal && !empty($commande['date_paiement'])
            ? '<p><strong>Date de paiement :</strong> ' . $this->echapper($this->date((string) $commande['date_paiement'])) . '</p>'
            : '';
        $qr = (new PngWriter())->write(new QrCode($donnees['qr_url'], size: 180, margin: 8))->getDataUri();
        $totaux = '<div class="totals">'
            . '<div><span>Sous-total</span><strong>' . $this->montant((float) $commande['sous_total'], (string) $commande['devise']) . '</strong></div>'
            . ((float) $commande['montant_reduction'] > 0
                ? '<div><span>Réduction</span><strong>− ' . $this->montant((float) $commande['montant_reduction'], (string) $commande['devise']) . '</strong></div>'
                : '')
            . ((float) $commande['frais_livraison'] > 0
                ? '<div><span>Livraison</span><strong>' . $this->montant((float) $commande['frais_livraison'], (string) $commande['devise']) . '</strong></div>'
                : '')
            . '<div class="grand-total"><span>' . ($proforma ? 'Total estimatif' : 'Total') . '</span><strong>'
            . $this->montant((float) $commande['montant_total'], (string) $commande['devise']) . '</strong></div></div>';
        $identiteVendeur = implode('<br>', array_map(fn (string $ligne): string => $this->echapper($ligne), $coordonnees));
        $alerteJuridique = $configurationIncomplete
            ? '<div class="legal-note">Les mentions légales de l’émetteur (dénomination enregistrée et identifiants applicables) restent à renseigner avant usage fiscal.</div>'
            : '';
        $html = '<!doctype html><html lang="fr"><head><meta charset="utf-8"><style>
            @page{margin:32px 38px}*{box-sizing:border-box}body{font-family:DejaVu Sans,sans-serif;color:#24352f;font-size:11px;line-height:1.5}
            .top{border-bottom:3px solid #235b43;padding:0 0 15px;overflow:hidden}.brand{float:left;width:56%}.brand img{display:block;width:155px;height:auto;margin:0 0 7px}.brand strong{display:block;color:#235b43;font-size:20px;letter-spacing:.4px}.brand span{color:#728078;font-size:10px}.doc{float:right;text-align:right;width:42%}.doc h1{margin:0;color:#235b43;font-size:21px}.doc .number{font-weight:bold;font-size:12px}.clear{clear:both}
            .notice{margin:14px 0;padding:9px 12px;background:#eef5ef;border-left:4px solid #5b8e6d;color:#365440}.legal-note{margin:10px 0;padding:8px 10px;background:#fff5dc;border:1px solid #eed58f;color:#77581c;font-size:9px}
            .grid{width:100%;margin:20px 0 16px;border-spacing:10px 0;margin-left:-10px}.grid td{vertical-align:top;width:50%;background:#f4f7f4;padding:12px}.label{color:#738078;text-transform:uppercase;letter-spacing:.6px;font-size:8px;font-weight:bold}.grid strong{font-size:12px}.grid p{margin:4px 0}
            table.items{width:100%;border-collapse:collapse;margin-top:12px}table.items th{background:#235b43;color:white;text-align:left;padding:9px 8px;font-size:9px;text-transform:uppercase}table.items td{padding:9px 8px;border-bottom:1px solid #e2e8e3;vertical-align:top}table.items small{display:block;color:#768179;font-size:8px}.num{text-align:right;white-space:nowrap}
            .totals{display:table;width:48%;margin:14px 0 0 auto;border-collapse:collapse}.totals div{display:table-row;padding:0;border-bottom:1px solid #e5e9e5}.totals span,.totals strong{display:table-cell;padding:6px 8px}.totals strong{text-align:right;white-space:nowrap}.grand-total{color:#1c553d;font-size:13px;font-weight:bold;border-bottom:0!important}.grand-total span,.grand-total strong{background:#edf4ef;padding-top:10px;padding-bottom:10px}
            .bottom{margin-top:25px;border-top:1px solid #dce4dd;padding-top:12px;overflow:hidden}.bottom .payment{float:left;width:66%}.bottom .qrbox{float:right;width:30%;text-align:center;color:#637169;font-size:8px}.qrbox img{width:92px;height:92px}.footer{margin-top:22px;text-align:center;font-size:8px;color:#7d8881}
            </style></head><body>'
            . '<div class="top"><div class="brand">'
            . ($logoDataUri !== ''
                ? '<img src="' . $logoDataUri . '" alt="La Pharmacie Verte">'
                    . ($nomLegal !== '' ? '<strong>' . $this->echapper($nomLegal) . '</strong>' : '')
                : '<strong>' . $this->echapper($nomEmetteur) . '</strong>')
            . ($identiteVendeur !== '' ? '<p>' . $identiteVendeur . '</p>' : '')
            . '</div><div class="doc"><h1>' . $titre . '</h1><div class="number">' . $this->echapper((string) $donnees['numero']) . '</div>'
            . '<div>' . $this->echapper($this->date((string) $donnees['date'])) . '</div></div><div class="clear"></div></div>'
            . '<div class="notice">' . $mentionDocument . '</div>' . $alerteJuridique
            . '<table class="grid"><tr><td><div class="label">Client</div><strong>' . $this->echapper((string) $commande['nom_client']) . '</strong>'
            . '<p>' . $this->echapper((string) $commande['email_client']) . '</p><p>' . $this->echapper((string) $commande['telephone_client']) . '</p>'
            . $adresseHtml . '</td><td><div class="label">Commande</div><strong>' . $this->echapper((string) $commande['numero_commande']) . '</strong>'
            . '<p>Créée le ' . $this->echapper($this->date((string) $commande['created_at'])) . '</p><p>' . $this->echapper($paiement) . '</p>'
            . $datePaiement . '</td></tr></table>'
            . '<table class="items"><thead><tr><th>Article</th><th class="num">Qté</th><th class="num">Prix unitaire</th><th class="num">Total ligne</th></tr></thead><tbody>'
            . $lignes . '</tbody></table>' . $totaux
            . '<div class="bottom"><div class="payment"><div class="label">Règlement</div><p><strong>' . $this->echapper($paiement) . '</strong></p>'
            . ($proforma ? '<p>Cette proforma ne vaut pas reçu et ne confirme aucun encaissement.</p>' : '')
            . '</div><div class="qrbox"><img src="' . $qr . '" alt="QR de vérification"><br>Scanner pour vérifier le document</div><div class="clear"></div></div>'
            . '<div class="footer">Document associé à la commande ' . $this->echapper((string) $commande['numero_commande']) . '. Conservez-le pour vos références.</div>'
            . '</body></html>';

        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');
        $pdf = new Dompdf($options);
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper('A4', 'portrait');
        $pdf->render();

        $numero = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $donnees['numero']) ?: 'document';
        $nomFichier = $numero . '.pdf';
        return [
            'nom_fichier' => $nomFichier,
            'contenu' => $pdf->output(),
            'type' => (string) $donnees['type'],
        ];
    }

    private function baseUrl(): string
    {
        $base = rtrim($this->env('APP_URL'), '/');
        $parts = parse_url($base);
        $environnement = strtolower(trim((string) ($_ENV['APP_ENV'] ?? getenv('APP_ENV') ?: '')));
        $horsProduction = in_array($environnement, ['local', 'development', 'dev', 'test', 'testing'], true);
        $schemaValide = is_array($parts)
            && in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true);
        $hote = strtolower((string) ($parts['host'] ?? ''));
        $hoteLocal = in_array($hote, ['localhost', '127.0.0.1', '::1'], true)
            || str_ends_with($hote, '.localhost')
            || str_ends_with($hote, '.local');
        $urlValide = filter_var($base, FILTER_VALIDATE_URL) !== false
            && $schemaValide
            && $hote !== ''
            && !isset($parts['user'])
            && !isset($parts['pass'])
            && !isset($parts['query'])
            && !isset($parts['fragment']);
        if ($urlValide && ($horsProduction || (strtolower((string) $parts['scheme']) === 'https' && !$hoteLocal))) {
            return $base;
        }
        throw new ErreurApplication('Configurez une URL publique HTTPS valide dans APP_URL pour générer ce document.', 503);
    }

    private function env(string $cle): string
    {
        $valeur = $_ENV[$cle] ?? getenv($cle);
        return is_string($valeur) ? trim($valeur) : '';
    }

    private function echapper(string $valeur): string
    {
        return htmlspecialchars($valeur, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function montant(float $montant, string $devise): string
    {
        return number_format($montant, 0, ',', ' ') . ' ' . $this->echapper($devise);
    }

    private function date(string $date): string
    {
        $horodatage = strtotime($date);
        return $horodatage === false ? $date : date('d/m/Y à H:i', $horodatage);
    }
}
