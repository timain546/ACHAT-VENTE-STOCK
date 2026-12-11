<?php
$oldLines = old('lines', []);
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h1 class="h3 mb-0">Saisir une pro-forma</h1>
        <p class="text-muted mb-0">Demande <?= esc($request['reference']) ?> — <?= esc($request['need_description']) ?></p>
    </div>
    <a class="btn btn-outline-secondary" href="<?= achat_url('demandes/' . $request['id']) ?>">Retour</a>
</div>

<form method="post" action="<?= achat_url('demandes/' . $request['id'] . '/proformas') ?>">
    <?= csrf_field() ?>
    <div class="card mb-3">
        <div class="card-header">Fournisseur et conditions</div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">Fournisseur <span class="text-danger">*</span></label>
                    <select class="form-select" name="supplier_id" required>
                        <option value="">— Sélectionner —</option>
                        <?php foreach ($suppliers as $supplier): ?>
                            <option value="<?= (int) $supplier['id'] ?>" <?= (string) old('supplier_id') === (string) $supplier['id'] ? 'selected' : '' ?>>
                                <?= esc($supplier['code'] . ' — ' . $supplier['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Référence pro-forma <span class="text-danger">*</span></label>
                    <input class="form-control" name="reference" value="<?= esc(old('reference')) ?>" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Date de réception</label>
                    <input class="form-control" type="date" name="received_at" value="<?= esc(old('received_at', date('Y-m-d'))) ?>">
                </div>
                <div class="col-md-1">
                    <label class="form-label">Délai (j)</label>
                    <input class="form-control" type="number" min="0" name="delivery_days" value="<?= esc(old('delivery_days')) ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label">Note qualité</label>
                    <input class="form-control" name="quality_note" value="<?= esc(old('quality_note')) ?>">
                </div>
                <div class="col-12">
                    <label class="form-label">Conditions</label>
                    <textarea class="form-control" name="conditions" rows="2"><?= esc(old('conditions')) ?></textarea>
                </div>
            </div>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header">Prix proposés</div>
        <div class="table-responsive">
            <table class="table mb-0">
                <thead><tr><th>Article demandé</th><th class="text-end">Quantité</th><th style="width: 170px;">Prix unitaire HT</th><th style="width: 190px;">Taux de TVA</th></tr></thead>
                <tbody>
                <?php foreach ($request['lines'] as $line): ?>
                    <?php $old = $oldLines[$line['id']] ?? []; ?>
                    <tr>
                        <td><span class="doc-link"><?= esc($line['product_code']) ?></span> — <?= esc($line['product_label']) ?></td>
                        <td class="text-end"><?= qty_fr($line['quantity']) ?> <?= esc($line['unit']) ?></td>
                        <td>
                            <input class="form-control" type="number" min="0" step="0.01" required
                                   name="lines[<?= (int) $line['id'] ?>][unit_price]"
                                   value="<?= esc($old['unit_price'] ?? $line['estimated_unit_price']) ?>">
                        </td>
                        <td>
                            <select class="form-select" name="lines[<?= (int) $line['id'] ?>][tax_rate_id]">
                                <?php foreach ($taxRates as $tax): ?>
                                    <option value="<?= (int) $tax['id'] ?>" <?= (string) ($old['tax_rate_id'] ?? '') === (string) $tax['id'] ? 'selected' : '' ?>>
                                        <?= esc($tax['code'] . ' — ' . pct_fr($tax['rate'])) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="d-flex gap-2">
        <button class="btn btn-primary" type="submit"><i class="bi bi-check2"></i> Enregistrer la pro-forma</button>
        <a class="btn btn-outline-secondary" href="<?= achat_url('demandes/' . $request['id']) ?>">Annuler</a>
    </div>
</form>
