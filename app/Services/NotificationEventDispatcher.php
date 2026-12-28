<?php

declare(strict_types=1);

namespace App\Services;

use PDO;

final class NotificationEventDispatcher
{
    private NotificationService $notifications;

    public function __construct(PDO $connexion)
    {
        $this->notifications = new NotificationService($connexion);
    }

    public function nouvelleCommande(array $commande): void
    {
        $id = (int) ($commande['id'] ?? 0);
        if ($id < 1) {
            return;
        }
        $numero = (string) ($commande['numero_commande'] ?? ('#' . $id));
        $nom = trim((string) ($commande['nom_client'] ?? 'Client')) ?: 'Client';
        $montant = number_format((float) ($commande['montant_total'] ?? 0), 0, ',', ' ');
        $statut = (string) ($commande['statut'] ?? 'en_attente');
        $this->notifications->notifierAdministrateurs(
            ['commandes.consulter', 'commandes.gerer'], 'commandes', 'Nouvelle commande reçue !',
            'Une nouvelle commande vient d’être enregistrée. Consultez les détails pour la traiter.',
            '/admin/commandes?commande=' . $id, 'commande:' . $id, 'importante', 'commande', $id,
            ['type' => 'commande_nouvelle', 'numero' => $numero, 'client' => $nom, 'montant' => $montant, 'devise' => (string) ($commande['devise'] ?? 'XOF'), 'statut' => $statut, 'date' => gmdate('c')]
        );
    }

    public function nouveauRetourCommande(array $commande, int $retourId): void
    {
        $commandeId = (int) ($commande['id'] ?? 0);
        if ($commandeId < 1 || $retourId < 1) {
            return;
        }
        $numero = (string) ($commande['numero_commande'] ?? ('#' . $commandeId));
        $this->notifications->notifierAdministrateurs(
            ['commandes.consulter', 'commandes.gerer'], 'commandes',
            'Nouvelle demande de retour',
            'Une demande de retour attend une décision pour la commande ' . $numero . '.',
            '/admin/retours', 'retour_commande:' . $retourId, 'importante',
            'retour_commande', $retourId,
            ['type' => 'retour_commande_demande', 'numero' => $numero, 'commande_id' => $commandeId, 'retour_id' => $retourId]
        );
    }

    public static function typeTransitionStock(int $avant, int $apres, int $seuil): ?string
    {
        if ($avant > 0 && $apres === 0) {
            return 'rupture_stock';
        }
        if ($seuil > 0 && $avant > $seuil && $apres <= $seuil) {
            return 'stock_faible';
        }
        return null;
    }

    public function stock(array $produit, int $avant, int $apres, int $seuil, string $evenement): void
    {
        $id = (int) ($produit['id'] ?? 0);
        $type = self::typeTransitionStock($avant, $apres, $seuil);
        if ($id < 1 || $type === null) {
            return;
        }
        $nom = (string) ($produit['nom'] ?? 'Produit');
        $reference = (string) ($produit['reference'] ?? '');
        $rupture = $type === 'rupture_stock';
        $this->notifications->notifierAdministrateurs(
            ['stocks.gerer', 'produits.gerer'], 'stocks',
            $rupture ? 'Rupture de stock !' : 'Stock faible !',
            $rupture ? "Le produit {$nom} n’est plus disponible en stock." : "Attention, le stock de {$nom} est presque épuisé.",
            '/admin/produits?produit=' . $id, $evenement . ':' . $id . ':' . $avant . ':' . $apres,
            $rupture ? 'urgente' : 'importante', $type, $id,
            ['type' => $type, 'produit' => $nom, 'reference' => $reference, 'quantite' => $apres, 'seuil' => $seuil, 'image' => $produit['image_url'] ?? null]
        );
    }

