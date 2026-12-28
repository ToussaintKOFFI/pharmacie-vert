<?php

declare(strict_types=1);

use App\Core\Database;
use Dompdf\Dompdf;
use Dompdf\Options;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Ce script est réservé à la ligne de commande.\n");
    exit(2);
}

$racine = dirname(__DIR__);
require $racine . '/vendor/autoload.php';

$fichierEnv = $racine . DIRECTORY_SEPARATOR . '.env';
if (is_file($fichierEnv)) {
    foreach (file($fichierEnv, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $ligne) {
        $ligne = trim($ligne);
        if ($ligne === '' || str_starts_with($ligne, '#') || !str_contains($ligne, '=')) {
            continue;
        }
        [$cle, $valeur] = array_map('trim', explode('=', $ligne, 2));
        $valeur = trim($valeur, "\"'");
        if (!array_key_exists($cle, $_ENV)) {
            $_ENV[$cle] = $valeur;
        }
    }
}

$contenus = require __DIR__ . '/data/demo-content.php';
$arguments = array_slice($argv, 1);
$action = '--preview';
foreach (['--preview', '--apply', '--remove', '--assets-only', '--help'] as $candidate) {
    if (in_array($candidate, $arguments, true)) {
        $action = $candidate;
        break;
    }
}

function demoTexteXml(string $texte): string
{
    return htmlspecialchars($texte, ENT_QUOTES | ENT_XML1, 'UTF-8');
}

function demoSlug(string $texte): string
{
    $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $texte);
    $texte = strtolower($ascii === false ? $texte : $ascii);
    $texte = preg_replace('/[^a-z0-9]+/', '-', $texte) ?? '';

    return trim($texte, '-');
}

function demoNomFichier(array $contenus, string $groupe, int $index, string $extension = 'svg'): string
{
    $prefixes = [
        'produits' => 'produit',
        'livres' => 'couverture',
        'articles' => 'article',
        'conseils' => 'conseil',
        'formations' => 'formation',
    ];

    return 'demo-' . $prefixes[$groupe] . '-' . str_pad((string) $index, 2, '0', STR_PAD_LEFT) . '.' . $extension;
}

function demoPalette(int $index): array
{
    $palettes = [
        ['#174b35', '#73905a', '#c3a15b', '#f5efdf'],
        ['#284b3e', '#829266', '#d0aa68', '#f1eadb'],
        ['#3a4b35', '#a77b48', '#d0b26b', '#f4ecd8'],
        ['#183f3c', '#718d76', '#bb9a59', '#eee9da'],
        ['#5a4936', '#9e845c', '#d5b66f', '#f4eddf'],
    ];

    return $palettes[$index % count($palettes)];
}

function demoFeuillage(int $index, string $couleur): string
{
    $inclinaisons = [-31, -17, 0, 19, 34];
    $feuilles = '';
    for ($i = 0; $i < 5; $i++) {
        $y = 372 - ($i * 39);
        $direction = $inclinaisons[($index + $i) % count($inclinaisons)];
        $x = 293 + ((($index + $i) % 3) * 13);
        $feuilles .= '<path d="M ' . $x . ' ' . $y . ' C ' . ($x + 30) . ' ' . ($y - 28) . ', ' . ($x + 72) . ' ' . ($y - 18) . ', ' . ($x + 84) . ' ' . $y
            . ' C ' . ($x + 58) . ' ' . ($y + 18) . ', ' . ($x + 25) . ' ' . ($y + 14) . ', ' . $x . ' ' . $y . ' Z" fill="' . $couleur . '" opacity=".86" transform="rotate(' . $direction . ' ' . $x . ' ' . $y . ')"/>';
        $feuilles .= '<path d="M ' . $x . ' ' . $y . ' Q ' . ($x + 38) . ' ' . ($y - 3) . ', ' . ($x + 76) . ' ' . ($y - 1) . '" fill="none" stroke="#f5efdf" stroke-opacity=".7" stroke-width="2"/>';
    }

    return '<path d="M 292 416 C 314 328, 328 245, 344 152" fill="none" stroke="' . $couleur . '" stroke-width="5" stroke-linecap="round"/>' . $feuilles;
}

function demoSvgCouverture(array $livre, int $index): string
{
    [$fond, $feuille, $or, $papier] = demoPalette($index + 2);
    $titre = demoTexteXml($livre[0]);
    $morceaux = explode(' ', wordwrap($livre[0], 24, "\n", true));
    $lignes = [];
    foreach (explode("\n", wordwrap($livre[0], 23, "\n", true)) as $ligne) {
        $lignes[] = demoTexteXml($ligne);
    }
    $titreSvg = '';
    foreach (array_slice($lignes, 0, 4) as $i => $ligne) {
        $titreSvg .= '<text x="50" y="' . (555 + $i * 43) . '" font-family="Georgia,serif" font-size="31" font-weight="700" fill="' . $papier . '">' . $ligne . '</text>';
    }
    $motsA = ['CAHIER DE TERRAIN', 'ATLAS BOTANIQUE', 'GUIDE PRATIQUE', 'CARNET PÉDAGOGIQUE', 'LECTURES DE NATURE'];
    $nomAuteur = demoTexteXml($livre[1]);
    $ruban = '<path d="M0 0h600v94C440 75 283 117 0 90Z" fill="' . $feuille . '" opacity=".88"/>';
    $motif = $index % 4 === 0
        ? '<circle cx="475" cy="288" r="82" fill="none" stroke="' . $or . '" stroke-width="2"/><circle cx="475" cy="288" r="62" fill="none" stroke="' . $or . '" stroke-width="1"/>'
        : '<path d="M465 180c55 28 84 79 68 142-50-20-83-73-68-142Zm-10 94c-55 20-91 65-83 124 54-11 95-58 83-124Z" fill="' . $feuille . '" opacity=".75"/>';

    return "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<!-- DEMO-ASSET La Pharmacie Verte -->\n"
        . '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 600 900" role="img" aria-labelledby="t d">'
        . '<title id="t">' . $titre . '</title><desc id="d">Couverture illustrée d’un ouvrage fictif de démonstration.</desc>'
        . '<defs><linearGradient id="g" x2="1" y2="1"><stop stop-color="' . $fond . '"/><stop offset="1" stop-color="#102c20"/></linearGradient><pattern id="p" width="18" height="18" patternUnits="userSpaceOnUse"><circle cx="2" cy="2" r="1" fill="' . $or . '" opacity=".2"/></pattern></defs>'
        . '<rect width="600" height="900" fill="url(#g)"/><rect x="18" y="18" width="564" height="864" rx="3" fill="url(#p)" stroke="' . $or . '" stroke-width="2"/>'
        . $ruban . '<path d="M45 135h510M45 816h510" stroke="' . $or . '" stroke-width="2"/>'
        . '<g transform="translate(' . (($index % 4) * 5) . ' 0)">' . demoFeuillage($index, $feuille) . '</g>' . $motif
        . '<text x="50" y="66" font-family="Arial,sans-serif" font-size="15" letter-spacing="3" fill="' . $fond . '">' . demoTexteXml($motsA[$index % count($motsA)]) . '</text>'
        . $titreSvg
        . '<text x="50" y="755" font-family="Arial,sans-serif" font-size="15" fill="' . $or . '">' . $nomAuteur . '</text>'
        . '<text x="50" y="848" font-family="Arial,sans-serif" font-size="13" letter-spacing="2" fill="' . $or . '">OUVRAGE FICTIF · DÉMONSTRATION</text></svg>';
}

