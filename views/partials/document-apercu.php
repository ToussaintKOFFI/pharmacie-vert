<?php

use App\Helpers\Html;

?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title><?= Html::echapper($documentTitre) ?> · La Pharmacie Verte</title>
    <link rel="stylesheet" href="<?= Html::echapper(Html::url('/assets/css/document-apercu.css')) ?>">
</head>
<body class="document-preview-page">
    <header class="document-preview-toolbar">
        <a class="document-preview-back" href="<?= Html::echapper(Html::url($documentRetourUrl)) ?>">
            <span aria-hidden="true">←</span> <?= Html::echapper($documentRetourLibelle) ?>
        </a>
        <div class="document-preview-heading">
            <span>La Pharmacie Verte</span>
            <h1><?= Html::echapper($documentTitre) ?></h1>
        </div>
        <div class="document-preview-actions">
            <button type="button" data-document-print>Imprimer</button>
            <a href="<?= Html::echapper(Html::url($documentTelechargementUrl)) ?>">Télécharger le PDF</a>
        </div>
    </header>
    <main class="document-preview-frame-wrap">
        <iframe id="document-preview-frame" src="<?= Html::echapper(Html::url($documentPdfUrl)) ?>"
                title="Aperçu PDF : <?= Html::echapper($documentTitre) ?>" loading="eager"></iframe>
    </main>
    <script src="<?= Html::echapper(Html::url('/assets/js/document-apercu.js')) ?>" defer></script>
</body>
</html>
