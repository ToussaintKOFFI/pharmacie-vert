<?php

use App\Helpers\Html;

$ressourceSuppression = is_string($ressourceSuppression ?? null) ? $ressourceSuppression : '';
$idSuppression = filter_var($idSuppression ?? null, FILTER_VALIDATE_INT);
$libelleSuppression = trim((string) ($libelleSuppression ?? 'cet enregistrement'));
if ($ressourceSuppression !== '' && $idSuppression !== false && $idSuppression > 0):
?>
<form class="admin-delete-form" action="<?= Html::echapper(Html::url('/admin/enregistrements/supprimer')) ?>" method="post"
      onsubmit="return window.confirm('Supprimer définitivement cet élément ? Cette action est irréversible.');">
    <input type="hidden" name="_jeton_csrf" value="<?= Html::echapper($jetonCsrf ?? '') ?>">
    <input type="hidden" name="ressource" value="<?= Html::echapper($ressourceSuppression) ?>">
    <input type="hidden" name="id" value="<?= (int) $idSuppression ?>">
    <button class="admin-delete-button" type="submit" aria-label="Supprimer : <?= Html::echapper($libelleSuppression) ?>">
        <i class="bi bi-trash3" aria-hidden="true"></i><span>Supprimer</span>
    </button>
</form>
<?php
endif;