    public function paiement(array $paiement, string $etat): void
    {
        $id = (int) ($paiement['id'] ?? 0);
        $commandeId = (int) ($paiement['commande_id'] ?? 0);
        if ($id < 1 || $commandeId < 1) {
            return;
        }
        $contenu = match ($etat) {
            'confirme' => ['Paiement confirmé', 'Un paiement a été confirmé par le serveur après vérification du prestataire.', 'paiement_confirme', 'ordinaire'],
            'echoue' => ['Paiement échoué', 'Un paiement n’a pas abouti et peut nécessiter un suivi.', 'paiement_echoue', 'importante'],
            'en_attente' => ['Paiement en attente de vérification', 'Une session de paiement attend encore une confirmation vérifiée par le serveur.', 'paiement_en_attente', 'ordinaire'],
            'remboursement_demande' => ['Remboursement demandé', 'Une demande de remboursement a été enregistrée pour une commande.', 'remboursement_demande', 'importante'],
            'remboursement_confirme' => ['Remboursement confirmé', 'Le remboursement a été confirmé par le prestataire de paiement.', 'remboursement_confirme', 'importante'],
            default => null,
        };
        if ($contenu === null) {
            return;
        }
        [$titre, $message, $type, $priorite] = $contenu;
        $this->notifications->notifierAdministrateurs(
            ['paiements.consulter'], 'paiements', $titre, $message,
            '/admin/commandes?commande=' . $commandeId, $type . ':' . $id, $priorite,
            'paiement', $id,
            ['type' => $type, 'commande_id' => $commandeId, 'numero' => (string) ($paiement['numero_commande'] ?? ''), 'client' => (string) ($paiement['nom_client'] ?? ''), 'montant' => (float) ($paiement['montant'] ?? 0), 'statut' => $etat]
        );
    }

    public function inscriptionAcademie(int $inscriptionId, string $formation, string $apprenant, string $type = 'inscription_formation'): void
    {
        if ($inscriptionId < 1) {
            return;
        }
        $this->notifications->notifierAdministrateurs(
            ['formations.gerer', 'contenu.gerer'], 'academie', 'Nouvelle inscription à l’Académie',
            $apprenant . ' vient de s’inscrire à « ' . $formation . ' ».', '/admin/formations/lms',
            $type . ':' . $inscriptionId, 'importante', $type, $inscriptionId,
            ['type' => $type, 'formation' => $formation, 'apprenant' => $apprenant]
        );
    }

    public function inscriptionEvenement(int $id, int $evenementId, string $titre, string $nom, string $email): void
    {
        if ($id < 1) {
            return;
        }
        $this->notifications->notifierAdministrateurs(
            ['formations.gerer', 'contenu.gerer'], 'academie', 'Nouvelle inscription à un événement',
            $nom . ' (' . $email . ') s’est inscrit à « ' . $titre . ' ».',
            '/admin/evenements', 'inscription_evenement:' . $id, 'importante', 'inscription_evenement', $id,
            ['type' => 'inscription_evenement', 'evenement_id' => $evenementId, 'evenement' => $titre, 'nom' => $nom, 'email' => $email]
        );
    }

    public function paiementAcademie(int $paiementId, int $commandeId, string $numero, string $type = 'formation'): void
    {
        if ($paiementId < 1 || $commandeId < 1) {
            return;
        }
        $evenement = $type === 'evenement';
        $this->notifications->notifierAdministrateurs(
            ['formations.gerer', 'contenu.gerer'], 'academie',
            $evenement ? 'Paiement de session confirmé' : 'Paiement de formation confirmé',
            'Le paiement de ' . $numero . ' a été confirmé par le serveur.',
            $evenement ? '/admin/evenements' : '/admin/formations/lms',
            'academie_paiement:' . $type . ':' . $paiementId, 'ordinaire', 'paiement', $paiementId,
            ['type' => 'paiement_' . $type, 'commande_id' => $commandeId, 'numero' => $numero, 'nature' => $type]
        );
    }

