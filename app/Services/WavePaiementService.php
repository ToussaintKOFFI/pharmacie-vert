<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ErreurApplication;
use PDO;
use RuntimeException;
use Throwable;

/** Intégration Wave Checkout basée exclusivement sur l'API documentée par Wave. */
final class WavePaiementService
{
    private const API = 'https://api.wave.com';

    public function __construct(private readonly PDO $connexion)
    {
    }

    public static function signatureValide(string $corps, string $entete, string $secret, ?int $maintenant = null): bool
    {
        if ($secret === '' || strlen($corps) > 1_000_000) {
            return false;
        }
        $timestamp = null;
        $signatures = [];
        foreach (explode(',', $entete) as $element) {
            $element = trim($element);
            if (str_starts_with($element, 't=')) {
                $valeur = substr($element, 2);
                if (preg_match('/^[0-9]{1,12}$/', $valeur) !== 1) {
                    return false;
                }
                $timestamp = $valeur;
            } elseif (str_starts_with($element, 'v1=')) {
                $valeur = substr($element, 3);
                if (preg_match('/^[a-f0-9]{64}$/i', $valeur) === 1) {
                    $signatures[] = strtolower($valeur);
                }
            }
        }
        if ($timestamp === null || $signatures === []) {
            return false;
        }
        $maintenant ??= time();
        $age = $maintenant - (int) $timestamp;
        if ($age > 300 || $age < -30) {
            return false;
        }
        $attendue = hash_hmac('sha256', $timestamp . $corps, $secret);
        foreach ($signatures as $signature) {
            if (hash_equals($attendue, $signature)) {
                return true;
            }
        }
        return false;
    }

