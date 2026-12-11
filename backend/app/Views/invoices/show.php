<?php
$canEdit     = in_array($invoice['validation_status'], ['BROUILLON', 'BLOQUEE'], true);
$canValidate = $invoice['validation_status'] === 'BROUILLON';
$canExcept   = $invoice['validation_status'] === 'BLOQUEE' && (int) $invoice['created_by'] !== (int) current_user()['id'];
$canReject   = in_array($invoice['validation_status'], ['BROUILLON', 'BLOQUEE'], true);
$canCancel   = $invoice['validation_status'] === 'VALIDEE';
?>
<div class="d-flex flex-wrap justify-content-between align-items-start mb-3 gap-2">
    <div>
        <h1 class="h3 mb-1">
            Facture <?= esc($invoice['reference']) ?>
            <?= status_badge($invoice['validation_status']) ?>
            <?= status_badge($invoice['payment_status']) ?>
        </h1>
        <p class="text-muted mb-0">
            N° fournisseur : <strong><?= esc($invoice['supplier_invoice_number']) ?></strong>
            · Fournisseur : <?= esc($invoice['supplier_name']) ?>
            · BC : <a class="doc-link" href="<?= achat_url('commandes/' . $invoice['purchase_order_id']) ?>"><?= esc($invoice['order_reference']) ?></a>
            · Saisie par <?= esc($invoice['creator_name']) ?>
        </p>
    </div>
    <div class="d-flex gap-2">
        <a class="btn btn-outline-dark" href="<?= achat_url('factures/avoirs') ?>"><i class="bi bi-journal-arrow-down"></i> Avoirs</a>
        <a class="btn btn-outline-secondary" href="<?= achat_url('factures') ?>"><i class="bi bi-arrow-left"></i> Liste</a>
    </div>
</div>

<?php if (! empty($invoice['block_reason'])): ?>
    <div class="alert alert-danger">
        <strong><i class="bi bi-shield-exclamation"></i> Facture bloquée par le rapprochement 3 pièces :</strong>
        <div class="mt-1" style="white-space: pre-line;"><?= esc($invoice['block_reason']) ?></div>
    </div>
<?php endif; ?>
<?php if (! empty($invoice['rejection_reason'])): ?>
    <div class="alert alert-danger"><strong>Rejet :</strong> <?= esc($invoice['rejection_reason']) ?></div>
<?php endif; ?>
<?php if (! empty($invoice['exception_reason'])): ?>
    <div class="alert alert-warning">
        <strong>Exception motivée autorisée</strong> par <?= esc($invoice['exception_approver_name'] ?? '—') ?>
        le <?= date_fr($invoice['exception_approved_at'], true) ?> :
        <?= esc($invoice['exception_reason']) ?>
    </div>
<?php endif; ?>

