<?php

use App\Helpers\Html;

require dirname(__DIR__, 2) . '/partials/header-public.php';
?>
<main class="section-pad" id="contenu">
    <div class="container">
        <p class="eyebrow"><span class="eyebrow-line"></span> Espace formateur</p>
        <h1>Mes formations attribuées</h1>
        <?php if (!$formationsAssignees): ?>
            <p class="programme-empty-inline">Aucune formation ne vous est attribuée.</p>
        <?php else: ?>
            <?php foreach ($formationsAssignees as $formation): ?>
                <section class="admin-card">
                    <h2><?= Html::echapper($formation['titre']) ?></h2>
                    <p><?= (int) $formation['apprenants'] ?> apprenant(s) confirmé(s)</p>
                </section>
            <?php endforeach; ?>
        <?php endif; ?>

        <h2>Prochaines sessions</h2>
        <?php if (!$sessionsAssignees): ?>
            <p class="programme-empty-inline">Aucune session à venir.</p>
        <?php else: ?>
            <?php foreach ($sessionsAssignees as $session): ?>
                <p><strong><?= Html::echapper($session['formation_titre']) ?></strong> — <?= Html::echapper($session['nom']) ?> — <?= Html::echapper($session['date_debut']) ?></p>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</main>
<?php require dirname(__DIR__, 2) . '/partials/footer-public.php'; ?>
