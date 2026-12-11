<?php
$eligible = [];
foreach ($order['lines'] as $line) {
    if ((float) ($billable[(int) $line['id']] ?? 0) > 0) {
        $eligible[] = $line;
    }
}
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h1 class="h3 mb-0">Saisir une facture</h1>
        <p class="text-muted mb-0">BC <?= esc($order['reference']) ?> · Fournisseur : <?= esc($order['supplier_name']) ?></p>
    </div>
    <a class="btn btn-outline-secondary" href="<?= achat_url('commandes/' . $order['id']) ?>">Retour au BC</a>
</div>

<div class="alert alert-info">
    Seules les quantités reçues acceptées, non retournées et non encore facturées sont facturables.
    Le rapprochement quantité / prix / TVA est effectué automatiquement à l'enregistrement.
</div>

<form method="post" action="<?= achat_url('factures/creer/' . $order['id']) ?>">
    <?= csrf_field() ?>
    <div class="card mb-3">
        <div class="card-header">En-tête de facture</div>
        <div class="card-body row g-3">
            <div class="col-md-4">
                <label class="form-label">N° de facture fournisseur <span class="text-danger">*</span></label>
                <input class="form-control" name="supplier_invoice_number" value="<?= esc(old('supplier_invoice_number')) ?>" required>
            </div>
            <div class="col-md-3">
                <label class="form-label">Date de facture <span class="text-danger">*</span></label>
                <input class="form-control" type="date" name="invoice_date" value="<?= esc(old('invoice_date', date('Y-m-d'))) ?>" required>
            </div>
            <div class="col-md-3">
                <label class="form-label">Date d'échéance</label>
                <input class="form-control" type="date" name="due_date" value="<?= esc(old('due_date')) ?>">
            </div>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header">Lignes facturées</div>
        <div class="table-responsive">
            <table class="table mb-0">
                <thead><tr><th>Article</th><th class="text-end">Facturable</th><th style="width: 140px;">Quantité</th><th style="width: 150px;">P.U. HT</th><th style="width: 120px;">TVA (%)</th></tr></thead>
                <tbody>
                <?php if ($eligible === []): ?>
                    <tr><td colspan="5" class="text-center text-muted py-3">Aucune quantité facturable sur ce BC.</td></tr>
                <?php endif; ?>
                <?php foreach ($eligible as $index => $line): ?>
                    <?php $lineId = (int) $line['id']; ?>
                    <tr>
                        <td>
                            <?= esc($line['product_code']) ?> — <?= esc($line['product_label']) ?>
                            <input type="hidden" name="lines[<?= $index ?>][purchase_order_line_id]" value="<?= $lineId ?>">
                        </td>
                        <td class="text-end"><?= qty_fr($billable[$lineId]) ?></td>
                        <td><input class="form-control" type="number" min="0.001" step="0.001" max="<?= esc($billable[$lineId]) ?>" name="lines[<?= $index ?>][quantity]" value="<?= esc($billable[$lineId]) ?>" required></td>
                        <td><input class="form-control" type="number" min="0" step="0.01" name="lines[<?= $index ?>][unit_price]" value="<?= esc($line['unit_price']) ?>" required></td>
                        <td><input class="form-control" type="number" min="0" max="100" step="0.01" name="lines[<?= $index ?>][tax_rate]" value="<?= esc($line['tax_rate']) ?>" required></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="d-flex gap-2">
        <button class="btn btn-primary" type="submit" <?= $eligible === [] ? 'disabled' : '' ?>><i class="bi bi-check2"></i> Enregistrer et rapprocher</button>
        <a class="btn btn-outline-secondary" href="<?= achat_url('commandes/' . $order['id']) ?>">Annuler</a>
    </div>
</form>