<div class="row g-3 mb-3">
    <div class="col-lg-8">
        <div class="card h-100">
            <div class="card-header">Synthèse</div>
            <div class="card-body">
                <div class="row text-center">
                    <div class="col"><div class="small-label">Total HT</div><div class="fw-semibold"><?= money_fr($invoice['subtotal_ht']) ?></div></div>
                    <div class="col"><div class="small-label">TVA</div><div class="fw-semibold"><?= money_fr($invoice['tax_total']) ?></div></div>
                    <div class="col"><div class="small-label">Total TTC</div><div class="fs-5 fw-semibold"><?= money_fr($invoice['total_ttc']) ?></div></div>
                    <div class="col"><div class="small-label">Reste dû</div><div class="fs-5 fw-semibold text-danger"><?= money_fr($invoice['remaining_due']) ?></div></div>
                </div>
                <hr>
                <div class="row g-2 small">
                    <div class="col-md-4"><span class="small-label">Date de facture</span><br><?= date_fr($invoice['invoice_date']) ?></div>
                    <div class="col-md-4"><span class="small-label">Échéance</span><br><?= date_fr($invoice['due_date']) ?></div>
                    <div class="col-md-4"><span class="small-label">Devise</span><br><?= esc($invoice['currency']) ?></div>
                    <div class="col-md-4"><span class="small-label">Validée par</span><br><?= esc($invoice['validator_name'] ?? '—') ?></div>
                    <div class="col-md-4"><span class="small-label">Validée le</span><br><?= date_fr($invoice['validated_at'], true) ?></div>
                    <div class="col-md-4"><span class="small-label">Réception BC</span><br><?= status_badge($invoice['reception_status']) ?></div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-header">Actions</div>
            <div class="card-body d-grid gap-2">
                <?php if ($canEdit): ?>
                    <a class="btn btn-outline-primary" href="<?= achat_url('factures/' . $invoice['id'] . '/modifier') ?>"><i class="bi bi-pencil"></i> Modifier</a>
                <?php endif; ?>

                <?php if ($canValidate): ?>
                    <form method="post" action="<?= achat_url('factures/' . $invoice['id'] . '/valider') ?>" data-confirm="Valider cette facture ? Le rapprochement sera contrôlé.">
                        <?= csrf_field() ?>
                        <button class="btn btn-success w-100" type="submit"><i class="bi bi-check2-circle"></i> Valider</button>
                    </form>
                <?php endif; ?>

                <?php if ($canExcept): ?>
                    <button class="btn btn-warning" type="button" data-bs-toggle="collapse" data-bs-target="#exception-box"><i class="bi bi-shield-check"></i> Autoriser une exception</button>
                    <div class="collapse" id="exception-box">
                        <form method="post" action="<?= achat_url('factures/' . $invoice['id'] . '/exception') ?>" data-confirm="Autoriser l'exception et valider la facture ?">
                            <?= csrf_field() ?>
                            <textarea class="form-control mb-2" name="exception_reason" rows="2" placeholder="Motif obligatoire de l'exception" required></textarea>
                            <button class="btn btn-warning w-100" type="submit">Valider par exception</button>
                        </form>
                    </div>
                <?php elseif ($invoice['validation_status'] === 'BLOQUEE'): ?>
                    <div class="small text-muted">L'exception doit être autorisée par un autre utilisateur FINANCE que le saisisseur.</div>
                <?php endif; ?>

                <?php if ($canReject): ?>
                    <button class="btn btn-outline-danger" type="button" data-bs-toggle="collapse" data-bs-target="#reject-box"><i class="bi bi-x-lg"></i> Rejeter</button>
                    <div class="collapse" id="reject-box">
                        <form method="post" action="<?= achat_url('factures/' . $invoice['id'] . '/rejeter') ?>" data-confirm="Rejeter cette facture ?">
                            <?= csrf_field() ?>
                            <textarea class="form-control mb-2" name="rejection_reason" rows="2" placeholder="Motif de rejet obligatoire" required></textarea>
                            <button class="btn btn-danger w-100" type="submit">Confirmer le rejet</button>
                        </form>
                    </div>
                <?php endif; ?>

                <?php if ($canCancel): ?>
                    <button class="btn btn-outline-dark" type="button" data-bs-toggle="collapse" data-bs-target="#cancel-invoice"><i class="bi bi-x-octagon"></i> Annuler</button>
                    <div class="collapse" id="cancel-invoice">
                        <form method="post" action="<?= achat_url('factures/' . $invoice['id'] . '/annuler') ?>" data-confirm="Annuler cette facture validée ?">
                            <?= csrf_field() ?>
                            <textarea class="form-control mb-2" name="cancellation_reason" rows="2" placeholder="Motif d'annulation obligatoire" required></textarea>
                            <button class="btn btn-danger w-100" type="submit">Confirmer l'annulation</button>
                        </form>
                    </div>
                <?php endif; ?>

                <?php if (! $canEdit && ! $canValidate && ! $canExcept && ! $canReject && ! $canCancel): ?>
                    <span class="text-muted small">Aucune action disponible pour cette facture.</span>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="card mb-3">
    <div class="card-header">Lignes de la facture</div>
    <div class="table-responsive">
        <table class="table mb-0">
            <thead><tr><th>Article</th><th class="text-end">Quantité</th><th class="text-end">P.U. HT</th><th class="text-end">TVA</th><th class="text-end">Total HT</th></tr></thead>
            <tbody>
            <?php foreach ($invoice['lines'] as $line): ?>
                <tr>
                    <td><span class="doc-link"><?= esc($line['product_code']) ?></span> — <?= esc($line['product_label']) ?></td>
                    <td class="text-end"><?= qty_fr($line['quantity']) ?> <?= esc($line['unit']) ?></td>
                    <td class="text-end"><?= money_fr($line['unit_price']) ?></td>
                    <td class="text-end"><?= pct_fr($line['tax_rate']) ?></td>
                    <td class="text-end"><?= money_fr($line['line_total_ht']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot>
            <tr><th colspan="4" class="text-end">Total HT</th><th class="text-end"><?= money_fr($invoice['subtotal_ht']) ?></th></tr>
            <tr><th colspan="4" class="text-end">TVA</th><th class="text-end"><?= money_fr($invoice['tax_total']) ?></th></tr>
            <tr><th colspan="4" class="text-end">Total TTC</th><th class="text-end"><?= money_fr($invoice['total_ttc']) ?></th></tr>
            </tfoot>
        </table>
    </div>
</div>

<div class="card mb-3">
    <div class="card-header"><i class="bi bi-columns-gap me-1"></i> Rapprochement 3 pièces (commande / réception / facture)</div>
    <?php if (($invoice['match_results'] ?? []) === []): ?>
        <div class="card-body text-muted">Aucun résultat de rapprochement enregistré.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-sm mb-0">
                <thead>
                <tr>
                    <th>Article</th><th class="text-end">Accepté</th><th class="text-end">Retourné</th><th class="text-end">Déjà facturé</th>
                    <th class="text-end">Facturable</th><th class="text-end">Facturé</th>
                    <th class="text-end">Prix attendu</th><th class="text-end">Prix facturé</th>
                    <th class="text-end">TVA attendue</th><th class="text-end">TVA facturée</th>
                    <th>Qté</th><th>Prix</th><th>TVA</th><th>Résultat</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($invoice['match_results'] as $result): ?>
                    <tr>
                        <td><?= esc($result['product_label']) ?></td>
                        <td class="text-end"><?= qty_fr($result['accepted_qty']) ?></td>
                        <td class="text-end"><?= qty_fr($result['returned_qty']) ?></td>
                        <td class="text-end"><?= qty_fr($result['already_invoiced_qty']) ?></td>
                        <td class="text-end"><?= qty_fr($result['billable_qty']) ?></td>
                        <td class="text-end"><?= qty_fr($result['invoice_qty']) ?></td>
                        <td class="text-end"><?= money_fr($result['expected_price']) ?></td>
                        <td class="text-end"><?= money_fr($result['invoice_price']) ?></td>
                        <td class="text-end"><?= pct_fr($result['expected_tax_rate']) ?></td>
                        <td class="text-end"><?= pct_fr($result['invoice_tax_rate']) ?></td>
                        <td><?= status_badge($result['qty_status']) ?></td>
                        <td><?= status_badge($result['price_status']) ?></td>
                        <td><?= status_badge($result['tax_status']) ?></td>
                        <td><?= status_badge($result['overall_status']) ?></td>
                    </tr>
                    <?php if (! empty($result['message'])): ?>
                        <tr><td colspan="14" class="small text-muted py-1">↳ <?= esc($result['message']) ?></td></tr>
                    <?php endif; ?>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<div class="row g-3">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header">Paiements affectés</div>
            <?php if (($invoice['allocations'] ?? []) === []): ?>
                <div class="card-body text-muted">Aucun paiement affecté.</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead><tr><th>Paiement</th><th>Date</th><th>Mode</th><th class="text-end">Affecté</th></tr></thead>
                        <tbody>
                        <?php foreach ($invoice['allocations'] as $allocation): ?>
                            <tr>
                                <td><a class="doc-link" href="<?= achat_url('paiements/' . $allocation['payment_id']) ?>"><?= esc($allocation['payment_reference']) ?></a></td>
                                <td><?= date_fr($allocation['payment_date']) ?></td>
                                <td><?= esc($allocation['method']) ?></td>
                                <td class="text-end"><?= money_fr($allocation['amount']) ?></td>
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
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Avoirs liés</span>
                <?php if ($invoice['validation_status'] === 'VALIDEE'): ?>
                    <button class="btn btn-sm btn-outline-primary" type="button" data-bs-toggle="collapse" data-bs-target="#credit-box">Créer un avoir</button>
                <?php endif; ?>
            </div>
            <?php if (($invoice['credit_notes'] ?? []) === []): ?>
                <div class="card-body text-muted">Aucun avoir.</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead><tr><th>Référence</th><th>Motif</th><th class="text-end">TTC</th><th>Statut</th></tr></thead>
                        <tbody>
                        <?php foreach ($invoice['credit_notes'] as $credit): ?>
                            <tr>
                                <td><a class="doc-link" href="<?= achat_url('factures/avoirs') ?>"><?= esc($credit['reference']) ?></a></td>
                                <td class="text-truncate" style="max-width: 180px;"><?= esc($credit['reason']) ?></td>
                                <td class="text-end"><?= money_fr($credit['total_ttc']) ?></td>
                                <td><?= status_badge($credit['status']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
            <?php if ($invoice['validation_status'] === 'VALIDEE'): ?>
                <div class="collapse" id="credit-box">
                    <form class="card-body border-top" method="post" action="<?= achat_url('factures/' . $invoice['id'] . '/avoir') ?>">
                        <?= csrf_field() ?>
                        <div class="row g-2">
                            <div class="col-md-4">
                                <label class="form-label small-label">Montant HT</label>
                                <input class="form-control" name="amount_ht" type="number" min="0.01" step="0.01" required>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small-label">TVA (%)</label>
                                <input class="form-control" name="tax_rate" type="number" min="0" max="100" step="0.01" value="20">
                            </div>
                            <div class="col-md-5">
                                <label class="form-label small-label">Motif</label>
                                <input class="form-control" name="reason" required>
                            </div>
                        </div>
                        <button class="btn btn-primary mt-2" type="submit">Créer l'avoir (brouillon)</button>
                    </form>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
