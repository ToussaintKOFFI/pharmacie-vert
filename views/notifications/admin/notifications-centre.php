<?php

use App\Helpers\Html;

$filtresCentre = [
    'toutes' => 'Toutes',
    'non_lues' => 'Non lues',
    'archivees' => 'Archivées',
    'commandes' => 'Commandes',
    'stocks' => 'Stocks',
    'paiements' => 'Paiements',
    'academie' => 'Académie',
    'messages' => 'Messages',
    'securite' => 'Sécurité',
];
?>
<section class="admin-notification-centre" aria-labelledby="notification-centre-title">
    <div class="admin-module-heading">
        <div>
            <span class="admin-eyebrow">Suivi de l’activité</span>
            <h1 id="notification-centre-title">Centre de notifications</h1>
            <p><?= (int) $notificationsNonLuesCentre ?> notification<?= $notificationsNonLuesCentre === 1 ? '' : 's' ?> non lue<?= $notificationsNonLuesCentre === 1 ? '' : 's' ?></p>
        </div>
        <div class="admin-notification-centre-actions">
            <a class="admin-button admin-button-secondary" href="<?= Html::echapper(Html::url('/admin/notifications/parametres')) ?>">Paramètres</a>
            <?php if ($notificationsNonLuesCentre > 0): ?>
                <form method="post" action="<?= Html::echapper(Html::url('/admin/notifications/action')) ?>">
                    <input type="hidden" name="_jeton_csrf" value="<?= Html::echapper($jetonCsrf) ?>">
                    <input type="hidden" name="action" value="tout_lire">
                    <button class="admin-button admin-button-primary" type="submit">Tout marquer comme lu</button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <nav class="admin-notification-filters" aria-label="Filtrer les notifications">
        <?php foreach ($filtresCentre as $cle => $libelle): ?>
            <a href="<?= Html::echapper(Html::url('/admin/notifications?filtre=' . rawurlencode($cle))) ?>"
               class="<?= $filtreNotifications === $cle ? 'is-active' : '' ?>"
               <?= $filtreNotifications === $cle ? 'aria-current="page"' : '' ?>><?= Html::echapper($libelle) ?></a>
        <?php endforeach; ?>
    </nav>

    <?php if (!$notificationsCentre): ?>
        <div class="admin-notification-empty"><i class="bi bi-bell-slash" aria-hidden="true"></i><strong>Aucune notification dans cette vue</strong><span>Les nouvelles activités autorisées apparaîtront ici.</span></div>
    <?php else: ?>
        <div class="admin-notification-feed">
            <?php foreach ($notificationsCentre as $notification): ?>
                <?php $donnees = $notification['donnees'] ?? []; ?>
                <article class="admin-notification-card<?= $notification['est_lue'] ? '' : ' is-unread' ?><?= !empty($notification['archivee_le']) ? ' is-archived' : '' ?> priority-<?= Html::echapper($notification['priorite'] ?? 'ordinaire') ?>">
                    <?php $imageNotification = is_string($donnees['image'] ?? null) && preg_match('#^/uploads/produits/[A-Za-z0-9._-]+$#', $donnees['image']) === 1 ? $donnees['image'] : null; ?>
                    <span class="admin-notification-card-icon" aria-hidden="true"><?php if ($imageNotification !== null): ?><img src="<?= Html::echapper(Html::url($imageNotification)) ?>" alt=""><?php else: ?><i class="bi bi-<?= Html::echapper(match ($notification['categorie'] ?? '') { 'commandes' => 'bag-check', 'stocks' => 'box-seam', 'paiements' => 'credit-card', 'academie' => 'mortarboard', 'messages' => 'chat-dots', 'securite' => 'shield-lock', default => 'bell' }) ?>"></i><?php endif; ?></span>
                    <div class="admin-notification-card-copy">
                        <div class="admin-notification-card-meta"><span><?= Html::echapper($notificationsCategories[$notification['categorie']] ?? 'Autres') ?></span><time><?= Html::echapper($notification['created_at']) ?></time><?= !empty($notification['archivee_le']) ? '<b>Archivées</b>' : (!$notification['est_lue'] ? '<b>Non lue</b>' : '') ?></div>
                        <h2><?= Html::echapper($notification['titre']) ?></h2>
                        <p><?= Html::echapper($notification['message']) ?></p>
                        <?php if ($donnees): ?><small class="admin-notification-details"><?php foreach ($donnees as $cle => $valeur): ?><?php if (is_scalar($valeur) && !in_array($cle, ['type', 'image'], true)): ?><span><?= Html::echapper((string) $cle) ?> : <?= Html::echapper((string) $valeur) ?></span><?php endif; ?><?php endforeach; ?></small><?php endif; ?>
                    </div>
                    <div class="admin-notification-card-actions">
                        <a href="<?= Html::echapper(Html::url($notification['url_interne'])) ?>">Voir <i class="bi bi-arrow-up-right" aria-hidden="true"></i></a>
                        <?php if (empty($notification['archivee_le']) && !$notification['est_lue']): ?><form method="post" action="<?= Html::echapper(Html::url('/admin/notifications/action')) ?>"><input type="hidden" name="_jeton_csrf" value="<?= Html::echapper($jetonCsrf) ?>"><input type="hidden" name="action" value="lire"><input type="hidden" name="id" value="<?= (int) $notification['id'] ?>"><button type="submit">Marquer comme lue</button></form><?php endif; ?>
                        <?php if (empty($notification['archivee_le'])): ?><form method="post" action="<?= Html::echapper(Html::url('/admin/notifications/action')) ?>"><input type="hidden" name="_jeton_csrf" value="<?= Html::echapper($jetonCsrf) ?>"><input type="hidden" name="action" value="archiver"><input type="hidden" name="id" value="<?= (int) $notification['id'] ?>"><button type="submit">Archiver</button></form><?php endif; ?>
                        <?php $ressourceSuppression = 'notification'; $idSuppression = (int) $notification['id']; $libelleSuppression = 'la notification « ' . $notification['titre'] . ' »'; require dirname(__DIR__, 2) . '/partials/admin-delete-form.php'; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
