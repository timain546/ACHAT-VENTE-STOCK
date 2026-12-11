<?php
$orderable = [];
foreach ($request['lines'] as $line) {
    $lineId = (int) $line['id'];
    if (isset($prices[$lineId]) && (float) ($remaining[$lineId] ?? 0) > 0) {
        $orderable[] = $line;
    }
}
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h1 class="h3 mb-0">Créer un bon de commande</h1>
        <p class="text-muted mb-0">Demande <?= esc($request['reference']) ?> — <?= esc($request['need_description']) ?></p>
    </div>
    <a class="btn btn-outline-secondary" href="<?= achat_url('demandes/' . $request['id']) ?>">Retour à la demande</a>
</div>

<div class="alert alert-info">
    Pro-forma retenue : <strong><?= esc($request['selected_supplier_name'] . ' — ' . $request['selected_proforma_reference']) ?></strong>
    · Les quantités sont limitées au reliquat de chaque ligne.
</div>

<form method="post" action="<?= achat_url('commandes/creer/' . $request['id']) ?>">
    <?= csrf_field() ?>
    <div class="card mb-3">
        <div class="card-header">Lignes à commander</div>
        <div class="table-responsive">
            <table class="table mb-0">
                <thead><tr><th>Article</th><th class="text-end">Reliquat</th><th style="width: 150px;">Quantité commandée</th><th class="text-end">Prix unitaire</th><th class="text-end">TVA</th></tr></thead>
                <tbody>
                <?php if ($orderable === []): ?>
                    <tr><td colspan="5" class="text-center text-muted py-3">Toutes les lignes sont déjà commandées.</td></tr>
                <?php endif; ?>
                <?php foreach ($orderable as $line): ?>
                    <?php $lineId = (int) $line['id']; $price = $prices[$lineId]; ?>
                    <tr>
                        <td><span class="doc-link"><?= esc($line['product_code']) ?></span> — <?= esc($line['product_label']) ?></td>
                        <td class="text-end"><?= qty_fr($remaining[$lineId]) ?> <?= esc($line['unit']) ?></td>
                        <td>
                            <input class="form-control" type="number" min="0.001" step="0.001" max="<?= esc($remaining[$lineId]) ?>"
                                   name="lines[<?= $lineId ?>][quantity]" value="<?= esc($remaining[$lineId]) ?>">
                        </td>
                        <td class="text-end"><?= money_fr($price['unit_price']) ?></td>
                        <td class="text-end"><?= pct_fr($price['tax_rate']) ?></td>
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
                <input class="form-control" type="number" min="0" name="delivery_days" value="<?= esc($request['proformas'][0]['delivery_days'] ?? '') ?>">
            </div>
            <div class="col-md-9">
                <label class="form-label">Conditions particulières</label>
                <input class="form-control" name="conditions" value="">
            </div>
        </div>
    </div>

    <div class="d-flex gap-2">
        <button class="btn btn-primary" type="submit" <?= $orderable === [] ? 'disabled' : '' ?>><i class="bi bi-check2"></i> Créer le brouillon</button>
        <a class="btn btn-outline-secondary" href="<?= achat_url('demandes/' . $request['id']) ?>">Annuler</a>
    </div>
</form>
