<?php
$selected = (string) ($supplierId ?? old('supplier_id', ''));
$totalDue = 0.0;
foreach ($invoices as $invoice) {
    $totalDue += (float) $invoice['remaining_due'];
}
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h1 class="h3 mb-0">Nouveau paiement</h1>
        <p class="text-muted mb-0">Sélectionnez un fournisseur, puis affectez le paiement aux factures validées.</p>
    </div>
    <a class="btn btn-outline-secondary" href="<?= achat_url('paiements') ?>"><i class="bi bi-arrow-left"></i> Liste</a>
</div>

<form method="get" action="<?= achat_url('paiements/creer') ?>" class="card card-body mb-3">
    <div class="row g-2 align-items-end">
        <div class="col-md-5">
            <label class="form-label">Fournisseur</label>
            <select class="form-select" name="supplier_id" onchange="this.form.submit()">
                <option value="">— Sélectionner un fournisseur —</option>
                <?php foreach ($suppliers as $supplier): ?>
                    <option value="<?= (int) $supplier['id'] ?>" <?= $selected === (string) $supplier['id'] ? 'selected' : '' ?>>
                        <?= esc($supplier['code'] . ' — ' . $supplier['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <button class="btn btn-outline-dark" type="submit"><i class="bi bi-arrow-repeat"></i> Charger les factures</button>
        </div>
    </div>
</form>

<?php if ((int) $supplierId > 0 && $invoices === []): ?>
    <div class="alert alert-info">Aucune facture validée et non soldée pour ce fournisseur.</div>
<?php endif; ?>

<form method="post" action="<?= achat_url('paiements/creer') ?>" id="payment-form">
    <?= csrf_field() ?>
    <input type="hidden" name="supplier_id" value="<?= (int) $supplierId ?>">

    <div class="card mb-3">
        <div class="card-header">En-tête du paiement</div>
        <div class="card-body row g-3">
            <div class="col-md-3">
                <label class="form-label">Date de paiement <span class="text-danger">*</span></label>
                <input class="form-control" type="date" name="payment_date" value="<?= esc(old('payment_date', date('Y-m-d'))) ?>" required>
            </div>
            <div class="col-md-3">
                <label class="form-label">Montant total <span class="text-danger">*</span></label>
                <input class="form-control" type="number" min="0.01" step="0.01" name="amount" id="payment-amount" value="<?= esc(old('amount')) ?>" required>
            </div>
            <div class="col-md-3">
                <label class="form-label">Mode de paiement <span class="text-danger">*</span></label>
                <select class="form-select" name="method" required>
                    <?php foreach (['Virement', 'Chèque', 'Espèces', 'Mobile money', 'Carte bancaire'] as $method): ?>
                        <option value="<?= esc($method) ?>" <?= old('method') === $method ? 'selected' : '' ?>><?= esc($method) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label">Note</label>
                <input class="form-control" name="note" value="<?= esc(old('note')) ?>">
            </div>
        </div>
    </div>

    <?php if ((int) $supplierId > 0): ?>
    <div class="card mb-3">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span>Affectation aux factures</span>
            <span class="small text-muted">Reste dû total : <?= money_fr($totalDue) ?></span>
        </div>
        <div class="table-responsive">
            <table class="table mb-0">
                <thead><tr><th>Facture</th><th>N° fournisseur</th><th>Date</th><th>Statut</th><th class="text-end">TTC</th><th class="text-end">Reste dû</th><th style="width: 170px;">Montant affecté</th></tr></thead>
                <tbody>
                <?php if ($invoices === []): ?>
                    <tr><td colspan="7" class="text-center text-muted py-3">Aucune facture à payer.</td></tr>
                <?php endif; ?>
                <?php foreach ($invoices as $invoice): ?>
                    <?php $oldValue = old('allocations')[$invoice['id']] ?? ''; ?>
                    <tr>
                        <td><a class="doc-link" href="<?= achat_url('factures/' . $invoice['id']) ?>"><?= esc($invoice['reference']) ?></a></td>
                        <td><?= esc($invoice['supplier_invoice_number']) ?></td>
                        <td><?= date_fr($invoice['invoice_date']) ?></td>
                        <td><?= status_badge($invoice['payment_status']) ?></td>
                        <td class="text-end"><?= money_fr($invoice['total_ttc']) ?></td>
                        <td class="text-end"><?= money_fr($invoice['remaining_due']) ?></td>
                        <td>
                            <input class="form-control allocation-input" type="number" min="0" step="0.01" max="<?= esc($invoice['remaining_due']) ?>"
                                   name="allocations[<?= (int) $invoice['id'] ?>]" value="<?= esc($oldValue) ?>" placeholder="0,00">
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot><tr><th colspan="6" class="text-end">Total affecté</th><th id="allocated-total">0,00 Ar</th></tr></tfoot>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <div class="d-flex gap-2">
        <button class="btn btn-primary" type="submit" <?= $invoices === [] ? 'disabled' : '' ?>><i class="bi bi-check2"></i> Enregistrer le paiement</button>
        <a class="btn btn-outline-secondary" href="<?= achat_url('paiements') ?>">Annuler</a>
    </div>
</form>

<script>
(function () {
    const inputs = document.querySelectorAll('.allocation-input');
    const amount = document.getElementById('payment-amount');
    const totalLabel = document.getElementById('allocated-total');
    const format = function (value) {
        return new Intl.NumberFormat('fr-FR', {minimumFractionDigits: 2, maximumFractionDigits: 2}).format(value) + ' Ar';
    };
    const recalc = function () {
        let total = 0;
        inputs.forEach(function (input) {
            total += parseFloat(input.value || '0') || 0;
        });
        totalLabel.textContent = format(total);
    };
    inputs.forEach(function (input) {
        input.addEventListener('input', recalc);
    });
    document.querySelectorAll('form').forEach(function (form) {
        form.addEventListener('submit', function () {
            if (amount && (amount.value === '' || parseFloat(amount.value) === 0)) {
                let total = 0;
                inputs.forEach(function (input) { total += parseFloat(input.value || '0') || 0; });
                if (total > 0) { amount.value = total.toFixed(2); }
            }
        });
    });
    recalc();
})();
</script>
