<?php

use App\Helpers\Html;

?>
<section class="admin-page-heading">
    <p class="eyebrow"><span class="eyebrow-line"></span> Pages institutionnelles</p>
    <h1>Sections de la pharmacie</h1>
</section>
<nav class="admin-shortcuts"><a href="<?= Html::echapper(Html::url('/admin/contenus/element')) ?>">Ajouter une section <span aria-hidden="true">＋</span></a></nav>
<section class="admin-card">
    <div class="admin-table-wrap"><table>
        <thead><tr><th>Type</th><th>Titre</th><th>Ordre</th><th>Statut</th><th>Dernière modification</th><th></th></tr></thead>
        <tbody>
            <?php if (!$elements): ?><tr><td colspan="6">Aucune section institutionnelle enregistrée.</td></tr><?php endif; ?>
            <?php foreach ($elements as $element): ?>
                <tr>
                    <td><?= Html::echapper(ucfirst($element['type'])) ?></td>
                    <td><strong><?= Html::echapper($element['titre']) ?></strong><small><?= Html::echapper($element['sous_titre'] ?? '') ?></small></td>
                    <td><?= (int) $element['ordre_affichage'] ?></td>
                    <td><?= Html::echapper(ucfirst($element['statut'])) ?></td>
                    <td><?= Html::echapper($element['updated_at']) ?></td>
                    <td class="admin-actions">
                        <a href="<?= Html::echapper(Html::url('/admin/contenus/element?id=' . (int) $element['id'])) ?>">Modifier</a>
                        <?php $ressourceSuppression = 'element_pharmacie'; $idSuppression = (int) $element['id']; $libelleSuppression = 'la section « ' . $element['titre'] . ' »'; require dirname(__DIR__, 2) . '/partials/admin-delete-form.php'; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table></div>
</section>
