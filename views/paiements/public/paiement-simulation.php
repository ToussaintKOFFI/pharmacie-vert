<?php

use App\Helpers\Html;

require dirname(__DIR__, 2) . '/partials/header-public.php';
$paiementLivraison = ($commande['methode_paiement'] ?? null) === 'paiement_livraison';
$paiementNonConfirme = !$paiementLivraison && $commande['statut_paiement'] === 'simule';
$reussieWave = !$paiementLivraison && $commande['statut_paiement'] === 'paye';
$paiementLivraisonConfirme = $paiementLivraison && $commande['statut_paiement'] === 'paye';
$peutPayer = in_array($commande['statut_paiement'], ['en_attente', 'echoue'], true);
$urlDocumentCommande = '/client/commande/' . rawurlencode((string) $commande['numero_commande']);
?>
<main class="payment-simulation-page" id="contenu">
    <div class="container payment-simulation-container">
        <a class="payment-simulation-back" href="<?= Html::echapper(Html::url('/client#mes-commandes')) ?>">← Retour à mon espace</a>

        <div class="payment-simulation-layout">
            <section class="payment-simulation-main">
                <header class="payment-simulation-heading">
                    <p class="payment-simulation-eyebrow">
                        <span aria-hidden="true"></span>
                        <?= $paiementLivraison ? 'Paiement à la livraison' : ($waveActive ? 'Paiement Wave' : 'Paiement de commande') ?>
                    </p>
                    <h1><?= $paiementLivraison ? 'Commande enregistrée' : 'Finaliser le paiement' ?></h1>
                    <p>Commande <strong><?= Html::echapper($commande['numero_commande']) ?></strong></p>
                </header>

                <?php if ($paiementLivraison): ?>
                    <div class="payment-simulation-state <?= $paiementLivraisonConfirme ? 'is-success' : 'is-neutral' ?>" role="status">
                        <span class="payment-simulation-state-icon" aria-hidden="true"><?= $paiementLivraisonConfirme ? '✓' : 'i' ?></span>
                        <div>
                            <strong><?= $paiementLivraisonConfirme ? 'Paiement reçu à la livraison' : 'Paiement à la livraison' ?></strong>
                            <p><?= $paiementLivraisonConfirme ? 'Votre commande est réglée.' : 'Réglez le montant au livreur lorsque vous recevrez votre commande.' ?></p>
                        </div>
                    </div>
                <?php elseif ($reussieWave): ?>
                    <div class="payment-simulation-state is-success" role="status">
                        <span class="payment-simulation-state-icon" aria-hidden="true">✓</span>
                        <div><strong>Paiement confirmé par Wave</strong><p>La commande est payée.</p></div>
                    </div>
                <?php elseif ($paiementNonConfirme): ?>
                    <div class="payment-simulation-state is-neutral" role="status">
                        <span class="payment-simulation-state-icon" aria-hidden="true">i</span>
                        <div><strong>Aucun paiement confirmé</strong><p>Cette commande n’a pas été confirmée par le prestataire. Contactez notre équipe avec votre référence de commande.</p></div>
                    </div>
                <?php elseif ($waveActive && $peutPayer): ?>
                    <div class="payment-simulation-notice is-live">
                        <strong>Vous allez être redirigé vers Wave.</strong>
                        <p>Le retour du navigateur ne confirme pas le paiement. L’état est vérifié côté serveur auprès de Wave.</p>
                    </div>
                    <section class="payment-simulation-panel" aria-labelledby="payment-coupon-title">
                        <div class="payment-simulation-panel-heading">
                            <span class="payment-simulation-step">Optionnel</span>
                            <h2 id="payment-coupon-title">Code promotionnel</h2>
                        </div>
                        <form class="payment-simulation-coupon" method="post" action="<?= Html::echapper(Html::url('/commande/paiement/' . rawurlencode($commande['numero_commande']) . '/coupon')) ?>">
                            <input type="hidden" name="_jeton_csrf" value="<?= Html::echapper($jetonCsrf) ?>">
                            <label class="payment-simulation-field"><span>Votre code</span><input name="code" maxlength="80" autocomplete="off" placeholder="Saisir un code"></label>
                            <button class="payment-simulation-secondary" type="submit">Appliquer</button>
                        </form>
                    </section>
                    <form class="payment-simulation-panel" method="post" action="<?= Html::echapper(Html::url('/commande/paiement/' . rawurlencode($commande['numero_commande']) . '/wave')) ?>">
                        <input type="hidden" name="_jeton_csrf" value="<?= Html::echapper($jetonCsrf) ?>">
                        <div class="payment-simulation-provider">
                            <img src="<?= Html::echapper(Html::url('/assets/images/wave-logo.png')) ?>" alt="">
                            <span><strong>Wave</strong><small>Paiement auprès du prestataire</small></span>
                        </div>
                        <h2>Continuer avec Wave</h2>
                        <p>Le montant ci-dessous est celui recalculé par le serveur.</p>
                        <button class="payment-simulation-submit" type="submit">Continuer · <?= number_format((float) $commande['montant_total'], 0, ',', ' ') ?> <?= Html::echapper($commande['devise']) ?></button>
                    </form>
                <?php else: ?>
                    <div class="payment-simulation-state is-neutral" role="status">
                        <span class="payment-simulation-state-icon" aria-hidden="true">i</span>
                        <div><strong>Paiement indisponible</strong><p>Le règlement en ligne n’est pas disponible actuellement. Votre commande est conservée avec le statut « <?= Html::echapper(str_replace('_', ' ', $commande['statut_paiement'])) ?> ».</p></div>
                    </div>
                <?php endif; ?>
                <?php if ($reussieWave || $paiementLivraisonConfirme): ?>
                    <div class="payment-document-actions">
                        <strong>Document de paiement</strong>
                        <a href="<?= Html::echapper(Html::url($urlDocumentCommande . '/facture')) ?>">Voir ou imprimer la facture</a>
                        <a href="<?= Html::echapper(Html::url($urlDocumentCommande . '/facture/telecharger')) ?>">Télécharger le PDF</a>
                    </div>
                <?php elseif (in_array($commande['statut_paiement'], ['en_attente', 'echoue', 'partiel'], true)): ?>
                    <div class="payment-document-actions"><strong>Commande en attente</strong><a href="<?= Html::echapper(Html::url($urlDocumentCommande . '/proforma')) ?>">Voir ou imprimer la proforma</a><a href="<?= Html::echapper(Html::url($urlDocumentCommande . '/proforma/telecharger')) ?>">Télécharger le PDF</a></div>
                <?php endif; ?>
            </section>

            <aside class="payment-simulation-summary" aria-label="Récapitulatif de la commande">
                <p class="payment-simulation-summary-label">Récapitulatif</p>
                <h2>Votre commande</h2>
                <dl>
                    <div><dt>Référence</dt><dd><?= Html::echapper($commande['numero_commande']) ?></dd></div>
                    <div class="payment-simulation-total"><dt><?= $commande['statut_paiement'] === 'paye' ? 'Montant réglé' : 'Montant à régler' ?></dt><dd><?= number_format((float) $commande['montant_total'], 0, ',', ' ') ?><span><?= Html::echapper($commande['devise']) ?></span></dd></div>
                </dl>
                <p class="payment-simulation-summary-footnote">Le montant affiché est recalculé côté serveur.</p>
            </aside>
        </div>
    </div>
</main>
<?php require dirname(__DIR__, 2) . '/partials/footer-public.php'; ?>
