<?php

use App\Helpers\Html;
use App\Helpers\JetonCsrf;

$adminChemin = parse_url($_SERVER['REQUEST_URI'] ?? '/admin', PHP_URL_PATH) ?: '/admin';
$adminToken = JetonCsrf::obtenir();
$adminTitrePage = $titrePageAdmin ?? 'Administration';
$adminEspace = $espaceAdmin ?? 'La Pharmacie Verte';
$adminStyles = $feuillesStyleAdmin ?? [];
$photoAdmin = \App\Services\PhotoProfilService::estCheminValide($adminContexte['profil']['photo'] ?? null)
    ? Html::url($adminContexte['profil']['photo'])
    : null;
$adminCheminCible = $adminChemin === (parse_url(Html::url('/admin/utilisateur'), PHP_URL_PATH) ?: '/admin/utilisateur')
    ? (parse_url(Html::url('/admin/utilisateurs'), PHP_URL_PATH) ?: '/admin/utilisateurs')
    : $adminChemin;
$adminCheminActif = null;
$adminLongueurActive = -1;
foreach ($adminContexte['menu'] as $groupe) {
    foreach ($groupe['liens'] as $lien) {
        $cheminLien = parse_url(Html::url($lien['url']), PHP_URL_PATH) ?: $lien['url'];
        $correspond = $adminCheminCible === $cheminLien
            || ($cheminLien !== (parse_url(Html::url('/admin'), PHP_URL_PATH) ?: '/admin')
                && str_starts_with($adminCheminCible, rtrim($cheminLien, '/') . '/'));
        if ($correspond && strlen($cheminLien) > $adminLongueurActive) {
            $adminCheminActif = $cheminLien;
            $adminLongueurActive = strlen($cheminLien);
        }
    }
};
?>
<!doctype html>
<html lang="fr" class="admin-document">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= Html::echapper($adminTitrePage) ?> · Administration | La Pharmacie Verte</title>
    <link rel="icon" type="image/svg+xml" href="<?= Html::echapper(Html::url('/assets/images/favicon.svg')) ?>">
    <link rel="stylesheet" href="<?= Html::echapper(Html::url('/assets/css/app.css')) ?>">
    <link rel="stylesheet" href="<?= Html::echapper(Html::url('/assets/vendor/bootstrap-icons/bootstrap-icons.min.css')) ?>">
    <link rel="stylesheet" href="<?= Html::echapper(Html::url('/assets/css/admin.css')) ?>">
    <link rel="stylesheet" href="<?= Html::echapper(Html::url('/assets/css/admin-ui.css')) ?>">
    <link rel="stylesheet" href="<?= Html::echapper(Html::url('/assets/css/refonte-admin.css')) ?>">
    <link rel="stylesheet" href="<?= Html::echapper(Html::url('/assets/css/admin-modules.css')) ?>">
    <link rel="stylesheet" href="<?= Html::echapper(Html::url('/assets/css/admin-notifications.css')) ?>">
    <?php foreach ($adminStyles as $feuilleStyle): ?>
        <link rel="stylesheet" href="<?= Html::echapper(Html::url('/assets/css/' . $feuilleStyle)) ?>">
    <?php endforeach; ?>
