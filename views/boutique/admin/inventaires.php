<?php

use App\Helpers\Html;
?>
<section class="admin-page-heading">
    <p class="eyebrow">Stock et logistique</p>
    <h1>Inventaires et alertes</h1>
</section>

<section class="admin-card">
    <h2>Alertes de stock</h2>
    <?php if ($alertes): ?>
        <table>
            <thead><tr><th>Produit</th><th>Reference</th><th>Stock</th><th>Minimum</th><th>Péremption</th></tr></thead>
            <tbody>
            <?php foreach ($alertes as $alerte): ?>
                <tr>
                    <td><?= Html::echapper($alerte['nom']) ?></td>
                    <td><?= Html::echapper($alerte['reference']) ?></td>
                    <td><?= (int) $alerte['stock_disponible'] ?></td>
                    <td><?= (int) $alerte['stock_minimum'] ?></td>
                    <td><?= Html::echapper($alerte['prochaine_peremption'] ?? 'Aucune') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php else: ?>
        <p>Aucune alerte active.</p>
    <?php endif; ?>
</section>

<section class="admin-card">
    <h2>Nouvel inventaire</h2>
    <form method="post" action="<?= Html::echapper(Html::url('/admin/inventaires/enregistrer')) ?>">
        <input type="hidden" name="_jeton_csrf" value="<?= Html::echapper($jetonCsrf) ?>">
        <label>Observations<textarea name="observations" maxlength="10000"></textarea></label>
        <table>
            <thead><tr><th>Produit</th><th>Stock theorique</th><th>Quantite physique</th></tr></thead>
            <tbody>
            <?php foreach ($produits as $produit): ?>
                <tr>
                    <td>
                        <?= Html::echapper($produit['nom']) ?>
                        <input type="hidden" name="produit_id[]" value="<?= (int) $produit['id'] ?>">
                    </td>
                    <td><?= (int) $produit['stock_theorique'] ?></td>
                    <td>
                        <input name="quantite_physique[]" type="number" min="0" max="1000000" value="<?= (int) $produit['stock_theorique'] ?>" required>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <button class="button button-primary" type="submit">Créer l'inventaire</button>
    </form>
</section>

<section class="admin-card">
    <h2>Historique</h2>
    <?php if ($inventaires): ?>
        <table>
            <thead><tr><th>Reference</th><th>Responsable</th><th>Date</th><th>Statut</th><th>Lignes</th><th>Action</th></tr></thead>
            <tbody>
            <?php foreach ($inventaires as $inventaire): ?>
                <tr>
                    <td><?= Html::echapper($inventaire['reference']) ?></td>
                    <td><?= Html::echapper($inventaire['prenom'] . ' ' . $inventaire['nom']) ?></td>
                    <td><?= Html::echapper($inventaire['date_inventaire']) ?></td>
                    <td><?= Html::echapper($inventaire['statut']) ?></td>
                    <td><?= (int) $inventaire['nombre_lignes'] ?></td>
                    <td><?php $ressourceSuppression = 'inventaire'; $idSuppression = (int) $inventaire['id']; $libelleSuppression = 'l’inventaire « ' . $inventaire['reference'] . ' »'; require dirname(__DIR__, 2) . '/partials/admin-delete-form.php'; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php else: ?>
        <p>Aucun inventaire enregistré.</p>
    <?php endif; ?>
</section>
