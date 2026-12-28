<?php

use App\Helpers\Html;
?>
<section class="admin-page">
    <div class="admin-page-heading">
        <p class="eyebrow">Securite</p>
        <h1><?= !empty($configuration) ? 'Configurer la double authentification' : 'Double authentification' ?></h1>
    </div>
    <section class="admin-card">
        <?php if (!empty($configuration)): ?>
            <?php if (!empty($enrolementInitialMfa)): ?>
                <p>L’activation de la double authentification est obligatoire pour votre compte administrateur.</p>
            <?php endif; ?>
            <?php if (!empty($qrCode)): ?>
                <p>Scannez ce code QR avec votre application d’authentification, ou saisissez le secret manuellement :</p>
                <img class="admin-mfa-qr" src="<?= Html::echapper($qrCode) ?>" alt="Code QR pour configurer l’application d’authentification">
                <p><strong><?= Html::echapper($secret) ?></strong></p>
            <?php else: ?>
                <p>Saisissez le code à six chiffres pour confirmer la configuration.</p>
            <?php endif; ?>
        <?php else: ?>
            <p>Saisissez le code à six chiffres de votre application.</p>
        <?php endif; ?>
        <?php $actionMfa = $actionMfa ?? (!empty($configuration) && empty($enrolementInitialMfa) ? '/admin/mfa/confirmer' : '/admin/mfa'); ?>
        <?php if (!empty($configuration) && !empty($qrCode) && empty($modeMfaChallenge)): ?>
            <a class="button button-primary" href="<?= Html::echapper(Html::url('/admin/mfa/confirmer')) ?>">Continuer</a>
        <?php else: ?>
            <form method="post" action="<?= Html::echapper(Html::url($actionMfa)) ?>">
                <input type="hidden" name="_jeton_csrf" value="<?= Html::echapper($jetonCsrf) ?>">
                <label>Code
                    <input name="code" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required>
                </label>
                <button class="button button-primary" type="submit">Valider</button>
            </form>
        <?php endif; ?>
    </section>
</section>