function demoSvgEditorial(string $titre, int $index, string $format): string
{
    [$fond, $feuille, $or, $papier] = demoPalette($index + 1);
    $titreXml = demoTexteXml($titre);
    $feuillages = demoFeuillage($index + 1, $feuille);
    $forme = match ($index % 4) {
        0 => '<circle cx="834" cy="280" r="172" fill="' . $or . '" opacity=".16"/><circle cx="834" cy="280" r="142" fill="none" stroke="' . $or . '" stroke-opacity=".68" stroke-width="2"/>',
        1 => '<path d="M720 120h330v420H720z" fill="' . $papier . '" opacity=".12"/><path d="M746 150h278v360H746z" fill="none" stroke="' . $or . '" stroke-width="2"/>',
        2 => '<path d="M700 420 905 110l205 310-205 310Z" fill="' . $feuille . '" opacity=".2"/><path d="M730 420 905 160l175 260-175 260Z" fill="none" stroke="' . $or . '" stroke-width="2"/>',
        default => '<path d="M726 130c190 10 286 140 282 311-5 168-120 267-281 264 44-115 45-371-1-575Z" fill="' . $feuille . '" opacity=".2"/>',
    };

    return "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<!-- DEMO-ASSET La Pharmacie Verte -->\n"
        . '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1200 800" role="img" aria-labelledby="t d">'
        . '<title id="t">' . $titreXml . '</title><desc id="d">Illustration botanique locale créée pour un contenu fictif de démonstration.</desc>'
        . '<defs><linearGradient id="g" x2="1" y2="1"><stop stop-color="' . $fond . '"/><stop offset="1" stop-color="#102c20"/></linearGradient><pattern id="p" width="28" height="28" patternUnits="userSpaceOnUse"><circle cx="3" cy="3" r="1.2" fill="' . $or . '" opacity=".22"/></pattern></defs>'
        . '<rect width="1200" height="800" fill="url(#g)"/><rect width="1200" height="800" fill="url(#p)"/>'
        . '<path d="M0 694c180-86 286 34 478-17 219-59 379 7 722-65v188H0Z" fill="' . $papier . '" opacity=".08"/>'
        . '<g transform="translate(170 170) scale(1.25)">' . $feuillages . '</g>' . $forme
        . '<path d="M770 650h300" stroke="' . $or . '" stroke-width="2" opacity=".8"/>'
        . '<text x="770" y="690" font-family="Arial,sans-serif" font-size="14" letter-spacing="3" fill="' . $papier . '">' . demoTexteXml(strtoupper($format)) . ' · DÉMONSTRATION</text></svg>';
}

function demoSvgProduit(array $produit, int $index): string
{
    [$fond, $feuille, $or, $papier] = demoPalette($index);
    $nom = demoTexteXml($produit[0]);
    $categorie = (string) $produit[1];
    $paquet = $categorie === 'savons'
        ? '<path d="M420 354q35-40 80-15l195 28q43 8 35 55l-30 185q-7 42-50 35l-194-31q-42-7-35-51Z" fill="#d4b77a" stroke="' . $or . '" stroke-width="5"/><path d="M461 420h213v105H461z" fill="' . $papier . '"/><path d="M470 442h186M470 461h155" stroke="' . $fond . '" stroke-width="5" opacity=".72"/>'
        : (in_array($categorie, ['plantes', 'infusions', 'coffrets', 'accessoires'], true)
            ? '<path d="M425 290h270l-24 330q-4 54-56 54H503q-53 0-57-54Z" fill="#d6c8a8" stroke="' . $or . '" stroke-width="5"/><path d="M418 290h284v43H418z" fill="#b89f6a"/><path d="M455 405h215v132H455z" fill="' . $fond . '"/><path d="M477 441h171M477 465h150" stroke="' . $or . '" stroke-width="5" opacity=".84"/>'
            : '<path d="M490 270h140v55H490z" fill="#b8995c"/><path d="M464 323h192l28 59-18 280q-3 48-50 48h-115q-48 0-50-48l-18-280Z" fill="#ccb47b" stroke="' . $or . '" stroke-width="5"/><path d="M474 428h172v142H474z" fill="' . $fond . '"/><path d="M495 464h131M495 488h112" stroke="' . $or . '" stroke-width="5" opacity=".88"/>');

    return "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<!-- DEMO-ASSET La Pharmacie Verte -->\n"
        . '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1100 900" role="img" aria-labelledby="t d">'
        . '<title id="t">' . $nom . '</title><desc id="d">Illustration de conditionnement conçue pour un produit fictif de démonstration, pas une photographie commerciale.</desc>'
        . '<defs><linearGradient id="g" x2="1" y2="1"><stop stop-color="' . $fond . '"/><stop offset="1" stop-color="#102b20"/></linearGradient><radialGradient id="l"><stop stop-color="#f8f0d9" stop-opacity=".18"/><stop offset="1" stop-color="#f8f0d9" stop-opacity="0"/></radialGradient></defs>'
        . '<rect width="1100" height="900" fill="url(#g)"/><circle cx="550" cy="400" r="380" fill="url(#l)"/>'
        . '<ellipse cx="560" cy="730" rx="285" ry="48" fill="#071a12" opacity=".35"/>'
        . '<g transform="translate(0 20)">' . $paquet . '</g>'
        . '<g transform="translate(-85 430) scale(.72)">' . demoFeuillage($index + 3, $feuille) . '</g>'
        . '<path d="M135 776h830" stroke="' . $or . '" stroke-opacity=".6" stroke-width="2"/>'
        . '<text x="550" y="820" text-anchor="middle" font-family="Georgia,serif" font-size="26" fill="' . $papier . '">' . $nom . '</text>'
        . '<text x="550" y="858" text-anchor="middle" font-family="Arial,sans-serif" font-size="14" letter-spacing="3" fill="' . $or . '">VISUEL ILLUSTRÉ · FICHE FICTIVE</text></svg>';
}

