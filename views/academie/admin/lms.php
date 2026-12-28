<?php

use App\Helpers\Html;
?>
<section class="admin-page">
    <div class="admin-page-heading">
        <p class="eyebrow">Academie</p>
        <h1>Gestion LMS</h1>
    </div>
    <form method="get" action="<?= Html::echapper(Html::url('/admin/formations/lms')) ?>" class="admin-filter">
        <label>Formation
            <select name="formation_id" onchange="this.form.submit()">
                <option value="">Selectionner une formation</option>
                <?php foreach ($formations as $formation): ?>
                    <option value="<?= (int) $formation['id'] ?>" <?= (int) ($formationId ?? 0) === (int) $formation['id'] ? 'selected' : '' ?>><?= Html::echapper($formation['titre']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
    </form>

    <section class="admin-card">
        <h2>Thematiques</h2>
        <?php foreach ($categories as $categorie): ?>
            <div class="admin-actions"><span><strong><?= Html::echapper($categorie['nom']) ?></strong> - <?= (int) $categorie['statut'] === 1 ? 'Active' : 'Inactive' ?></span>
                <?php $ressourceSuppression = 'categorie_academie'; $idSuppression = (int) $categorie['id']; $libelleSuppression = 'la thématique « ' . $categorie['nom'] . ' »'; require dirname(__DIR__, 2) . '/partials/admin-delete-form.php'; ?>
            </div>
        <?php endforeach; ?>
        <form method="post" action="<?= Html::echapper(Html::url('/admin/formations/categories/enregistrer')) ?>">
            <input type="hidden" name="_jeton_csrf" value="<?= Html::echapper($jetonCsrf) ?>">
            <label>Nom<input name="nom" required maxlength="150"></label>
            <label>Description<textarea name="description" maxlength="5000"></textarea></label>
            <label>Presentation<textarea name="presentation" maxlength="10000"></textarea></label>
            <label>Image<input name="image" maxlength="255"></label>
            <label>Ordre<input name="ordre_affichage" type="number" min="0" value="0"></label>
            <select name="statut"><option value="1">Active</option><option value="0">Inactive</option></select>
            <button class="button button-primary" type="submit">Ajouter</button>
        </form>
    </section>

    <?php if ($formationId): ?>
        <div class="admin-grid">
            <section class="admin-card">
                <h2>Sessions</h2>
                <?php foreach ($sessions as $session): ?>
                    <p><strong><?= Html::echapper($session['nom']) ?></strong> - <?= Html::echapper($session['date_debut']) ?> - <?= Html::echapper($session['statut']) ?></p>
                    <form method="post" action="<?= Html::echapper(Html::url('/admin/formations/sessions/statut')) ?>">
                        <input type="hidden" name="_jeton_csrf" value="<?= Html::echapper($jetonCsrf) ?>">
                        <input type="hidden" name="session_id" value="<?= (int) $session['id'] ?>">
                        <select name="statut">
                            <option value="planifiee">Planifiee</option>
                            <option value="ouverte">Ouverte</option>
                            <option value="complete">Complete</option>
                            <option value="terminee">Terminee</option>
                            <option value="annulee">Annulee</option>
                        </select>
                        <button type="submit">Changer</button>
                    </form>
                    <?php $ressourceSuppression = 'session_formation'; $idSuppression = (int) $session['id']; $libelleSuppression = 'la session « ' . $session['nom'] . ' »'; require dirname(__DIR__, 2) . '/partials/admin-delete-form.php'; ?>
                <?php endforeach; ?>
                <form method="post" action="<?= Html::echapper(Html::url('/admin/formations/sessions/enregistrer')) ?>">
                    <input type="hidden" name="_jeton_csrf" value="<?= Html::echapper($jetonCsrf) ?>">
                    <input type="hidden" name="formation_id" value="<?= (int) $formationId ?>">
                    <label>Nom<input name="nom" required maxlength="150"></label>
                    <label>Debut<input name="date_debut" type="datetime-local" required></label>
                    <label>Fin<input name="date_fin" type="datetime-local" required></label>
                    <label>Lieu<input name="lieu" maxlength="255"></label>
                    <label>Capacite<input name="capacite" type="number" min="1"></label>
                    <label>Prix<input name="prix" value="0" required></label>
                    <button class="button button-primary" type="submit">Ajouter</button>
                </form>
            </section>

            <section class="admin-card">
                <h2>Modules</h2>
                <?php foreach ($modules as $module): ?>
                    <div class="admin-actions"><span><strong><?= Html::echapper($module['titre']) ?></strong> - <?= (int) $module['nombre_lecons'] ?> leçon(s)</span>
                        <?php $ressourceSuppression = 'module_formation'; $idSuppression = (int) $module['id']; $libelleSuppression = 'le module « ' . $module['titre'] . ' »'; require dirname(__DIR__, 2) . '/partials/admin-delete-form.php'; ?>
                    </div>
                <?php endforeach; ?>
                <form method="post" action="<?= Html::echapper(Html::url('/admin/formations/modules/enregistrer')) ?>">
                    <input type="hidden" name="_jeton_csrf" value="<?= Html::echapper($jetonCsrf) ?>">
                    <input type="hidden" name="formation_id" value="<?= (int) $formationId ?>">
                    <label>Titre<input name="titre" required maxlength="200"></label>
                    <label>Description<textarea name="description" maxlength="10000"></textarea></label>
                    <label>Ordre<input name="ordre" type="number" min="0" value="0"></label>
                    <button type="submit">Ajouter</button>
                </form>
            </section>
        </div>

        <section class="admin-card">
            <h2>Chapitres</h2>
            <?php foreach ($chapitres as $chapitre): ?>
                <div class="admin-actions"><span><strong><?= Html::echapper($chapitre['titre']) ?></strong> - <?= Html::echapper($chapitre['module_titre']) ?></span>
                    <?php $ressourceSuppression = 'chapitre_formation'; $idSuppression = (int) $chapitre['id']; $libelleSuppression = 'le chapitre « ' . $chapitre['titre'] . ' »'; require dirname(__DIR__, 2) . '/partials/admin-delete-form.php'; ?>
                </div>
            <?php endforeach; ?>
            <form method="post" action="<?= Html::echapper(Html::url('/admin/formations/chapitres/enregistrer')) ?>">
                <input type="hidden" name="_jeton_csrf" value="<?= Html::echapper($jetonCsrf) ?>">
                <input type="hidden" name="formation_id" value="<?= (int) $formationId ?>">
                <label>Module<select name="module_id" required><?php foreach ($modules as $module): ?><option value="<?= (int) $module['id'] ?>"><?= Html::echapper($module['titre']) ?></option><?php endforeach; ?></select></label>
                <label>Titre<input name="titre" required maxlength="200"></label>
                <label>Description<textarea name="description" maxlength="10000"></textarea></label>
                <label>Ordre<input name="ordre" type="number" min="0" value="0"></label>
                <button type="submit">Ajouter le chapitre</button>
            </form>
        </section>

        <section class="admin-card">
            <h2>Lecons</h2>
            <?php foreach ($lecons as $lecon): ?>
                <div class="admin-actions"><span><strong><?= Html::echapper($lecon['titre']) ?></strong> — <?= Html::echapper($lecon['module_titre']) ?> · <?= Html::echapper($lecon['type_contenu']) ?></span>
                    <?php $ressourceSuppression = 'lecon_formation'; $idSuppression = (int) $lecon['id']; $libelleSuppression = 'la leçon « ' . $lecon['titre'] . ' »'; require dirname(__DIR__, 2) . '/partials/admin-delete-form.php'; ?>
                </div>
            <?php endforeach; ?>
            <form method="post" action="<?= Html::echapper(Html::url('/admin/formations/lecons/enregistrer')) ?>">
                <input type="hidden" name="_jeton_csrf" value="<?= Html::echapper($jetonCsrf) ?>">
                <input type="hidden" name="formation_id" value="<?= (int) $formationId ?>">
                <label>Module<select name="module_id" required><?php foreach ($modules as $module): ?><option value="<?= (int) $module['id'] ?>"><?= Html::echapper($module['titre']) ?></option><?php endforeach; ?></select></label>
                <label>Titre<input name="titre" required maxlength="200"></label>
                <label>Type<select name="type_contenu"><option value="texte">Texte</option><option value="video">Video</option><option value="audio">Audio</option><option value="pdf">PDF</option><option value="document">Document</option></select></label>
                <label>Contenu<textarea name="contenu" maxlength="100000"></textarea></label>
                <label>Duree<input name="duree_minutes" type="number" min="0" value="0"></label>
                <label>Ordre<input name="ordre" type="number" min="0" value="0"></label>
                <button type="submit">Ajouter</button>
            </form>
        </section>

        <section class="admin-card">
            <h2>Evaluations enregistrées</h2>
            <?php foreach ($evaluations as $evaluation): ?>
                <div class="admin-actions"><strong><?= Html::echapper($evaluation['titre']) ?></strong>
                    <?php $ressourceSuppression = 'evaluation_formation'; $idSuppression = (int) $evaluation['id']; $libelleSuppression = 'l’évaluation « ' . $evaluation['titre'] . ' »'; require dirname(__DIR__, 2) . '/partials/admin-delete-form.php'; ?>
                </div>
            <?php endforeach; ?>
            <?php if (!$evaluations): ?><p>Aucune évaluation enregistrée.</p><?php endif; ?>
        </section>

        <section class="admin-card">
            <h2>Presences</h2>
            <?php foreach ($participants as $participant): ?>
                <?php if (!empty($participant['session_id'])): ?>
                    <form method="post" action="<?= Html::echapper(Html::url('/admin/formations/presences/enregistrer')) ?>">
                        <input type="hidden" name="_jeton_csrf" value="<?= Html::echapper($jetonCsrf) ?>">
                        <input type="hidden" name="inscription_id" value="<?= (int) $participant['id'] ?>">
                        <input type="hidden" name="session_id" value="<?= (int) $participant['session_id'] ?>">
                        <strong><?= Html::echapper($participant['prenom'] . ' ' . $participant['nom']) ?></strong>
                        <input name="date_seance" type="date" required>
                        <select name="statut"><option value="present">Present</option><option value="absent">Absent</option><option value="excuse">Excuse</option></select>
                        <input name="commentaire" maxlength="1000" placeholder="Commentaire">
                        <button type="submit">Enregistrer</button>
                    </form>
                <?php endif; ?>
            <?php endforeach; ?>
        </section>

        <section class="admin-card">
            <h2>Liste d'attente</h2>
            <?php foreach ($listeAttente as $attente): ?>
                <form method="post" action="<?= Html::echapper(Html::url('/admin/formations/liste-attente/modifier')) ?>">
                    <input type="hidden" name="_jeton_csrf" value="<?= Html::echapper($jetonCsrf) ?>">
                    <input type="hidden" name="formation_id" value="<?= (int) $formationId ?>">
                    <input type="hidden" name="attente_id" value="<?= (int) $attente['id'] ?>">
                    <strong><?= Html::echapper($attente['prenom'] . ' ' . $attente['nom']) ?></strong>
                    - <?= Html::echapper($attente['session_nom']) ?>
                    <select name="statut">
                        <?php foreach (['en_attente'=>'En attente','notifie'=>'Notifié','confirme'=>'Confirmé','annule'=>'Annulé'] as $valeur=>$libelle): ?>
                            <option value="<?= $valeur ?>" <?= $attente['statut'] === $valeur ? 'selected' : '' ?>><?= $libelle ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit">Modifier</button>
                </form>
                <?php $ressourceSuppression = 'attente_formation'; $idSuppression = (int) $attente['id']; $libelleSuppression = 'l’inscription en attente de ' . $attente['prenom'] . ' ' . $attente['nom']; require dirname(__DIR__, 2) . '/partials/admin-delete-form.php'; ?>
            <?php endforeach; ?>
            <?php if (!$listeAttente): ?><p>Aucune personne en liste d'attente.</p><?php endif; ?>
        </section>

        <section class="admin-card">
            <h2>Classes virtuelles</h2>
            <?php foreach ($classesLive as $classe): ?>
                <div class="admin-actions"><span><strong><?= Html::echapper($classe['titre']) ?></strong> - <?= Html::echapper($classe['date_debut']) ?> - <?= Html::echapper($classe['lien_visioconference']) ?></span>
                    <?php $ressourceSuppression = 'classe_virtuelle'; $idSuppression = (int) $classe['id']; $libelleSuppression = 'la classe virtuelle « ' . $classe['titre'] . ' »'; require dirname(__DIR__, 2) . '/partials/admin-delete-form.php'; ?>
                </div>
            <?php endforeach; ?>
            <form method="post" action="<?= Html::echapper(Html::url('/admin/formations/classes-live/enregistrer')) ?>">
                <input type="hidden" name="_jeton_csrf" value="<?= Html::echapper($jetonCsrf) ?>">
                <input type="hidden" name="formation_id" value="<?= (int) $formationId ?>">
                <label>Titre<input name="titre" required maxlength="200"></label>
                <label>Session<select name="session_id"><option value="">Aucune</option><?php foreach ($sessions as $session): ?><option value="<?= (int) $session['id'] ?>"><?= Html::echapper($session['nom']) ?></option><?php endforeach; ?></select></label>
                <label>Debut<input name="date_debut" type="datetime-local" required></label>
                <label>Fin<input name="date_fin" type="datetime-local"></label>
                <label>Lien HTTPS<input name="lien_visioconference" type="url" required maxlength="500"></label>
                <label>Informations<textarea name="informations" maxlength="10000"></textarea></label>
                <button type="submit">Creer</button>
            </form>
        </section>
    <?php endif; ?>
</section>
