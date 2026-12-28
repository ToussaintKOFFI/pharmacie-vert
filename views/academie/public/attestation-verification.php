<?php

use App\Helpers\Html;

require dirname(__DIR__, 2) . '/partials/header-public.php';
?>
<main class="section-pad" id="contenu">
    <div class="container" style="max-width:760px">
        <p class="eyebrow"><span class="eyebrow-line"></span> Vérification publique</p>
        <?php if (!$attestation): ?>
            <h1>Attestation non valide</h1>
            <p>Aucune attestation active ne correspond à cet identifiant.</p>
        <?php else: ?>
            <h1>Attestation <?= $attestation['statut'] === 'valide' ? 'valide' : 'révoquée' ?></h1>
            <dl>
                <dt>Numéro</dt><dd><?= Html::echapper($attestation['numero_attestation']) ?></dd>
                <dt>Bénéficiaire</dt><dd><?= Html::echapper(trim($attestation['prenom'] . ' ' . $attestation['nom'])) ?></dd>
                <dt>Formation</dt><dd><?= Html::echapper($attestation['formation_titre']) ?></dd>
                <dt>Date de délivrance</dt><dd><?= Html::echapper($attestation['date_delivrance']) ?></dd>
                <dt>Statut</dt><dd><?= Html::echapper($attestation['statut']) ?></dd>
            </dl>
        <?php endif; ?>
    </div>
</main>
<?php require dirname(__DIR__, 2) . '/partials/footer-public.php'; ?>
