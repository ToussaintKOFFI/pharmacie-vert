<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ErreurApplication;
use Dompdf\Dompdf;
use Dompdf\Options;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\PngWriter;
use PDO;
use Throwable;

final class AttestationAcademieService
{
    public function __construct(private readonly PDO $connexion)
    {
    }

    public function trouverOuCreer(int $inscriptionId): array
    {
        $selection = $this->connexion->prepare(
            'SELECT attestation.*, formation.titre AS formation_titre,
                    formation.duree_heures, utilisateur.nom, utilisateur.prenom
             FROM inscriptions_formations inscription
             INNER JOIN formations formation ON formation.id = inscription.formation_id
             INNER JOIN utilisateurs utilisateur ON utilisateur.id = inscription.utilisateur_id
             LEFT JOIN attestations attestation ON attestation.inscription_id = inscription.id
             WHERE inscription.id = :inscription_id
             LIMIT 1'
        );
        $selection->execute(['inscription_id' => $inscriptionId]);
        $donnees = $selection->fetch(PDO::FETCH_ASSOC);
        if (!$donnees) {
            throw new ErreurApplication('Inscription introuvable.', 404);
        }

        $existante = $donnees['numero_attestation'] ?? null;
        if ($existante !== null) {
            return $donnees;
        }

        $progression = (new ProgressionAcademieService($this->connexion))->progression($inscriptionId);
        if ($progression['total'] > 0 && $progression['pourcentage'] < 100) {
            throw new ErreurApplication('L’attestation est disponible uniquement après l’achèvement de toutes les leçons obligatoires.', 409);
        }

        $numero = 'PV-A-' . gmdate('Y') . '-' . strtoupper(bin2hex(random_bytes(6)));
        $identifiantPublic = bin2hex(random_bytes(24));
        $dossier = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'attestations';
        if (!is_dir($dossier) && !mkdir($dossier, 0750, true) && !is_dir($dossier)) {
            throw new \RuntimeException('Impossible de créer le dossier des attestations.');
        }
        $fichier = $dossier . DIRECTORY_SEPARATOR . $identifiantPublic . '.pdf';

        $base = rtrim((string) ($_ENV['APP_URL'] ?? getenv('APP_URL') ?: ''), '/');
        $urlVerification = $base . '/attestation/verifier/' . rawurlencode($identifiantPublic);
        $qr = (new PngWriter())->write(new QrCode($urlVerification, size: 220, margin: 8))->getDataUri();
        $nomComplet = trim((string) $donnees['prenom'] . ' ' . (string) $donnees['nom']);
        $date = gmdate('d/m/Y');
        $html = '<!doctype html><html><head><meta charset="utf-8"><style>'
            . 'body{font-family:DejaVu Sans,sans-serif;color:#18342a;margin:0;padding:55px}'
            . '.cadre{border:3px solid #1f5a43;padding:42px;text-align:center;height:720px}'
            . 'h1{font-size:30px;color:#1f5a43}h2{font-size:22px}p{font-size:14px}'
            . '.numero{margin-top:35px;font-size:12px;letter-spacing:1px}.qr{margin-top:28px}'
            . '</style></head><body><div class="cadre">'
            . '<div style="font-size:18px;font-weight:bold">LA PHARMACIE VERTE</div>'
            . '<h1>ATTESTATION DE PARTICIPATION</h1>'
            . '<p>Cette attestation confirme que</p>'
            . '<h2>' . htmlspecialchars($nomComplet, ENT_QUOTES, 'UTF-8') . '</h2>'
            . '<p>a suivi la formation</p><h2>' . htmlspecialchars((string) $donnees['formation_titre'], ENT_QUOTES, 'UTF-8') . '</h2>'
            . '<p>Durée : ' . (int) $donnees['duree_heures'] . ' heure(s)</p>'
            . '<p>Date de délivrance : ' . $date . '</p>'
            . '<div class="numero">Numéro : ' . htmlspecialchars($numero, ENT_QUOTES, 'UTF-8') . '</div>'
            . '<div class="qr"><img src="' . $qr . '" width="150" height="150" alt="QR de vérification"></div>'
            . '</div></body></html>';

        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');
        $pdf = new Dompdf($options);
        $pdf->loadHtml($html);
        $pdf->setPaper('A4', 'portrait');
        $pdf->render();
        file_put_contents($fichier, $pdf->output());

        $this->connexion->beginTransaction();
        try {
            $insert = $this->connexion->prepare(
                "INSERT INTO attestations
                 (inscription_id, numero_attestation, chemin_pdf, qr_code, date_delivrance, statut)
                 VALUES (:inscription_id, :numero, :chemin, :qr, CURDATE(), 'valide')"
            );
            $insert->execute([
                'inscription_id' => $inscriptionId,
                'numero' => $numero,
                'chemin' => 'storage/attestations/' . $identifiantPublic . '.pdf',
                'qr' => $urlVerification,
            ]);
            $attestationId = (int) $this->connexion->lastInsertId();
            $verification = $this->connexion->prepare(
                'INSERT INTO academie_attestation_verifications
                 (attestation_id, identifiant_public)
                 VALUES (:attestation_id, :identifiant)'
            );
            $verification->execute([
                'attestation_id' => $attestationId,
                'identifiant' => $identifiantPublic,
            ]);
            $this->connexion->commit();
        } catch (Throwable $exception) {
            if ($this->connexion->inTransaction()) {
                $this->connexion->rollBack();
            }
            @unlink($fichier);
            throw $exception;
        }

        $selection->execute(['inscription_id' => $inscriptionId]);
        return $selection->fetch(PDO::FETCH_ASSOC);
    }

    public function verifierIdentifiant(string $identifiant): ?array
    {
        $requete = $this->connexion->prepare(
            'SELECT attestation.numero_attestation, attestation.date_delivrance, attestation.statut,
                    formation.titre AS formation_titre, utilisateur.nom, utilisateur.prenom,
                    verification.identifiant_public
             FROM academie_attestation_verifications verification
             INNER JOIN attestations attestation ON attestation.id = verification.attestation_id
             INNER JOIN inscriptions_formations inscription ON inscription.id = attestation.inscription_id
             INNER JOIN formations formation ON formation.id = inscription.formation_id
             INNER JOIN utilisateurs utilisateur ON utilisateur.id = inscription.utilisateur_id
             WHERE verification.identifiant_public = :identifiant
             LIMIT 1'
        );
        $requete->execute(['identifiant' => $identifiant]);
        $resultat = $requete->fetch(PDO::FETCH_ASSOC);
        if (!$resultat) {
            return null;
        }
        $increment = $this->connexion->prepare(
            'UPDATE academie_attestation_verifications
             SET nombre_consultations = nombre_consultations + 1,
                 derniere_consultation = UTC_TIMESTAMP()
             WHERE identifiant_public = :identifiant'
        );
        $increment->execute(['identifiant' => $identifiant]);
        return $resultat;
    }
}
