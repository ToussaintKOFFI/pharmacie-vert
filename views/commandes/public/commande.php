<?php

use App\Helpers\Html;

require dirname(__DIR__, 2) . '/partials/header-public.php';
$estClientConnecte = is_array($profilClient ?? null);
$adresseParDefautCheckout = null;
foreach (($adressesLivraison ?? []) as $adresseCheckout) {
    if (!empty($adresseCheckout['adresse_par_defaut'])) {
        $adresseParDefautCheckout = $adresseCheckout;
        break;
    }
}
$adresseInitialeCheckout = $adresseParDefautCheckout ?? (($adressesLivraison ?? [])[0] ?? null);
$nomProfilCheckout = trim((string) (($profilClient['prenom'] ?? '') . ' ' . ($profilClient['nom'] ?? '')));
$nomInitialCheckout = (string) ($adresseInitialeCheckout['nom_destinataire'] ?? $nomProfilCheckout);
$telephoneInitialCheckout = (string) ($adresseInitialeCheckout['telephone'] ?? ($profilClient['telephone'] ?? ''));
?>
<main class="checkout-page" id="contenu">
    <div class="container checkout-page__container">
        <p class="eyebrow">Finalisation sécurisée</p>
        <h1><?= $livraisonRequise ? 'Où livrer votre commande ?' : 'Vos coordonnées' ?></h1>
        <p class="checkout-page__intro">
            <?php if ($estClientConnecte && $livraisonRequise): ?>Choisissez une adresse enregistrée ou utilisez votre position actuelle.<?php elseif ($livraisonRequise): ?>Renseignez l’adresse du destinataire avant le paiement pour calculer les frais de livraison.<?php else: ?>Votre panier numérique ne nécessite pas d’adresse de livraison.<?php endif; ?>
        </p>
        <?php if ($checkoutOuvert && !$waveActive && $livraisonRequise): ?>
            <p class="checkout-page__note">Le paiement se fera à la livraison. Le montant total sera remis au livreur à la réception.</p>
        <?php elseif ($checkoutOuvert): ?>
            <?php if ($livraisonRequise): ?>
                <p class="checkout-page__note">La zone desservie et les frais sont vérifiés côté serveur avant le paiement.</p>
            <?php else: ?>
                <p class="checkout-page__note">Aucun frais de livraison ne sera ajouté à cette commande.</p>
            <?php endif; ?>
        <?php else: ?>
            <p role="status">La prise de commande est temporairement indisponible. Votre panier est conservé.</p>
        <?php endif; ?>
        <form class="checkout-form" method="post" action="<?= Html::echapper(Html::url('/commande/creer')) ?>">
            <input type="hidden" name="_jeton_csrf" value="<?= Html::echapper($jetonCsrf) ?>">
            <?php if ($estClientConnecte && $livraisonRequise && $adressesLivraison): ?>
                <fieldset class="checkout-address-picker">
                    <legend>Adresse enregistrée</legend>
                    <div class="checkout-address-list">
                        <?php foreach ($adressesLivraison as $adresseCheckout): ?>
                            <?php
                            $selectionnee = (int) $adresseCheckout['id'] === (int) ($adresseInitialeCheckout['id'] ?? 0);
                            $resumeLieuAdresse = implode(' · ', array_filter([
                                $adresseCheckout['quartier'] ?? null,
                                $adresseCheckout['commune'] ?? null,
                                $adresseCheckout['ville'] ?? null,
                                $adresseCheckout['pays'] ?? null,
                            ]));
                            ?>
                            <label class="checkout-address-option">
                                <input type="radio" name="adresse_id" value="<?= (int) $adresseCheckout['id'] ?>" data-checkout-address-choice data-pays="<?= Html::echapper($adresseCheckout['pays']) ?>" data-ville="<?= Html::echapper($adresseCheckout['ville']) ?>" data-commune="<?= Html::echapper($adresseCheckout['commune'] ?? '') ?>" data-quartier="<?= Html::echapper($adresseCheckout['quartier'] ?? '') ?>" data-nom="<?= Html::echapper($adresseCheckout['nom_destinataire']) ?>" data-telephone="<?= Html::echapper($adresseCheckout['telephone']) ?>" <?= $selectionnee ? 'checked' : '' ?>>
                                <span class="checkout-address-option__copy">
                                    <strong><?= Html::echapper($adresseCheckout['nom_destinataire']) ?><?= !empty($adresseCheckout['adresse_par_defaut']) ? ' · Adresse par défaut' : '' ?></strong>
                                    <small><?= Html::echapper(implode(' · ', array_filter([$adresseCheckout['adresse_complete'] ?? null, $resumeLieuAdresse, $adresseCheckout['telephone'] ?? null]))) ?></small>
                                </span>
                                <span class="checkout-address-option__check" aria-hidden="true"><i class="bi bi-check2"></i></span>
                            </label>
                        <?php endforeach; ?>
                        <label class="checkout-address-option checkout-address-option--new">
                            <input type="radio" name="adresse_id" value="nouvelle" data-checkout-address-choice data-nom="<?= Html::echapper($nomProfilCheckout) ?>" data-telephone="<?= Html::echapper($profilClient['telephone'] ?? '') ?>" <?= $adresseInitialeCheckout === null ? 'checked' : '' ?>>
                            <span class="checkout-address-option__copy"><strong>Utiliser une nouvelle adresse</strong><small>Saisir une adresse ou retrouver le lieu avec ma position.</small></span>
                            <span class="checkout-address-option__check" aria-hidden="true"><i class="bi bi-check2"></i></span>
                        </label>
                    </div>
                </fieldset>
            <?php elseif ($estClientConnecte && $livraisonRequise): ?>
                <input type="hidden" name="adresse_id" value="nouvelle">
            <?php endif; ?>
            <div class="checkout-form__contact">
                <label>Nom complet<input name="nom" value="<?= Html::echapper($nomInitialCheckout) ?>" <?= $adresseInitialeCheckout !== null ? 'readonly' : '' ?> required maxlength="150" autocomplete="name"></label>
                <label>Adresse e-mail<input name="email" type="email" value="<?= Html::echapper($profilClient['email'] ?? '') ?>" required maxlength="150" autocomplete="email"></label>
                <label>Téléphone<input name="telephone" type="tel" value="<?= Html::echapper($telephoneInitialCheckout) ?>" <?= $adresseInitialeCheckout !== null ? 'readonly' : '' ?> required maxlength="30" autocomplete="tel"></label>
            </div>
            <?php if ($livraisonRequise): ?>
                <?php if ($estClientConnecte && $adressesLivraison): ?><div class="checkout-new-address" data-nouvelle-adresse><?php endif; ?>
                    <?php if ($estClientConnecte): ?>
                        <button class="checkout-location-button" type="button" data-utiliser-position data-geocodage-url="<?= Html::echapper(Html::url('/api/geolocalisation/adresse')) ?>"><i class="bi bi-crosshair" aria-hidden="true"></i> Utiliser ma position actuelle</button>
                    <?php endif; ?>
                    <?php if (!$estClientConnecte): ?>
                        <button class="checkout-location-button" type="button" data-utiliser-position data-geocodage-url="<?= Html::echapper(Html::url('/api/geolocalisation/adresse')) ?>"><i class="bi bi-crosshair" aria-hidden="true"></i> Détecter mon adresse</button>
                    <?php endif; ?>
                    <p class="checkout-location-feedback" data-position-feedback aria-live="polite"></p>
                    <a class="checkout-map-link" data-position-map href="#" target="_blank" rel="noopener noreferrer" hidden>Vérifier le point sur Google Maps</a>
                    <div class="checkout-address-fields">
                        <label>Adresse et numéro<input name="adresse" required minlength="5" maxlength="1000" autocomplete="street-address" value="<?= Html::echapper($adresseInitialeCheckout['adresse_complete'] ?? '') ?>"></label>
                        <label>Quartier<input name="quartier" maxlength="150" autocomplete="address-level3" value="<?= Html::echapper($adresseInitialeCheckout['quartier'] ?? '') ?>"></label>
                        <label>Pays<input name="pays" required maxlength="100" autocomplete="country-name" value="<?= Html::echapper($adresseInitialeCheckout['pays'] ?? "Côte d'Ivoire") ?>"></label>
                        <label>Ville<input name="ville" required maxlength="120" autocomplete="address-level2" value="<?= Html::echapper($adresseInitialeCheckout['ville'] ?? '') ?>"></label>
                        <label>Commune<input name="commune" required maxlength="120" autocomplete="address-level3" value="<?= Html::echapper($adresseInitialeCheckout['commune'] ?? '') ?>"></label>
                        <label>Code postal <span>(facultatif)</span><input name="code_postal" maxlength="20" autocomplete="postal-code" value="<?= Html::echapper($adresseInitialeCheckout['code_postal'] ?? '') ?>"></label>
                    </div>
                    <input type="hidden" name="latitude" value="<?= Html::echapper((string) ($adresseInitialeCheckout['latitude'] ?? '')) ?>">
                    <input type="hidden" name="longitude" value="<?= Html::echapper((string) ($adresseInitialeCheckout['longitude'] ?? '')) ?>">
                    <input type="hidden" name="google_place_id" value="<?= Html::echapper((string) ($adresseInitialeCheckout['google_place_id'] ?? '')) ?>">
                    <?php if ($estClientConnecte): ?>
                        <label class="checkout-save-address"><input type="checkbox" name="enregistrer_adresse" value="1"> Enregistrer cette adresse dans mon profil pour mes prochains achats</label>
                    <?php endif; ?>
                <?php if ($estClientConnecte && $adressesLivraison): ?></div><?php endif; ?>
            <?php endif; ?>
            <label class="checkout-zone-field">Zone de livraison
                <select name="zone_id" <?= $livraisonRequise ? 'required' : '' ?> data-checkout-zone>
                    <option value="" <?= $livraisonRequise ? 'disabled selected' : '' ?>><?= $livraisonRequise ? 'Choisissez votre zone desservie' : 'Sans livraison / uniquement numérique' ?></option>
                    <?php foreach ($zonesLivraison as $zone): ?>
                        <option value="<?= (int) $zone['id'] ?>" data-pays="<?= Html::echapper($zone['pays']) ?>" data-ville="<?= Html::echapper($zone['ville'] ?? '') ?>" data-commune="<?= Html::echapper($zone['commune'] ?? '') ?>" data-quartier="<?= Html::echapper($zone['quartier'] ?? '') ?>">
                            <?= Html::echapper(implode(' · ', array_filter([$zone['quartier'] ?? null, $zone['commune'] ?? null, $zone['ville'] ?? null, $zone['pays'] ?? null])) . ' — ' . number_format((float) $zone['frais_fixes'], 0, ',', ' ') . ' XOF') ?>
                            <?= !empty($zone['delai_estime']) ? ' · délai ' . Html::echapper($zone['delai_estime']) : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <?php if (!$zonesLivraison && $livraisonRequise): ?><p><small>Aucune zone de livraison n’est configurée. Les articles physiques ne peuvent pas être commandés tant qu’une zone et son tarif n’ont pas été validés et activés.</small></p><?php endif; ?>
            <?php if (!$livraisonRequise): ?><input type="hidden" name="adresse" value="Commande numérique uniquement"><?php endif; ?>
            <button class="checkout-submit" type="submit" <?= !$checkoutOuvert || ($livraisonRequise && !$zonesLivraison) ? 'disabled' : '' ?>><?= !$waveActive && $livraisonRequise ? 'Confirmer la commande' : 'Continuer vers le paiement' ?> <i class="bi bi-arrow-right" aria-hidden="true"></i></button>
        </form>
    </div>
</main>
<?php require dirname(__DIR__, 2) . '/partials/footer-public.php'; ?>
