<?php

use App\Helpers\Html;
?>
<section class="admin-page-heading">
    <p class="eyebrow">Gestion commerciale</p>
    <h1>Demandes de retour</h1>
    <p>Une décision de retour ne déclenche pas de remboursement ni de remise en stock. Le remboursement est suivi séparément après confirmation du prestataire.</p>
    <a class="button button-light" href="<?= Html::echapper(Html::url('/admin/commandes')) ?>">Voir les commandes</a>
</section>
<section class="admin-card">
    <?php if ($retours): ?>
        <div class="admin-table-wrap">
            <table class="table align-middle">
                <thead><tr><th>Demande</th><th>Commande et client</th><th>Motif du client</th><th>État</th><th>Remboursement</th><th>Décision</th><?php if ($peutGerer): ?><th>Action</th><?php endif; ?></tr></thead>
                <tbody>
                <?php foreach ($retours as $retour): ?>
                    <tr>
                        <td>#<?= (int) $retour['id'] ?><br><small><?= Html::echapper(date('d/m/Y H:i', strtotime($retour['created_at']))) ?></small></td>
                        <td><strong><?= Html::echapper($retour['numero_commande']) ?></strong><br><?= Html::echapper($retour['nom_client']) ?><br><small><?= number_format((float) $retour['montant_total'], 0, ',', ' ') ?> <?= Html::echapper($retour['devise']) ?></small></td>
                        <td><?= nl2br(Html::echapper($retour['motif'])) ?></td>
                        <td><strong><?= Html::echapper(ucfirst(str_replace('_', ' ', $retour['statut']))) ?></strong>
                            <?php if ($retour['decision_motif']): ?><br><small><?= nl2br(Html::echapper($retour['decision_motif'])) ?></small><?php endif; ?>
                            <?php if ($retour['operateur_prenom'] || $retour['operateur_nom']): ?><br><small>Traité par <?= Html::echapper(trim($retour['operateur_prenom'] . ' ' . $retour['operateur_nom'])) ?></small><?php endif; ?>
                        </td>
                        <td><?= Html::echapper($retour['statut_remboursement'] ?? 'Aucun remboursement enregistré') ?></td>
                        <td>
                            <?php $options = match ($retour['statut']) {
                                'demande' => ['valide' => 'Accepter l’examen', 'refuse' => 'Refuser'],
                                'valide' => ['recu' => 'Confirmer la réception', 'refuse' => 'Refuser après examen'],
                                default => [],
                            }; ?>
                            <?php if ($options): ?>
                                <form action="<?= Html::echapper(Html::url('/admin/retours/traiter')) ?>" method="post" class="d-grid gap-2">
                                    <input type="hidden" name="_jeton_csrf" value="<?= Html::echapper($jetonCsrf) ?>">
                                    <input type="hidden" name="retour_id" value="<?= (int) $retour['id'] ?>">
                                    <select name="statut" required aria-label="Décision sur le retour">
                                        <?php foreach ($options as $valeur => $libelle): ?><option value="<?= Html::echapper($valeur) ?>"><?= Html::echapper($libelle) ?></option><?php endforeach; ?>
                                    </select>
                                    <textarea name="decision_motif" rows="2" maxlength="3000" placeholder="Note de traitement; obligatoire en cas de refus"></textarea>
                                    <button class="button button-dark" type="submit">Enregistrer la décision</button>
                                </form>
                            <?php else: ?>
                                <small>Aucune autre transition disponible.</small>
                            <?php endif; ?>
                        </td>
                        <?php if ($peutGerer): ?><td><?php $ressourceSuppression = 'retour_commande'; $idSuppression = (int) $retour['id']; $libelleSuppression = 'la demande de retour #' . $retour['id']; require dirname(__DIR__, 2) . '/partials/admin-delete-form.php'; ?></td><?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <p class="empty-note">Aucune demande de retour enregistrée.</p>
    <?php endif; ?>
</section>
