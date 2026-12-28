<?php

use App\Helpers\Html;

$zone = $zoneModification ?? null;
?>
<section class="admin-page-heading">
    <p class="eyebrow"><span class="eyebrow-line"></span> Boutique · livraison</p>
    <h1>Zones de livraison</h1>
    <p>Définissez le pays, la ville, la commune, le quartier, le délai et le tarif de chaque zone.</p>
</section>
<section class="admin-card">
    <p class="admin-notice">Les nouvelles zones restent inactives jusqu’à validation de leur couverture, de leur tarif et de leur délai.</p>
    <h2><?= $zone ? 'Modifier la zone' : 'Ajouter une zone' ?></h2>
    <form class="admin-form" action="<?= Html::echapper(Html::url('/admin/livraisons/zones/enregistrer')) ?>" method="post">
        <input type="hidden" name="_jeton_csrf" value="<?= Html::echapper($jetonCsrf) ?>">
        <input type="hidden" name="id" value="<?= (int) ($zone['id'] ?? 0) ?: '' ?>">
        <label>Pays<input name="pays" maxlength="100" value="<?= Html::echapper($zone['pays'] ?? '') ?>" required></label>
        <label>Ville <span>(laisser vide pour tout le pays)</span><input name="ville" maxlength="100" value="<?= Html::echapper($zone['ville'] ?? '') ?>"></label>
        <label>Commune <span>(facultative si toute la ville est couverte)</span><input name="commune" maxlength="100" value="<?= Html::echapper($zone['commune'] ?? '') ?>"></label>
        <label>Quartier <span>(facultatif si toute la commune est couverte)</span><input name="quartier" maxlength="150" value="<?= Html::echapper($zone['quartier'] ?? '') ?>"></label>
        <label>Délai estimé<input name="delai_estime" maxlength="120" value="<?= Html::echapper($zone['delai_estime'] ?? '') ?>" placeholder="Ex. 24 à 48 h" required></label>
        <label>Forfait de livraison (XOF)<input type="number" name="frais_fixes" min="0" max="5000000" step="1" value="<?= Html::echapper((string) ($zone['frais_fixes'] ?? '')) ?>" required></label>
        <label>Frais au poids (XOF/kg)<input type="number" name="frais_par_kg" min="0" max="5000000" step="1" value="<?= Html::echapper((string) ($zone['frais_par_kg'] ?? '0')) ?>" required></label>
        <div class="admin-form-actions">
            <button class="button button-primary" type="submit">Enregistrer la zone</button>
            <?php if ($zone): ?><a href="<?= Html::echapper(Html::url('/admin/livraisons/zones')) ?>">Ajouter une nouvelle zone</a><?php endif; ?>
        </div>
    </form>
</section>
<section class="admin-card">
    <h2>Zones configurées</h2>
    <?php if ($zones): ?>
        <div class="admin-table-wrap"><table>
            <thead><tr><th>Pays</th><th>Ville</th><th>Commune</th><th>Quartier</th><th>Délai</th><th>Forfait</th><th>Frais/kg</th><th>État</th><th></th></tr></thead>
            <tbody><?php foreach ($zones as $item): ?>
                <tr>
                    <td><?= Html::echapper($item['pays']) ?></td>
                    <td><?= Html::echapper($item['ville'] ?: '—') ?></td>
                    <td><?= Html::echapper($item['commune'] ?: '—') ?></td>
                    <td><?= Html::echapper($item['quartier'] ?: '—') ?></td>
                    <td><?= Html::echapper($item['delai_estime'] ?: 'À renseigner') ?></td>
                    <td><?= number_format((float) $item['frais_fixes'], 0, ',', ' ') ?> XOF</td>
                    <td><?= number_format((float) $item['frais_par_kg'], 0, ',', ' ') ?> XOF/kg</td>
                    <td><?= (int) $item['statut'] === 1 ? 'Active' : 'Inactive' ?></td>
                    <td class="admin-table-actions">
                        <a href="<?= Html::echapper(Html::url('/admin/livraisons/zones?id=' . (int) $item['id'])) ?>">Modifier</a>
                        <form action="<?= Html::echapper(Html::url('/admin/livraisons/zones/statut')) ?>" method="post">
                            <input type="hidden" name="_jeton_csrf" value="<?= Html::echapper($jetonCsrf) ?>">
                            <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                            <button class="button button-secondary" type="submit"><?= (int) $item['statut'] === 1 ? 'Désactiver' : 'Activer' ?></button>
                        </form>
                        <?php $ressourceSuppression = 'zone_livraison'; $idSuppression = (int) $item['id']; $libelleSuppression = 'la zone ' . trim($item['ville'] . ' ' . $item['commune'] . ' ' . $item['quartier']); require dirname(__DIR__, 2) . '/partials/admin-delete-form.php'; ?>
                    </td>
                </tr>
            <?php endforeach; ?></tbody>
        </table></div>
    <?php else: ?>
        <p class="empty-note">Aucune zone configurée. Les commandes physiques resteront bloquées tant qu’aucune zone réelle n’aura été validée et activée.</p>
    <?php endif; ?>
</section>