function demoEcrireFichier(string $chemin, string $contenu, string $signature): void
{
    if (is_file($chemin)) {
        $debut = file_get_contents($chemin, false, null, 0, 120);
        if (!is_string($debut) || !str_contains($debut, $signature)) {
            throw new RuntimeException('Un fichier existant non généré par ce script bloque la création : ' . basename($chemin));
        }
    } elseif (!is_dir(dirname($chemin)) && !mkdir(dirname($chemin), 0750, true) && !is_dir(dirname($chemin))) {
        throw new RuntimeException('Impossible de créer le dossier des contenus de démonstration.');
    }

    if (file_put_contents($chemin, $contenu, LOCK_EX) === false) {
        throw new RuntimeException('Impossible d’écrire le fichier de démonstration : ' . basename($chemin));
    }
    @chmod($chemin, 0640);
}

function demoGenererVisuels(array $contenus, string $racine): int
{
    $repertoire = $racine . '/public/assets/images/demo';
    $total = 0;
    foreach ($contenus['produits'] as $i => $produit) {
        demoEcrireFichier($repertoire . '/' . demoNomFichier($contenus, 'produits', $i + 1), demoSvgProduit($produit, $i), 'DEMO-ASSET');
        $total++;
    }
    foreach ($contenus['livres'] as $i => $livre) {
        demoEcrireFichier($repertoire . '/' . demoNomFichier($contenus, 'livres', $i + 1), demoSvgCouverture($livre, $i), 'DEMO-ASSET');
        $total++;
    }
    foreach ($contenus['articles'] as $i => $article) {
        demoEcrireFichier($repertoire . '/' . demoNomFichier($contenus, 'articles', $i + 1), demoSvgEditorial($article[0], $i, $article[1]), 'DEMO-ASSET');
        $total++;
    }
    foreach ($contenus['conseils'] as $i => $conseil) {
        demoEcrireFichier($repertoire . '/' . demoNomFichier($contenus, 'conseils', $i + 1), demoSvgEditorial($conseil[0], $i + 29, $conseil[1]), 'DEMO-ASSET');
        $total++;
    }
    foreach ($contenus['formations'] as $i => $formation) {
        demoEcrireFichier($repertoire . '/' . demoNomFichier($contenus, 'formations', $i + 1), demoSvgEditorial($formation[0], $i + 53, 'formation'), 'DEMO-ASSET');
        $total++;
    }

    return $total;
}

