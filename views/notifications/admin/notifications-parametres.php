<?php

use App\Helpers\Html;
?>
<section class="admin-notification-settings" aria-labelledby="notification-settings-title">
    <div class="admin-module-heading">
        <div><span class="admin-eyebrow">Votre espace de travail</span><h1 id="notification-settings-title">Paramètres des notifications</h1><p>Choisissez les alertes que vous souhaitez recevoir pendant vos sessions d’administration.</p></div>
        <a class="admin-button admin-button-secondary" href="<?= Html::echapper(Html::url('/admin/notifications')) ?>">Centre de notifications</a>
    </div>
    <form class="admin-settings-card" data-notification-settings-form method="post" action="<?= Html::echapper(Html::url('/admin/notifications/parametres/enregistrer')) ?>">
        <input type="hidden" name="_jeton_csrf" value="<?= Html::echapper($jetonCsrf) ?>">
        <fieldset class="admin-settings-fieldset">
            <legend>Réception</legend>
            <label class="admin-setting-toggle"><span><strong>Notifications internes</strong><small>Compteur, historique et alertes visuelles dans l’administration.</small></span><input type="checkbox" name="actif" value="1" <?= $preferencesNotifications['actif'] ? 'checked' : '' ?>></label>
        </fieldset>
        <fieldset class="admin-settings-fieldset">
            <legend>Catégories</legend>
            <div class="admin-notification-category-grid">
                <?php foreach ($notificationsCategories as $cle => $libelle): ?>
                    <label class="admin-setting-toggle"><span><strong><?= Html::echapper($libelle) ?></strong></span><input type="checkbox" name="categories[<?= Html::echapper($cle) ?>]" value="1" <?= !empty($preferencesNotifications['categories'][$cle]) ? 'checked' : '' ?>></label>
                <?php endforeach; ?>
            </div>
        </fieldset>
        <fieldset class="admin-settings-fieldset">
            <legend>Son</legend>
            <label class="admin-setting-toggle"><span><strong>Activer les sons de notification</strong><small>Le navigateur demandera une interaction avant de pouvoir jouer les sons.</small></span><input type="checkbox" name="sons" value="1" data-notification-sound-toggle <?= $preferencesNotifications['sons'] ? 'checked' : '' ?>></label>
            <label class="admin-setting-range" for="notification-volume"><span><strong>Volume</strong><output data-notification-volume-output><?= (int) $preferencesNotifications['volume'] ?> %</output></span><input id="notification-volume" type="range" name="volume" min="0" max="100" step="5" value="<?= (int) $preferencesNotifications['volume'] ?>" data-notification-volume></label>
            <div class="admin-settings-actions"><button class="admin-button admin-button-secondary" type="button" data-notification-enable-sound>Activer les notifications sonores</button><button class="admin-button admin-button-secondary" type="button" data-notification-test-sound>Tester le son</button></div>
        </fieldset>
        <fieldset class="admin-settings-fieldset">
            <legend>Notifications du navigateur</legend>
            <label class="admin-setting-toggle"><span><strong>Notifications natives</strong><small>En complément des notifications du site, si votre navigateur les autorise.</small></span><input type="checkbox" name="natives" value="1" data-notification-native-toggle <?= $preferencesNotifications['natives'] ? 'checked' : '' ?>></label>
            <div class="admin-settings-actions"><button class="admin-button admin-button-secondary" type="button" data-notification-enable-native>Autoriser les notifications du navigateur</button><button class="admin-button admin-button-secondary" type="button" data-notification-test-native>Tester les notifications</button></div>
            <p class="admin-settings-status" data-notification-settings-status role="status" aria-live="polite"></p>
        </fieldset>
        <div class="admin-settings-submit"><button class="admin-button admin-button-primary" type="submit">Enregistrer les paramètres</button></div>
    </form>
</section>
