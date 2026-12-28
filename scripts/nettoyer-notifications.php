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
        $_ENV[$cle] = trim($valeur, "\"'");
    }
}

$retention = filter_var($_ENV['NOTIFICATIONS_RETENTION_DAYS'] ?? getenv('NOTIFICATIONS_RETENTION_DAYS') ?: 180, FILTER_VALIDATE_INT);
if ($retention === false || $retention < 30 || $retention > 3650) {
    fwrite(STDERR, "NOTIFICATIONS_RETENTION_DAYS doit être compris entre 30 et 3650.\n");
    exit(2);
}

$connexion = Database::connexion();
$suppression = $connexion->exec(
    'DELETE FROM notifications
     WHERE est_lue = 1 AND archivee_le IS NOT NULL
       AND archivee_le < DATE_SUB(UTC_TIMESTAMP(), INTERVAL ' . (int) $retention . ' DAY)'
);
echo (int) $suppression . " notification(s) archivée(s) supprimée(s).\n";
