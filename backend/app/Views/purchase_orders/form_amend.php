<?php
$lineRows = old('lines', []);
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h1 class="h3 mb-0">Avenant au BC <?= esc($order['reference']) ?></h1>
        <p class="text-muted mb-0">Version actuelle <?= (int) $order['version'] ?> · Fournisseur : <?= esc($order['supplier_name']) ?></p>
    </div>
    <a class="btn btn-outline-secondary" href="<?= achat_url('commandes/' . $order['id']) ?>">Retour</a>
</div>

<div class="alert alert-warning">
    Toute augmentation de prix, de quantité ou de montant total soumet l'avenant à une nouvelle validation.
    La quantité ne peut pas descendre sous la quantité déjà acceptée ou en quarantaine.
</div>

<form method="post" action="<?= achat_url('commandes/' . $order['id'] . '/avenant') ?>">
    <?= csrf_field() ?>
    <div class="card mb-3">
        <div class="card-header">Nouvelles valeurs</div>
        <div class="table-responsive">
            <table class="table mb-0">
                <thead><tr><th>Article</th><th class="text-end">Déjà accepté</th><th style="width: 140px;">Quantité</th><th style="width: 150px;">Prix unitaire HT</th><th style="width: 120px;">TVA (%)</th></tr></thead>
                <tbody>
                <?php foreach ($order['lines'] as $line): ?>
                    <?php
                    $old = $lineRows[$line['id']] ?? [];
                    $minQty = (float) $line['received_accepted_qty'] + (float) $line['quarantine_qty'];
                    ?>
                    <tr>
                        <td><span class="doc-link"><?= esc($line['product_code']) ?></span> — <?= esc($line['product_label']) ?></td>
                        <td class="text-end"><?= qty_fr($line['received_accepted_qty']) ?> (+<?= qty_fr($line['quarantine_qty']) ?> quarantaine)</td>
                        <td><input class="form-control" type="number" min="<?= $minQty > 0 ? $minQty : '0.001' ?>" step="0.001" name="lines[<?= (int) $line['id'] ?>][quantity_ordered]" value="<?= esc($old['quantity_ordered'] ?? $line['quantity_ordered']) ?>" required></td>
                        <td><input class="form-control" type="number" min="0" step="0.01" name="lines[<?= (int) $line['id'] ?>][unit_price]" value="<?= esc($old['unit_price'] ?? $line['unit_price']) ?>" required></td>
                        <td><input class="form-control" type="number" min="0" max="100" step="0.01" name="lines[<?= (int) $line['id'] ?>][tax_rate]" value="<?= esc($old['tax_rate'] ?? $line['tax_rate']) ?>" required></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-body row g-3">
            <div class="col-md-3">
                <label class="form-label">Délai de livraison (jours)</label>
                <input class="form-control" type="number" min="0" name="delivery_days" value="<?= esc(old('delivery_days', $order['delivery_days'])) ?>">
            </div>
            <div class="col-md-9">
                <label class="form-label">Motif de l'avenant <span class="text-danger">*</span></label>
                <textarea class="form-control" name="reason" rows="2" required><?= esc(old('reason')) ?></textarea>
            </div>
            <div class="col-12">
                <label class="form-label">Conditions particulières</label>
                <input class="form-control" name="conditions" value="<?= esc(old('conditions', $order['conditions'])) ?>">
            </div>
        </div>
    </div>

    <div class="d-flex gap-2">
        <button class="btn btn-primary" type="submit"><i class="bi bi-file-earmark-diff"></i> Enregistrer l'avenant</button>
        <a class="btn btn-outline-secondary" href="<?= achat_url('commandes/' . $order['id']) ?>">Annuler</a>
    </div>
</form>
