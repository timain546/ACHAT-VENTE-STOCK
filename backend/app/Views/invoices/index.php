<?php
$uniqueOrders = [];
foreach ($orders as $order) {
    $uniqueOrders[(int) $order['id']] = $order;
}
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h1 class="h3 mb-0">Factures fournisseurs</h1>
        <p class="text-muted mb-0">Saisie, rapprochement 3 pièces, validation et suivi des paiements.</p>
    </div>
    <a class="btn btn-outline-dark" href="<?= achat_url('factures/avoirs') ?>"><i class="bi bi-journal-arrow-down"></i> Avoirs</a>
</div>

<?php if ($uniqueOrders !== [] && has_role('FINANCE')): ?>
<div class="card mb-3">
    <div class="card-header"><i class="bi bi-receipt me-1"></i> Saisir une facture sur un BC</div>
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <thead><tr><th>BC</th><th>Fournisseur</th><th>Réception</th><th class="text-end">Total TTC</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($uniqueOrders as $order): ?>
                <tr>
                    <td><a class="doc-link" href="<?= achat_url('commandes/' . $order['id']) ?>"><?= esc($order['reference']) ?></a></td>
                    <td><?= esc($order['supplier_name']) ?></td>
                    <td><?= status_badge($order['reception_status']) ?></td>
                    <td class="text-end"><?= money_fr($order['total_ttc']) ?></td>
                    <td class="text-end"><a class="btn btn-sm btn-outline-success" href="<?= achat_url('factures/creer/' . $order['id']) ?>">Saisir</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-header">Factures</div>
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead><tr><th>Référence</th><th>N° fournisseur</th><th>BC</th><th>Fournisseur</th><th>Validation</th><th>Paiement</th><th class="text-end">TTC</th><th class="text-end">Reste dû</th><th></th></tr></thead>
            <tbody>
            <?php if ($invoices === []): ?>
                <tr><td colspan="9" class="text-center text-muted py-4">Aucune facture.</td></tr>
            <?php endif; ?>
            <?php foreach ($invoices as $invoice): ?>
                <tr>
                    <td><a class="doc-link" href="<?= achat_url('factures/' . $invoice['id']) ?>"><?= esc($invoice['reference']) ?></a></td>
                    <td><?= esc($invoice['supplier_invoice_number']) ?></td>
                    <td><?= esc($invoice['order_reference']) ?></td>
                    <td><?= esc($invoice['supplier_name']) ?></td>
                    <td><?= status_badge($invoice['validation_status']) ?></td>
                    <td><?= status_badge($invoice['payment_status']) ?></td>
                    <td class="text-end"><?= money_fr($invoice['total_ttc']) ?></td>
                    <td class="text-end"><?= money_fr($invoice['remaining_due']) ?></td>
                    <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="<?= achat_url('factures/' . $invoice['id']) ?>">Ouvrir</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
