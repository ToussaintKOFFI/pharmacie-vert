<?php use App\Helpers\Html; ?>
<section class="admin-module-page email-direct-page">
    <div class="admin-page-heading">
        <div>
            <h1>Envoi direct</h1>
            <p>Choisissez les destinataires et rédigez votre message.</p>
        </div>
    </div>
    <nav class="admin-module-links" aria-label="Pages de gestion des e-mails">
        <a href="<?= Html::echapper(Html::url('/admin/emails')) ?>">Tableau de bord</a>
        <a href="<?= Html::echapper(Html::url('/admin/emails/envoi-direct')) ?>" aria-current="page">Envoi direct</a>
        <a href="<?= Html::echapper(Html::url('/admin/emails/campagnes')) ?>">Campagnes</a>
        <a href="<?= Html::echapper(Html::url('/admin/emails/historique')) ?>">Historique</a>
        <a href="<?= Html::echapper(Html::url('/admin/emails/modeles')) ?>">Modèles</a>
    </nav>

    <?php if (!$smtp['configuree']): ?>
        <div class="admin-notice email-direct-notice" role="status">
            <strong>Envoi désactivé :</strong> <?= Html::echapper($smtp['erreur']) ?>
            <a href="<?= Html::echapper(Html::url('/admin/emails/configuration')) ?>">Configurer le serveur SMTP</a>
        </div>
    <?php else: ?>
        <p class="email-direct-smtp-state"><span aria-hidden="true"></span> SMTP prêt</p>
    <?php endif; ?>

    <form class="admin-panel email-direct-form" data-email-direct-form method="post" action="<?= Html::echapper(Html::url('/admin/emails/envoi-direct/envoyer')) ?>">
        <input type="hidden" name="_jeton_csrf" value="<?= Html::echapper($jetonCsrf) ?>">

        <fieldset class="email-direct-recipients">
            <legend>Destinataires <span><?= count($destinatairesDirect) ?> contact<?= count($destinatairesDirect) === 1 ? '' : 's' ?></span></legend>
            <?php if ($destinatairesDirect): ?>
                <p class="email-direct-recipient-guidance">Tous les comptes actifs et vérifiés sont affichés. Les contacts sans consentement pour la catégorie choisie ne peuvent pas être sélectionnés.</p>
                <div class="email-direct-recipient-tools">
                    <label class="email-direct-search">Rechercher
                        <input class="email-direct-control" type="search" data-email-recipient-search placeholder="Nom ou e-mail" autocomplete="off">
                    </label>
                    <div>
                        <button class="button button-light" type="button" data-email-select-visible>Sélectionner</button>
                        <button class="button button-light" type="button" data-email-clear-selection>Effacer la sélection</button>
                    </div>
                </div>
                <div class="email-direct-recipient-list" data-email-recipient-list>
                    <?php foreach ($destinatairesDirect as $destinataire): ?>
                        <?php
                        $nomDestinataire = trim($destinataire['prenom'] . ' ' . $destinataire['nom']);
                        $categoriesDestinataire = implode(',', $destinataire['categories']);
                        ?>
                        <label class="email-direct-recipient" data-email-recipient-row data-categories="<?= Html::echapper($categoriesDestinataire) ?>">
                            <?php $autoriseParCategorieInitiale = in_array('newsletter', $destinataire['categories'], true); ?>
                            <input type="checkbox" name="destinataires[]" value="<?= Html::echapper($destinataire['cle']) ?>" data-email-recipient-checkbox <?= $autoriseParCategorieInitiale ? '' : 'disabled' ?>>
                            <span class="email-direct-recipient-copy">
                                <strong><?= Html::echapper($nomDestinataire !== '' ? $nomDestinataire : $destinataire['email']) ?></strong>
                                <span><?= Html::echapper($destinataire['email']) ?></span>
                                <small class="email-direct-recipient-consent" data-email-recipient-consent <?= $autoriseParCategorieInitiale ? 'hidden' : '' ?>>Pas de consentement pour cette catégorie</small>
                            </span>
                        </label>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="email-direct-empty">Aucun destinataire autorisé.</p>
            <?php endif; ?>
            <p class="email-direct-selected" data-email-selected-count aria-live="polite">0 / 100 sélectionnés</p>
        </fieldset>

        <div class="email-direct-message-fields">
            <label>Catégorie de communication
                <select class="email-direct-control" name="categorie" id="email-direct-category" required>
                    <?php foreach ($categoriesEmail as $cleCategorie => $libelleCategorie): ?>
                        <option value="<?= Html::echapper($cleCategorie) ?>" <?= $cleCategorie === 'newsletter' ? 'selected' : '' ?>><?= Html::echapper($libelleCategorie) ?></option>
                    <?php endforeach; ?>
                </select>
                <small>Envoi selon le consentement. Désabonnement inclus.</small>
            </label>
            <label>Sujet
                <input class="email-direct-control" type="text" name="sujet" maxlength="255" required placeholder="Objet de votre message">
            </label>
            <label>Message
                <textarea class="email-direct-control email-direct-control--multiline" name="contenu" rows="10" maxlength="20000" required placeholder="Rédigez votre message…"></textarea>
            </label>
        </div>

        <p class="email-direct-validation" data-email-validation-error role="alert" tabindex="-1" hidden></p>
        <div class="email-direct-submit-row">
            <span>Envoi enregistré dans l’historique.</span>
            <button class="button button-dark" type="submit" <?= (!$smtp['configuree'] || !$destinatairesDirect) ? 'disabled' : '' ?>>Envoyer</button>
        </div>
    </form>
</section>
<script src="<?= Html::echapper(Html::url('/assets/js/emails-envoi-direct.js')) ?>" defer></script>