function demoHtmlPdf(string $titre, string $auteur, string $resume, array $chapitres, bool $extrait = false): string
{
    $sections = '';
    foreach ($chapitres as $chapitre) {
        $sections .= '<section><h2>' . demoTexteXml((string) $chapitre[0]) . '</h2><p>' . demoTexteXml((string) $chapitre[1]) . '</p></section>';
    }
    $libelle = $extrait ? 'EXTRAIT DE DÉMONSTRATION' : 'OUVRAGE FICTIF · DÉMONSTRATION';

    return '<!doctype html><html lang="fr"><meta charset="utf-8"><style>
@page{margin:24mm 22mm 21mm}body{font-family:DejaVu Sans,sans-serif;color:#253b2e;font-size:11pt;line-height:1.7}header{height:195mm;padding:18mm 12mm;background:#174b35;color:#f5efdf;border:2px solid #c3a15b}header p,header h1{margin:0 0 12mm}header h1{font:700 31pt/1.15 DejaVu Serif,serif;color:#fff}header .tag{font-size:9pt;letter-spacing:2px;color:#e4cd91}header .author{margin-top:30mm;color:#e4cd91}main{page-break-before:always}h2{margin:10mm 0 3mm;color:#174b35;font:700 17pt DejaVu Serif,serif}p{margin:0 0 5mm}footer{position:fixed;bottom:-14mm;left:0;right:0;border-top:1px solid #c3a15b;padding-top:3mm;font-size:8pt;color:#66766b}
</style><header><p class="tag">LA PHARMACIE VERTE · ' . $libelle . '</p><h1>' . demoTexteXml($titre) . '</h1><p>' . demoTexteXml($resume) . '</p><p class="author">' . demoTexteXml($auteur) . '</p><p>Support pédagogique fictif. Ne constitue ni une référence médicale ni une validation commerciale.</p></header><main>' . $sections . '</main><footer>Document privé de démonstration · Ne pas redistribuer comme publication réelle</footer></html>';
}

function demoNomPdf(string $slug, string $nature): string
{
    return substr(hash('sha256', 'la-pharmacie-verte-demo:' . $nature . ':' . $slug), 0, 32) . '.pdf';
}

function demoGenererPdf(array $livre, string $slug, string $nature, string $racine, bool $extrait = false): string
{
    if (!class_exists(Dompdf::class)) {
        throw new RuntimeException('Dompdf est requis pour préparer les fichiers de lecture privés.');
    }
    $nom = demoNomPdf($slug, $nature);
    $chemin = $racine . '/storage/livres/' . $nom;
    if (is_file($chemin)) {
        $signature = file_get_contents($chemin, false, null, 0, 5);
        if ($signature !== '%PDF-') {
            throw new RuntimeException('Le document existant associé au livre de démonstration est invalide.');
        }

        return $nom;
    }
    if (!is_dir(dirname($chemin)) && !mkdir(dirname($chemin), 0750, true) && !is_dir(dirname($chemin))) {
        throw new RuntimeException('Impossible de préparer le stockage privé des livres.');
    }

    $options = new Options();
    $options->set('isRemoteEnabled', false);
    $options->set('defaultFont', 'DejaVu Sans');
    $pdf = new Dompdf($options);
    $chapitres = $extrait ? array_slice($livre[7], 0, 1) : $livre[7];
    $pdf->loadHtml(demoHtmlPdf($livre[0], $livre[1], $livre[3], $chapitres, $extrait), 'UTF-8');
    $pdf->setPaper('A4', 'portrait');
    $pdf->render();
    $bytes = $pdf->output();
    if (strlen($bytes) < 100 || !str_starts_with($bytes, '%PDF-') || file_put_contents($chemin, $bytes, LOCK_EX) === false) {
        throw new RuntimeException('La génération du document privé a échoué.');
    }
    @chmod($chemin, 0640);

    return $nom;
}

function demoApplicationEstSure(): void
{
    $environnement = strtolower((string) ($_ENV['APP_ENV'] ?? getenv('APP_ENV') ?: ''));
    if (!in_array($environnement, ['local', 'development', 'dev', 'test', 'testing', 'demo'], true)) {
        throw new RuntimeException('L’importation et la suppression sont permises uniquement dans un environnement local, de test ou de démonstration.');
    }
    $paiement = strtolower((string) ($_ENV['PAYMENT_MODE'] ?? getenv('PAYMENT_MODE') ?: ''));
    $fournisseur = strtolower((string) ($_ENV['PAYMENT_PROVIDER'] ?? getenv('PAYMENT_PROVIDER') ?: ''));
    if (in_array($paiement, ['wave', 'live', 'real', 'production'], true) || $fournisseur === 'wave') {
        throw new RuntimeException('Désactivez le paiement réel/Wave avant de charger des données fictives.');
    }
}

function demoConnexion(): PDO
{
    try {
        return Database::connexion();
    } catch (Throwable $exception) {
        throw new RuntimeException('Connexion à la base impossible. Vérifiez que MySQL est démarré et que la configuration locale est correcte.', 0, $exception);
    }
}

function demoVerifierSchema(PDO $connexion): void
{
    $tables = [
        'categories', 'produits', 'produit_images', 'lots_produits', 'articles', 'categories_articles',
        'article_categories', 'articles_sante', 'categories_sante', 'article_sante_categories',
        'livres', 'collections_livres', 'collection_livres', 'formations', 'formation_modules',
        'lecons', 'temoignages', 'categories_faq', 'faq', 'bannieres', 'pharmacie_elements',
    ];
    foreach ($tables as $table) {
        $verification = $connexion->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table');
        $verification->execute(['table' => $table]);
        if ((int) $verification->fetchColumn() !== 1) {
            throw new RuntimeException('Le schéma requis est incomplet : table ' . $table . ' absente. Appliquez d’abord les migrations prévues par le projet.');
        }
    }

    $verification = $connexion->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND COLUMN_NAME = :colonne');
    foreach ([['produits', 'poids_kg'], ['formations', 'reference_unique'], ['articles_sante', 'statut_revision']] as [$table, $colonne]) {
        $verification->execute(['table' => $table, 'colonne' => $colonne]);
        if ((int) $verification->fetchColumn() !== 1) {
            throw new RuntimeException('La colonne ' . $table . '.' . $colonne . ' est absente. Appliquez les migrations requises avant l’import.');
        }
    }
}

function demoRechercherId(PDO $connexion, string $table, string $colonne, string $marqueur): ?int
{
    $verification = $connexion->prepare('SELECT id FROM `' . $table . '` WHERE `' . $colonne . '` = :marqueur LIMIT 1');
    $verification->execute(['marqueur' => $marqueur]);
    $id = $verification->fetchColumn();

    return $id === false ? null : (int) $id;
}

function demoCategorie(PDO $connexion, array $contenus, string $cle, string $repertoireImages): int
{
    $slug = 'demo-cat-' . $cle;
    $id = demoRechercherId($connexion, 'categories', 'slug', $slug);
    if ($id !== null) {
        return $id;
    }
    $image = $repertoireImages . '/' . demoNomFichier($contenus, 'produits', 1);
    $requete = $connexion->prepare('INSERT INTO categories (parent_id, nom, slug, description, image, statut, ordre_affichage) VALUES (NULL, :nom, :slug, :description, :image, 1, :ordre)');
    $requete->execute([
        'nom' => $contenus['categories'][$cle][0], 'slug' => $slug,
        'description' => $contenus['categories'][$cle][1], 'image' => $image,
        'ordre' => 900 + array_search($cle, array_keys($contenus['categories']), true),
    ]);

    return (int) $connexion->lastInsertId();
}

function demoCategorieEditoriale(PDO $connexion, string $nom, string $slug, string $description): int
{
    $id = demoRechercherId($connexion, 'categories_articles', 'slug', $slug);
    if ($id !== null) {
        return $id;
    }
    $requete = $connexion->prepare('INSERT INTO categories_articles (nom, slug, description) VALUES (:nom, :slug, :description)');
    $requete->execute(['nom' => $nom, 'slug' => $slug, 'description' => $description]);

    return (int) $connexion->lastInsertId();
}

function demoContenuArticle(array $sections): string
{
    $texte = '';
    foreach ($sections as $section) {
        $texte .= "\n\n" . $section[0] . "\n" . $section[1];
    }

    return trim($texte);
}

function demoInsertion(PDO $connexion, array $contenus, string $racine): array
{
    $stats = ['produits' => 0, 'livres' => 0, 'articles' => 0, 'conseils' => 0, 'formations' => 0, 'témoignages' => 0, 'FAQ' => 0, 'présentation' => 0, 'bannières' => 0];
    $images = '/assets/images/demo';
    $idCategories = [];
    foreach (array_keys($contenus['categories']) as $cle) {
        $idCategories[$cle] = demoCategorie($connexion, $contenus, $cle, $images);
    }

    $requeteProduit = $connexion->prepare(
        'INSERT INTO produits (categorie_id, reference, nom, slug, description, composition, origine, conditionnement,
            prix_achat, prix_vente, prix_promotionnel, poids, poids_kg, unite, stock_minimum, usages_autorises,
            precautions, contre_indications, conservation, informations_reglementaires, type_produit, statut, est_mis_en_avant)
         VALUES (:categorie_id, :reference, :nom, :slug, :description, :composition, :origine, :conditionnement,
            0, :prix, NULL, :poids, :poids_kg, :unite, 1, :usages, :precautions, NULL, :conservation,
            :reglementaire, \'physique\', \'publie\', :a_la_une)'
    );
    foreach ($contenus['produits'] as $i => $produit) {
        $sequence = $i + 1;
        $reference = 'DEMO-PV-' . str_pad((string) $sequence, 3, '0', STR_PAD_LEFT);
        if (demoRechercherId($connexion, 'produits', 'reference', $reference) !== null) {
            continue;
        }
        $slug = 'demo-' . str_pad((string) $sequence, 2, '0', STR_PAD_LEFT) . '-' . demoSlug($produit[0]);
        $description = $produit[2] . "\n\nProduit fictif de démonstration. Les caractéristiques, l’origine et le tarif sont illustratifs et doivent être vérifiés avant toute commercialisation.";
        $image = $images . '/' . demoNomFichier($contenus, 'produits', $sequence);
        $requeteProduit->execute([
            'categorie_id' => $idCategories[$produit[1]], 'reference' => $reference,
            'nom' => $produit[0], 'slug' => $slug, 'description' => $description,
            'composition' => $produit[3], 'origine' => $produit[4], 'conditionnement' => $produit[5],
            'prix' => $produit[6], 'poids' => $produit[7], 'poids_kg' => $produit[7], 'unite' => 'unite',
            'usages' => 'Présentation de démonstration uniquement. Respecter les indications du fabricant après validation.',
            'precautions' => $produit[8], 'conservation' => 'Conserver selon les consignes validées pour le produit réel; informations de démonstration.',
            'reglementaire' => 'Produit fictif. Mentions réglementaires à renseigner et valider avant publication commerciale.',
            'a_la_une' => $sequence <= 6 ? 1 : 0,
        ]);
        $produitId = (int) $connexion->lastInsertId();
        $imageInsert = $connexion->prepare('INSERT INTO produit_images (produit_id, chemin_image, texte_alternatif, est_principale, ordre) VALUES (:produit, :image, :alt, 1, 0)');
        $imageInsert->execute(['produit' => $produitId, 'image' => $image, 'alt' => 'Illustration de conditionnement fictif pour ' . $produit[0]]);
        $lot = $connexion->prepare('INSERT INTO lots_produits (produit_id, numero_lot, quantite_initiale, quantite_restante, cout_unitaire, date_entree, statut) VALUES (:produit, :lot, 8, 8, 0, CURRENT_DATE, \'disponible\')');
        $lot->execute(['produit' => $produitId, 'lot' => $reference . '-STOCK']);
        $stats['produits']++;
    }

    $collectionNom = 'Démonstration · Bibliothèque botanique';
    $collectionId = demoRechercherId($connexion, 'collections_livres', 'nom', $collectionNom);
    if ($collectionId === null) {
        $insertion = $connexion->prepare('INSERT INTO collections_livres (nom, description, image, statut) VALUES (:nom, :description, :image, 1)');
        $insertion->execute(['nom' => $collectionNom, 'description' => 'Collection d’ouvrages entièrement fictifs conçue pour la démonstration du catalogue.', 'image' => $images . '/' . demoNomFichier($contenus, 'livres', 1)]);
        $collectionId = (int) $connexion->lastInsertId();
    }
    $livreInsert = $connexion->prepare('INSERT INTO livres (titre, slug, auteur, description, couverture, type_livre, prix, fichier_numerique, extrait_gratuit, nombre_pages, statut) VALUES (:titre, :slug, :auteur, :description, :couverture, \'numerique\', :prix, :fichier, :extrait, :pages, \'publie\')');
    $lienCollection = $connexion->prepare('INSERT IGNORE INTO collection_livres (collection_id, livre_id, ordre) VALUES (:collection, :livre, :ordre)');
    foreach ($contenus['livres'] as $i => $livre) {
        $sequence = $i + 1;
        $slug = 'demo-livre-' . str_pad((string) $sequence, 2, '0', STR_PAD_LEFT) . '-' . demoSlug($livre[0]);
        $livreId = demoRechercherId($connexion, 'livres', 'slug', $slug);
        if ($livreId === null) {
            $description = $livre[3] . "\n\nThème : " . $livre[2] . ".\nPublic : " . $livre[4]
                . "\n\nSommaire\n" . implode("\n", array_map(static fn(array $chapitre): string => '• ' . $chapitre[0], $livre[7]))
                . "\n\nOuvrage fictif de démonstration. Auteur, pagination et prix sont des exemples; le document complet est un support pédagogique court, sans prétention médicale.";
            $nomPdf = demoGenererPdf($livre, $slug, 'complet', $racine);
            $nomExtrait = demoGenererPdf($livre, $slug, 'extrait', $racine, true);
            $livreInsert->execute([
                'titre' => $livre[0], 'slug' => $slug, 'auteur' => $livre[1], 'description' => $description,
                'couverture' => $images . '/' . demoNomFichier($contenus, 'livres', $sequence),
                'prix' => $livre[6], 'fichier' => $nomPdf, 'extrait' => $nomExtrait, 'pages' => $livre[5],
            ]);
            $livreId = (int) $connexion->lastInsertId();
            $stats['livres']++;
        }
        $lienCollection->execute(['collection' => $collectionId, 'livre' => $livreId, 'ordre' => $sequence]);
    }

    $categorieMagazine = demoCategorieEditoriale($connexion, 'Démonstration · Magazine', 'demo-magazine', 'Articles éditoriaux fictifs pour illustrer le magazine.');
    $categorieConseils = demoCategorieEditoriale($connexion, 'Démonstration · Conseils pratiques', 'demo-conseils', 'Conseils non médicaux de démonstration soumis à une relecture avant publication définitive.');
    $categorieSanteId = demoRechercherId($connexion, 'categories_sante', 'slug', 'demo-conseils-pratiques');
    if ($categorieSanteId === null) {
        $categorieInsert = $connexion->prepare('INSERT INTO categories_sante (nom, slug, description, statut, ordre_affichage) VALUES (\'Démonstration · Pratiques et rangement\', \'demo-conseils-pratiques\', \'Fiches générales de rangement, jardinage et documentation, à relire avant publication définitive.\', 1, 900)');
        $categorieInsert->execute();
        $categorieSanteId = (int) $connexion->lastInsertId();
    }
    $articleInsert = $connexion->prepare('INSERT INTO articles (auteur_id, titre, slug, resume, contenu, image, statut, date_publication) VALUES (NULL, :titre, :slug, :resume, :contenu, :image, \'publie\', :date)');
    $lienCategorie = $connexion->prepare('INSERT IGNORE INTO article_categories (article_id, categorie_id) VALUES (:article, :categorie)');
    foreach ($contenus['articles'] as $i => $article) {
        $sequence = $i + 1;
        $slug = 'demo-magazine-' . str_pad((string) $sequence, 2, '0', STR_PAD_LEFT) . '-' . demoSlug($article[0]);
        $articleId = demoRechercherId($connexion, 'articles', 'slug', $slug);
        if ($articleId !== null) {
            continue;
        }
        $articleInsert->execute([
            'titre' => $article[0], 'slug' => $slug, 'resume' => $article[2],
            'contenu' => demoContenuArticle($article[3]) . "\n\nArticle fictif de démonstration. Les informations de botanique et de service doivent être relues avant une publication définitive.",
            'image' => $images . '/' . demoNomFichier($contenus, 'articles', $sequence), 'date' => $article[4] . ' 09:00:00',
        ]);
        $articleId = (int) $connexion->lastInsertId();
        $lienCategorie->execute(['article' => $articleId, 'categorie' => $categorieMagazine]);
        $stats['articles']++;
    }

    $santeInsert = $connexion->prepare('INSERT INTO articles (auteur_id, titre, slug, resume, contenu, image, statut, date_publication) VALUES (NULL, :titre, :slug, :resume, :contenu, :image, \'publie\', CURRENT_DATE)');
    $santeLien = $connexion->prepare('INSERT INTO article_sante_categories (article_id, categorie_id) VALUES (:article, :categorie)');
    $santeRevision = $connexion->prepare('INSERT INTO articles_sante (article_id, statut_revision) VALUES (:article, \'a_valider\')');
    foreach ($contenus['conseils'] as $i => $conseil) {
        $sequence = $i + 1;
        $slug = 'demo-conseil-' . str_pad((string) $sequence, 2, '0', STR_PAD_LEFT) . '-' . demoSlug($conseil[0]);
        if (demoRechercherId($connexion, 'articles', 'slug', $slug) !== null) {
            continue;
        }
        $sections = [['Introduction', $conseil[2]], ['Étapes pratiques', implode("\n", array_map(static fn(string $etape, int $n): string => ($n + 1) . '. ' . $etape, $conseil[3], array_keys($conseil[3])))], ['Précautions', $conseil[4]]];
        $santeInsert->execute([
            'titre' => $conseil[0], 'slug' => $slug, 'resume' => $conseil[2],
            'contenu' => demoContenuArticle($sections) . "\n\nContenu fictif de démonstration, conservé au statut de relecture.",
            'image' => $images . '/' . demoNomFichier($contenus, 'conseils', $sequence),
        ]);
        $articleId = (int) $connexion->lastInsertId();
        $santeRevision->execute(['article' => $articleId]);
        $santeLien->execute(['article' => $articleId, 'categorie' => $categorieSanteId]);
        $lienCategorie->execute(['article' => $articleId, 'categorie' => $categorieConseils]);
        $stats['conseils']++;
    }

    $formationInsert = $connexion->prepare('INSERT INTO formations (titre, slug, reference_unique, description, objectifs, programme, image, type_formation, niveau, duree_heures, prix, statut, formateur_id) VALUES (:titre, :slug, :reference, :description, :objectifs, :programme, :image, \'en_ligne\', :niveau, :duree, :prix, \'publie\', NULL)');
    $moduleInsert = $connexion->prepare('INSERT INTO formation_modules (formation_id, titre, description, ordre) VALUES (:formation, :titre, :description, :ordre)');
    $leconInsert = $connexion->prepare('INSERT INTO lecons (module_id, titre, description, type_contenu, contenu, duree_minutes, ordre, est_gratuite) VALUES (:module, :titre, :description, \'texte\', :contenu, 20, :ordre, 1)');
    foreach ($contenus['formations'] as $i => $formation) {
        $sequence = $i + 1;
        $slug = 'demo-formation-' . str_pad((string) $sequence, 2, '0', STR_PAD_LEFT) . '-' . demoSlug($formation[0]);
        $formationId = demoRechercherId($connexion, 'formations', 'slug', $slug);
        if ($formationId === null) {
            $formationInsert->execute([
                'titre' => $formation[0], 'slug' => $slug, 'reference' => 'DEMO-FORM-' . str_pad((string) $sequence, 2, '0', STR_PAD_LEFT),
                'description' => $formation[1] . "\n\nFormation fictive de démonstration. Il n’existe aucune session programmée ni aucun formateur réel associé à cette fiche.",
                'objectifs' => $formation[2], 'programme' => $formation[3],
                'image' => $images . '/' . demoNomFichier($contenus, 'formations', $sequence),
                'niveau' => $formation[4], 'duree' => $formation[5], 'prix' => $formation[6],
            ]);
            $formationId = (int) $connexion->lastInsertId();
            $stats['formations']++;
        }
        foreach ($formation[7] as $moduleIndex => $titreModule) {
            $moduleControle = $connexion->prepare('SELECT id FROM formation_modules WHERE formation_id = :formation AND ordre = :ordre LIMIT 1');
            $moduleControle->execute(['formation' => $formationId, 'ordre' => $moduleIndex + 1]);
            $moduleId = $moduleControle->fetchColumn();
            if ($moduleId === false) {
                $moduleInsert->execute(['formation' => $formationId, 'titre' => $titreModule, 'description' => 'Module d’illustration de démonstration : ' . $titreModule . '.', 'ordre' => $moduleIndex + 1]);
                $moduleId = $connexion->lastInsertId();
            }
            $leconControle = $connexion->prepare('SELECT id FROM lecons WHERE module_id = :module AND ordre = 1 LIMIT 1');
            $leconControle->execute(['module' => $moduleId]);
            if ($leconControle->fetchColumn() === false) {
                $contenuLecon = 'Cette leçon de démonstration présente le thème « ' . $titreModule . ' ». Elle propose un repère de vocabulaire, une question d’observation et un point à faire confirmer par le formateur réel avant une session.';
                $leconInsert->execute(['module' => $moduleId, 'titre' => 'Repères — ' . $titreModule, 'description' => 'Leçon textuelle fictive.', 'contenu' => $contenuLecon, 'ordre' => 1]);
            }
        }
    }

    $temoignageInsert = $connexion->prepare('INSERT INTO temoignages (nom_affiche, contenu, note, statut) VALUES (:nom, :contenu, NULL, \'publie\')');
    foreach ($contenus['temoignages'] as $i => $texte) {
        $nom = 'Démonstration · Profil fictif ' . str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT);
        $controle = $connexion->prepare('SELECT id FROM temoignages WHERE nom_affiche = :nom LIMIT 1');
        $controle->execute(['nom' => $nom]);
        if ($controle->fetchColumn() === false) {
            $temoignageInsert->execute(['nom' => $nom, 'contenu' => $texte]);
            $stats['témoignages']++;
        }
    }

    $faqSlug = 'demo-aide';
    $faqCategorieId = demoRechercherId($connexion, 'categories_faq', 'slug', $faqSlug);
    if ($faqCategorieId === null) {
        $faqCategorie = $connexion->prepare('INSERT INTO categories_faq (nom, slug, ordre, statut) VALUES (\'Aide — démonstration\', :slug, 900, 1)');
        $faqCategorie->execute(['slug' => $faqSlug]);
        $faqCategorieId = (int) $connexion->lastInsertId();
    }
    $faqInsert = $connexion->prepare('INSERT INTO faq (categorie_id, question, reponse, statut, ordre, modifie_par) VALUES (:categorie, :question, :reponse, \'publie\', :ordre, NULL)');
    foreach ($contenus['faq'] as $i => [$question, $reponse]) {
        $ordre = 900 + $i + 1;
        $controle = $connexion->prepare('SELECT id FROM faq WHERE categorie_id = :categorie AND ordre = :ordre LIMIT 1');
        $controle->execute(['categorie' => $faqCategorieId, 'ordre' => $ordre]);
        if ($controle->fetchColumn() === false) {
            $faqInsert->execute(['categorie' => $faqCategorieId, 'question' => $question, 'reponse' => $reponse, 'ordre' => $ordre]);
            $stats['FAQ']++;
        }
    }

    $elementInsert = $connexion->prepare('INSERT INTO pharmacie_elements (type, titre, sous_titre, contenu, image, ordre_affichage, statut, auteur_id) VALUES (:type, :titre, :sous_titre, :contenu, :image, :ordre, \'publie\', NULL)');
    foreach ($contenus['presentation'] as $i => [$type, $titre, $sousTitre, $texte, $image]) {
        $controle = $connexion->prepare('SELECT id FROM pharmacie_elements WHERE titre = :titre LIMIT 1');
        $controle->execute(['titre' => $titre]);
        if ($controle->fetchColumn() === false) {
            $elementInsert->execute(['type' => $type, 'titre' => $titre, 'sous_titre' => $sousTitre, 'contenu' => $texte, 'image' => $image, 'ordre' => 900 + $i]);
            $stats['présentation']++;
        }
    }

    $banniereInsert = $connexion->prepare('INSERT INTO bannieres (titre, sous_titre, image, texte_bouton, lien_bouton, position, ordre, statut) VALUES (:titre, :sous_titre, :image, :bouton, :lien, :position, :ordre, 1)');
    foreach ($contenus['bannieres'] as $i => [$titre, $sousTitre, $image, $bouton, $lien, $position]) {
        $controle = $connexion->prepare('SELECT id FROM bannieres WHERE titre = :titre LIMIT 1');
        $controle->execute(['titre' => $titre]);
        if ($controle->fetchColumn() === false) {
            $banniereInsert->execute(['titre' => $titre, 'sous_titre' => $sousTitre, 'image' => $image, 'bouton' => $bouton, 'lien' => $lien, 'position' => $position, 'ordre' => 900 + $i]);
            $stats['bannières']++;
        }
    }

    return $stats;
}

