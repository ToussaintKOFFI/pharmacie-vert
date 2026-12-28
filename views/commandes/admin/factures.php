<?php

use App\Helpers\Html;
?>
<section class="admin-page-heading invoice-page-heading">
    <p class="eyebrow">Gestion commerciale</p>
    <h1>Factures et proformas</h1>
    <a class="button button-light" href="<?= Html::echapper(Html::url('/admin/commandes')) ?>">Retour aux commandes</a>
</section>
<section class="admin-card invoice-admin-card">
    <?php if ($documents): ?>
        <div class="admin-table-wrap">
            <table class="invoice-admin-table">
                <thead><tr><th>Document</th><th>N° commande</th><th>Client</th><th>Montant</th><th>Date</th><th>Accès</th></tr></thead>
                <tbody>
                <?php foreach ($documents as $document): ?>
                    <?php
                    $type = (string) $document['type_document'];
                    $estProforma = $type === 'proforma';
                    $estTest = $type === 'justificatif_test';
                    $urlVoir = $estProforma
                        ? '/admin/proformas/' . (int) $document['document_id'] . '/pdf'
                        : '/admin/factures/' . (int) $document['document_id'] . '/pdf';
                    $urlTelecharger = $estProforma
                        ? '/admin/proformas/' . (int) $document['document_id'] . '/telecharger'
                        : '/admin/factures/' . (int) $document['document_id'] . '/telecharger';
                    $libelle = $estProforma ? 'Proforma' : ($estTest ? 'Justificatif non fiscal' : 'Facture');
                    ?>
                    <tr>
                        <td><span class="invoice-type-badge is-<?= Html::echapper($type) ?>"><?= Html::echapper($libelle) ?></span><strong><?= Html::echapper((string) $document['numero_document']) ?></strong></td>
                        <td><?= Html::echapper((string) $document['numero_commande']) ?></td>
                        <td><?= Html::echapper((string) $document['nom_client']) ?></td>
                        <td><strong><?= number_format((float) $document['montant'], 0, ',', ' ') ?> <?= Html::echapper((string) $document['devise']) ?></strong></td>
                        <td><?= Html::echapper(date('d/m/Y H:i', strtotime((string) $document['date_document']))) ?></td>
                        <td class="invoice-admin-actions"><a href="<?= Html::echapper(Html::url($urlVoir)) ?>">Voir / imprimer</a><a href="<?= Html::echapper(Html::url($urlTelecharger)) ?>">Télécharger</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="invoice-empty-state"><span aria-hidden="true">▤</span><h2>Aucun document pour le moment</h2><p>Une proforma est créée à la demande pour une commande en attente. La facture est émise après confirmation du paiement.</p></div>
    <?php endif; ?>
</section>
