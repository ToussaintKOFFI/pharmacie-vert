<?php

use App\Helpers\Html;

require dirname(__DIR__, 2) . '/partials/header-public.php';
$waveActive = $waveActive ?? false;
$paiementNonConfirme = $commande['statut_paiement'] === 'simule';
$paiementWaveReussi = $commande['statut_paiement'] === 'paye';
$statutPaiementLisible = $paiementNonConfirme
    ? 'non confirmé'
    : str_replace('_', ' ', $commande['statut_paiement']);
$urlDocumentCommande = '/client/commande/' . rawurlencode((string) $commande['numero_commande']);
$formatsNumeriques = array_filter(
    $commande['articles'],
    static fn(array $article): bool => $article['format_livre'] === 'numerique'
);
?>
<main class="book-checkout-page section-pad" id="contenu">
    <div class="container">
        <a class="library-back" href="<?= Html::echapper(Html::url('/bibliotheque')) ?>">← Retour à la bibliothèque</a>
        <p class="eyebrow"><span class="eyebrow-line"></span> <?= $waveActive ? 'Paiement Wave' : 'Paiement de commande' ?></p>
        <h1>Finaliser la commande</h1>
        <section class="book-checkout-card">
            <h2>Commande <?= Html::echapper($commande['numero_commande']) ?></h2>
            <div class="book-order-summary">
                <?php foreach ($commande['articles'] as $article): ?>
                    <div>
                        <span><?= Html::echapper($article['nom_produit']) ?> · <?= (int) $article['quantite'] ?> × <?= number_format((float) $article['prix_unitaire'], 0, ',', ' ') ?> <?= Html::echapper($commande['devise']) ?>
                            <small><?= Html::echapper(ucfirst((string) $article['format_livre'])) ?></small>
                        </span>
                        <strong><?= number_format((float) $article['total_ligne'], 0, ',', ' ') ?> <?= Html::echapper($commande['devise']) ?></strong>
                    </div>
                <?php endforeach; ?>
                <div><span>Sous-total</span><strong><?= number_format((float) $commande['sous_total'], 0, ',', ' ') ?> <?= Html::echapper($commande['devise']) ?></strong></div>
                <div><span>Réduction</span><strong><?= number_format((float) $commande['montant_reduction'], 0, ',', ' ') ?> <?= Html::echapper($commande['devise']) ?></strong></div>
                <div><span>Livraison</span><strong><?= number_format((float) $commande['frais_livraison'], 0, ',', ' ') ?> <?= Html::echapper($commande['devise']) ?></strong></div>
                <div class="book-order-total"><span>Total</span><strong><?= number_format((float) $commande['montant_total'], 0, ',', ' ') ?> <?= Html::echapper($commande['devise']) ?></strong></div>
            </div>
            <p><strong>Acheteur :</strong> <?= Html::echapper($commande['nom_client']) ?> · <?= Html::echapper($commande['email_client']) ?></p>
            <?php if ($commande['mode_livraison'] !== null): ?>
                <p><strong>Livraison :</strong> <?= Html::echapper($commande['adresse_livraison']) ?>, <?= Html::echapper($commande['quartier_livraison']) ?>, <?= Html::echapper($commande['commune_livraison']) ?>, <?= Html::echapper($commande['ville_livraison']) ?></p>
            <?php else: ?>
                <p class="book-access-note">Livraison numérique uniquement. Aucun frais de livraison n’est appliqué.</p>
            <?php endif; ?>

            <?php if ($paiementWaveReussi): ?>
                <div class="book-payment-result is-success" role="status">
                    <span aria-hidden="true">✓</span>
                    <div>
                        <h2>Paiement confirmé par Wave. Votre commande est payée.</h2>
                        <p>Référence de commande : <?= Html::echapper($commande['numero_commande']) ?></p>
                        <p>Montant reçu : <?= number_format((float) $commande['montant_total'], 0, ',', ' ') ?> <?= Html::echapper($commande['devise']) ?></p>
                    </div>
                </div>
            <?php elseif ($paiementNonConfirme): ?>
                <p class="book-payment-result is-error" role="status">Aucun paiement n’a été confirmé pour cette commande. Contactez notre équipe avec votre référence.</p>
            <?php endif; ?>

            <?php if ($paiementWaveReussi): ?>
                <div class="book-document-actions"><strong>Votre document de paiement</strong><a class="button button-light" href="<?= Html::echapper(Html::url($urlDocumentCommande . '/facture')) ?>">Voir ou imprimer la facture</a><a class="text-link text-link-green" href="<?= Html::echapper(Html::url($urlDocumentCommande . '/facture/telecharger')) ?>">Télécharger le PDF</a></div>
            <?php elseif (in_array($commande['statut_paiement'], ['en_attente', 'echoue', 'partiel'], true)): ?>
                <div class="book-document-actions"><strong>Commande en attente</strong><a class="button button-light" href="<?= Html::echapper(Html::url($urlDocumentCommande . '/proforma')) ?>">Voir ou imprimer la proforma</a><a class="text-link text-link-green" href="<?= Html::echapper(Html::url($urlDocumentCommande . '/proforma/telecharger')) ?>">Télécharger le PDF</a></div>
            <?php endif; ?>

            <?php if ($paiementWaveReussi && $formatsNumeriques): ?>
                <section class="book-download-section">
                    <h3>Accès à vos livres numériques</h3>
                    <?php foreach ($formatsNumeriques as $article): ?>
                        <?php if (!empty($utilisateurConnecte) && !empty($article['slug'])): ?>
                            <a class="button button-dark" href="<?= Html::echapper(Html::url('/livre/' . rawurlencode($article['slug']) . '/telecharger')) ?>">Télécharger <?= Html::echapper($article['nom_produit']) ?></a>
                        <?php elseif (is_string($jetonInvite) && !empty($article['livre_id'])): ?>
                            <a class="button button-dark" href="<?= Html::echapper(Html::url('/commande-invite/' . rawurlencode($jetonInvite) . '/livre/' . (int) $article['livre_id'])) ?>">Télécharger <?= Html::echapper($article['nom_produit']) ?></a>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </section>
            <?php endif; ?>

            <?php if (!$paiementNonConfirme && !$paiementWaveReussi && $waveActive && in_array($commande['statut_paiement'], ['en_attente', 'echoue'], true)): ?>
                <p class="book-payment-disclaimer">Vous serez redirigé vers Wave. Le paiement est confirmé uniquement après rapprochement serveur du montant, de la devise et de la commande.</p>
                <form class="book-payment-form" action="<?= Html::echapper(Html::url('/paiement-livre/' . rawurlencode($commande['numero_commande']) . '/wave')) ?>" method="post">
                    <input type="hidden" name="_jeton_csrf" value="<?= Html::echapper($jetonCsrf) ?>">
                    <div class="book-wave-payment-brand">
                        <img src="<?= Html::echapper(Html::url('/assets/images/wave-logo.png')) ?>" alt="">
                        <span><strong>Wave</strong><small>Paiement auprès du prestataire</small></span>
                    </div>
                    <button class="button button-dark" type="submit">Continuer avec Wave · <?= number_format((float) $commande['montant_total'], 0, ',', ' ') ?> <?= Html::echapper($commande['devise']) ?></button>
                </form>
            <?php elseif (!$paiementNonConfirme && !$paiementWaveReussi && in_array($commande['statut_paiement'], ['en_attente', 'echoue'], true)): ?>
                <p class="book-checkout-warning" role="status">Le paiement en ligne est momentanément indisponible. Votre commande est conservée.</p>
            <?php elseif (!$paiementNonConfirme && !$paiementWaveReussi): ?>
                <p class="book-checkout-warning" role="status">Aucun nouveau paiement ne peut être lancé pour cette commande. Contactez notre équipe si vous avez besoin d’aide.</p>
            <?php endif; ?>
            <p class="book-order-status">Statut de commande : <?= Html::echapper(str_replace('_', ' ', $commande['statut'])) ?> · Paiement : <?= Html::echapper($statutPaiementLisible) ?></p>
            <a class="text-link text-link-green" href="<?= Html::echapper(Html::url('/bibliotheque')) ?>">Retour à la bibliothèque</a>
        </section>
    </div>
</main>
<?php require dirname(__DIR__, 2) . '/partials/footer-public.php'; ?>
