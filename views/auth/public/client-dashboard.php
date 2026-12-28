<?php

use App\Helpers\Html;

$nombreCommandesClient = count($commandes);
$nombreFormationsClient = count($formationsInscrites);
$rendezVousAVenir = array_values(array_filter(
    $rendezVous,
    static fn(array $rendezVousClient): bool => strtotime($rendezVousClient['date_debut']) >= time()
        && $rendezVousClient['statut_inscription'] !== 'annule'
));
$lettreProfilClient = function_exists('mb_substr')
    ? mb_substr($profil['prenom'], 0, 1, 'UTF-8')
    : substr($profil['prenom'], 0, 1);
$photoProfilClient = \App\Services\PhotoProfilService::estCheminValide($profil['photo'] ?? null)
    ? Html::url($profil['photo'])
    : (\App\Services\PhotoProfilService::estUrlGoogleValide($profil['photo'] ?? null) ? $profil['photo'] : null);
$dateClientLisible = static function (?string $date): string {
    $horodatage = $date !== null ? strtotime($date) : false;

    return $horodatage !== false ? date('d/m/Y', $horodatage) : 'Date à confirmer';
};
?>
<main class="client-page client-dashboard-page section-pad" id="contenu">
    <div class="client-dashboard-shell">
        <aside class="client-dashboard-sidebar" aria-label="Navigation de l’espace client">
            <a class="client-account-card" href="#mon-profil">
                <span class="client-avatar" aria-hidden="true"><?php if ($photoProfilClient !== null): ?><img src="<?= Html::echapper($photoProfilClient) ?>" alt="" referrerpolicy="no-referrer" data-profile-image><span class="client-avatar-fallback"><?= Html::echapper($lettreProfilClient) ?></span><?php else: ?><?= Html::echapper($lettreProfilClient) ?><?php endif; ?></span>
                <span><strong>Mon compte</strong><small>Bienvenue, <?= Html::echapper($profil['prenom']) ?> !</small></span>
            </a>
            <nav class="client-dashboard-nav">
                <a class="is-active" href="#client-dashboard"><i class="bi bi-grid-fill" aria-hidden="true"></i>Tableau de bord</a>
                <a href="#mes-commandes"><i class="bi bi-cart3" aria-hidden="true"></i>Mes commandes</a>
                <a href="#mes-adresses"><i class="bi bi-geo-alt" aria-hidden="true"></i>Adresses de livraison</a>
                <a href="#mes-formations"><i class="bi bi-mortarboard" aria-hidden="true"></i>Mes formations</a>
                <a href="#mes-rendez-vous"><i class="bi bi-calendar-event" aria-hidden="true"></i>Mes rendez-vous</a>
                <a href="#mon-profil"><i class="bi bi-person" aria-hidden="true"></i>Mon profil</a>
                <a href="#securite-et-connexion"><i class="bi bi-shield-lock" aria-hidden="true"></i>Sécurité et connexion</a>
                <a href="#mes-avis"><i class="bi bi-star" aria-hidden="true"></i>Mes avis</a>
            </nav>
            <a class="client-help-card" href="<?= Html::echapper(Html::url('/contact')) ?>">
                <i class="bi bi-headset" aria-hidden="true"></i>
                <strong>Besoin d’aide ?</strong>
                <span>Notre équipe est à votre écoute.</span>
                <span class="client-help-link">Nous contacter <i class="bi bi-arrow-right" aria-hidden="true"></i></span>
            </a>
            <form class="client-logout-form" action="<?= Html::echapper(Html::url('/client/deconnexion')) ?>" method="post">
                <input type="hidden" name="_jeton_csrf" value="<?= Html::echapper($jetonCsrf) ?>">
                <button type="submit"><i class="bi bi-box-arrow-left" aria-hidden="true"></i>Se déconnecter</button>
            </form>
        </aside>

        <div class="client-dashboard-content" id="client-dashboard">
            <header class="client-dashboard-heading">
                <div>
                    <p class="eyebrow"><span class="eyebrow-line"></span> Espace client</p>
                    <h1>Tableau de bord</h1>
                    <p>Retrouvez vos commandes, formations et prochains rendez-vous.</p>
                </div>
                <div class="client-dashboard-heading-actions">
                    <a class="client-profile-shortcut" href="#mon-profil"><i class="bi bi-person-circle" aria-hidden="true"></i> Mon profil</a>
                    <span class="client-today"><i class="bi bi-calendar3" aria-hidden="true"></i> Aujourd’hui · <?= Html::echapper(date('d/m/Y')) ?></span>
                </div>
            </header>
            <?php if (!empty($messageFormulaire)): ?><p class="client-dashboard-feedback" role="status"><i class="bi bi-check-circle-fill" aria-hidden="true"></i><?= Html::echapper($messageFormulaire) ?></p><?php endif; ?>

            <section class="client-profile-card" id="mon-profil" aria-labelledby="client-profile-name">
                <div class="client-profile-cover" aria-hidden="true"><span>Votre espace bien-être</span></div>
                <div class="client-profile-card-body">
                    <span class="client-avatar is-large client-profile-avatar" aria-hidden="true">
                        <?php if ($photoProfilClient !== null): ?><img src="<?= Html::echapper($photoProfilClient) ?>" alt="" referrerpolicy="no-referrer" data-profile-image><span class="client-avatar-fallback"><?= Html::echapper($lettreProfilClient) ?></span>
                        <?php else: ?><?= Html::echapper($lettreProfilClient) ?><?php endif; ?>
                    </span>
                    <div class="client-profile-identity">
                        <p class="client-profile-kicker">Mon profil</p>
                        <h2 id="client-profile-name">
                            <span><?= Html::echapper($profil['prenom'] . ' ' . $profil['nom']) ?></span>
                            <?php if (!empty($profil['email_verifie_le'])): ?><span class="client-name-verified-badge" role="img" aria-label="Adresse e-mail vérifiée" title="Adresse e-mail vérifiée"><i class="bi bi-patch-check-fill" aria-hidden="true"></i></span><?php endif; ?>
                        </h2>
                        <p>Votre espace personnel à La Pharmacie Verte.</p>
                    </div>
                    <dl class="client-profile-contact">
                        <div><dt><i class="bi bi-envelope" aria-hidden="true"></i> Adresse e-mail</dt><dd><?= Html::echapper($profil['email']) ?></dd></div>
                        <div><dt><i class="bi bi-telephone" aria-hidden="true"></i> Téléphone</dt><dd><?= Html::echapper($profil['telephone'] ?: 'Non renseigné') ?></dd></div>
                    </dl>
                    <details class="client-profile-editor">
                        <summary class="client-outline-button">
                            <i class="bi bi-pencil-square" aria-hidden="true"></i>
                            <span class="client-profile-edit-label">Modifier le profil</span>
                            <span class="client-profile-close-label">Fermer</span>
                            <i class="bi bi-chevron-down client-profile-editor-chevron" aria-hidden="true"></i>
                        </summary>
                        <div class="client-profile-editor-panel">
                            <h3>Modifier mes informations</h3>
                            <p>Mettez à jour vos coordonnées et votre photo de profil.</p>
                            <form class="client-profile-form" action="<?= Html::echapper(Html::url('/client/profil')) ?>" method="post" enctype="multipart/form-data">
                                <input type="hidden" name="_jeton_csrf" value="<?= Html::echapper($jetonCsrf) ?>">
                                <label>Prénom<input name="prenom" value="<?= Html::echapper($profil['prenom']) ?>" required maxlength="100" autocomplete="given-name"></label>
                                <label>Nom<input name="nom" value="<?= Html::echapper($profil['nom']) ?>" required maxlength="100" autocomplete="family-name"></label>
                                <label>Téléphone<input name="telephone" type="tel" value="<?= Html::echapper($profil['telephone'] ?? '') ?>" maxlength="30" autocomplete="tel"></label>
                                <label class="client-profile-photo">Photo de profil<input type="file" name="photo" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"><small>JPEG, PNG ou WebP · 5 Mo maximum</small></label>
                                <button type="submit" class="client-profile-save"><i class="bi bi-check2" aria-hidden="true"></i> Enregistrer les modifications</button>
                            </form>
                        </div>
                    </details>
                </div>
            </section>

            <section class="client-panel client-addresses-panel" id="mes-adresses" aria-labelledby="client-addresses-title">
                <div class="client-panel-heading">
                    <div><span class="client-panel-icon is-leaf"><i class="bi bi-geo-alt" aria-hidden="true"></i></span><h2 id="client-addresses-title">Mes adresses de livraison</h2></div>
                    <span class="client-panel-count"><?= count($adressesLivraison ?? []) ?> enregistrée(s)</span>
                </div>
                <p class="client-empty-state">Enregistrez vos lieux de livraison une seule fois, puis choisissez-les directement lors de vos prochains achats.</p>
                <?php if (!empty($adressesLivraison)): ?>
                    <div class="client-address-list">
                        <?php foreach ($adressesLivraison as $adresseClient): ?>
                            <?php
                            $resumeAdresseClient = implode(' · ', array_filter([
                                $adresseClient['quartier'] ?? null,
                                $adresseClient['commune'] ?? null,
                                $adresseClient['ville'] ?? null,
                                $adresseClient['pays'] ?? null,
                            ]));
                            $lienCarteAdresse = is_numeric($adresseClient['latitude'] ?? null)
                                && is_numeric($adresseClient['longitude'] ?? null)
                                ? 'https://www.google.com/maps?q=' . rawurlencode($adresseClient['latitude'] . ',' . $adresseClient['longitude'])
                                : null;
                            ?>
                            <article class="client-address-item">
                                <div class="client-address-item__summary">
                                    <span class="client-address-item__icon" aria-hidden="true"><i class="bi bi-house-door"></i></span>
                                    <div><strong><?= Html::echapper($adresseClient['nom_destinataire']) ?><?= !empty($adresseClient['adresse_par_defaut']) ? ' <span class="client-address-default">Par défaut</span>' : '' ?></strong><span><?= Html::echapper($resumeAdresseClient) ?></span><small><?= Html::echapper($adresseClient['adresse_complete']) ?> · <?= Html::echapper($adresseClient['telephone']) ?></small></div>
                                </div>
                                <div class="client-address-item__actions">
                                    <?php if ($lienCarteAdresse !== null): ?><a href="<?= Html::echapper($lienCarteAdresse) ?>" target="_blank" rel="noopener noreferrer">Voir le point</a><?php endif; ?>
                                    <details class="client-address-edit">
                                        <summary>Modifier</summary>
                                        <form class="client-address-form" action="<?= Html::echapper(Html::url('/client/adresses/enregistrer')) ?>" method="post" data-geolocation-form>
                                            <input type="hidden" name="_jeton_csrf" value="<?= Html::echapper($jetonCsrf) ?>">
                                            <input type="hidden" name="adresse_id" value="<?= (int) $adresseClient['id'] ?>">
                                            <div class="client-address-form__fields">
                                                <label>Nom du destinataire<input name="nom_destinataire" value="<?= Html::echapper($adresseClient['nom_destinataire']) ?>" required maxlength="150" autocomplete="name"></label>
                                                <label>Téléphone<input name="telephone" value="<?= Html::echapper($adresseClient['telephone']) ?>" required maxlength="30" autocomplete="tel"></label>
                                                <label>Pays<input name="pays" value="<?= Html::echapper($adresseClient['pays']) ?>" required maxlength="100" autocomplete="country-name"></label>
                                                <label>Ville<input name="ville" value="<?= Html::echapper($adresseClient['ville']) ?>" required maxlength="100" autocomplete="address-level2"></label>
                                                <label>Commune<input name="commune" value="<?= Html::echapper($adresseClient['commune'] ?? '') ?>" required maxlength="100" autocomplete="address-level3"></label>
                                                <label>Quartier<input name="quartier" value="<?= Html::echapper($adresseClient['quartier'] ?? '') ?>" maxlength="150"></label>
                                                <label class="is-wide">Adresse et repères<input name="adresse_complete" value="<?= Html::echapper($adresseClient['adresse_complete']) ?>" required maxlength="2000" autocomplete="street-address"></label>
                                                <label>Code postal<input name="code_postal" value="<?= Html::echapper($adresseClient['code_postal'] ?? '') ?>" maxlength="20" autocomplete="postal-code"></label>
                                            </div>
                                            <input type="hidden" name="latitude" value="<?= Html::echapper((string) ($adresseClient['latitude'] ?? '')) ?>">
                                            <input type="hidden" name="longitude" value="<?= Html::echapper((string) ($adresseClient['longitude'] ?? '')) ?>">
                                            <input type="hidden" name="google_place_id" value="<?= Html::echapper((string) ($adresseClient['google_place_id'] ?? '')) ?>">
                                            <label class="client-address-default-choice"><input type="checkbox" name="adresse_par_defaut" value="1" <?= !empty($adresseClient['adresse_par_defaut']) ? 'checked' : '' ?>> Utiliser comme adresse par défaut</label>
                                            <div class="client-address-form__footer">
                                                <button class="client-outline-button" type="button" data-utiliser-position data-geocodage-url="<?= Html::echapper(Html::url('/api/geolocalisation/adresse')) ?>">Utiliser ma position actuelle</button>
                                                <span data-position-feedback role="status" aria-live="polite"></span>
                                                <button class="client-address-save" type="submit">Enregistrer l’adresse</button>
                                            </div>
                                        </form>
                                    </details>
                                    <form action="<?= Html::echapper(Html::url('/client/adresses/supprimer')) ?>" method="post" onsubmit="return confirm('Supprimer cette adresse de livraison ?')">
                                        <input type="hidden" name="_jeton_csrf" value="<?= Html::echapper($jetonCsrf) ?>"><input type="hidden" name="adresse_id" value="<?= (int) $adresseClient['id'] ?>">
                                        <button class="client-address-delete" type="submit">Supprimer</button>
                                    </form>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="client-address-empty">Aucune adresse n’est encore enregistrée.</p>
                <?php endif; ?>
                <details class="client-address-add" <?= empty($adressesLivraison) ? 'open' : '' ?>>
                    <summary><i class="bi bi-plus-lg" aria-hidden="true"></i> Ajouter une adresse</summary>
                    <form class="client-address-form" action="<?= Html::echapper(Html::url('/client/adresses/enregistrer')) ?>" method="post" data-geolocation-form>
                        <input type="hidden" name="_jeton_csrf" value="<?= Html::echapper($jetonCsrf) ?>">
                        <div class="client-address-form__fields">
                            <label>Nom du destinataire<input name="nom_destinataire" value="<?= Html::echapper(trim($profil['prenom'] . ' ' . $profil['nom'])) ?>" required maxlength="150" autocomplete="name"></label>
                            <label>Téléphone<input name="telephone" value="<?= Html::echapper($profil['telephone'] ?? '') ?>" required maxlength="30" autocomplete="tel"></label>
                            <label>Pays<input name="pays" value="Côte d'Ivoire" required maxlength="100" autocomplete="country-name"></label>
                            <label>Ville<input name="ville" required maxlength="100" autocomplete="address-level2"></label>
                            <label>Commune<input name="commune" required maxlength="100" autocomplete="address-level3"></label>
                            <label>Quartier<input name="quartier" maxlength="150"></label>
                            <label class="is-wide">Adresse et repères<input name="adresse_complete" required maxlength="2000" autocomplete="street-address"></label>
                            <label>Code postal<input name="code_postal" maxlength="20" autocomplete="postal-code"></label>
                        </div>
                        <input type="hidden" name="latitude"><input type="hidden" name="longitude"><input type="hidden" name="google_place_id">
                        <label class="client-address-default-choice"><input type="checkbox" name="adresse_par_defaut" value="1" <?= empty($adressesLivraison) ? 'checked' : '' ?>> Utiliser comme adresse par défaut</label>
                        <div class="client-address-form__footer">
                            <button class="client-outline-button" type="button" data-utiliser-position data-geocodage-url="<?= Html::echapper(Html::url('/api/geolocalisation/adresse')) ?>">Utiliser ma position actuelle</button>
                            <span data-position-feedback role="status" aria-live="polite"></span>
                            <button class="client-address-save" type="submit">Enregistrer l’adresse</button>
                        </div>
                    </form>
                </details>
            </section>

            <section class="client-panel client-security-panel" id="securite-et-connexion" aria-labelledby="client-google-auth-title">
                <div class="client-panel-heading">
                    <div><span class="client-panel-icon is-leaf"><i class="bi bi-shield-lock" aria-hidden="true"></i></span><h2 id="client-google-auth-title">Sécurité et connexion</h2></div>
                </div>
                <?php if (!empty($erreurSecurite)): ?><p class="client-security-error" role="alert"><?= Html::echapper($erreurSecurite) ?></p><?php endif; ?>
                <div class="client-security-methods">
                    <article class="client-security-method">
                        <span class="client-security-method-icon"><i class="bi bi-envelope" aria-hidden="true"></i></span>
                        <div>
                            <strong>Adresse e-mail et mot de passe</strong>
                            <span><?= Html::echapper($profil['email']) ?></span>
                        </div>
                        <?php if (!empty($motDePasseConfigure)): ?>
                            <span class="client-password-status is-configured"><i class="bi bi-check-circle-fill" aria-hidden="true"></i>Mot de passe configuré</span>
                        <?php else: ?>
                            <span class="client-password-status"><i class="bi bi-plus-circle" aria-hidden="true"></i>À configurer</span>
                        <?php endif; ?>
                    </article>
                    <article class="client-security-method">
                        <span class="client-security-method-icon is-google"><i class="bi bi-google" aria-hidden="true"></i></span>
                        <div>
                            <strong>Compte Google</strong>
                            <span><?= !empty($googleAssociation) ? Html::echapper($googleAssociation['provider_email']) : 'Non associé' ?></span>
                        </div>
                        <?php if (!empty($googleAssociation)): ?>
                            <span class="client-password-status is-configured"><i class="bi bi-check-circle-fill" aria-hidden="true"></i>Connecté</span>
                        <?php else: ?>
                            <span class="client-password-status">Non configuré</span>
                        <?php endif; ?>
                    </article>
                    <article class="client-security-method">
                        <span class="client-security-method-icon"><i class="bi bi-shield-lock" aria-hidden="true"></i></span>
                        <div>
                            <strong>Double authentification</strong>
                            <span><?= !empty($profil['mfa_actif']) ? 'Code demandé à la connexion' : 'Protection facultative' ?></span>
                        </div>
                        <?php if (!empty($profil['mfa_actif'])): ?>
                            <span class="client-password-status is-configured"><i class="bi bi-check-circle-fill" aria-hidden="true"></i>Activée</span>
                        <?php else: ?>
                            <span class="client-password-status">Désactivée</span>
                        <?php endif; ?>
                    </article>
                </div>
                <?php if (empty($profil['mfa_actif'])): ?>
                    <form class="client-mfa-start-form" action="<?= Html::echapper(Html::url('/client/securite/mfa/configurer')) ?>" method="post">
                        <input type="hidden" name="_jeton_csrf" value="<?= Html::echapper($jetonCsrf) ?>">
                        <button class="client-security-submit" type="submit"><i class="bi bi-qr-code" aria-hidden="true"></i>Configurer la double authentification</button>
                    </form>
                <?php endif; ?>
                <form class="client-security-form" action="<?= Html::echapper(Html::url('/client/securite/mot-de-passe')) ?>" method="post">
                    <input type="hidden" name="_jeton_csrf" value="<?= Html::echapper($jetonCsrf) ?>">
                    <div class="client-security-form-heading">
                        <h3><?= !empty($motDePasseConfigure) ? 'Modifier mon mot de passe' : 'Ajouter mon mot de passe' ?></h3>
                        <a href="<?= Html::echapper(Html::url('/client/mot-de-passe-oublie')) ?>">Mot de passe oublié ?</a>
                    </div>
                    <?php if (!empty($motDePasseConfigure)): ?>
                        <label class="client-security-field">Mot de passe actuel
                            <span class="client-password-input-wrap">
                                <input id="client-password-current" type="password" name="mot_de_passe_actuel" autocomplete="current-password" maxlength="200" data-password-field required>
                                <button class="client-password-visibility" type="button" data-password-toggle="client-password-current" aria-controls="client-password-current" aria-label="Afficher le mot de passe actuel" aria-pressed="false" hidden>Afficher</button>
                            </span>
                        </label>
                    <?php endif; ?>
                    <label class="client-security-field">Nouveau mot de passe
                        <span class="client-password-input-wrap">
                            <input id="client-password-new" type="password" name="nouveau_mot_de_passe" autocomplete="new-password" minlength="8" maxlength="72" data-password-field data-password-strength-input required>
                            <button class="client-password-visibility" type="button" data-password-toggle="client-password-new" aria-controls="client-password-new" aria-label="Afficher le nouveau mot de passe" aria-pressed="false" hidden>Afficher</button>
                        </span>
                    </label>
                    <label class="client-security-field">Confirmer le mot de passe
                        <span class="client-password-input-wrap">
                            <input id="client-password-confirm" type="password" name="confirmation_mot_de_passe" autocomplete="new-password" minlength="8" maxlength="72" data-password-field required>
                            <button class="client-password-visibility" type="button" data-password-toggle="client-password-confirm" aria-controls="client-password-confirm" aria-label="Afficher la confirmation du mot de passe" aria-pressed="false" hidden>Afficher</button>
                        </span>
                    </label>
                    <div class="client-password-strength" data-password-strength role="meter" aria-label="Robustesse du mot de passe" aria-valuemin="0" aria-valuemax="4" aria-valuenow="0">
                        <span data-password-strength-fill></span>
                    </div>
                    <p class="client-password-strength-label" data-password-strength-label aria-live="polite">Robustesse du mot de passe</p>
                    <button class="client-security-submit" type="submit"><i class="bi bi-shield-check" aria-hidden="true"></i><?= !empty($motDePasseConfigure) ? 'Enregistrer le nouveau mot de passe' : 'Ajouter mon mot de passe' ?></button>
                </form>
                <?php if (!empty($googleAssociation)): ?>
                    <p>Google est associé à <strong><?= Html::echapper($googleAssociation['provider_email']) ?></strong> depuis le <?= Html::echapper($dateClientLisible($googleAssociation['created_at'])) ?>.</p>
                    <?php if (!empty($motDePasseConfigure)): ?>
                        <form action="<?= Html::echapper(Html::url('/account/google/unlink')) ?>" method="post" onsubmit="return confirm('Dissocier ce compte Google ? Vous pourrez continuer avec votre mot de passe.');">
                            <input type="hidden" name="_jeton_csrf" value="<?= Html::echapper($jetonCsrf) ?>">
                            <button class="button button-light" type="submit">Dissocier Google</button>
                        </form>
                    <?php endif; ?>
                <?php else: ?>
                    <p class="client-empty-state">Associez Google pour vous connecter à votre compte avec votre adresse Google vérifiée.</p>
                    <?php if (\App\Services\GoogleOAuthService::estConfigure()): ?>
                        <form action="<?= Html::echapper(Html::url('/account/google/link')) ?>" method="post">
                            <input type="hidden" name="_jeton_csrf" value="<?= Html::echapper($jetonCsrf) ?>">
                            <button class="button button-light client-google-button" type="submit"><i class="bi bi-google" aria-hidden="true"></i>Associer Google</button>
                        </form>
                    <?php else: ?>
                        <p class="client-empty-state">La connexion Google n’est pas encore configurée.</p>
                    <?php endif; ?>
                <?php endif; ?>
            </section>

            <section class="client-summary-grid" aria-label="Résumé du compte">
                <a class="client-summary-card is-green" href="#mes-commandes"><span class="client-summary-icon"><i class="bi bi-cart3" aria-hidden="true"></i></span><strong><?= number_format($nombreCommandesClient, 0, ',', ' ') ?></strong><span>Commandes</span><small>Voir mes commandes <i class="bi bi-arrow-right" aria-hidden="true"></i></small></a>
                <a class="client-summary-card is-mint" href="#mes-formations"><span class="client-summary-icon"><i class="bi bi-mortarboard" aria-hidden="true"></i></span><strong><?= number_format($nombreFormationsClient, 0, ',', ' ') ?></strong><span>Formations suivies</span><small>Voir mes formations <i class="bi bi-arrow-right" aria-hidden="true"></i></small></a>
                <a class="client-summary-card is-gold" href="#mes-rendez-vous"><span class="client-summary-icon"><i class="bi bi-calendar-event" aria-hidden="true"></i></span><strong><?= number_format(count($rendezVousAVenir), 0, ',', ' ') ?></strong><span>Rendez-vous à venir</span><small>Voir mon agenda <i class="bi bi-arrow-right" aria-hidden="true"></i></small></a>
                <a class="client-summary-card is-sage" href="#mes-avis"><span class="client-summary-icon"><i class="bi bi-star-fill" aria-hidden="true"></i></span><strong><?= number_format(count($avisClient), 0, ',', ' ') ?></strong><span>Avis déposés</span><small>Voir mes avis <i class="bi bi-arrow-right" aria-hidden="true"></i></small></a>
            </section>

            <div class="client-dashboard-main-grid">
                <section class="client-panel client-orders-panel" id="mes-commandes">
                    <div class="client-panel-heading"><div><span class="client-panel-icon"><i class="bi bi-box-seam" aria-hidden="true"></i></span><h2>Mes dernières commandes</h2></div><span class="client-panel-count"><?= number_format($nombreCommandesClient, 0, ',', ' ') ?></span></div>
                    <?php if ($commandes): ?>
                        <div class="client-order-list">
                            <?php foreach (array_slice($commandes, 0, 6) as $commande): ?>
                                <?php
                                $statutLivraison = (string) ($commande['statut_livraison'] ?? '');
                                $etapeSuivi = match (true) {
                                    $commande['statut'] === 'livree' || $statutLivraison === 'livree' => 3,
                                    in_array($commande['statut'], ['expediee'], true)
                                        || in_array($statutLivraison, ['expediee', 'en_cours'], true) => 2,
                                    in_array($commande['statut'], ['payee', 'en_preparation'], true)
                                        || $statutLivraison === 'preparee' => 1,
                                    default => 0,
                                };
                                $commandeAnnulee = $commande['statut'] === 'annulee';
                                $commandeRemboursee = $commande['statut'] === 'remboursee';
                                $suiviTermine = $commandeAnnulee || $commandeRemboursee;
                                $etapesSuivi = ['En attente', 'Confirmée', 'Expédiée', 'Livrée'];
                                $modePaiementClient = ($commande['methode_paiement'] ?? null) === 'paiement_livraison'
                                    ? ($commande['statut_paiement'] === 'paye' ? 'Payée à la livraison' : 'À régler à la livraison')
                                    : ($commande['statut_paiement'] === 'paye' ? 'Paiement confirmé' : 'Paiement en attente');
                                $urlDocumentCommande = '/client/commande/' . rawurlencode((string) $commande['numero_commande']);
                                ?>
                                <article class="client-order-card">
                                    <header class="client-order-heading">
                                        <div>
                                            <p class="client-order-reference">Commande <?= Html::echapper($commande['numero_commande']) ?></p>
                                            <h3><?= $commandeAnnulee ? 'Commande annulée' : ($commandeRemboursee ? 'Commande remboursée' : $etapesSuivi[$etapeSuivi]) ?></h3>
                                            <time datetime="<?= Html::echapper($commande['created_at']) ?>"><?= Html::echapper($dateClientLisible($commande['created_at'])) ?></time>
                                        </div>
                                        <div class="client-order-total">
                                            <strong><?= number_format((float) $commande['montant_total'], 0, ',', ' ') ?> <?= Html::echapper($commande['devise']) ?></strong>
                                            <span><?= Html::echapper($modePaiementClient) ?></span>
                                        </div>
                                    </header>

                                    <?php if (!empty($commande['livraison_id']) && !$suiviTermine): ?>
                                        <ol class="client-order-tracking" aria-label="Suivi de la livraison">
                                            <?php foreach ($etapesSuivi as $index => $etape): ?>
                                                <li class="<?= $index < $etapeSuivi ? 'is-complete' : ($index === $etapeSuivi ? 'is-current' : '') ?>" <?= $index === $etapeSuivi ? 'aria-current="step"' : '' ?>>
                                                    <span><?= Html::echapper($etape) ?></span>
                                                </li>
                                            <?php endforeach; ?>
                                        </ol>
                                        <?php if (!empty($commande['numero_suivi'])): ?>
                                            <p class="client-order-carrier">Référence de suivi : <strong><?= Html::echapper($commande['numero_suivi']) ?></strong></p>
                                        <?php endif; ?>
                                    <?php elseif (empty($commande['livraison_id']) && !$suiviTermine): ?>
                                        <p class="client-order-digital">Cette commande ne nécessite pas de livraison.</p>
                                    <?php endif; ?>

                                    <?php if (!empty($commande['articles'])): ?>
                                        <ul class="client-order-products">
                                            <?php foreach ($commande['articles'] as $article): ?>
                                                <li>
                                                    <?php if (!empty($article['chemin_image'])): ?>
                                                        <img src="<?= Html::echapper(Html::url($article['chemin_image'])) ?>" alt="<?= Html::echapper($article['texte_alternatif'] ?: $article['nom_produit']) ?>" loading="lazy">
                                                    <?php else: ?>
                                                        <span class="client-order-product-placeholder" aria-hidden="true"><i class="bi bi-box-seam"></i></span>
                                                    <?php endif; ?>
                                                    <span class="client-order-product-copy">
                                                        <strong><?= Html::echapper($article['nom_produit']) ?></strong>
                                                        <small>Quantité : <?= (int) $article['quantite'] ?> · <?= number_format((float) $article['prix_unitaire'], 0, ',', ' ') ?> <?= Html::echapper($commande['devise']) ?> / article</small>
                                                    </span>
                                                    <strong class="client-order-product-total"><?= number_format((float) $article['total_ligne'], 0, ',', ' ') ?> <?= Html::echapper($commande['devise']) ?></strong>
                                                </li>
                                            <?php endforeach; ?>
                                        </ul>
                                    <?php endif; ?>

                                    <footer class="client-order-actions">
                                        <div class="client-document-actions">
                                            <?php if ($commande['statut_paiement'] === 'paye'): ?>
                                                <a href="<?= Html::echapper(Html::url($urlDocumentCommande . '/facture')) ?>">Voir / imprimer la facture</a>
                                                <a href="<?= Html::echapper(Html::url($urlDocumentCommande . '/facture/telecharger')) ?>">Télécharger le PDF</a>
                                            <?php elseif (!$commandeAnnulee && in_array($commande['statut_paiement'], ['en_attente', 'echoue', 'partiel'], true)): ?>
                                                <a href="<?= Html::echapper(Html::url($urlDocumentCommande . '/proforma')) ?>">Voir la proforma</a>
                                                <a href="<?= Html::echapper(Html::url($urlDocumentCommande . '/proforma/telecharger')) ?>">Télécharger le PDF</a>
                                            <?php endif; ?>
                                        </div>
                                        <?php if (!empty($commande['statut_retour'])): ?>
                                            <span class="client-status"><?= Html::echapper(ucfirst(str_replace('_', ' ', $commande['statut_retour']))) ?></span>
                                        <?php elseif ($commande['statut'] === 'livree' && $commande['statut_paiement'] === 'paye'): ?>
                                            <details class="client-order-return">
                                                <summary>Demander un retour</summary>
                                                <form action="<?= Html::echapper(Html::url('/client/commande/retour')) ?>" method="post">
                                                    <input type="hidden" name="_jeton_csrf" value="<?= Html::echapper($jetonCsrf) ?>">
                                                    <input type="hidden" name="numero_commande" value="<?= Html::echapper($commande['numero_commande']) ?>">
                                                    <label>Motif de la demande<textarea name="motif" minlength="5" maxlength="3000" rows="3" required></textarea></label>
                                                    <button class="button button-dark" type="submit">Transmettre la demande</button>
                                                    <small>La demande sera examinée. Son envoi ne confirme ni retour accepté ni remboursement.</small>
                                                </form>
                                            </details>
                                        <?php endif; ?>
                                    </footer>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p class="client-empty-state">Aucune commande n’est encore associée à votre compte.</p>
                        <a class="client-inline-link" href="<?= Html::echapper(Html::url('/boutique')) ?>">Découvrir la boutique <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
                    <?php endif; ?>
                </section>

            </div>

            <section class="client-panel client-deadlines-panel" aria-labelledby="client-deadlines-title">
                <div class="client-panel-heading"><div><span class="client-panel-icon is-leaf"><i class="bi bi-calendar2-check" aria-hidden="true"></i></span><h2 id="client-deadlines-title">Mes prochaines échéances</h2></div><a class="client-inline-link" href="#mes-rendez-vous">Tout voir <i class="bi bi-arrow-right" aria-hidden="true"></i></a></div>
                <?php
                $prochainRendezVous = $rendezVousAVenir[0] ?? null;
                $prochaineFormation = null;
                foreach ($formationsInscrites as $formationInscrite) {
                    if (!empty($formationInscrite['date_debut']) && strtotime($formationInscrite['date_debut']) >= time()) {
                        $prochaineFormation = $formationInscrite;
                        break;
                    }
                }
                ?>
                <?php if ($prochainRendezVous || $prochaineFormation): ?>
                    <div class="client-deadline-list">
                        <?php if ($prochaineFormation): ?><article><span class="client-deadline-date"><strong><?= Html::echapper(date('d', strtotime($prochaineFormation['date_debut']))) ?></strong><small><?= Html::echapper(date('M', strtotime($prochaineFormation['date_debut']))) ?></small></span><span><strong>Formation · <?= Html::echapper($prochaineFormation['titre']) ?></strong><small><?= Html::echapper($dateClientLisible($prochaineFormation['date_debut'])) ?> · <?= Html::echapper(ucfirst(str_replace('_', ' ', $prochaineFormation['statut']))) ?></small></span><a href="#mes-formations" aria-label="Voir mes formations"><i class="bi bi-arrow-right" aria-hidden="true"></i></a></article><?php endif; ?>
                        <?php if ($prochainRendezVous): ?><article><span class="client-deadline-date"><strong><?= Html::echapper(date('d', strtotime($prochainRendezVous['date_debut']))) ?></strong><small><?= Html::echapper(date('M', strtotime($prochainRendezVous['date_debut']))) ?></small></span><span><strong>Rendez-vous · <?= Html::echapper($prochainRendezVous['titre']) ?></strong><small><?= Html::echapper($dateClientLisible($prochainRendezVous['date_debut'])) ?><?= !empty($prochainRendezVous['lieu']) ? ' · ' . Html::echapper($prochainRendezVous['lieu']) : '' ?></small></span><a href="#mes-rendez-vous" aria-label="Voir mes rendez-vous"><i class="bi bi-arrow-right" aria-hidden="true"></i></a></article><?php endif; ?>
                    </div>
                <?php else: ?>
                    <p class="client-empty-state">Aucune formation ou inscription à venir pour le moment.</p>
                <?php endif; ?>
            </section>

            <div class="client-dashboard-lower-grid">
                <section class="client-panel" id="mes-formations">
                    <div class="client-panel-heading"><div><span class="client-panel-icon is-academy"><i class="bi bi-mortarboard" aria-hidden="true"></i></span><h2>Mes formations</h2></div><a class="client-inline-link" href="<?= Html::echapper(Html::url('/formations')) ?>">Explorer <i class="bi bi-arrow-right" aria-hidden="true"></i></a></div>
                    <?php if ($formationsInscrites): ?><div class="client-list"><?php foreach ($formationsInscrites as $formation): ?><article><span><strong><?= Html::echapper($formation['titre']) ?></strong><small><?= Html::echapper($formation['date_debut'] ? $dateClientLisible($formation['date_debut']) : 'Session à venir') ?> · <?= Html::echapper(ucfirst(str_replace('_', ' ', $formation['statut']))) ?></small></span><?php if ($formation['statut'] === 'confirmee'): ?><a href="<?= Html::echapper(Html::url('/client/formation/' . $formation['slug'])) ?>" aria-label="Continuer la formation"><i class="bi bi-arrow-right" aria-hidden="true"></i></a><?php endif; ?></article><?php endforeach; ?></div><?php else: ?><p class="client-empty-state">Aucune formation n’est associée à votre compte pour le moment.</p><?php endif; ?>
                </section>
                <section class="client-panel" id="mes-rendez-vous">
                    <div class="client-panel-heading"><div><span class="client-panel-icon is-gold"><i class="bi bi-calendar-event" aria-hidden="true"></i></span><h2>Mes rendez-vous</h2></div><a class="client-inline-link" href="<?= Html::echapper(Html::url('/evenements')) ?>">Découvrir <i class="bi bi-arrow-right" aria-hidden="true"></i></a></div>
                    <?php if ($rendezVous): ?><div class="client-list"><?php foreach ($rendezVous as $rendezVousClient): ?><article><span><strong><?= Html::echapper($rendezVousClient['titre']) ?></strong><small><?= Html::echapper($dateClientLisible($rendezVousClient['date_debut'])) ?><?= !empty($rendezVousClient['lieu']) ? ' · ' . Html::echapper($rendezVousClient['lieu']) : '' ?></small></span><span class="client-status"><?= Html::echapper(ucfirst(str_replace('_', ' ', $rendezVousClient['statut_inscription']))) ?></span></article><?php endforeach; ?></div><?php else: ?><p class="client-empty-state">Vous n’avez pas encore de rendez-vous réservé.</p><?php endif; ?>
                </section>
            </div>

            <section class="client-panel" id="preferences-communication" aria-labelledby="preferences-communication-title">
                <div class="client-panel-heading">
                    <div><span class="client-panel-icon is-leaf"><i class="bi bi-envelope-check" aria-hidden="true"></i></span><h2 id="preferences-communication-title">Mes préférences de communication</h2></div>
                </div>
                <p class="client-empty-state">Les messages nécessaires à votre compte, vos commandes et vos inscriptions restent séparés des communications commerciales.</p>
                <form action="<?= Html::echapper(Html::url('/client/preferences-communication')) ?>" method="post" class="client-communication-preferences">
                    <input type="hidden" name="_jeton_csrf" value="<?= Html::echapper($jetonCsrf) ?>">
                    <?php foreach (($preferencesEmail ?? []) as $categorieEmail => $preferenceEmail): ?>
                        <label class="client-preference-option">
                            <input type="checkbox" name="preferences[<?= Html::echapper($categorieEmail) ?>]" value="1" <?= !empty($preferenceEmail['actif']) ? 'checked' : '' ?>>
                            <span><?= Html::echapper($preferenceEmail['libelle']) ?></span>
                        </label>
                    <?php endforeach; ?>
                    <button class="button button-dark" type="submit">Enregistrer mes préférences</button>
                </form>
            </section>

            <section class="client-panel" id="mes-avis">
                <div class="client-panel-heading"><div><span class="client-panel-icon is-gold"><i class="bi bi-star-fill" aria-hidden="true"></i></span><h2>Mes avis</h2></div><a class="client-inline-link" href="<?= Html::echapper(Html::url('/boutique')) ?>">Voir la boutique <i class="bi bi-arrow-right" aria-hidden="true"></i></a></div>
                <?php if ($avisClient): ?><div class="client-review-grid"><?php foreach ($avisClient as $avis): ?><article><div><strong><?= Html::echapper($avis['produit_nom']) ?></strong><span class="client-review-rating" aria-label="Note : <?= (int) $avis['note'] ?> sur 5"><?= str_repeat('★', (int) $avis['note']) ?><?= str_repeat('☆', 5 - (int) $avis['note']) ?></span></div><?php if (!empty($avis['commentaire'])): ?><p><?= Html::echapper($avis['commentaire']) ?></p><?php endif; ?><small><?= Html::echapper($dateClientLisible($avis['created_at'])) ?> · <?= Html::echapper(ucfirst(str_replace('_', ' ', $avis['statut']))) ?></small></article><?php endforeach; ?></div><?php else: ?><p class="client-empty-state">Vous n’avez pas encore déposé d’avis sur un produit.</p><?php endif; ?>
            </section>

            <div class="client-dashboard-lower-grid">
                <section class="client-panel" id="mes-livres">
                    <div class="client-panel-heading"><div><span class="client-panel-icon"><i class="bi bi-book-half" aria-hidden="true"></i></span><h2>Mes livres numériques</h2></div><a class="client-inline-link" href="<?= Html::echapper(Html::url('/bibliotheque')) ?>">Bibliothèque <i class="bi bi-arrow-right" aria-hidden="true"></i></a></div>
                    <?php if ($livres): ?><div class="client-list"><?php foreach ($livres as $livre): ?><article><span><strong><?= Html::echapper($livre['titre']) ?></strong><small><?= Html::echapper($livre['auteur']) ?> · Accès actif</small></span><span><a class="client-inline-link" href="<?= Html::echapper(Html::url('/livre/' . rawurlencode($livre['slug']) . '/lire')) ?>">Lire</a> · <a class="client-inline-link" href="<?= Html::echapper(Html::url('/livre/' . rawurlencode($livre['slug']) . '/telecharger')) ?>">Télécharger</a></span></article><?php endforeach; ?></div><?php else: ?><p class="client-empty-state">Aucun livre numérique n’est associé à votre compte.</p><?php endif; ?>
                </section>
                <section class="client-panel" id="mes-avantages">
                    <div class="client-panel-heading"><div><span class="client-panel-icon is-leaf"><i class="bi bi-award" aria-hidden="true"></i></span><h2>Fidélité et attestations</h2></div></div>
                    <p class="client-loyalty-points"><strong><?= (int) $pointsFidelite ?></strong> point(s) de fidélité</p>
                    <?php if ($attestations): ?><ul class="client-plain-list"><?php foreach ($attestations as $attestation): ?><li><?= Html::echapper($attestation['formation_titre']) ?> <span><?= Html::echapper($attestation['numero_attestation']) ?></span></li><?php endforeach; ?></ul><?php else: ?><p class="client-empty-state">Aucune attestation disponible pour le moment.</p><?php endif; ?>
                    <?php if ($abonnementsClient): ?><h3>Mes abonnements</h3><ul class="client-plain-list"><?php foreach ($abonnementsClient as $abonnement): ?><li><?= Html::echapper($abonnement['formule_nom']) ?> <span><?= Html::echapper(ucfirst(str_replace('_', ' ', $abonnement['statut']))) ?> · fin le <?= Html::echapper($dateClientLisible($abonnement['date_fin'])) ?></span></li><?php endforeach; ?></ul><?php endif; ?>
                </section>
            </div>

            <?php if ($reclamations): ?>
                <section class="client-panel" id="mes-reclamations">
                    <div class="client-panel-heading"><div><span class="client-panel-icon"><i class="bi bi-chat-left-text" aria-hidden="true"></i></span><h2>Mes demandes d’assistance</h2></div><a class="client-inline-link" href="<?= Html::echapper(Html::url('/contact')) ?>">Contacter l’équipe <i class="bi bi-arrow-right" aria-hidden="true"></i></a></div>
                    <ul class="client-plain-list"><?php foreach ($reclamations as $reclamation): ?><li><?= Html::echapper($reclamation['sujet']) ?> <span><?= Html::echapper(ucfirst(str_replace('_', ' ', $reclamation['statut']))) ?></span></li><?php endforeach; ?></ul>
                </section>
            <?php endif; ?>
        </div>
    </div>
</main>
