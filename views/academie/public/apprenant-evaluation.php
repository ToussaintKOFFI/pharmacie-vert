<?php

use App\Helpers\Html;

require dirname(__DIR__, 2) . '/partials/header-public.php';
?>
<main class="section-pad" id="contenu">
    <div class="container" style="max-width:800px">
        <a class="programme-back" href="<?= Html::echapper(Html::url('/client/formation/' . $formation['slug'])) ?>">Retour</a>
        <h1><?= Html::echapper($evaluation['titre']) ?></h1>
        <p>Note minimale : <?= Html::echapper((string) $evaluation['note_minimale']) ?> / <?= Html::echapper((string) $evaluation['note_maximale']) ?></p>
        <form method="post" action="<?= Html::echapper(Html::url('/client/formation/' . $formation['slug'] . '/evaluation/' . (int) $evaluation['id'] . '/soumettre')) ?>">
            <input type="hidden" name="_jeton_csrf" value="<?= Html::echapper($jetonCsrf) ?>">
            <?php foreach ($questionsEvaluation as $question): ?>
                <fieldset class="admin-card">
                    <legend><?= Html::echapper($question['question']) ?></legend>
                    <?php if ($question['type_question'] === 'texte'): ?>
                        <textarea name="question_<?= (int) $question['id'] ?>" rows="5" maxlength="10000"></textarea>
                    <?php elseif ($question['type_question'] === 'choix_multiple'): ?>
                        <?php foreach ($question['possibles'] as $possible): ?>
                            <label><input type="checkbox" name="question_<?= (int) $question['id'] ?>[]" value="<?= (int) $possible['id'] ?>"> <?= Html::echapper($possible['libelle']) ?></label>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <?php foreach ($question['possibles'] as $possible): ?>
                            <label><input type="radio" name="question_<?= (int) $question['id'] ?>" value="<?= (int) $possible['id'] ?>"> <?= Html::echapper($possible['libelle']) ?></label>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </fieldset>
            <?php endforeach; ?>
            <button type="submit" class="button button-dark">Soumettre</button>
        </form>
    </div>
</main>
<?php require dirname(__DIR__, 2) . '/partials/footer-public.php'; ?>
