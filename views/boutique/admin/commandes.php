<?php

use App\Helpers\Html;
?>
<section class="admin-page-heading">
    <p class="eyebrow">Gestion commerciale</p>
    <h1>Commandes</h1>
    <a class="button button-light" href="<?= Html::echapper(Html::url('/admin/retours')) ?>">Traiter les demandes de retour</a>
    <a class="button button-light" href="<?= Html::echapper(Html::url('/admin/factures')) ?>">Factures et proformas</a>
</section>
<section class="admin-card orders-admin-card">
    <?php if ($commandes): ?>
        <div class="orders-admin-toolbar">
            <div>
                <span class="orders-admin-label">Commandes</span>
                <strong><?= count($commandes) ?> résultat<?= count($commandes) > 1 ? 's' : '' ?></strong>
            </div>
            <span class="orders-admin-simulation">Les paiements à la livraison sont enregistrés lorsque la livraison est confirmée. Les autres paiements restent vérifiés par leur prestataire.</span>
        </div>
        <div class="admin-table-wrap orders-admin-table-wrap">
            <table class="orders-admin-table">
                <thead><tr><th>Référence</th><th>Client</th><th>Total</th><th>Commande</th><th>Mode</th><th>Paiement</th><th>Date</th><th>Actions</th></tr></thead>
                <tbody>
                <?php foreach ($commandes as $commande): ?>
                    <?php
                    $statutCommande = str_replace('_', '-', $commande['statut']);
                    $statutPaiement = $commande['statut_paiement'] === 'simule'
                        ? 'non-confirme'
                        : str_replace('_', '-', $commande['statut_paiement']);
                    ?>
                    <tr>
                        <td>
                            <span class="orders-reference"><?= Html::echapper($commande['numero_commande']) ?></span>
                        </td>
                        <td><span class="orders-client"><?= Html::echapper($commande['nom_client']) ?></span></td>
                        <td>
                            <strong class="orders-total"><?= number_format((float) $commande['montant_total'], 0, ',', ' ') ?> <span><?= Html::echapper($commande['devise']) ?></span></strong>
                        </td>
                        <td><span class="orders-status is-<?= Html::echapper($statutCommande) ?>"><?= Html::echapper(str_replace('_', ' ', $commande['statut'])) ?></span></td>
                        <td><?= $commande['methode_paiement'] === 'paiement_livraison' ? 'À la livraison' : ($commande['methode_paiement'] === 'wave' ? 'Wave' : 'Non renseigné') ?></td>
                        <td><span class="orders-status is-payment is-<?= Html::echapper($statutPaiement) ?>"><?= Html::echapper($commande['statut_paiement'] === 'simule' ? 'non confirmé' : str_replace('_', ' ', $commande['statut_paiement'])) ?></span></td>
                        <td><time class="orders-date" datetime="<?= Html::echapper($commande['created_at']) ?>"><?= Html::echapper(date('d/m/Y', strtotime($commande['created_at']))) ?><small><?= Html::echapper(date('H:i', strtotime($commande['created_at']))) ?></small></time></td>
                        <td class="orders-actions">
                            <?php if ($commande['statut_paiement'] === 'paye' && !empty($commande['facture_id'])): ?>
                                <a class="orders-button is-primary" href="<?= Html::echapper(Html::url('/admin/factures/' . (int) $commande['facture_id'] . '/pdf')) ?>">Facture / imprimer</a>
                                <a class="orders-button" href="<?= Html::echapper(Html::url('/admin/factures/' . (int) $commande['facture_id'] . '/telecharger')) ?>">Télécharger</a>
                            <?php elseif ($commande['statut'] !== 'annulee' && in_array($commande['statut_paiement'], ['en_attente', 'echoue', 'partiel'], true)): ?>
                                <a class="orders-button" href="<?= Html::echapper(Html::url('/admin/commandes/' . (int) $commande['id'] . '/proforma')) ?>">Proforma</a>
                            <?php endif; ?>
                            <?php if ($commande['statut'] === 'en_attente' && in_array($commande['statut_paiement'], ['en_attente', 'echoue'], true)): ?>
                                <form class="orders-action-form" action="<?= Html::echapper(Html::url('/admin/commandes/statut')) ?>" method="post">
                                    <input type="hidden" name="_jeton_csrf" value="<?= Html::echapper($jetonCsrf) ?>">
                                    <input type="hidden" name="commande_id" value="<?= (int) $commande['id'] ?>">
                                    <input type="hidden" name="statut" value="annulee">
                                    <button class="orders-button is-danger" type="submit">Annuler</button>
                                </form>
                            <?php elseif (($commande['statut'] === 'payee' && $commande['statut_paiement'] === 'paye')
                                || ($commande['statut'] === 'en_attente'
                                    && $commande['methode_paiement'] === 'paiement_livraison'
                                    && $commande['statut_paiement'] === 'en_attente')): ?>
                                <form class="orders-action-form" action="<?= Html::echapper(Html::url('/admin/commandes/statut')) ?>" method="post">
                                    <input type="hidden" name="_jeton_csrf" value="<?= Html::echapper($jetonCsrf) ?>">
                                    <input type="hidden" name="commande_id" value="<?= (int) $commande['id'] ?>">
                                    <input type="hidden" name="statut" value="en_preparation">
                                    <button class="orders-button is-primary" type="submit"><?= $commande['methode_paiement'] === 'paiement_livraison' ? 'Confirmer et préparer' : 'Préparer' ?></button>
                                </form>
                            <?php endif; ?>
                            <?php if (in_array($commande['statut_paiement'], ['paye','partiel'], true)
                                || ($commande['methode_paiement'] === 'paiement_livraison'
                                    && in_array($commande['statut'], ['en_preparation', 'expediee'], true))): ?>
                                <form class="orders-action-form orders-delivery-form" action="<?= Html::echapper(Html::url('/admin/commandes/livraison')) ?>" method="post">
                                    <input type="hidden" name="_jeton_csrf" value="<?= Html::echapper($jetonCsrf) ?>">
                                    <input type="hidden" name="commande_id" value="<?= (int) $commande['id'] ?>">
                                    <select name="statut" aria-label="Statut de livraison">
                                        <option value="preparee">Préparée</option>
                                        <option value="expediee">Expédiée</option>
                                        <option value="en_cours">En cours</option>
                                        <option value="livree">Livrée</option>
                                        <option value="retournee">Retournée</option>
                                    </select>
                                    <input name="transporteur" maxlength="150" placeholder="Transporteur">
                                    <input name="numero_suivi" maxlength="150" placeholder="Suivi">
                                    <button class="orders-button" type="submit">Livraison</button>
                                </form>
                                <details class="orders-refund">
                                    <summary>Demander un remboursement</summary>
                                    <form class="orders-action-form orders-refund-form" action="<?= Html::echapper(Html::url('/admin/commandes/rembourser')) ?>" method="post">
                                    <input type="hidden" name="_jeton_csrf" value="<?= Html::echapper($jetonCsrf) ?>">
                                    <input type="hidden" name="commande_id" value="<?= (int) $commande['id'] ?>">
                                    <input name="montant" type="number" min="1" step="0.01" max="<?= Html::echapper((string) $commande['montant_total']) ?>" value="<?= Html::echapper((string) $commande['montant_total']) ?>" aria-label="Montant à rembourser" required>
                                    <input name="motif" maxlength="10000" placeholder="Motif" required>
                                    <button class="orders-button is-danger" type="submit">Soumettre la demande</button>
                                    </form>
                                </details>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <p class="empty-note">Aucune commande n'est enregistrée.</p>
        <p class="admin-notice">Les paiements en ligne restent indisponibles tant que les identifiants Wave ne sont pas configurés.</p>
    <?php endif; ?>
</section>
