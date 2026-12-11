<?php
$uniqueOrders = [];
foreach ($orders as $order) {
    $uniqueOrders[(int) $order['id']] = $order;
}
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h1 class="h3 mb-0">Retours fournisseurs</h1>
        <p class="text-muted mb-0">Sorties de stock et avoirs liés aux marchandises retournées.</p>
    </div>
</div>

<?php if ($uniqueOrders !== [] && has_role('MAGASINIER')): ?>
<div class="card mb-3">
    <div class="card-header">Créer un retour</div>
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
                    <td class="text-end"><a class="btn btn-sm btn-outline-warning" href="<?= achat_url('retours/creer/' . $order['id']) ?>">Retourner</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-header">Historique des retours</div>
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead><tr><th>Référence</th><th>BC</th><th>Fournisseur</th><th>Motif</th><th>Statut</th><th>Créé par</th><th></th></tr></thead>
            <tbody>
            <?php if ($returns === []): ?>
                <tr><td colspan="7" class="text-center text-muted py-4">Aucun retour fournisseur.</td></tr>
            <?php endif; ?>
            <?php foreach ($returns as $return): ?>
                <tr>
                    <td><a class="doc-link" href="<?= achat_url('retours/' . $return['id']) ?>"><?= esc($return['reference']) ?></a></td>
                    <td><?= esc($return['order_reference']) ?></td>
                    <td><?= esc($return['supplier_name']) ?></td>
                    <td class="text-truncate" style="max-width: 240px;"><?= esc($return['reason']) ?></td>
                    <td><?= status_badge($return['status']) ?></td>
                    <td><?= esc($return['creator_name']) ?></td>
                    <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="<?= achat_url('retours/' . $return['id']) ?>">Ouvrir</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
