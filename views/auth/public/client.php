<?php

use App\Helpers\Html;

$pageCourante = 'client';
require dirname(__DIR__, 2) . '/partials/header-public.php';
?>
<?php if ($mode === 'tableau-de-bord'): ?>
    <?php require __DIR__ . '/client-dashboard.php'; ?>
<?php else: ?>
    <main class="client-page section-pad" id="contenu">
        <div class="container">
            <section class="client-auth-card">
                <p class="eyebrow"><span class="eyebrow-line"></span> Espace client</p>
                <h1><?= Html::echapper(match ($mode) {
                    'inscription' => 'Créer un compte',
                    'mfa-client' => 'Double authentification',
                    'configuration-mfa-client' => 'Configurer la double authentification',
                    'mot-de-passe-oublie' => 'Récupérer mon compte',
                    'verification-email' => 'Vérifier mon adresse e-mail',
                    'desabonnement-email' => 'Gérer mon abonnement e-mail',
                    default => 'Connexion',
                }) ?></h1>
                <?php if (empty($afficherCodeOtp) && !in_array($mode, ['mfa-client', 'configuration-mfa-client'], true)): ?>
                <p><?= Html::echapper(match ($mode) {
                    'inscription' => 'Créez votre compte pour préparer vos futurs achats.',
                    'mfa-client' => 'Saisissez le code à six chiffres de votre application.',
                    'mot-de-passe-oublie' => !empty($afficherReinitialisation)
                            ? 'Choisissez un nouveau mot de passe pour votre compte.'
                            : 'Saisissez l’adresse courriel associée à votre compte.',
                    'verification-email' => 'Confirmez l’adresse e-mail associée à votre compte.',
                    'desabonnement-email' => 'Confirmez la mise à jour de vos préférences de communication.',
                    default => 'Connectez-vous pour accéder à votre espace client.',
                }) ?></p>
                <?php endif; ?>
                <?php if ($erreurFormulaire !== ''): ?><p class="client-form-error" role="alert"><?= Html::echapper($erreurFormulaire) ?></p><?php endif; ?>
                <?php if ($messageFormulaire !== ''): ?><p class="admin-success" role="status"><?= Html::echapper($messageFormulaire) ?></p><?php endif; ?>
                <?php if ($mode === 'mfa-client'): ?>
                    <form action="<?= Html::echapper(Html::url('/client/mfa')) ?>" method="post" class="client-mfa-form">
                        <input type="hidden" name="_jeton_csrf" value="<?= Html::echapper($jetonCsrf) ?>">
                        <label class="client-security-field">Code à six chiffres
                            <input name="code" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required>
                        </label>
                        <button class="client-security-submit" type="submit">Valider le code</button>
                    </form>
                <?php elseif ($mode === 'configuration-mfa-client'): ?>
                    <p>Scannez ce code QR avec votre application d’authentification.</p>
                    <img class="client-mfa-qr" src="<?= Html::echapper($qrMfaClient) ?>" alt="Code QR pour configurer la double authentification">
                    <p>Configuration manuelle : <strong><?= Html::echapper($secretMfaClient) ?></strong></p>
                    <form action="<?= Html::echapper(Html::url('/client/securite/mfa/activer')) ?>" method="post" class="client-mfa-form">
                        <input type="hidden" name="_jeton_csrf" value="<?= Html::echapper($jetonCsrf) ?>">
                        <label class="client-security-field">Code à six chiffres de l’application
                            <input name="code" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required>
                        </label>
                        <button class="client-security-submit" type="submit">Activer la double authentification</button>
                    </form>
                    <p class="client-auth-switch"><a href="<?= Html::echapper(Html::url('/client#securite-et-connexion')) ?>">Retour au profil</a></p>
                <?php elseif ($mode === 'desabonnement-email'): ?>
                    <?php if ($messageFormulaire === '' && !empty($jetonDesabonnement)): ?>
                        <p>Cette action désabonnera l’adresse <?= Html::echapper($preferenceDesabonnement['email'] ?? '') ?> de la catégorie « <?= Html::echapper($preferenceDesabonnement['categorie'] ?? '') ?> ».</p>
                        <form action="<?= Html::echapper(Html::url('/communications/desabonnement')) ?>" method="post">
                            <input type="hidden" name="_jeton_csrf" value="<?= Html::echapper($jetonCsrf) ?>">
                            <input type="hidden" name="jeton" value="<?= Html::echapper($jetonDesabonnement) ?>">
                            <button class="button button-dark" type="submit">Confirmer mon désabonnement</button>
                        </form>
                    <?php endif; ?>
                <?php elseif ($mode === 'verification-email'): ?>
                    <?php if ($messageFormulaire === '' && !empty($jetonVerification)): ?>
                        <form action="<?= Html::echapper(Html::url('/client/verifier-email')) ?>" method="post">
                            <input type="hidden" name="_jeton_csrf" value="<?= Html::echapper($jetonCsrf) ?>">
                            <input type="hidden" name="jeton" value="<?= Html::echapper($jetonVerification) ?>">
                            <button class="button button-dark" type="submit">Vérifier mon adresse e-mail</button>
                        </form>
                    <?php endif; ?>
                    <p class="client-auth-switch"><a href="<?= Html::echapper(Html::url('/client/connexion')) ?>">Retour à la connexion</a></p>
                <?php elseif ($mode === 'inscription'): ?>
                    <?php if (\App\Services\GoogleOAuthService::estConfigure()): ?>
                        <a class="button button-light client-google-button" href="<?= Html::echapper(Html::url('/auth/google')) ?>">
                            <svg class="client-google-button__icon" aria-hidden="true" focusable="false" viewBox="0 0 48 48">
                                <path fill="#4285F4" d="M47.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h13.47a11.5 11.5 0 0 1-4.99 7.54l7.3 5.66c4.26-3.92 6.72-9.7 6.72-17.67Z"/>
                                <path fill="#34A853" d="M24 48c6.84 0 12.57-2.27 16.76-6.14l-7.3-5.66c-2.02 1.36-4.6 2.17-9.46 2.17-7.25 0-13.4-4.9-15.6-11.5l-7.55 5.83C5.03 41.7 13.82 48 24 48Z"/>
                                <path fill="#FBBC05" d="M8.4 26.87a14.5 14.5 0 0 1 0-5.74L.85 15.3a24 24 0 0 0 0 27.4l7.55-5.83a14.5 14.5 0 0 1 0-10Z"/>
                                <path fill="#EA4335" d="M24 9.5c4.15 0 7.87 1.43 10.8 4.25l7.2-7.2C37.64 2.4 31.3 0 24 0 13.82 0 5.03 6.3.85 15.3l7.55 5.83C10.6 14.4 16.75 9.5 24 9.5Z"/>
                            </svg>
                            <span>Créer un compte avec Google</span>
                        </a>
                        <p class="client-auth-switch">ou créez un compte avec votre adresse courriel</p>
                    <?php endif; ?>
                    <form action="<?= Html::echapper(Html::url('/client/inscription')) ?>" method="post">
                        <input type="hidden" name="_jeton_csrf" value="<?= Html::echapper($jetonCsrf) ?>">
                        <label>Prénom<input type="text" name="prenom" maxlength="100" autocomplete="given-name" required></label>
                        <label>Nom<input type="text" name="nom" maxlength="100" autocomplete="family-name" required></label>
                        <label>Adresse courriel<input type="email" name="email" maxlength="150" autocomplete="email" value="<?= Html::echapper($emailReinitialisation ?? '') ?>" required></label>
                        <label>Téléphone (facultatif)<input type="tel" name="telephone" maxlength="30" autocomplete="tel"></label>
                        <label>Mot de passe<input type="password" name="mot_de_passe" minlength="8" maxlength="200" autocomplete="new-password" required></label>
                        <button class="button button-dark" type="submit">Créer mon compte</button>
                    </form>
                    <p class="client-auth-switch">Vous avez déjà un compte ? <a href="<?= Html::echapper(Html::url('/client/connexion')) ?>">Se connecter</a></p>
                <?php elseif ($mode === 'mot-de-passe-oublie'): ?>
                    <?php if (!empty($afficherReinitialisation)): ?>
                        <form action="<?= Html::echapper(Html::url('/client/mot-de-passe-reinitialiser')) ?>" method="post" class="client-reset-password-form">
                            <input type="hidden" name="_jeton_csrf" value="<?= Html::echapper($jetonCsrf) ?>">
                            <label>Nouveau mot de passe
                                <span class="client-password-input-wrap">
                                    <input id="client-reset-password-new" type="password" name="nouveau_mot_de_passe" minlength="8" maxlength="72" autocomplete="new-password" data-password-field data-password-strength-input required>
                                    <button class="client-password-visibility" type="button" data-password-toggle="client-reset-password-new" aria-controls="client-reset-password-new" aria-label="Afficher le nouveau mot de passe" aria-pressed="false" hidden>Afficher</button>
                                </span>
                            </label>
                            <label>Confirmer le mot de passe
                                <span class="client-password-input-wrap">
                                    <input id="client-reset-password-confirm" type="password" name="confirmation_mot_de_passe" minlength="8" maxlength="72" autocomplete="new-password" data-password-field required>
                                    <button class="client-password-visibility" type="button" data-password-toggle="client-reset-password-confirm" aria-controls="client-reset-password-confirm" aria-label="Afficher la confirmation du mot de passe" aria-pressed="false" hidden>Afficher</button>
                                </span>
                            </label>
                            <div class="client-password-strength" data-password-strength role="meter" aria-label="Robustesse du mot de passe" aria-valuemin="0" aria-valuemax="4" aria-valuenow="0"><span data-password-strength-fill></span></div>
                            <p class="client-password-strength-label" data-password-strength-label aria-live="polite">Robustesse du mot de passe</p>
                            <button class="button button-dark" type="submit">Enregistrer mon nouveau mot de passe</button>
                        </form>
                    <?php elseif (!empty($afficherCodeOtp)): ?>
                        <form action="<?= Html::echapper(Html::url('/client/mot-de-passe-verifier-code')) ?>" method="post" data-otp-form>
                            <input type="hidden" name="_jeton_csrf" value="<?= Html::echapper($jetonCsrf) ?>">
                            <fieldset class="otp-digit-group">
                                <legend>Code de vérification</legend>
                                <div class="otp-digit-row">
                                    <?php for ($chiffreOtp = 0; $chiffreOtp < 6; $chiffreOtp++): ?>
                                        <input class="otp-digit" type="text" name="code_otp[]" inputmode="numeric" pattern="[0-9]" maxlength="1" aria-label="Chiffre <?= $chiffreOtp + 1 ?> du code" autocomplete="<?= $chiffreOtp === 0 ? 'one-time-code' : 'off' ?>" data-otp-digit required>
                                    <?php endfor; ?>
                                </div>
                            </fieldset>
                            <button class="button button-dark" type="submit">Vérifier le code</button>
                        </form>
                        <p class="client-auth-switch"><a href="<?= Html::echapper(Html::url('/client/mot-de-passe-oublie')) ?>">Modifier l’adresse ou demander un nouveau code</a></p>
                    <?php else: ?>
                        <form action="<?= Html::echapper(Html::url('/client/mot-de-passe-oublie')) ?>" method="post">
                            <input type="hidden" name="_jeton_csrf" value="<?= Html::echapper($jetonCsrf) ?>">
                            <label>Adresse courriel<input type="email" name="email" maxlength="150" autocomplete="email" required></label>
                            <button class="button button-dark" type="submit">Envoyer un code</button>
                        </form>
                    <?php endif; ?>
                    <p class="client-auth-switch"><a href="<?= Html::echapper(Html::url('/client/connexion')) ?>">Retour à la connexion</a></p>
                <?php else: ?>
                    <?php if (\App\Services\GoogleOAuthService::estConfigure()): ?>
                        <a class="button button-light client-google-button" href="<?= Html::echapper(Html::url('/auth/google')) ?>">
                            <svg class="client-google-button__icon" aria-hidden="true" focusable="false" viewBox="0 0 48 48">
                                <path fill="#4285F4" d="M47.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h13.47a11.5 11.5 0 0 1-4.99 7.54l7.3 5.66c4.26-3.92 6.72-9.7 6.72-17.67Z"/>
                                <path fill="#34A853" d="M24 48c6.84 0 12.57-2.27 16.76-6.14l-7.3-5.66c-2.02 1.36-4.6 2.17-9.46 2.17-7.25 0-13.4-4.9-15.6-11.5l-7.55 5.83C5.03 41.7 13.82 48 24 48Z"/>
                                <path fill="#FBBC05" d="M8.4 26.87a14.5 14.5 0 0 1 0-5.74L.85 15.3a24 24 0 0 0 0 27.4l7.55-5.83a14.5 14.5 0 0 1 0-10Z"/>
                                <path fill="#EA4335" d="M24 9.5c4.15 0 7.87 1.43 10.8 4.25l7.2-7.2C37.64 2.4 31.3 0 24 0 13.82 0 5.03 6.3.85 15.3l7.55 5.83C10.6 14.4 16.75 9.5 24 9.5Z"/>
                            </svg>
                            <span>Continuer avec Google</span>
                        </a>
                        <p class="client-auth-switch">ou connectez-vous avec votre adresse courriel</p>
                    <?php endif; ?>
                    <form action="<?= Html::echapper(Html::url('/client/connexion')) ?>" method="post">
                        <input type="hidden" name="_jeton_csrf" value="<?= Html::echapper($jetonCsrf) ?>">
                        <label>Adresse courriel<input type="email" name="email" maxlength="150" autocomplete="email" required></label>
                        <label>Mot de passe<input type="password" name="mot_de_passe" maxlength="200" autocomplete="current-password" required></label>
                        <button class="button button-dark" type="submit">Se connecter</button>
                    </form>
                    <p class="client-auth-switch"><a href="<?= Html::echapper(Html::url('/client/mot-de-passe-oublie')) ?>">Mot de passe oublié ?</a></p>
                    <p class="client-auth-switch">Pas encore de compte ? <a href="<?= Html::echapper(Html::url('/client/inscription')) ?>">Créer un compte</a></p>
                <?php endif; ?>
            </section>
        </div>
    </main>
<?php endif; ?>
<?php require dirname(__DIR__, 2) . '/partials/footer-public.php'; ?>