function demoTableExiste(PDO $connexion, string $table): bool
{
    $requete = $connexion->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table');
    $requete->execute(['table' => $table]);

    return (int) $requete->fetchColumn() === 1;
}

function demoSupprimerSiSansLien(PDO $connexion, string $table, int $id, array $liens): bool
{
    foreach ($liens as [$tableLien, $colonneLien]) {
        if (!demoTableExiste($connexion, $tableLien)) {
            continue;
        }
        $requete = $connexion->prepare('SELECT COUNT(*) FROM `' . $tableLien . '` WHERE `' . $colonneLien . '` = :id');
        $requete->execute(['id' => $id]);
        if ((int) $requete->fetchColumn() > 0) {
            $archive = $connexion->prepare('UPDATE `' . $table . '` SET statut = \'archive\' WHERE id = :id');
            $archive->execute(['id' => $id]);
            return false;
        }
    }
    $suppression = $connexion->prepare('DELETE FROM `' . $table . '` WHERE id = :id');
    $suppression->execute(['id' => $id]);

    return true;
}

function demoSuppression(PDO $connexion, array $contenus, string $racine): array
{
    $stats = ['supprimés' => 0, 'archivés pour préserver des liens' => 0, 'fichiers retirés' => 0];
    foreach ($contenus['produits'] as $i => $produit) {
        $reference = 'DEMO-PV-' . str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT);
        $id = demoRechercherId($connexion, 'produits', 'reference', $reference);
        if ($id === null) { continue; }
        $lot = $connexion->prepare('SELECT id FROM lots_produits WHERE produit_id = :id AND numero_lot = :lot');
        $lot->execute(['id' => $id, 'lot' => $reference . '-STOCK']);
        foreach ($lot->fetchAll(PDO::FETCH_COLUMN) as $lotId) {
            if (demoTableExiste($connexion, 'inventaire_lignes')) {
                $verifier = $connexion->prepare('SELECT COUNT(*) FROM inventaire_lignes WHERE lot_id = :id');
                $verifier->execute(['id' => $lotId]);
                if ((int) $verifier->fetchColumn() > 0) { continue 2; }
            }
            $connexion->prepare('DELETE FROM lots_produits WHERE id = :id')->execute(['id' => $lotId]);
        }
        $liens = [['panier_articles', 'produit_id'], ['commande_articles', 'produit_id'], ['mouvements_stock', 'produit_id'], ['reservations_stock', 'produit_id'], ['avis_produits', 'produit_id'], ['favoris_utilisateurs', 'cible_id'], ['plante_produits', 'produit_id']];
        if (demoSupprimerSiSansLien($connexion, 'produits', $id, $liens)) { $stats['supprimés']++; } else { $stats['archivés pour préserver des liens']++; }
    }

    foreach ($contenus['livres'] as $i => $livre) {
        $slug = 'demo-livre-' . str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT) . '-' . demoSlug($livre[0]);
        $id = demoRechercherId($connexion, 'livres', 'slug', $slug);
        if ($id !== null) {
            $liens = [['droits_acces_livres', 'livre_id'], ['panier_livres_articles', 'livre_id']];
            if (demoTableExiste($connexion, 'commande_articles')) {
                $referenceCommande = $connexion->prepare('SELECT COUNT(*) FROM commande_articles WHERE reference_produit LIKE :slug');
                $referenceCommande->execute(['slug' => '%' . $slug . '%']);
                if ((int) $referenceCommande->fetchColumn() > 0) { $liens[] = ['livres', 'id']; }
            }
            if (demoSupprimerSiSansLien($connexion, 'livres', $id, $liens)) { $stats['supprimés']++; } else { $stats['archivés pour préserver des liens']++; }
        }
    }

    foreach ($contenus['formations'] as $i => $formation) {
        $slug = 'demo-formation-' . str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT) . '-' . demoSlug($formation[0]);
        $id = demoRechercherId($connexion, 'formations', 'slug', $slug);
        if ($id !== null) {
            if (demoSupprimerSiSansLien($connexion, 'formations', $id, [['inscriptions_formations', 'formation_id'], ['sessions_formation', 'formation_id']])) { $stats['supprimés']++; } else { $stats['archivés pour préserver des liens']++; }
        }
    }

    foreach ($contenus['articles'] as $i => $article) {
        $slug = 'demo-magazine-' . str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT) . '-' . demoSlug($article[0]);
        $id = demoRechercherId($connexion, 'articles', 'slug', $slug);
        if ($id !== null) { $connexion->prepare('DELETE FROM articles WHERE id = :id')->execute(['id' => $id]); $stats['supprimés']++; }
    }
    foreach ($contenus['conseils'] as $i => $conseil) {
        $slug = 'demo-conseil-' . str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT) . '-' . demoSlug($conseil[0]);
        $id = demoRechercherId($connexion, 'articles', 'slug', $slug);
        if ($id !== null) { $connexion->prepare('DELETE FROM articles WHERE id = :id')->execute(['id' => $id]); $stats['supprimés']++; }
    }

    foreach ($contenus['temoignages'] as $i => $_) {
        $nom = 'Démonstration · Profil fictif ' . str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT);
        $connexion->prepare('DELETE FROM temoignages WHERE nom_affiche = :nom')->execute(['nom' => $nom]);
    }
    $categorieFaq = demoRechercherId($connexion, 'categories_faq', 'slug', 'demo-aide');
    if ($categorieFaq !== null) {
        $connexion->prepare('DELETE FROM faq WHERE categorie_id = :id')->execute(['id' => $categorieFaq]);
        $connexion->prepare('DELETE FROM categories_faq WHERE id = :id')->execute(['id' => $categorieFaq]);
    }
    foreach ($contenus['presentation'] as $element) {
        $connexion->prepare('DELETE FROM pharmacie_elements WHERE titre = :titre AND titre LIKE \'Démonstration ·%\'')->execute(['titre' => $element[1]]);
    }
    foreach ($contenus['bannieres'] as $banniere) {
        $connexion->prepare('DELETE FROM bannieres WHERE titre = :titre')->execute(['titre' => $banniere[0]]);
    }
    foreach ([['categories_articles', 'demo-magazine'], ['categories_articles', 'demo-conseils'], ['categories_sante', 'demo-conseils-pratiques']] as [$table, $slug]) {
        $id = demoRechercherId($connexion, $table, 'slug', $slug);
        if ($id !== null) {
            try { $connexion->prepare('DELETE FROM `' . $table . '` WHERE id = :id')->execute(['id' => $id]); } catch (Throwable) { }
        }
    }
    foreach (array_keys($contenus['categories']) as $cle) {
        $id = demoRechercherId($connexion, 'categories', 'slug', 'demo-cat-' . $cle);
        if ($id !== null) {
            try { $connexion->prepare('DELETE FROM categories WHERE id = :id')->execute(['id' => $id]); } catch (Throwable) { }
        }
    }
    $collection = demoRechercherId($connexion, 'collections_livres', 'nom', 'Démonstration · Bibliothèque botanique');
    if ($collection !== null) {
        try { $connexion->prepare('DELETE FROM collections_livres WHERE id = :id')->execute(['id' => $collection]); } catch (Throwable) { }
    }

    $fichiers = [];
    foreach (['produits', 'livres', 'articles', 'conseils', 'formations'] as $groupe) {
        foreach ($contenus[$groupe] as $i => $_) {
            $fichiers[] = $racine . '/public/assets/images/demo/' . demoNomFichier($contenus, $groupe, $i + 1);
        }
    }
    foreach ($contenus['livres'] as $i => $livre) {
        $slug = 'demo-livre-' . str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT) . '-' . demoSlug($livre[0]);
        $fichiers[] = $racine . '/storage/livres/' . demoNomPdf($slug, 'complet');
        $fichiers[] = $racine . '/storage/livres/' . demoNomPdf($slug, 'extrait');
    }
    foreach ($fichiers as $fichier) {
        if (!is_file($fichier)) { continue; }
        $cheminReel = realpath($fichier);
        $racineReelle = realpath($racine);
        if ($cheminReel === false || $racineReelle === false || !str_starts_with($cheminReel, $racineReelle . DIRECTORY_SEPARATOR)) { continue; }
        if (str_ends_with(strtolower($fichier), '.svg')) {
            $entete = file_get_contents($fichier, false, null, 0, 120);
            if (!is_string($entete) || !str_contains($entete, 'DEMO-ASSET')) { continue; }
        }
        if (unlink($fichier)) { $stats['fichiers retirés']++; }
    }

    return $stats;
}

