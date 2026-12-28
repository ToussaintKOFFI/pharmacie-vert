<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use App\Core\Database;

$fichierEnv = dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env';
if (is_file($fichierEnv)) {
    foreach (file($fichierEnv, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $ligne) {
        $ligne = trim($ligne);
        if ($ligne === '' || str_starts_with($ligne, '#') || !str_contains($ligne, '=')) {
            continue;
        }
        [$cle, $valeur] = array_map('trim', explode('=', $ligne, 2));
        $valeur = trim($valeur, "\"'");
        $_ENV[$cle] = $valeur;
    }
}

try {
    $connexion = Database::connexion();
    echo 'DB_OK ' . (string) $connexion->query('SELECT DATABASE()')->fetchColumn() . PHP_EOL;
    $table007 = $connexion->query(
        "SHOW TABLES LIKE 'evenements_webhooks_paiement'"
    )->fetchColumn();
    $index007 = $connexion->query(
        "SHOW INDEX FROM commandes WHERE Key_name = 'uq_commandes_cle_idempotence'"
    )->fetchColumn();
    echo 'MIGRATION_007 ' . ($table007 !== false && $index007 !== false ? 'OK' : 'INCOMPLETE') . PHP_EOL;
    $tables = $connexion->query(
        "SHOW TABLES LIKE 'reservations_stock'"
    )->fetchColumn();
    echo 'MIGRATION_008 ' . ($tables !== false ? 'OK' : 'ABSENTE') . PHP_EOL;
    $colonne = $connexion->query(
        "SHOW COLUMNS FROM utilisateurs LIKE 'mfa_actif'"
    )->fetchColumn();
    echo 'MIGRATION_009 ' . ($colonne !== false ? 'OK' : 'ABSENTE') . PHP_EOL;
    $tablesEmail = $connexion->query(
        "SELECT COUNT(DISTINCT table_name)
         FROM information_schema.tables
         WHERE table_schema = DATABASE()
           AND table_name IN (
             'email_queue', 'email_logs', 'email_templates', 'email_automations',
             'email_preferences', 'email_consentements', 'email_unsubscribe_tokens'
           )"
    )->fetchColumn();
    echo 'MIGRATION_012 ' . ((int) $tablesEmail === 7 ? 'OK' : 'INCOMPLETE') . PHP_EOL;
    $colonneOtp = $connexion->query(
        "SHOW COLUMNS FROM jetons_reinitialisation LIKE 'tentatives'"
    )->fetchColumn();
    echo 'MIGRATION_013_OTP ' . ($colonneOtp !== false ? 'OK' : 'ABSENTE') . PHP_EOL;
    $tableOAuth = $connexion->query("SHOW TABLES LIKE 'oauth_accounts'")->fetchColumn();
    $colonneMotDePasse = $connexion->query(
        "SHOW COLUMNS FROM utilisateurs LIKE 'mot_de_passe_configure'"
    )->fetchColumn();
    echo 'MIGRATION_014_GOOGLE ' . ($tableOAuth !== false && $colonneMotDePasse !== false ? 'OK' : 'ABSENTE') . PHP_EOL;
    $academyCategories = $connexion->query("SHOW TABLES LIKE 'academie_categories'")->fetchColumn();
    echo 'MIGRATION_016_ACADEMIE ' . ($academyCategories !== false ? 'OK' : 'ABSENTE') . PHP_EOL;
    $boutiqueCategories = $connexion->query(
        "SHOW COLUMNS FROM categories LIKE 'parent_id'"
    )->fetchColumn();
    echo 'MIGRATION_017_BOUTIQUE ' . ($boutiqueCategories !== false ? 'OK' : 'ABSENTE') . PHP_EOL;
    $waitingTable = $connexion->query("SHOW TABLES LIKE 'academie_liste_attente'")->fetchColumn();
    echo 'MIGRATION_018_OPERATIONNEL ' . ($waitingTable !== false ? 'OK' : 'ABSENTE') . PHP_EOL;
    $mfaColumn = $connexion->query("SHOW COLUMNS FROM utilisateurs LIKE 'mfa_secret'")->fetchColumn();
    echo 'MIGRATION_019_MFA ' . ($mfaColumn !== false ? 'OK' : 'ABSENTE') . PHP_EOL;
    $chapterTable = $connexion->query("SHOW TABLES LIKE 'academie_chapitres'")->fetchColumn();
    echo 'MIGRATION_020_FONCTIONNEL ' . ($chapterTable !== false ? 'OK' : 'ABSENTE') . PHP_EOL;

    $colonneInvite = $connexion->query(
        "SHOW COLUMNS FROM commandes LIKE 'identifiant_invite_hash'"
    )->fetch(PDO::FETCH_ASSOC);
    $statutPaiementCommande = $connexion->query(
        "SHOW COLUMNS FROM commandes LIKE 'statut_paiement'"
    )->fetch(PDO::FETCH_ASSOC);
    $statutPaiement = $connexion->query(
        "SHOW COLUMNS FROM paiements LIKE 'statut'"
    )->fetch(PDO::FETCH_ASSOC);
    $schemaWavePresent = $colonneInvite !== false
        && str_contains((string) ($statutPaiementCommande['Type'] ?? ''), "'expire'")
        && str_contains((string) ($statutPaiement['Type'] ?? ''), "'expire'");

    $registrePresent = $connexion->query(
        "SHOW TABLES LIKE 'migrations_appliquees'"
    )->fetchColumn() !== false;
    $statutRegistre = static function (string $fichier) use ($connexion, $registrePresent): string {
        if (!$registrePresent) {
            return 'REGISTRE_ABSENT';
        }
        $requete = $connexion->prepare(
            'SELECT empreinte FROM migrations_appliquees WHERE fichier = :fichier LIMIT 1'
        );
        $requete->execute(['fichier' => $fichier]);
        $empreinte = $requete->fetchColumn();
        if ($empreinte === false) {
            return 'NON_ENREGISTREE';
        }
        $chemin = dirname(__DIR__) . '/database/migrations/' . $fichier;
        $empreinteAttendue = is_file($chemin) ? hash_file('sha256', $chemin) : false;

        return is_string($empreinteAttendue) && hash_equals((string) $empreinte, $empreinteAttendue)
            ? 'EMPREINTE_OK'
            : 'EMPREINTE_DIFFERENTE';
    };
    echo 'MIGRATION_021_SCHEMA ' . ($schemaWavePresent ? 'OK' : 'INCOMPLETE') . PHP_EOL;
    echo 'MIGRATION_021_REGISTRE ' . $statutRegistre('021_wave_checkout.sql') . PHP_EOL;

    $colonnesNotifications = [];
    foreach (['categorie', 'priorite', 'reference_type', 'reference_id', 'url_interne', 'donnees_json', 'cle_deduplication', 'archivee_le'] as $nomColonne) {
        $requete = $connexion->prepare(
            'SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table_name AND COLUMN_NAME = :column_name'
        );
        $requete->execute(['table_name' => 'notifications', 'column_name' => $nomColonne]);
        $colonnesNotifications[] = (int) $requete->fetchColumn() === 1;
    }
    $preferencesNotifications = $connexion->query(
        "SHOW TABLES LIKE 'preferences_notifications'"
    )->fetchColumn() !== false;
    echo 'MIGRATION_022_SCHEMA '
        . (array_reduce($colonnesNotifications, static fn(bool $ok, bool $present): bool => $ok && $present, true)
            && $preferencesNotifications ? 'OK' : 'INCOMPLETE') . PHP_EOL;
    echo 'MIGRATION_022_REGISTRE ' . $statutRegistre('022_notifications_admin_temps_reel.sql') . PHP_EOL;

    $colonnesZones = [];
    foreach (['delai_estime', 'conditions_particulieres', 'restrictions'] as $nomColonne) {
        $requete = $connexion->prepare(
            'SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table_name AND COLUMN_NAME = :column_name'
        );
        $requete->execute(['table_name' => 'zones_livraison', 'column_name' => $nomColonne]);
        $colonnesZones[] = (int) $requete->fetchColumn() === 1;
    }
    $permissionLivraison = $connexion->prepare('SELECT COUNT(*) FROM permissions WHERE nom = :nom');
    $permissionLivraison->execute(['nom' => 'livraisons.gerer']);
    $schemaZonesPresent = array_reduce(
        $colonnesZones,
        static fn(bool $ok, bool $present): bool => $ok && $present,
        true
    ) && (int) $permissionLivraison->fetchColumn() === 1;
    echo 'MIGRATION_023_SCHEMA ' . ($schemaZonesPresent ? 'OK' : 'INCOMPLETE') . PHP_EOL;
    echo 'MIGRATION_023_REGISTRE ' . $statutRegistre('023_gestion_zones_livraison.sql') . PHP_EOL;
    $permissionSuperAdmin = $connexion->prepare(
        "SELECT COUNT(*) FROM roles role
         INNER JOIN role_permissions lien ON lien.role_id = role.id
         INNER JOIN permissions permission ON permission.id = lien.permission_id
         WHERE role.nom = 'super_administrateur' AND permission.nom = 'livraisons.gerer'"
    );
    $permissionSuperAdmin->execute();
    echo 'MIGRATION_023_PERMISSION_SUPER_ADMIN '
        . ((int) $permissionSuperAdmin->fetchColumn() > 0 ? 'OK' : 'ABSENTE') . PHP_EOL;

    $tableRetours = $connexion->query("SHOW TABLES LIKE 'retours_commandes'")->fetchColumn() !== false;
    $colonnesRetours = [];
    foreach (['decision_motif', 'traite_par', 'decision_at', 'date_reception'] as $nomColonne) {
        $requete = $connexion->prepare(
            'SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table_name AND COLUMN_NAME = :column_name'
        );
        $requete->execute(['table_name' => 'retours_commandes', 'column_name' => $nomColonne]);
        $colonnesRetours[] = (int) $requete->fetchColumn() === 1;
    }
    $schemaRetoursPresent = $tableRetours && array_reduce(
        $colonnesRetours,
        static fn(bool $ok, bool $present): bool => $ok && $present,
        true
    );
    echo 'MIGRATION_024_SCHEMA ' . ($schemaRetoursPresent ? 'OK' : 'INCOMPLETE') . PHP_EOL;
    echo 'MIGRATION_024_REGISTRE ' . $statutRegistre('024_parcours_retours_clients.sql') . PHP_EOL;

    $zonesActives = $connexion->query('SELECT COUNT(*) FROM zones_livraison WHERE statut = 1')->fetchColumn();
    echo 'ZONES_LIVRAISON_ACTIVES ' . (int) $zonesActives . PHP_EOL;
    $poidsKgPresent = $connexion->query("SHOW COLUMNS FROM produits LIKE 'poids_kg'")->fetchColumn() !== false;
    if ($poidsKgPresent) {
        $poidsManquants = $connexion->query(
            "SELECT COUNT(*) FROM produits WHERE type_produit = 'physique' AND (poids_kg IS NULL OR poids_kg <= 0)"
        )->fetchColumn();
        echo 'PRODUITS_PHYSIQUES_SANS_POIDS_KG ' . (int) $poidsManquants . PHP_EOL;
    } else {
        echo "PRODUITS_PHYSIQUES_SANS_POIDS_KG SCHEMA_INCOMPLET\n";
    }
} catch (Throwable $exception) {
    echo 'DB_ERROR ' . $exception->getMessage() . PHP_EOL;
}
