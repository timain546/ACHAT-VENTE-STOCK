<?php
$lineRows = old('lines', []);
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h1 class="h3 mb-0">Modifier le BC <?= esc($order['reference']) ?></h1>
        <p class="text-muted mb-0">Fournisseur : <?= esc($order['supplier_name']) ?> · Version <?= (int) $order['version'] ?></p>
    </div>
    <a class="btn btn-outline-secondary" href="<?= achat_url('commandes/' . $order['id']) ?>">Retour</a>
</div>

<form method="post" action="<?= achat_url('commandes/' . $order['id'] . '/modifier') ?>">
    <?= csrf_field() ?>
    <div class="card mb-3">
        <div class="card-header">Lignes</div>
        <div class="table-responsive">
            <table class="table mb-0">
                <thead><tr><th>Article</th><th style="width: 140px;">Quantité</th><th style="width: 150px;">Prix unitaire HT</th><th style="width: 120px;">TVA (%)</th><th class="text-end">Total HT</th></tr></thead>
                <tbody>
                <?php foreach ($order['lines'] as $line): ?>
                    <?php $old = $lineRows[$line['id']] ?? []; ?>
                    <tr>
                        <td><span class="doc-link"><?= esc($line['product_code']) ?></span> — <?= esc($line['product_label']) ?></td>
                        <td><input class="form-control" type="number" min="0.001" step="0.001" name="lines[<?= (int) $line['id'] ?>][quantity_ordered]" value="<?= esc($old['quantity_ordered'] ?? $line['quantity_ordered']) ?>" required></td>
                        <td><input class="form-control" type="number" min="0" step="0.01" name="lines[<?= (int) $line['id'] ?>][unit_price]" value="<?= esc($old['unit_price'] ?? $line['unit_price']) ?>" required></td>
                        <td><input class="form-control" type="number" min="0" max="100" step="0.01" name="lines[<?= (int) $line['id'] ?>][tax_rate]" value="<?= esc($old['tax_rate'] ?? $line['tax_rate']) ?>" required></td>
                        <td class="text-end"><?= money_fr($line['line_total_ht']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header">Conditions</div>
        <div class="card-body row g-3">
            <div class="col-md-3">
                <label class="form-label">Délai de livraison (jours)</label>
                <input class="form-control" type="number" min="0" name="delivery_days" value="<?= esc(old('delivery_days', $order['delivery_days'])) ?>">
            </div>
            <div class="col-md-9">
                <label class="form-label">Conditions particulières</label>
                <input class="form-control" name="conditions" value="<?= esc(old('conditions', $order['conditions'])) ?>">
            </div>
        </div>
    </div>

    <div class="d-flex gap-2">
        <button class="btn btn-primary" type="submit"><i class="bi bi-check2"></i> Enregistrer</button>
        <a class="btn btn-outline-secondary" href="<?= achat_url('commandes/' . $order['id']) ?>">Annuler</a>
    </div>
</form>