function demoCompter(PDO $connexion, string $sql): int
{
    return (int) $connexion->query($sql)->fetchColumn();
}

if ($action === '--help') {
    echo "Usage :\n"
        . "  php scripts/alimenter-contenus-demo.php --preview\n"
        . "  php scripts/alimenter-contenus-demo.php --assets-only\n"
        . "  php scripts/alimenter-contenus-demo.php --apply --confirm=DEMO-LOCAL\n"
        . "  php scripts/alimenter-contenus-demo.php --remove --confirm=REMOVE-DEMO-LOCAL\n";
    exit(0);
}

$attendus = [
    'produits' => count($contenus['produits']), 'livres' => count($contenus['livres']),
    'articles' => count($contenus['articles']), 'conseils' => count($contenus['conseils']),
    'formations' => count($contenus['formations']), 'témoignages' => count($contenus['temoignages']),
    'FAQ' => count($contenus['faq']), 'présentation' => count($contenus['presentation']),
    'bannières' => count($contenus['bannieres']),
];

try {
    if ($action === '--assets-only') {
        $total = demoGenererVisuels($contenus, $racine);
        echo 'Visuels locaux générés : ' . $total . PHP_EOL;
        exit(0);
    }
    if ($action === '--preview') {
        echo "Import de démonstration (aperçu sans écriture SQL)\n";
        foreach ($attendus as $nature => $total) { echo '- ' . $nature . ' : ' . $total . PHP_EOL; }
        echo "La base n’est pas modifiée. L’import nécessite un APP_ENV local/test/demo et --confirm=DEMO-LOCAL.\n";
        exit(0);
    }

    demoApplicationEstSure();
    $confirmationAttendue = $action === '--apply' ? '--confirm=DEMO-LOCAL' : '--confirm=REMOVE-DEMO-LOCAL';
    if (!in_array($confirmationAttendue, $arguments, true)) {
        throw new RuntimeException('Confirmation explicite manquante : ajoutez ' . $confirmationAttendue . '.');
    }

    $connexion = demoConnexion();
    demoVerifierSchema($connexion);
    if (!$connexion->beginTransaction()) {
        throw new RuntimeException('Impossible de démarrer une transaction SQL.');
    }
    try {
        if ($action === '--apply') {
            $visuels = demoGenererVisuels($contenus, $racine);
            $stats = demoInsertion($connexion, $contenus, $racine);
            $connexion->commit();
            echo 'Import terminé. Visuels générés ou actualisés : ' . $visuels . PHP_EOL;
        } else {
            $stats = demoSuppression($connexion, $contenus, $racine);
            $connexion->commit();
        }
        foreach ($stats as $nature => $total) { echo '- ' . $nature . ' : ' . $total . PHP_EOL; }
        if ($action === '--apply') {
            echo "Les contenus existants n’ont pas été modifiés. Relancer la commande ignore les références déjà présentes.\n";
            echo "Aucune zone ni règle de livraison n’a été créée; le paiement Wave/réel n’a pas été activé.\n";
        } else {
            echo "Seuls les identifiants propres à cet import ont été ciblés. Les lignes liées à une commande, un droit ou un mouvement de stock ont été archivées.\n";
        }
    } catch (Throwable $exception) {
        if ($connexion->inTransaction()) { $connexion->rollBack(); }
        throw $exception;
    }
} catch (Throwable $exception) {
    fwrite(STDERR, 'Échec (' . basename($exception->getFile()) . ':' . $exception->getLine() . ') : ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}
