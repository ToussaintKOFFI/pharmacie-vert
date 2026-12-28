<?php

use App\Helpers\Html;

require dirname(__DIR__, 2) . '/partials/header-public.php';
?>
<main class="section-pad" id="contenu">
    <div class="container">
        <a class="programme-back" href="<?= Html::echapper(Html::url('/client')) ?>">Mon espace</a>
        <p class="eyebrow">Espace apprenant</p>
        <h1><?= Html::echapper($formation['titre']) ?></h1>
        <p>Progression : <strong><?= (int) $progression['pourcentage'] ?> %</strong></p>
        <?php if ($progression['pourcentage'] === 100): ?>
            <p><a class="button button-dark" href="<?= Html::echapper(Html::url('/client/formation/' . $formation['slug'] . '/attestation')) ?>">Telecharger l'attestation</a></p>
        <?php endif; ?>
        <?php foreach ($evaluationsCours as $evaluationCours): ?>
            <p><strong><?= Html::echapper($evaluationCours['titre']) ?></strong>
                <a href="<?= Html::echapper(Html::url('/client/formation/' . $formation['slug'] . '/evaluation/' . (int) $evaluationCours['id'])) ?>">Passer</a>
            </p>
        <?php endforeach; ?>
        <?php foreach ($modulesCours as $module): ?>
            <section class="admin-card">
                <h2><?= Html::echapper($module['titre']) ?></h2>
                <?php foreach ($module['lecons'] as $lecon): ?>
                    <article>
                        <h3><?= Html::echapper($lecon['titre']) ?></h3>
                        <?php if (!empty($lecon['description'])): ?>
                            <p><?= nl2br(Html::echapper((string) $lecon['description'])) ?></p>
                        <?php endif; ?>
                        <?php if (!empty($lecon['contenu'])): ?>
                            <div><?= nl2br(Html::echapper((string) $lecon['contenu'])) ?></div>
                        <?php endif; ?>
                        <?php if ($lecon['statut_progression'] !== 'terminee'): ?>
                            <form method="post" action="<?= Html::echapper(Html::url('/client/formation/' . $formation['slug'] . '/lecon/' . (int) $lecon['id'] . '/terminer')) ?>">
                                <input type="hidden" name="_jeton_csrf" value="<?= Html::echapper($jetonCsrf) ?>">
                                <button type="submit" class="button button-dark">Terminer la lecon</button>
                            </form>
                        <?php else: ?>
                            <p><strong>Terminee</strong></p>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </section>
        <?php endforeach; ?>
    </div>
</main>
<?php require dirname(__DIR__, 2) . '/partials/footer-public.php'; ?>
