<?php
$isEdit = $request !== null;
$lines  = old('lines', $isEdit ? $request['lines'] : [['product_id' => '', 'description' => '', 'quantity' => '', 'estimated_unit_price' => '']]);
if (! is_array($lines) || $lines === []) {
    $lines = [['product_id' => '', 'description' => '', 'quantity' => '', 'estimated_unit_price' => '']];
}
$action = $isEdit ? achat_url('demandes/' . $request['id'] . '/modifier') : achat_url('demandes');
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h1 class="h3 mb-0"><?= $isEdit ? 'Modifier la demande' : 'Nouvelle demande d\'achat' ?></h1>
        <p class="text-muted mb-0"><?= $isEdit ? esc($request['reference']) : 'Renseignez le besoin, la justification et les articles demandés.' ?></p>
    </div>
    <a class="btn btn-outline-secondary" href="<?= $isEdit ? achat_url('demandes/' . $request['id']) : achat_url('demandes') ?>">Retour</a>
</div>

<form method="post" action="<?= $action ?>" id="request-form">
    <?= csrf_field() ?>
    <div class="card mb-3">
        <div class="card-header">Informations générales</div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label" for="cost_center_id">Centre de coût <span class="text-danger">*</span></label>
                    <select class="form-select" id="cost_center_id" name="cost_center_id" required>
                        <option value="">— Sélectionner —</option>
                        <?php foreach ($costCenters as $center): ?>
                            <option value="<?= (int) $center['id'] ?>" <?= (string) old('cost_center_id', $isEdit ? $request['cost_center_id'] : '') === (string) $center['id'] ? 'selected' : '' ?>>
                                <?= esc($center['code'] . ' — ' . $center['label']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="requested_date">Date souhaitée <span class="text-danger">*</span></label>
                    <input class="form-control" type="date" id="requested_date" name="requested_date" required
                           value="<?= esc(old('requested_date', $isEdit ? $request['requested_date'] : date('Y-m-d'))) ?>">
                </div>
                <div class="col-md-5">
                    <label class="form-label" for="need_description">Description du besoin <span class="text-danger">*</span></label>
                    <input class="form-control" id="need_description" name="need_description" required maxlength="500"
                           value="<?= esc(old('need_description', $isEdit ? $request['need_description'] : '')) ?>">
                </div>
                <div class="col-12">
                    <label class="form-label" for="justification">Justification <span class="text-danger">*</span></label>
                    <textarea class="form-control" id="justification" name="justification" rows="2" required><?= esc(old('justification', $isEdit ? $request['justification'] : '')) ?></textarea>
                </div>
            </div>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span>Lignes de la demande</span>
            <button class="btn btn-sm btn-outline-primary" type="button" id="add-line"><i class="bi bi-plus-lg"></i> Ajouter une ligne</button>
        </div>
        <div class="table-responsive">
            <table class="table mb-0" id="lines-table">
                <thead>
                <tr>
                    <th style="min-width: 220px;">Article</th>
                    <th style="min-width: 180px;">Description</th>
                    <th style="width: 110px;">Quantité</th>
                    <th style="width: 150px;">Prix unitaire estimé</th>
                    <th style="width: 140px;" class="text-end">Total ligne</th>
                    <th style="width: 46px;"></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach (array_values($lines) as $index => $line): ?>
                    <tr class="line-row">
                        <td>
                            <select class="form-select product-select" name="lines[<?= $index ?>][product_id]" required>
                                <option value="">— Article —</option>
                                <?php foreach ($products as $product): ?>
                                    <option value="<?= (int) $product['id'] ?>" <?= (string) ($line['product_id'] ?? '') === (string) $product['id'] ? 'selected' : '' ?>>
                                        <?= esc($product['code'] . ' — ' . $product['label']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                        <td><input class="form-control" name="lines[<?= $index ?>][description]" value="<?= esc($line['description'] ?? '') ?>" placeholder="Optionnel"></td>
                        <td><input class="form-control qty-input" type="number" min="0.001" step="0.001" name="lines[<?= $index ?>][quantity]" value="<?= esc($line['quantity'] ?? '') ?>" required></td>
                        <td><input class="form-control price-input" type="number" min="0" step="0.01" name="lines[<?= $index ?>][estimated_unit_price]" value="<?= esc($line['estimated_unit_price'] ?? '') ?>" required></td>
                        <td class="text-end line-total">0,00 Ar</td>
                        <td class="text-end"><button class="btn btn-sm btn-outline-danger remove-line" type="button" title="Supprimer"><i class="bi bi-x-lg"></i></button></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot>
                <tr>
                    <th colspan="4" class="text-end">Total estimé HT</th>
                    <th class="text-end" id="grand-total">0,00 Ar</th>
                    <th></th>
                </tr>
                </tfoot>
            </table>
        </div>
    </div>

    <div class="d-flex gap-2">
        <button class="btn btn-primary" type="submit"><i class="bi bi-check2"></i> Enregistrer</button>
        <a class="btn btn-outline-secondary" href="<?= $isEdit ? achat_url('demandes/' . $request['id']) : achat_url('demandes') ?>">Annuler</a>
    </div>
</form>

<template id="line-template">
    <tr class="line-row">
        <td>
            <select class="form-select product-select" name="lines[__INDEX__][product_id]" required>
                <option value="">— Article —</option>
                <?php foreach ($products as $product): ?>
                    <option value="<?= (int) $product['id'] ?>"><?= esc($product['code'] . ' — ' . $product['label']) ?></option>
                <?php endforeach; ?>
            </select>
        </td>
        <td><input class="form-control" name="lines[__INDEX__][description]" placeholder="Optionnel"></td>
        <td><input class="form-control qty-input" type="number" min="0.001" step="0.001" name="lines[__INDEX__][quantity]" required></td>
        <td><input class="form-control price-input" type="number" min="0" step="0.01" name="lines[__INDEX__][estimated_unit_price]" required></td>
        <td class="text-end line-total">0,00 Ar</td>
        <td class="text-end"><button class="btn btn-sm btn-outline-danger remove-line" type="button"><i class="bi bi-x-lg"></i></button></td>
    </tr>
</template>

<script>
(function () {
    const table = document.getElementById('lines-table');
    const body = table.querySelector('tbody');
    const template = document.getElementById('line-template');
    let nextIndex = <?= count($lines) ?>;

    function format(value) {
        return new Intl.NumberFormat('fr-FR', {minimumFractionDigits: 2, maximumFractionDigits: 2}).format(value) + ' Ar';
    }

    function recalc() {
        let total = 0;
        body.querySelectorAll('.line-row').forEach(function (row) {
            const qty = parseFloat(row.querySelector('.qty-input').value || '0');
            const price = parseFloat(row.querySelector('.price-input').value || '0');
            const line = isNaN(qty * price) ? 0 : qty * price;
            row.querySelector('.line-total').textContent = format(line);
            total += line;
        });
        document.getElementById('grand-total').textContent = format(total);
    }

    body.addEventListener('input', function (event) {
        if (event.target.classList.contains('qty-input') || event.target.classList.contains('price-input')) {
            recalc();
        }
    });

    body.addEventListener('click', function (event) {
        const button = event.target.closest('.remove-line');
        if (!button) { return; }
        const rows = body.querySelectorAll('.line-row');
        if (rows.length <= 1) {
            rows[0].querySelectorAll('input, select').forEach(function (field) { field.value = ''; });
        } else {
            button.closest('.line-row').remove();
        }
        recalc();
    });

    document.getElementById('add-line').addEventListener('click', function () {
        const html = template.innerHTML.replace(/__INDEX__/g, String(nextIndex++));
        const wrapper = document.createElement('tbody');
        wrapper.innerHTML = html.trim();
        body.appendChild(wrapper.firstElementChild);
        recalc();
    });

    recalc();
})();
</script>