    public function demarrer(string $numeroCommande, ?string $cheminRetour = null): string
    {
        $this->exigerConfiguration();
        $base = rtrim((string) ($_ENV['APP_URL'] ?? getenv('APP_URL') ?: ''), '/');
        if (filter_var($base, FILTER_VALIDATE_URL) === false || parse_url($base, PHP_URL_SCHEME) !== 'https') {
            throw new ErreurApplication('APP_URL doit être une adresse HTTPS publique pour démarrer Wave.', 503);
        }
        $cheminRetour ??= '/commande/paiement/' . rawurlencode($numeroCommande);
        if (!str_starts_with($cheminRetour, '/') || str_starts_with($cheminRetour, '//')
            || str_contains($cheminRetour, '..') || preg_match('/[\r\n]/', $cheminRetour) === 1) {
            throw new ErreurApplication('URL de retour Wave invalide.', 422);
        }

        $this->connexion->beginTransaction();
        try {
            $requete = $this->connexion->prepare(
                'SELECT id, numero_commande, montant_total, devise, statut_paiement
                 FROM commandes WHERE numero_commande = :numero LIMIT 1 FOR UPDATE'
            );
            $requete->execute(['numero' => $numeroCommande]);
            $commande = $requete->fetch(PDO::FETCH_ASSOC);
            if (!$commande) {
                throw new ErreurApplication('Commande introuvable.', 404);
            }
            if (!in_array($commande['statut_paiement'], ['en_attente', 'echoue', 'annule', 'expire'], true)) {
                throw new ErreurApplication('Cette commande ne peut plus recevoir de paiement.', 409);
            }
            $montant = (float) $commande['montant_total'];
            if ($commande['devise'] !== 'XOF' || $montant <= 0 || floor($montant) !== $montant) {
                throw new ErreurApplication('Wave exige un montant positif en XOF sans décimales.', 422);
            }

            $existante = $this->connexion->prepare(
                "SELECT reference_externe, reference_paiement, reponse_prestataire, statut
                 FROM paiements WHERE commande_id = :commande AND prestataire = 'wave'
                   AND statut IN ('en_attente','echoue') ORDER BY id DESC LIMIT 1 FOR UPDATE"
            );
            $existante->execute(['commande' => $commande['id']]);
            $paiement = $existante->fetch(PDO::FETCH_ASSOC);
            if ($paiement) {
                $reponse = json_decode((string) ($paiement['reponse_prestataire'] ?? ''), true);
                if (is_array($reponse) && isset($reponse['wave_launch_url'])
                    && $this->estLienWave((string) $reponse['wave_launch_url'])) {
                    $this->connexion->commit();
                    return (string) $reponse['wave_launch_url'];
                }
                throw new ErreurApplication('La création de session Wave est en cours. Réessayez dans quelques secondes.', 409);
            }

            $reference = 'PV-' . strtoupper(bin2hex(random_bytes(16)));
            $this->connexion->prepare(
                "INSERT INTO paiements
                 (commande_id, reference_paiement, prestataire, methode, montant, devise, statut)
                 VALUES (:commande, :reference, 'wave', 'wave', :montant, 'XOF', 'en_attente')"
            )->execute([
                'commande' => $commande['id'],
                'reference' => $reference,
                'montant' => $montant,
            ]);
            $paiementId = (int) $this->connexion->lastInsertId();
            $this->connexion->commit();
        } catch (Throwable $exception) {
            if ($this->connexion->inTransaction()) {
                $this->connexion->rollBack();
            }
            throw $exception;
        }

        $payload = [
            'amount' => (string) (int) $montant,
            'currency' => 'XOF',
            'client_reference' => $reference,
            'success_url' => $base . $cheminRetour . '?retour=succes',
            'error_url' => $base . $cheminRetour . '?retour=echec',
        ];
        try {
            $session = $this->requete('POST', '/v1/checkout/sessions', $payload);
            $id = $session['id'] ?? null;
            $launch = $session['wave_launch_url'] ?? null;
            if (!is_string($id) || preg_match('/^cos-[A-Za-z0-9]+$/', $id) !== 1
                || !is_string($launch) || !$this->estLienWave($launch)) {
                throw new RuntimeException('La réponse Wave ne contient pas une session Checkout exploitable.');
            }
            $minimal = json_encode([
                'wave_launch_url' => $launch,
                'when_expires' => is_string($session['when_expires'] ?? null) ? $session['when_expires'] : null,
            ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $this->connexion->prepare(
                'UPDATE paiements SET reference_externe = :session, reponse_prestataire = :reponse
                 WHERE id = :id AND statut = "en_attente"'
            )->execute(['session' => $id, 'reponse' => $minimal, 'id' => $paiementId]);
            (new NotificationEventDispatcher($this->connexion))->paiement([
                'id' => $paiementId,
                'commande_id' => (int) $commande['id'],
                'numero_commande' => (string) $commande['numero_commande'],
                'montant' => $montant,
            ], 'en_attente');
            return $launch;
        } catch (Throwable $exception) {
            $this->connexion->prepare(
                "UPDATE paiements SET statut = 'echoue' WHERE id = :id AND statut = 'en_attente' AND reference_externe IS NULL"
            )->execute(['id' => $paiementId]);
            (new NotificationEventDispatcher($this->connexion))->paiement([
                'id' => $paiementId,
                'commande_id' => (int) $commande['id'],
                'numero_commande' => (string) $commande['numero_commande'],
                'montant' => $montant,
            ], 'echoue');
            throw new ErreurApplication('Wave n’a pas pu créer la session de paiement. Aucun paiement n’a été confirmé.', 503, $exception);
        }
    }

    /** Traite un webhook uniquement après validation de la signature Wave sur le corps brut. */
    public function recevoirWebhook(string $corps, string $signature): void
    {
        $secret = ModePaiementService::secret('WAVE_WEBHOOK_SECRET');
        if (!self::signatureValide($corps, $signature, $secret)) {
            throw new ErreurApplication('Signature Wave invalide ou expirée.', 403);
        }
        $evenement = json_decode($corps, true);
        if (!is_array($evenement) || !is_string($evenement['id'] ?? null)
            || !is_string($evenement['type'] ?? null) || !is_array($evenement['data'] ?? null)) {
            throw new ErreurApplication('Événement Wave invalide.', 422);
        }
        if ($evenement['type'] === 'test.test_event') {
            return;
        }
        if (!in_array($evenement['type'], ['checkout.session.completed', 'checkout.session.payment_failed'], true)) {
            return;
        }
        $this->appliquerSession($evenement['data'], $evenement['type'], $evenement['id']);
    }

    /** Vérifie l'état directement auprès de Wave; le retour navigateur n'est jamais une preuve. */
    public function actualiserCommande(int $commandeId): void
    {
        if (!ModePaiementService::estWave()) {
            return;
        }
        $requete = $this->connexion->prepare(
            "SELECT reference_externe FROM paiements
             WHERE commande_id = :commande AND prestataire = 'wave' ORDER BY id DESC LIMIT 1"
        );
        $requete->execute(['commande' => $commandeId]);
        $sessionId = $requete->fetchColumn();
        if (!is_string($sessionId) || preg_match('/^cos-[A-Za-z0-9]+$/', $sessionId) !== 1) {
            return;
        }
        $session = $this->requete('GET', '/v1/checkout/sessions/' . rawurlencode($sessionId));
        $this->appliquerSession($session, null, null);
    }

    /** Inscrit le remboursement avant l'appel externe; un résultat réseau ambigu exige un rapprochement manuel. */
    public function rembourserCommande(int $commandeId, float $montantDemande, string $motif, int $adminId): void
    {
        $this->exigerConfiguration();
        if (trim($motif) === '') {
            throw new ErreurApplication('Un motif de remboursement est obligatoire.', 422);
        }
        $referenceRemboursement = null;
        $paiementId = null;
        $sessionId = null;
        $this->connexion->beginTransaction();
        try {
            $requete = $this->connexion->prepare(
                "SELECT paiement.id, paiement.reference_externe, paiement.montant, paiement.devise, paiement.statut,
                        paiement.commande_id, commande.numero_commande, commande.nom_client,
                        commande.montant_total, commande.statut_paiement
                 FROM paiements paiement INNER JOIN commandes commande ON commande.id = paiement.commande_id
                 WHERE paiement.commande_id = :commande AND paiement.prestataire = 'wave'
                 ORDER BY paiement.id DESC LIMIT 1 FOR UPDATE"
            );
            $requete->execute(['commande' => $commandeId]);
            $paiement = $requete->fetch(PDO::FETCH_ASSOC);
            if (!$paiement) {
                throw new ErreurApplication('Aucun paiement Wave trouvé pour cette commande.', 409);
            }
            if ($paiement['statut'] === 'rembourse') {
                $this->connexion->commit();
                return;
            }
            if ($paiement['statut'] !== 'confirme' || !is_string($paiement['reference_externe'])
                || abs($montantDemande - (float) $paiement['montant']) > 0.001
                || abs((float) $paiement['montant'] - (float) $paiement['montant_total']) > 0.001) {
                throw new ErreurApplication('Wave ne permet ici que le remboursement total d’un paiement confirmé.', 409);
            }
            $dejaDemande = $this->connexion->prepare(
                'SELECT statut FROM remboursements WHERE paiement_id = :paiement ORDER BY id DESC LIMIT 1 FOR UPDATE'
            );
            $dejaDemande->execute(['paiement' => $paiement['id']]);
            $statutRemboursementExistant = $dejaDemande->fetchColumn();
            if ($statutRemboursementExistant !== false) {
                if ($statutRemboursementExistant === 'confirme') {
                    $this->connexion->commit();
                    return;
                }
                throw new ErreurApplication(
                    'Une demande de remboursement existe déjà. Vérifiez son état dans Wave avant toute nouvelle action.',
                    409
                );
            }
            $referenceRemboursement = 'WAVE-RMB-' . (int) $paiement['id'];
            $paiementId = (int) $paiement['id'];
            $sessionId = $paiement['reference_externe'];
            $this->connexion->prepare(
                "INSERT INTO remboursements
                 (paiement_id, commande_id, reference_remboursement, montant, motif, statut, traite_par)
                 VALUES (:paiement, :commande, :reference, :montant, :motif, 'en_attente', :admin)"
            )->execute([
                'paiement' => $paiementId, 'commande' => $commandeId, 'reference' => $referenceRemboursement,
                'montant' => $paiement['montant'], 'motif' => trim($motif), 'admin' => $adminId,
            ]);
            (new NotificationEventDispatcher($this->connexion))->paiement([
                'id' => $paiementId,
                'commande_id' => $commandeId,
                'numero_commande' => (string) $paiement['numero_commande'],
                'nom_client' => (string) $paiement['nom_client'],
                'montant' => (float) $paiement['montant'],
            ], 'remboursement_demande');
            $this->connexion->commit();
        } catch (Throwable $exception) {
            if ($this->connexion->inTransaction()) {
                $this->connexion->rollBack();
            }
            throw $exception;
        }

        try {
            $this->requete('POST', '/v1/checkout/sessions/' . rawurlencode((string) $sessionId) . '/refund');
        } catch (Throwable $exception) {
            throw new ErreurApplication(
                'Le résultat du remboursement Wave doit être rapproché manuellement. La demande reste en attente; ne la relancez pas avant vérification dans Wave.',
                503,
                $exception
            );
        }

        $this->connexion->beginTransaction();
        try {
            $this->connexion->prepare(
                "UPDATE remboursements SET statut = 'confirme'
                 WHERE reference_remboursement = :reference AND statut = 'en_attente'"
            )->execute(['reference' => $referenceRemboursement]);
            $this->connexion->prepare("UPDATE paiements SET statut = 'rembourse' WHERE id = :id")
                ->execute(['id' => $paiementId]);
            $this->connexion->prepare(
                "UPDATE commandes SET statut = 'remboursee', statut_paiement = 'rembourse', updated_at = UTC_TIMESTAMP()
                 WHERE id = :id"
            )->execute(['id' => $commandeId]);
            $this->connexion->commit();
            (new NotificationEventDispatcher($this->connexion))->paiement([
                'id' => (int) $paiementId,
                'commande_id' => $commandeId,
                'numero_commande' => (string) ($paiement['numero_commande'] ?? ''),
                'nom_client' => (string) ($paiement['nom_client'] ?? ''),
                'montant' => (float) ($paiement['montant'] ?? 0),
            ], 'remboursement_confirme');
        } catch (Throwable $exception) {
            if ($this->connexion->inTransaction()) {
                $this->connexion->rollBack();
            }
            throw new ErreurApplication(
                'Wave a accepté le remboursement, mais sa confirmation locale doit être rapprochée. Vérifiez Wave avant toute nouvelle action.',
                503,
                $exception
            );
        }
    }

    private function appliquerSession(array $session, ?string $typeEvenement, ?string $idEvenement): void
    {
        $sessionId = $session['id'] ?? null;
        if (!is_string($sessionId) || preg_match('/^cos-[A-Za-z0-9]+$/', $sessionId) !== 1) {
            throw new ErreurApplication('Référence de session Wave inconnue.', 404);
        }
        $this->connexion->beginTransaction();
        try {
            $requete = $this->connexion->prepare(
                "SELECT paiement.id, paiement.commande_id, paiement.reference_paiement, paiement.montant,
                        paiement.devise, paiement.statut, paiement.reference_externe,
                        commande.numero_commande, commande.nom_client,
                        commande.montant_total, commande.devise AS devise_commande, commande.statut_paiement
                 FROM paiements paiement INNER JOIN commandes commande ON commande.id = paiement.commande_id
                 WHERE paiement.prestataire = 'wave' AND
                   (paiement.reference_externe = :session OR paiement.reference_paiement = :reference)
                 ORDER BY paiement.id DESC LIMIT 1 FOR UPDATE"
            );
            $requete->execute(['session' => $sessionId, 'reference' => (string) ($session['client_reference'] ?? '')]);
            $paiement = $requete->fetch(PDO::FETCH_ASSOC);
            if (!$paiement || ($paiement['reference_externe'] !== null && $paiement['reference_externe'] !== $sessionId)) {
                throw new ErreurApplication('Session Wave non rapprochée d’un paiement attendu.', 404);
            }
            if (isset($session['client_reference']) && $session['client_reference'] !== null
                && !hash_equals((string) $paiement['reference_paiement'], (string) $session['client_reference'])) {
                throw new ErreurApplication('Référence de commande Wave incohérente.', 409);
            }

            if ($idEvenement !== null) {
                $dejaTraite = $this->connexion->prepare(
                    "SELECT id FROM evenements_webhooks_paiement WHERE prestataire = 'wave' AND reference_evenement = :id"
                );
                $dejaTraite->execute(['id' => $idEvenement]);
                if ($dejaTraite->fetchColumn() !== false) {
                    $this->connexion->commit();
                    return;
                }
            }

            if ((float) $paiement['montant'] !== (float) $paiement['montant_total']
                || $paiement['devise'] !== $paiement['devise_commande']) {
                throw new ErreurApplication('Le paiement enregistré ne correspond plus à la commande.', 409);
            }
            if ($typeEvenement === 'checkout.session.completed'
                || ($typeEvenement === null && ($session['payment_status'] ?? null) === 'succeeded')) {
                if (($session['payment_status'] ?? null) !== 'succeeded'
                    || ($session['checkout_status'] ?? null) !== 'complete'
                    || strtoupper((string) ($session['currency'] ?? '')) !== $paiement['devise']
                    || (string) ($session['amount'] ?? '') !== (string) (int) $paiement['montant']
                    || !isset($session['client_reference'])
                    || !hash_equals((string) $paiement['reference_paiement'], (string) $session['client_reference'])) {
                    throw new ErreurApplication('Montant, devise, référence ou état de la session Wave invalide.', 409);
                }
                $this->confirmer($paiement, $session);
            } elseif (($session['checkout_status'] ?? null) === 'expired') {
                $this->terminer($paiement, 'expire', 'expire');
            } elseif (($session['payment_status'] ?? null) === 'cancelled') {
                $this->terminer($paiement, 'annule', 'annule');
            } elseif ($typeEvenement === 'checkout.session.payment_failed'
                || ($session['payment_status'] ?? null) === 'failed') {
                $this->terminer($paiement, 'echoue', 'echoue', false);
            }

            if ($paiement['reference_externe'] === null) {
                $this->connexion->prepare(
                    "UPDATE paiements SET reference_externe = :session WHERE id = :id AND reference_externe IS NULL"
                )->execute(['session' => $sessionId, 'id' => $paiement['id']]);
            }
            if ($idEvenement !== null) {
                $empreinte = hash('sha256', $idEvenement . ':' . $sessionId . ':' . (string) ($typeEvenement ?? 'poll'));
                $this->connexion->prepare(
                    "INSERT INTO evenements_webhooks_paiement
                     (prestataire, reference_evenement, paiement_id, empreinte_charge, statut)
                     VALUES ('wave', :evenement, :paiement, :empreinte, 'traite')"
                )->execute(['evenement' => $idEvenement, 'paiement' => $paiement['id'], 'empreinte' => $empreinte]);
            }
            $this->connexion->commit();
        } catch (Throwable $exception) {
            if ($this->connexion->inTransaction()) {
                $this->connexion->rollBack();
            }
            throw $exception;
        }
    }

    private function confirmer(array $paiement, array $session): void
    {
        if ($paiement['statut'] === 'rembourse') {
            return;
        }
        if ($paiement['statut'] !== 'confirme') {
            $this->connexion->prepare(
                "UPDATE paiements SET statut = 'confirme', reference_externe = :session,
                    date_paiement = UTC_TIMESTAMP(), reponse_prestataire = :reponse WHERE id = :id"
            )->execute([
                'session' => $session['id'],
                'reponse' => json_encode([
                    'transaction_id' => $session['transaction_id'] ?? null,
                    'payment_status' => 'succeeded',
                    'checkout_status' => 'complete',
                ], JSON_UNESCAPED_SLASHES),
                'id' => $paiement['id'],
            ]);
            $this->connexion->prepare(
                "UPDATE commandes SET statut = 'payee', statut_paiement = 'paye', updated_at = UTC_TIMESTAMP()
                 WHERE id = :id AND statut_paiement <> 'paye'"
            )->execute(['id' => $paiement['commande_id']]);
            (new ProvisionnementPaiementService($this->connexion))->confirmerCommande(
                (int) $paiement['commande_id'], (int) $paiement['id']
            );
            (new FacturationService($this->connexion))->creerPourCommande((int) $paiement['commande_id']);
            (new ReservationStockService($this->connexion))->confirmerPourCommande((int) $paiement['commande_id']);
            (new CommandeEmailNotificationService($this->connexion))->paiementConfirme(
                (int) $paiement['commande_id'], (int) $paiement['id']
            );
            (new NotificationEventDispatcher($this->connexion))->paiement($paiement + [
                'numero_commande' => $paiement['numero_commande'] ?? '',
                'nom_client' => $paiement['nom_client'] ?? '',
            ], 'confirme');
            $lignesCommande = $this->connexion->prepare(
                'SELECT reference_produit FROM commande_articles WHERE commande_id = :commande'
            );
            $lignesCommande->execute(['commande' => (int) $paiement['commande_id']]);
            $typeAcademie = null;
            foreach ($lignesCommande->fetchAll(PDO::FETCH_COLUMN) as $referenceProduit) {
                if (is_string($referenceProduit) && str_starts_with($referenceProduit, 'FORMATION:')) {
                    $typeAcademie = 'formation';
                    break;
                }
                if (is_string($referenceProduit) && str_starts_with($referenceProduit, 'EVENEMENT:')) {
                    $typeAcademie = 'evenement';
                }
            }
            if ($typeAcademie !== null) {
                (new NotificationEventDispatcher($this->connexion))->paiementAcademie(
                    (int) $paiement['id'],
                    (int) $paiement['commande_id'],
                    (string) ($paiement['numero_commande'] ?? ''),
                    $typeAcademie
                );
            }
        }
    }

    private function terminer(array $paiement, string $statutPaiement, string $statutCommande, bool $liberer = true): void
    {
        if ($paiement['statut'] === 'confirme' || $paiement['statut'] === 'rembourse') {
            return;
        }
        $this->connexion->prepare('UPDATE paiements SET statut = :statut WHERE id = :id')
            ->execute(['statut' => $statutPaiement, 'id' => $paiement['id']]);
        $this->connexion->prepare(
            'UPDATE commandes SET statut_paiement = :statut, updated_at = UTC_TIMESTAMP() WHERE id = :id'
        )->execute(['statut' => $statutCommande, 'id' => $paiement['commande_id']]);
        if ($statutPaiement === 'echoue') {
            (new NotificationEventDispatcher($this->connexion))->paiement($paiement, 'echoue');
        }
        if ($liberer) {
            (new ReservationStockService($this->connexion))->libererPourCommande((int) $paiement['commande_id']);
        }
    }

    private function exigerConfiguration(): void
    {
        if (!ModePaiementService::estWave()) {
            throw new ErreurApplication('Le connecteur Wave est fermé. Configurez PAYMENT_MODE=wave, PAYMENT_PROVIDER=wave et les secrets Wave dans l’environnement.', 503);
        }
    }

    private function estLienWave(string $url): bool
    {
        $parts = parse_url($url);
        return is_array($parts) && ($parts['scheme'] ?? null) === 'https'
            && strtolower((string) ($parts['host'] ?? '')) === 'pay.wave.com';
    }

    private function requete(string $methode, string $chemin, ?array $donnees = null): array
    {
        $this->exigerConfiguration();
        if (!extension_loaded('curl')) {
            throw new ErreurApplication('L’extension PHP cURL est requise pour Wave.', 503);
        }
        $corps = $donnees === null ? '' : json_encode($donnees, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $entetes = [
            'Authorization: Bearer ' . ModePaiementService::secret('WAVE_API_KEY'),
            'Accept: application/json',
        ];
        if ($donnees !== null) {
            $entetes[] = 'Content-Type: application/json';
        }
        $secretSignature = ModePaiementService::secret('WAVE_API_SIGNING_SECRET');
        if ($secretSignature !== '') {
            $timestamp = (string) time();
            $entetes[] = 'Wave-Signature: t=' . $timestamp . ',v1=' . hash_hmac('sha256', $timestamp . $corps, $secretSignature);
        }
        $curl = curl_init(self::API . $chemin);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $methode,
            CURLOPT_HTTPHEADER => $entetes,
            CURLOPT_POSTFIELDS => $donnees === null ? null : $corps,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $reponse = curl_exec($curl);
        $code = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $erreur = curl_errno($curl);
        curl_close($curl);
        if (!is_string($reponse) || $erreur !== 0 || $code < 200 || $code >= 300) {
            throw new ErreurApplication('La requête Wave a échoué (HTTP ' . ($code ?: 'réseau') . '). Vérifiez l’état de la session dans Wave avant toute reprise.', 503);
        }
        if (trim($reponse) === '') {
            return [];
        }
        $resultat = json_decode($reponse, true);
        if (!is_array($resultat)) {
            throw new ErreurApplication('Wave a renvoyé une réponse invalide.', 502);
        }
        return $resultat;
    }
}
