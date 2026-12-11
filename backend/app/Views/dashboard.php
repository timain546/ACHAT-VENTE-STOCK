<?php
$card = static function (string $label, string $value, string $color, string $icon): string {
    return '<div class="col-sm-6 col-xl-3 mb-3">'
        . '<div class="card h-100 border-start border-4 border-' . $color . '">'
        . '<div class="card-body d-flex justify-content-between align-items-center">'
        . '<div><div class="small-label">' . esc($label) . '</div><div class="fs-4 fw-semibold">' . esc($value) . '</div></div>'
        . '<i class="bi ' . $icon . ' fs-2 text-' . $color . '"></i>'
        . '</div></div></div>';
};
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h1 class="h3 mb-0">Tableau de bord Achats</h1>
        <p class="text-muted mb-0">Vue d'ensemble de vos documents et de vos actions en attente.</p>
    </div>
    <div class="text-muted small">
        Rôles : <?= esc(implode(', ', $roles) ?: 'aucun') ?>
    </div>
</div>

<div class="row">
    <?= $card('Demandes suivies', (string) count($requests), 'primary', 'bi-file-earmark-text') ?>
    <?= $card('Approbations à traiter', (string) count($queue), 'warning', 'bi-check2-square') ?>
    <?= $card('Bons de commande', (string) count($orders), 'success', 'bi-cart-check') ?>
    <?= $card('Factures / paiements', (string) (count($invoices) + count($payments)), 'info', 'bi-receipt') ?>
</div>

<?php if ($queue !== []): ?>
<div class="card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-check2-square me-1"></i> Approbations en attente de votre décision</span>
        <a class="btn btn-sm btn-outline-primary" href="<?= achat_url('approbations') ?>">Tout voir</a>
    </div>
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <thead><tr><th>Type</th><th>Référence</th><th>Demandeur</th><th>Montant</th><th>Niveau attendu</th></tr></thead>
            <tbody>
            <?php foreach ($queue as $item): ?>
                <tr>
                    <td><?= esc($item['type']) ?></td>
                    <td><a class="doc-link" href="<?= achat_url(($item['type'] === 'DA' ? 'demandes/' : 'commandes/') . $item['id']) ?>"><?= esc($item['reference']) ?></a></td>
                    <td><?= esc($item['requester_name']) ?></td>
                    <td><?= money_fr($item['amount']) ?></td>
                    <td>Niveau <?= (int) $item['next_level'] ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<div class="row">
    <?php if ($requests !== []): ?>
    <div class="col-lg-6 mb-3">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-file-earmark-text me-1"></i> Demandes d'achat</div>
            <div class="table-responsive">
                <table class="table table-sm table-hover mb-0">
                    <thead><tr><th>Référence</th><th>Besoin</th><th>Statut</th><th>Total HT</th></tr></thead>
                    <tbody>
                    <?php foreach (array_slice($requests, 0, 8) as $request): ?>
                        <tr>
                            <td><a class="doc-link" href="<?= achat_url('demandes/' . $request['id']) ?>"><?= esc($request['reference']) ?></a></td>
                            <td class="text-truncate" style="max-width: 220px;"><?= esc($request['need_description']) ?></td>
                            <td><?= status_badge($request['status']) ?></td>
                            <td><?= money_fr($request['total_ht']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($orders !== []): ?>
    <div class="col-lg-6 mb-3">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-cart-check me-1"></i> Bons de commande</div>
            <div class="table-responsive">
                <table class="table table-sm table-hover mb-0">
                    <thead><tr><th>Référence</th><th>Fournisseur</th><th>Statut</th><th>Réception</th></tr></thead>
                    <tbody>
                    <?php foreach (array_slice($orders, 0, 8) as $order): ?>
                        <tr>
                            <td><a class="doc-link" href="<?= achat_url('commandes/' . $order['id']) ?>"><?= esc($order['reference']) ?></a></td>
                            <td class="text-truncate" style="max-width: 170px;"><?= esc($order['supplier_name']) ?></td>
                            <td><?= status_badge($order['status']) ?></td>
                            <td><?= status_badge($order['reception_status']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($receipts !== [] || $returns !== []): ?>
    <div class="col-lg-6 mb-3">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-box-arrow-in-down me-1"></i> Réceptions / retours en brouillon</div>
            <ul class="list-group list-group-flush">
                <?php foreach ($receipts as $receipt): ?>
                    <li class="list-group-item d-flex justify-content-between">
                        <a class="doc-link" href="<?= achat_url('receptions/' . $receipt['id']) ?>"><?= esc($receipt['reference']) ?></a>
                        <span class="text-muted small"><?= esc($receipt['order_reference']) ?></span>
                    </li>
                <?php endforeach; ?>
                <?php foreach ($returns as $return): ?>
                    <li class="list-group-item d-flex justify-content-between">
                        <a class="doc-link" href="<?= achat_url('retours/' . $return['id']) ?>"><?= esc($return['reference']) ?></a>
                        <span class="text-muted small">Retour — <?= esc($return['order_reference']) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($invoices !== [] || $payments !== []): ?>
    <div class="col-lg-6 mb-3">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-receipt me-1"></i> Factures bloquées / paiements</div>
            <ul class="list-group list-group-flush">
                <?php foreach ($invoices as $invoice): ?>
                    <li class="list-group-item d-flex justify-content-between">
                        <a class="doc-link" href="<?= achat_url('factures/' . $invoice['id']) ?>"><?= esc($invoice['reference']) ?></a>
                        <span><?= status_badge($invoice['validation_status']) ?></span>
                    </li>
                <?php endforeach; ?>
                <?php foreach ($payments as $payment): ?>
                    <li class="list-group-item d-flex justify-content-between">
                        <a class="doc-link" href="<?= achat_url('paiements/' . $payment['id']) ?>"><?= esc($payment['reference']) ?></a>
                        <span class="text-muted small"><?= money_fr($payment['amount']) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
    <?php endif; ?>
</div>

<?php if ($requests === [] && $orders === [] && $invoices === [] && $receipts === [] && $payments === [] && $returns === [] && $queue === []): ?>
    <div class="alert alert-info">Aucun document pour le moment. Commencez par créer une demande d'achat.</div>
<?php endif; ?>