    public function evaluationARevoir(int $tentativeId, string $formation, string $evaluation, string $apprenant): void
    {
        if ($tentativeId < 1) {
            return;
        }
        $this->notifications->notifierAdministrateurs(
            ['formations.gerer', 'contenu.gerer'], 'academie', 'Évaluation à corriger',
            $apprenant . ' a soumis une réponse libre pour « ' . $evaluation . ' » dans « ' . $formation . ' ».',
            '/admin/formations/lms', 'evaluation_a_corriger:' . $tentativeId, 'importante',
            'tentative_evaluation', $tentativeId,
            ['type' => 'evaluation_a_corriger', 'formation' => $formation, 'evaluation' => $evaluation, 'apprenant' => $apprenant]
        );
    }

    public function formationTerminee(int $inscriptionId, string $formation, string $apprenant): void
    {
        if ($inscriptionId < 1) {
            return;
        }
        $this->notifications->notifierAdministrateurs(
            ['formations.gerer', 'contenu.gerer'], 'academie', 'Formation terminée',
            $apprenant . ' a terminé la formation « ' . $formation . ' ».',
            '/admin/formations/lms', 'formation_terminee:' . $inscriptionId, 'ordinaire',
            'inscription_formation', $inscriptionId,
            ['type' => 'formation_terminee', 'formation' => $formation, 'apprenant' => $apprenant]
        );
    }

    public function nouveauMessage(int $id, string $reference, string $sujet, string $nom): void
    {
        if ($id < 1) {
            return;
        }
        $this->notifications->notifierAdministrateurs(
            ['contact.demandes.consulter', 'contact.demandes.gerer'], 'messages', 'Nouveau message de contact',
            $nom . ' a envoyé une demande : « ' . $sujet . ' » (' . $reference . ').',
            '/admin/contact', 'demande_contact:' . $id, 'importante', 'demande_contact', $id,
            ['reference' => $reference, 'sujet' => $sujet, 'nom' => $nom]
        );
    }

    public function inscriptionNewsletter(string $email, string $cycleInscription = ''): void
    {
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return;
        }
        $this->notifications->notifierAdministrateurs(
            ['emails.gerer', 'contenu.gerer'], 'newsletter', 'Nouvelle inscription à la newsletter',
            'Une nouvelle adresse a rejoint la liste de diffusion.', '/admin/newsletter',
            'newsletter:' . hash('sha256', strtolower($email) . ':' . $cycleInscription),
            'ordinaire', 'newsletter', null, ['email' => $email, 'date_inscription' => $cycleInscription]
        );
    }

    public function evenementSecurite(string $evenement, int $referenceId, string $titre, string $message): void
    {
        if ($referenceId < 1 || trim($evenement) === '') {
            return;
        }
        $this->notifications->notifierAdministrateurs(
            ['audit.consulter', 'roles.gerer', 'utilisateurs.gerer'], 'securite', $titre, $message,
            '/admin/utilisateurs', 'securite:' . $evenement . ':' . $referenceId,
            'importante', 'utilisateur', $referenceId, ['type' => 'securite', 'evenement' => $evenement]
        );
    }

    public function commandeAnnulee(array $commande): void
    {
        $id = (int) ($commande['id'] ?? 0);
        if ($id < 1) {
            return;
        }
        $numero = (string) ($commande['numero_commande'] ?? ('#' . $id));
        $this->notifications->notifierAdministrateurs(
            ['commandes.consulter', 'commandes.gerer'], 'commandes', 'Commande annulée',
            'La commande ' . $numero . ' a été annulée par l’administration.',
            '/admin/commandes?commande=' . $id,
            'commande_annulee:' . $id . ':' . hrtime(true), 'importante', 'commande', $id,
            ['type' => 'commande_annulee', 'numero' => $numero, 'client' => (string) ($commande['nom_client'] ?? ''), 'montant' => (float) ($commande['montant_total'] ?? 0), 'statut' => 'annulee']
        );
    }
}
