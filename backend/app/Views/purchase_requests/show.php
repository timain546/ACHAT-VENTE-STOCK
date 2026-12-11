<?php
$status   = $request['status'];
$isOwner  = (int) $request['requester_id'] === (int) current_user()['id'];
$canActor = $isOwner || in_array('ADMIN', current_user()['roles'], true);
?>
<div class="d-flex flex-wrap justify-content-between align-items-start mb-3 gap-2">
    <div>
        <h1 class="h3 mb-1">Demande <?= esc($request['reference']) ?> <?= status_badge($status) ?></h1>
        <p class="text-muted mb-0">
            <?= esc($request['cost_center_code'] . ' — ' . $request['cost_center_label']) ?>
            · Demandeur : <?= esc($request['requester_name']) ?>
            · Exercice <?= (int) $request['fiscal_year'] ?>
        </p>
    </div>
    <a class="btn btn-outline-secondary" href="<?= achat_url('demandes') ?>"><i class="bi bi-arrow-left"></i> Liste</a>
</div>

<div class="row g-3 mb-3">
    <div class="col-lg-8">
        <div class="card h-100">
            <div class="card-header">Besoin</div>
            <div class="card-body">
                <p class="fw-semibold mb-1"><?= esc($request['need_description']) ?></p>
                <p class="text-muted mb-3"><?= nl2br(esc($request['justification'])) ?></p>
                <div class="row text-center">
                    <div class="col"><div class="small-label">Date souhaitée</div><div><?= date_fr($request['requested_date']) ?></div></div>
                    <div class="col"><div class="small-label">Total HT</div><div class="fw-semibold"><?= money_fr($request['total_ht']) ?></div></div>
                    <div class="col"><div class="small-label">Soumise le</div><div><?= date_fr($request['submitted_at'], true) ?></div></div>
                    <div class="col"><div class="small-label">Approuvée le</div><div><?= date_fr($request['approved_at'], true) ?></div></div>
                </div>
                <?php if (! empty($request['rejection_reason'])): ?>
                    <div class="alert alert-danger mt-3 mb-0"><strong>Rejet :</strong> <?= esc($request['rejection_reason']) ?></div>
                <?php endif; ?>
                <?php if (! empty($request['cancellation_reason'])): ?>
                    <div class="alert alert-dark mt-3 mb-0"><strong>Annulation :</strong> <?= esc($request['cancellation_reason']) ?></div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-header">Actions</div>
            <div class="card-body d-grid gap-2">
                <?php if ($status === 'BROUILLON' && $canActor): ?>
                    <a class="btn btn-outline-primary" href="<?= achat_url('demandes/' . $request['id'] . '/modifier') ?>"><i class="bi bi-pencil"></i> Modifier</a>
                    <form method="post" action="<?= achat_url('demandes/' . $request['id'] . '/soumettre') ?>" data-confirm="Soumettre cette demande ? Elle ne sera plus modifiable.">
                        <?= csrf_field() ?>
                        <button class="btn btn-primary w-100" type="submit"><i class="bi bi-send"></i> Soumettre</button>
                    </form>
                <?php endif; ?>

                <?php if ($status === 'SOUMIS' && has_role('ACHETEUR')): ?>
                    <a class="btn btn-outline-primary" href="<?= achat_url('demandes/' . $request['id'] . '/proformas/creer') ?>"><i class="bi bi-file-plus"></i> Saisir une pro-forma</a>
                    <a class="btn btn-outline-dark" href="<?= achat_url('demandes/' . $request['id'] . '/proformas/comparer') ?>"><i class="bi bi-columns-gap"></i> Comparer</a>
                <?php endif; ?>

                <?php if ($status === 'APPROUVE' && has_role('ACHETEUR')): ?>
                    <a class="btn btn-success" href="<?= achat_url('commandes/creer/' . $request['id']) ?>"><i class="bi bi-cart-plus"></i> Créer un bon de commande</a>
                <?php endif; ?>

                <?php if ($status === 'REJETE' && has_role('DEMANDEUR')): ?>
                    <form method="post" action="<?= achat_url('demandes/' . $request['id'] . '/dupliquer') ?>" data-confirm="Dupliquer cette demande rejetée en nouveau brouillon ?">
                        <?= csrf_field() ?>
                        <button class="btn btn-outline-primary w-100" type="submit"><i class="bi bi-files"></i> Dupliquer en brouillon</button>
                    </form>
                <?php endif; ?>

                <?php if (in_array($status, ['BROUILLON', 'SOUMIS'], true) && $canActor): ?>
                    <button class="btn btn-outline-danger" type="button" data-bs-toggle="collapse" data-bs-target="#cancel-box"><i class="bi bi-x-octagon"></i> Annuler la demande</button>
                    <div class="collapse" id="cancel-box">
                        <form method="post" action="<?= achat_url('demandes/' . $request['id'] . '/annuler') ?>" data-confirm="Confirmer l'annulation ?">
                            <?= csrf_field() ?>
                            <textarea class="form-control mb-2" name="cancellation_reason" rows="2" placeholder="Motif d'annulation obligatoire" required></textarea>
                            <button class="btn btn-danger w-100" type="submit">Confirmer l'annulation</button>
                        </form>
                    </div>
                <?php endif; ?>

                <?php if ($status === 'SOUMIS' && has_role('FINANCE')): ?>
                    <hr class="my-1">
                    <form method="post" action="<?= achat_url('demandes/' . $request['id'] . '/budget') ?>">
                        <?= csrf_field() ?>
                        <label class="form-label small-label">Contrôle budgétaire</label>
                        <input class="form-control mb-2" name="note" placeholder="Note (optionnel)">
                        <button class="btn btn-outline-success w-100" type="submit"><i class="bi bi-wallet2"></i> Enregistrer le contrôle</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="card mb-3">
    <div class="card-header">Articles demandés</div>
    <div class="table-responsive">
        <table class="table mb-0">
            <thead><tr><th>Article</th><th>Description</th><th class="text-end">Quantité</th><th class="text-end">Prix estimé</th><th class="text-end">Total ligne</th></tr></thead>
            <tbody>
            <?php foreach ($request['lines'] as $line): ?>
                <tr>
                    <td><span class="doc-link"><?= esc($line['product_code']) ?></span> — <?= esc($line['product_label']) ?></td>
                    <td><?= esc($line['description'] ?: '—') ?></td>
                    <td class="text-end"><?= qty_fr($line['quantity']) ?> <?= esc($line['unit']) ?></td>
                    <td class="text-end"><?= money_fr($line['estimated_unit_price']) ?></td>
                    <td class="text-end"><?= money_fr($line['line_total']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot><tr><th colspan="4" class="text-end">Total HT</th><th class="text-end"><?= money_fr($request['total_ht']) ?></th></tr></tfoot>
        </table>
    </div>
</div>

<div class="card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>Pro-formas (<?= count($request['proformas']) ?>)</span>
        <?php if ($status === 'SOUMIS' && has_role('ACHETEUR')): ?>
            <a class="btn btn-sm btn-outline-primary" href="<?= achat_url('demandes/' . $request['id'] . '/proformas/creer') ?>">Ajouter</a>
        <?php endif; ?>
    </div>
    <?php if ($request['proformas'] === []): ?>
        <div class="card-body text-muted">Aucune pro-forma saisie.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table mb-0">
                <thead><tr><th>Fournisseur</th><th>Référence</th><th>Délai</th><th class="text-end">Total HT</th><th>Retenue</th></tr></thead>
                <tbody>
                <?php foreach ($request['proformas'] as $proforma): ?>
                    <tr class="<?= (int) $request['selected_proforma_id'] === (int) $proforma['id'] ? 'table-success' : '' ?>">
                        <td><?= esc($proforma['supplier_name']) ?></td>
                        <td><?= esc($proforma['reference']) ?></td>
                        <td><?= $proforma['delivery_days'] !== null ? (int) $proforma['delivery_days'] . ' j' : '—' ?></td>
                        <td class="text-end"><?= money_fr($proforma['total_ht']) ?></td>
                        <td>
                            <?php if ((int) $request['selected_proforma_id'] === (int) $proforma['id']): ?>
                                <span class="badge text-bg-success">Retenue</span>
                            <?php elseif ((int) $request['cheapest_proforma_id'] === (int) $proforma['id']): ?>
                                <span class="badge text-bg-info">Moins chère</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if ($status === 'SOUMIS' && has_role('ACHETEUR')): ?>
            <div class="card-body border-top">
                <form method="post" action="<?= achat_url('demandes/' . $request['id'] . '/proformas/selectionner') ?>" class="row g-2 align-items-end">
                    <?= csrf_field() ?>
                    <div class="col-md-5">
                        <label class="form-label small-label">Pro-forma retenue</label>
                        <select class="form-select" name="proforma_id" required>
                            <option value="">— Choisir —</option>
                            <?php foreach ($request['proformas'] as $proforma): ?>
                                <option value="<?= (int) $proforma['id'] ?>" <?= (int) $request['selected_proforma_id'] === (int) $proforma['id'] ? 'selected' : '' ?>>
                                    <?= esc($proforma['supplier_name'] . ' — ' . $proforma['reference'] . ' — ' . money_fr($proforma['total_ht'])) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label small-label">Justification si non la moins chère</label>
                        <input class="form-control" name="justification" placeholder="Obligatoire si le choix n'est pas le moins cher">
                    </div>
                    <div class="col-md-2">
                        <button class="btn btn-success w-100" type="submit">Retenir</button>
                    </div>
                </form>
            </div>
        <?php elseif (! empty($request['selected_proforma_reference'])): ?>
            <div class="card-body border-top small">
                Pro-forma retenue : <strong><?= esc($request['selected_supplier_name'] . ' — ' . $request['selected_proforma_reference']) ?></strong>
                (<?= money_fr($request['selected_proforma_total']) ?>)
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<div class="row g-3">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header">Contrôles budgétaires</div>
            <?php if ($request['budget_checks'] === []): ?>
                <div class="card-body text-muted">Aucun contrôle enregistré.</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead><tr><th>Date</th><th>Statut</th><th class="text-end">Disponible</th><th class="text-end">Demandé</th><th>Par</th></tr></thead>
                        <tbody>
                        <?php foreach ($request['budget_checks'] as $check): ?>
                            <tr>
                                <td><?= date_fr($check['checked_at'], true) ?></td>
                                <td><?= status_badge($check['status']) ?></td>
                                <td class="text-end"><?= money_fr($check['available_amount']) ?></td>
                                <td class="text-end"><?= money_fr($check['requested_amount']) ?></td>
                                <td><?= esc($check['checker_name']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header">Circuit d'approbation</div>
            <div class="card-body">
                <?php if ($required === []): ?>
                    <p class="text-muted mb-0">Aucun niveau requis pour le moment.</p>
                <?php else: ?>
                    <p class="small mb-2">Niveaux requis :
                        <?php foreach ($required as $level): ?>
                            <?php if (in_array($level, $approved, true)): ?>
                                <span class="badge text-bg-success">N<?= (int) $level ?> validé</span>
                            <?php else: ?>
                                <span class="badge text-bg-secondary">N<?= (int) $level ?> en attente</span>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </p>
                <?php endif; ?>
                <?php if ($request['approvals'] === []): ?>
                    <p class="text-muted mb-0">Aucune décision enregistrée.</p>
                <?php else: ?>
                    <div class="timeline">
                        <?php foreach ($request['approvals'] as $step): ?>
                            <div class="timeline-item">
                                <div class="d-flex justify-content-between">
                                    <strong>Niveau <?= (int) $step['level'] ?> — <?= esc($step['approver_name']) ?></strong>
                                    <?= status_badge($step['decision']) ?>
                                </div>
                                <div class="small text-muted"><?= date_fr($step['decided_at'], true) ?></div>
                                <?php if (! empty($step['motif'])): ?><div class="small"><?= esc($step['motif']) ?></div><?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php if ($request['orders'] !== []): ?>
<div class="card mt-3">
    <div class="card-header">Bons de commande liés</div>
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <thead><tr><th>Référence</th><th>Fournisseur</th><th>Statut</th><th>Réception</th><th class="text-end">Total TTC</th></tr></thead>
            <tbody>
            <?php foreach ($request['orders'] as $order): ?>
                <tr>
                    <td><a class="doc-link" href="<?= achat_url('commandes/' . $order['id']) ?>"><?= esc($order['reference']) ?></a></td>
                    <td><?= esc($order['supplier_name']) ?></td>
                    <td><?= status_badge($order['status']) ?></td>
                    <td><?= status_badge($order['reception_status']) ?></td>
                    <td class="text-end"><?= money_fr($order['total_ttc']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>
