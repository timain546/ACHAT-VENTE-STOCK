<?php $oldLines = old('lines', []); ?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h1 class="h3 mb-0">Modifier la facture <?= esc($invoice['reference']) ?></h1>
        <p class="text-muted mb-0">BC <?= esc($invoice['order_reference']) ?> · Fournisseur : <?= esc($invoice['supplier_name']) ?></p>
    </div>
    <a class="btn btn-outline-secondary" href="<?= achat_url('factures/' . $invoice['id']) ?>">Retour</a>
</div>

<form method="post" action="<?= achat_url('factures/' . $invoice['id'] . '/modifier') ?>">
    <?= csrf_field() ?>
    <div class="card mb-3">
        <div class="card-header">En-tête de facture</div>
        <div class="card-body row g-3">
            <div class="col-md-4">
                <label class="form-label">N° de facture fournisseur <span class="text-danger">*</span></label>
                <input class="form-control" name="supplier_invoice_number" value="<?= esc(old('supplier_invoice_number', $invoice['supplier_invoice_number'])) ?>" required>
            </div>
            <div class="col-md-3">
                <label class="form-label">Date de facture <span class="text-danger">*</span></label>
                <input class="form-control" type="date" name="invoice_date" value="<?= esc(old('invoice_date', $invoice['invoice_date'])) ?>" required>
            </div>
            <div class="col-md-3">
                <label class="form-label">Date d'échéance</label>
                <input class="form-control" type="date" name="due_date" value="<?= esc(old('due_date', $invoice['due_date'])) ?>">
            </div>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header">Lignes facturées</div>
        <div class="table-responsive">
            <table class="table mb-0">
                <thead><tr><th>Article</th><th class="text-end">Facturable restant</th><th style="width: 140px;">Quantité</th><th style="width: 150px;">P.U. HT</th><th style="width: 120px;">TVA (%)</th></tr></thead>
                <tbody>
                <?php foreach ($invoice['lines'] as $index => $line): ?>
                    <?php
                    $old = $oldLines[$index] ?? [];
                    $billable = (float) $line['received_accepted_qty'] - (float) $line['returned_qty'] - (float) $line['invoiced_qty'] + (float) $line['quantity'];
                    ?>
                    <tr>
                        <td>
                            <?= esc($line['product_code']) ?> — <?= esc($line['product_label']) ?>
                            <input type="hidden" name="lines[<?= $index ?>][purchase_order_line_id]" value="<?= (int) $line['purchase_order_line_id'] ?>">
                        </td>
                        <td class="text-end"><?= qty_fr(max(0, $billable)) ?></td>
                        <td><input class="form-control" type="number" min="0.001" step="0.001" name="lines[<?= $index ?>][quantity]" value="<?= esc($old['quantity'] ?? $line['quantity']) ?>" required></td>
                        <td><input class="form-control" type="number" min="0" step="0.01" name="lines[<?= $index ?>][unit_price]" value="<?= esc($old['unit_price'] ?? $line['unit_price']) ?>" required></td>
                        <td><input class="form-control" type="number" min="0" max="100" step="0.01" name="lines[<?= $index ?>][tax_rate]" value="<?= esc($old['tax_rate'] ?? $line['tax_rate']) ?>" required></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="d-flex gap-2">
        <button class="btn btn-primary" type="submit"><i class="bi bi-check2"></i> Enregistrer et rapprocher</button>
        <a class="btn btn-outline-secondary" href="<?= achat_url('factures/' . $invoice['id']) ?>">Annuler</a>
    </div>
</form>
