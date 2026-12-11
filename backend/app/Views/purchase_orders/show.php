<?php
$status = $order['status'];
?>
<div class="d-flex flex-wrap justify-content-between align-items-start mb-3 gap-2">
    <div>
        <h1 class="h3 mb-1">BC <?= esc($order['reference']) ?> <?= status_badge($status) ?> <?= status_badge($order['reception_status']) ?></h1>
        <p class="text-muted mb-0">
            Fournisseur : <strong><?= esc($order['supplier_name']) ?></strong>
            · DA : <a class="doc-link" href="<?= achat_url('demandes/' . $order['purchase_request_id']) ?>"><?= esc($order['request_reference']) ?></a>
            · Version <?= (int) $order['version'] ?>
            · Créé par <?= esc($order['creator_name']) ?>
        </p>
    </div>
    <a class="btn btn-outline-secondary" href="<?= achat_url('commandes') ?>"><i class="bi bi-arrow-left"></i> Liste</a>
</div>

<div class="row g-3 mb-3">
    <div class="col-lg-8">
        <div class="card h-100">
            <div class="card-header">Synthèse</div>
            <div class="card-body">
                <div class="row text-center">
                    <div class="col"><div class="small-label">Total HT</div><div class="fw-semibold"><?= money_fr($order['subtotal_ht']) ?></div></div>
                    <div class="col"><div class="small-label">TVA</div><div class="fw-semibold"><?= money_fr($order['tax_total']) ?></div></div>
                    <div class="col"><div class="small-label">Total TTC</div><div class="fw-semibold"><?= money_fr($order['total_ttc']) ?></div></div>
                    <div class="col"><div class="small-label">Délai</div><div><?= $order['delivery_days'] !== null ? (int) $order['delivery_days'] . ' jours' : '—' ?></div></div>
                    <div class="col"><div class="small-label">Approuvé le</div><div><?= date_fr($order['approved_at'], true) ?></div></div>
                </div>
                <?php if (! empty($order['conditions'])): ?>
                    <hr>
                    <p class="mb-0"><span class="small-label">Conditions</span><br><?= nl2br(esc($order['conditions'])) ?></p>
                <?php endif; ?>
                <?php if (! empty($order['rejection_reason'])): ?>
                    <div class="alert alert-danger mt-3 mb-0"><strong>Rejet :</strong> <?= esc($order['rejection_reason']) ?></div>
                <?php endif; ?>
                <?php if (! empty($order['cancellation_reason'])): ?>
                    <div class="alert alert-dark mt-3 mb-0"><strong>Annulation :</strong> <?= esc($order['cancellation_reason']) ?></div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-header">Actions</div>
            <div class="card-body d-grid gap-2">
                <?php if ($status === 'BROUILLON' && has_role('ACHETEUR')): ?>
                    <a class="btn btn-outline-primary" href="<?= achat_url('commandes/' . $order['id'] . '/modifier') ?>"><i class="bi bi-pencil"></i> Modifier</a>
                    <form method="post" action="<?= achat_url('commandes/' . $order['id'] . '/soumettre') ?>" data-confirm="Soumettre ce bon de commande pour approbation ?">
                        <?= csrf_field() ?>
                        <button class="btn btn-primary w-100" type="submit"><i class="bi bi-send"></i> Soumettre</button>
                    </form>
                <?php endif; ?>

                <?php if ($status === 'APPROUVE' && has_role('ACHETEUR')): ?>
                    <a class="btn btn-outline-primary" href="<?= achat_url('commandes/' . $order['id'] . '/avenant') ?>"><i class="bi bi-file-earmark-diff"></i> Créer un avenant</a>
                <?php endif; ?>

                <?php if ($status === 'APPROUVE' && has_role('MAGASINIER')): ?>
                    <a class="btn btn-success" href="<?= achat_url('receptions/creer/' . $order['id']) ?>"><i class="bi bi-box-arrow-in-down"></i> Saisir une réception</a>
                    <a class="btn btn-outline-warning" href="<?= achat_url('retours/creer/' . $order['id']) ?>"><i class="bi bi-arrow-return-left"></i> Retour fournisseur</a>
                <?php endif; ?>

                <?php if (in_array($status, ['APPROUVE', 'CLOTURE'], true) && has_role('FINANCE')): ?>
                    <a class="btn btn-outline-success" href="<?= achat_url('factures/creer/' . $order['id']) ?>"><i class="bi bi-receipt"></i> Saisir une facture</a>
                <?php endif; ?>

                <?php if (in_array($status, ['APPROUVE', 'CLOTURE'], true) && has_role('MAGASINIER') && $status === 'CLOTURE'): ?>
                    <a class="btn btn-outline-warning" href="<?= achat_url('retours/creer/' . $order['id']) ?>"><i class="bi bi-arrow-return-left"></i> Retour fournisseur</a>
                <?php endif; ?>

                <?php if ($status === 'APPROUVE' && has_role('ACHETEUR')): ?>
                    <button class="btn btn-outline-success" type="button" data-bs-toggle="collapse" data-bs-target="#close-box"><i class="bi bi-check2-circle"></i> Clôturer</button>
                    <div class="collapse" id="close-box">
                        <form method="post" action="<?= achat_url('commandes/' . $order['id'] . '/cloturer') ?>" data-confirm="Clôturer ce BC ?">
                            <?= csrf_field() ?>
                            <textarea class="form-control mb-2" name="reason" rows="2" placeholder="Motif obligatoire si réception partielle"></textarea>
                            <button class="btn btn-success w-100" type="submit">Confirmer la clôture</button>
                        </form>
                    </div>
                <?php endif; ?>

                <?php if (! in_array($status, ['ANNULE', 'CLOTURE'], true) && has_role('ACHETEUR')): ?>
                    <button class="btn btn-outline-danger" type="button" data-bs-toggle="collapse" data-bs-target="#cancel-box"><i class="bi bi-x-octagon"></i> Annuler</button>
                    <div class="collapse" id="cancel-box">
                        <form method="post" action="<?= achat_url('commandes/' . $order['id'] . '/annuler') ?>" data-confirm="Annuler ce bon de commande ?">
                            <?= csrf_field() ?>
                            <textarea class="form-control mb-2" name="reason" rows="2" placeholder="Motif d'annulation obligatoire" required></textarea>
                            <button class="btn btn-danger w-100" type="submit">Confirmer l'annulation</button>
                        </form>
                    </div>
                <?php endif; ?>

                <?php if (! has_role('ACHETEUR', 'MAGASINIER', 'FINANCE')): ?>
                    <span class="text-muted small">Aucune action disponible pour votre rôle.</span>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="card mb-3">
    <div class="card-header">Lignes du bon de commande</div>
    <div class="table-responsive">
        <table class="table mb-0">
            <thead>
            <tr>
                <th>Article</th><th class="text-end">Commandé</th><th class="text-end">P.U. HT</th><th class="text-end">TVA</th>
                <th class="text-end">Total HT</th><th class="text-end">Accepté</th><th class="text-end">Quarantaine</th>
                <th class="text-end">Facturé</th><th class="text-end">Retourné</th><th class="text-end">Reliquat</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($order['lines'] as $line): ?>
                <tr>
                    <td><span class="doc-link"><?= esc($line['product_code']) ?></span> — <?= esc($line['product_label']) ?></td>
                    <td class="text-end"><?= qty_fr($line['quantity_ordered']) ?></td>
                    <td class="text-end"><?= money_fr($line['unit_price']) ?></td>
                    <td class="text-end"><?= pct_fr($line['tax_rate']) ?></td>
                    <td class="text-end"><?= money_fr($line['line_total_ht']) ?></td>
                    <td class="text-end"><?= qty_fr($line['received_accepted_qty']) ?></td>
                    <td class="text-end"><?= qty_fr($line['quarantine_qty']) ?></td>
                    <td class="text-end"><?= qty_fr($line['invoiced_qty']) ?></td>
                    <td class="text-end"><?= qty_fr($line['returned_qty']) ?></td>
                    <td class="text-end fw-semibold"><?= qty_fr($line['reliquat']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot><tr><th colspan="4" class="text-end">Totaux</th><th class="text-end"><?= money_fr($order['subtotal_ht']) ?></th><th colspan="5" class="text-end">TTC <?= money_fr($order['total_ttc']) ?></th></tr></tfoot>
        </table>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header">Circuit d'approbation</div>
            <div class="card-body">
                <p class="small mb-2">Niveaux requis :
                    <?php foreach ($required as $level): ?>
                        <?php if (in_array($level, $approved, true)): ?>
                            <span class="badge text-bg-success">N<?= (int) $level ?> validé</span>
                        <?php else: ?>
                            <span class="badge text-bg-secondary">N<?= (int) $level ?> en attente</span>
                        <?php endif; ?>
                    <?php endforeach; ?>
                    <?php if ($required === []): ?><span class="text-muted">—</span><?php endif; ?>
                </p>
                <?php if ($order['approvals'] === []): ?>
                    <p class="text-muted mb-0">Aucune décision enregistrée.</p>
                <?php else: ?>
                    <div class="timeline">
                        <?php foreach ($order['approvals'] as $step): ?>
                            <div class="timeline-item">
                                <div class="d-flex justify-content-between">
                                    <strong>v<?= (int) $step['document_version'] ?> · Niveau <?= (int) $step['level'] ?> — <?= esc($step['approver_name']) ?></strong>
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

    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header">Historique des versions</div>
            <?php if ($order['versions'] === []): ?>
                <div class="card-body text-muted">Aucun avenant.</div>
            <?php else: ?>
                <ul class="list-group list-group-flush">
                    <?php foreach ($order['versions'] as $version): ?>
                        <li class="list-group-item">
                            <div class="d-flex justify-content-between">
                                <strong>Version <?= (int) $version['version'] ?></strong>
                                <span class="small text-muted"><?= date_fr($version['created_at'], true) ?></span>
                            </div>
                            <div class="small">Motif : <?= esc($version['reason']) ?></div>
                            <div class="small text-muted">Par <?= esc($version['author_name']) ?></div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header">Réceptions</div>
            <?php if ($order['receipts'] === []): ?>
                <div class="card-body text-muted">Aucune réception.</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead><tr><th>Référence</th><th>Date</th><th>Statut</th><th>Par</th></tr></thead>
                        <tbody>
                        <?php foreach ($order['receipts'] as $receipt): ?>
                            <tr>
                                <td><a class="doc-link" href="<?= achat_url('receptions/' . $receipt['id']) ?>"><?= esc($receipt['reference']) ?></a></td>
                                <td><?= date_fr($receipt['received_at']) ?></td>
                                <td><?= status_badge($receipt['status']) ?></td>
                                <td><?= esc($receipt['creator_name']) ?></td>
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
            <div class="card-header">Factures</div>
            <?php if ($order['invoices'] === []): ?>
                <div class="card-body text-muted">Aucune facture.</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead><tr><th>Référence</th><th>N° fournisseur</th><th>Validation</th><th>Paiement</th><th class="text-end">TTC</th></tr></thead>
                        <tbody>
                        <?php foreach ($order['invoices'] as $invoice): ?>
                            <tr>
                                <td><a class="doc-link" href="<?= achat_url('factures/' . $invoice['id']) ?>"><?= esc($invoice['reference']) ?></a></td>
                                <td><?= esc($invoice['supplier_invoice_number']) ?></td>
                                <td><?= status_badge($invoice['validation_status']) ?></td>
                                <td><?= status_badge($invoice['payment_status']) ?></td>
                                <td class="text-end"><?= money_fr($invoice['total_ttc']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