</head>
<body class="admin-body admin-shell-page<?= !empty($transitionConnexionAdmin) ? ' admin-auth-transition' : '' ?><?= !empty($modeMfaChallenge) ? ' admin-mfa-challenge-page' : '' ?>">
    <a class="admin-skip-link" href="#admin-contenu">Aller au contenu</a>
    <div class="admin-shell" data-admin-shell>
        <?php if (empty($modeMfaChallenge)): ?>
        <button class="admin-sidebar-scrim" type="button" data-admin-close aria-label="Fermer le menu"></button>
        <aside class="admin-sidebar" id="admin-navigation" aria-label="Navigation d’administration">
            <a class="admin-sidebar-brand" href="<?= Html::echapper(Html::url('/admin')) ?>">
                <img src="<?= Html::echapper(Html::url('/assets/images/logo-pharmacie-verte.png')) ?>" alt="">
                <span><strong>La Pharmacie Verte</strong><small>Administration</small></span>
            </a>
            <nav class="admin-sidebar-nav">
                <?php foreach ($adminContexte['menu'] as $groupe): ?>
                    <?php
                    $groupeActif = false;
                    foreach ($groupe['liens'] as $lien) {
                        $cheminLien = parse_url(Html::url($lien['url']), PHP_URL_PATH) ?: $lien['url'];
                        $groupeActif = $groupeActif || $cheminLien === $adminCheminActif;
                    }
                    $iconeGroupe = [
                        'Pilotage' => 'speedometer2',
                        'Boutique' => 'bag-check',
                        'Académie & événements' => 'mortarboard',
                        'Santé & contenus' => 'leaf',
                        'Clients & assistance' => 'people',
                        'Administration' => 'shield-lock',
                    ][$groupe['titre']] ?? 'grid';
                    ?>
                    <details class="admin-nav-group<?= $groupeActif ? ' is-active-group' : '' ?>"
                             name="admin-navigation-groups" <?= $groupeActif ? 'open' : '' ?>>
                        <summary>
                            <i class="bi bi-<?= Html::echapper($iconeGroupe) ?> admin-nav-group-icon" aria-hidden="true"></i>
                            <span><?= Html::echapper($groupe['titre']) ?></span>
                            <i class="bi bi-chevron-down admin-nav-chevron" aria-hidden="true"></i>
                        </summary>
                        <div class="admin-nav-links">
                        <?php foreach ($groupe['liens'] as $lien): ?>
                            <?php
                            $cheminLien = parse_url(Html::url($lien['url']), PHP_URL_PATH) ?: $lien['url'];
                            $actif = $cheminLien === $adminCheminActif;
                            $iconeLien = [
                                '/admin' => 'speedometer2',
                                '/admin/audit' => 'journal-check',
                                '/admin/categories' => 'tags',
                                '/admin/produits' => 'box-seam',
                                '/admin/inventaires' => 'clipboard-data',
                                '/admin/commandes' => 'receipt',
                                '/admin/retours' => 'arrow-return-left',
                                '/admin/livraisons/zones' => 'geo-alt',
                                '/admin/formations/lms' => 'journal-bookmark',
                                '/admin/evenements' => 'calendar-event',
                                '/admin/abonnements' => 'credit-card',
                                '/admin/sante' => 'flower1',
                                '/admin/sante/presentation' => 'journal-text',
                                '/admin/sante/categories' => 'tags',
                                '/admin/sante/plantes' => 'leaf',
                                '/admin/sante/articles' => 'book-half',
                                '/admin/sante/sources' => 'patch-check',
                                '/admin/contact' => 'chat-dots',
                                '/admin/contact/faq' => 'question-circle',
                                '/admin/contact/coordonnees' => 'geo-alt',
                                '/admin/utilisateurs' => 'people',
                                '/admin/roles' => 'shield-lock',
                                '/admin/mfa/configurer' => 'shield-lock',
                                '/admin/contenus' => 'window',
                                '/admin/contenus/parametres' => 'gear',
                                '/admin/contenus/formations' => 'journal-bookmark',
                                '/admin/contenus/livres' => 'book',
                                '/admin/contenus/actualites' => 'newspaper',
                                '/admin/contenus/temoignages' => 'chat-quote',
                                '/admin/utilisateur' => 'person',
                                '/admin/medias' => 'images',
                                '/admin/newsletter' => 'envelope-paper',
                                '/admin/emails' => 'envelope-at',
                                '/admin/emails/historique' => 'clock-history',
                                '/admin/emails/modeles' => 'file-earmark-text',
                                '/admin/emails/automatisations' => 'gear-wide-connected',
                                '/admin/emails/configuration' => 'hdd-network',
                                '/admin/emails/campagnes' => 'send',
                                '/admin/medias' => 'images',
                                '/admin/newsletter' => 'envelope-paper',
                            ][$lien['url']] ?? 'arrow-up-right';
                            ?>
                            <a class="admin-nav-link<?= $actif ? ' is-active' : '' ?>"
                               href="<?= Html::echapper(Html::url($lien['url'])) ?>"
                               title="<?= Html::echapper($lien['titre']) ?>"
                               <?= $actif ? 'aria-current="page"' : '' ?>>
                                <i class="bi bi-<?= Html::echapper($iconeLien) ?>" aria-hidden="true"></i>
                                <span class="admin-nav-label"><?= Html::echapper($lien['titre']) ?></span>
                            </a>
                        <?php endforeach; ?>
                        </div>
                    </details>
                <?php endforeach; ?>
            </nav>
            <div class="admin-sidebar-footer">
                <a href="<?= Html::echapper(Html::url('/admin/utilisateur?id=' . \App\Helpers\IdentifiantChiffre::chiffrer((int) $adminContexte['profil']['id']))) ?>" title="Mon compte">
                    <i class="bi bi-person-circle" aria-hidden="true"></i><span>Mon compte</span>
                </a>
                <a href="<?= Html::echapper(Html::url('/')) ?>" title="Voir le site public">
                    <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i><span>Voir le site public</span>
                </a>
                <form action="<?= Html::echapper(Html::url('/client/deconnexion')) ?>" method="post">
                    <input type="hidden" name="_jeton_csrf" value="<?= Html::echapper($adminToken) ?>">
                    <button type="submit" title="Se déconnecter">
                        <i class="bi bi-box-arrow-left" aria-hidden="true"></i><span>Se déconnecter</span>
                    </button>
                </form>
            </div>
        </aside>
        <?php endif; ?>

        <div class="admin-workspace">
            <?php if (empty($modeMfaChallenge)): ?>
            <header class="admin-topbar">
                <button class="admin-menu-toggle" type="button" data-admin-toggle
                        aria-controls="admin-navigation" aria-expanded="false" aria-label="Ouvrir le menu d’administration">
                    <span></span><span></span><span></span>
                </button>
                <button class="admin-collapse-toggle" type="button" data-admin-collapse aria-pressed="false"
                        aria-label="Réduire la navigation" title="Réduire la navigation">
                    <i class="bi bi-layout-sidebar-inset" aria-hidden="true"></i>
                </button>
                <div class="admin-topbar-title">
                    <span><?= Html::echapper($adminEspace) ?></span>
                    <strong><?= Html::echapper($adminTitrePage) ?></strong>
                </div>
                <details class="admin-notifications" data-admin-notifications
                         data-flux-url="<?= Html::echapper(Html::url('/admin/notifications/flux')) ?>"
                         data-action-url="<?= Html::echapper(Html::url('/admin/notifications/action')) ?>"
                         data-settings-url="<?= Html::echapper(Html::url('/admin/notifications/parametres/enregistrer')) ?>"
                         data-admin-base="<?= Html::echapper(Html::url('/admin')) ?>"
                         data-csrf="<?= Html::echapper($adminToken) ?>"
                         data-cursor="<?= (int) ($adminContexte['notifications_dernier_id'] ?? 0) ?>"
                         data-active="<?= !empty($adminContexte['preferences_notifications']['actif']) ? '1' : '0' ?>"
                         data-sounds="<?= !empty($adminContexte['preferences_notifications']['sons']) ? '1' : '0' ?>"
                         data-volume="<?= (int) ($adminContexte['preferences_notifications']['volume'] ?? 70) ?>"
                         data-natives="<?= !empty($adminContexte['preferences_notifications']['natives']) ? '1' : '0' ?>"
                         data-audio-base="<?= Html::echapper(Html::url('/assets/audio/notifications')) ?>">
                    <summary aria-label="Notifications, <?= (int) $adminContexte['notifications_non_lues'] ?> non lues">
                        <i class="bi bi-bell" aria-hidden="true"></i>
                        <span class="admin-notification-count" data-notification-count <?= $adminContexte['notifications_non_lues'] > 0 ? '' : 'hidden' ?>><?= (int) $adminContexte['notifications_non_lues'] ?></span>
                    </summary>
                    <div class="admin-notification-panel">
                        <div class="admin-notification-heading">
                            <strong>Notifications</strong>
                            <span data-notification-heading-count><?= (int) $adminContexte['notifications_non_lues'] ?> non lue<?= $adminContexte['notifications_non_lues'] === 1 ? '' : 's' ?></span>
                        </div>
                        <div class="admin-notification-items" data-notification-list>
                        <?php if (!$adminContexte['notifications']): ?>
                            <p>Aucune notification non lue.</p>
                        <?php else: ?>
                            <?php foreach ($adminContexte['notifications'] as $notification): ?>
                                <article class="admin-notification-item">
                                    <a href="<?= Html::echapper(Html::url($notification['url_interne'] ?? '/admin/notifications')) ?>">
                                        <i class="bi bi-<?= Html::echapper(match ($notification['categorie'] ?? '') { 'commandes' => 'bag-check', 'stocks' => 'box-seam', 'paiements' => 'credit-card', 'academie' => 'mortarboard', 'messages' => 'chat-dots', 'securite' => 'shield-lock', default => 'bell' }) ?>" aria-hidden="true"></i>
                                        <span><strong><?= Html::echapper($notification['titre']) ?></strong><span><?= Html::echapper($notification['message']) ?></span><small><?= Html::echapper($notification['created_at']) ?> · Non lue</small></span>
                                    </a>
                                    <form action="<?= Html::echapper(Html::url('/admin/notifications/action')) ?>" method="post">
                                        <input type="hidden" name="_jeton_csrf" value="<?= Html::echapper($adminToken) ?>">
                                        <input type="hidden" name="id" value="<?= (int) $notification['id'] ?>">
                                        <input type="hidden" name="action" value="lire">
                                        <button type="submit">Marquer comme lue</button>
                                    </form>
                                </article>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        </div>
                        <?php if ($adminContexte['notifications_non_lues'] > 0): ?>
                            <form action="<?= Html::echapper(Html::url('/admin/notifications/lire')) ?>" method="post" class="admin-notification-mark-all">
                                <input type="hidden" name="_jeton_csrf" value="<?= Html::echapper($adminToken) ?>">
                                <input type="hidden" name="tout" value="1">
                                <button type="submit">Tout marquer comme lu</button>
                            </form>
                        <?php endif; ?>
                        <div class="admin-notification-shortcuts">
                            <a href="<?= Html::echapper(Html::url('/admin/notifications')) ?>">Tout consulter</a>
                            <a href="<?= Html::echapper(Html::url('/admin/notifications/parametres')) ?>">Paramètres</a>
                        </div>
                    </div>
                </details>
                <div class="admin-profile">
                    <span class="admin-profile-avatar" aria-hidden="true">
                        <?php if ($photoAdmin !== null): ?><img src="<?= Html::echapper($photoAdmin) ?>" alt="">
                        <?php else: ?><?= Html::echapper(function_exists('mb_substr') ? mb_substr($adminContexte['profil']['prenom'], 0, 1, 'UTF-8') : substr($adminContexte['profil']['prenom'], 0, 1)) ?><?php endif; ?>
                    </span>
                    <span><strong><?= Html::echapper(trim($adminContexte['profil']['prenom'] . ' ' . $adminContexte['profil']['nom'])) ?></strong><small><?= Html::echapper(implode(', ', $adminContexte['roles'])) ?></small></span>
                </div>
            </header>
            <?php endif; ?>
            <main class="admin-main" id="admin-contenu" tabindex="-1">
                <?php if (!empty($messageAdmin)): ?><p class="admin-message" role="status"><?= Html::echapper($messageAdmin) ?></p><?php endif; ?>
                <?= $contenu ?>
            </main>
        </div>
    </div>
    <div class="admin-toast-stack" data-admin-toast-stack aria-live="polite" aria-relevant="additions text" aria-atomic="false"></div>
    <script src="<?= Html::echapper(Html::url('/assets/js/vendor/gsap.min.js')) ?>" defer></script>
    <script src="<?= Html::echapper(Html::url('/assets/js/vendor/ScrollTrigger.min.js')) ?>" defer></script>
    <script src="<?= Html::echapper(Html::url('/assets/js/admin-scroll.js')) ?>" defer></script>
    <script src="<?= Html::echapper(Html::url('/assets/js/admin-shell.js')) ?>" defer></script>
    <script src="<?= Html::echapper(Html::url('/assets/js/admin-notifications.js')) ?>" defer></script>
    <script src="<?= Html::echapper(Html::url('/assets/js/admin-table-pagination.js')) ?>" defer></script>
</body>
</html>
