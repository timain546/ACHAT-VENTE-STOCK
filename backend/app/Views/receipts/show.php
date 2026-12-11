<?php
$totalReceived = 0.0; $totalAccepted = 0.0; $totalRefused = 0.0; $totalQuarantine = 0.0;
foreach ($receipt['lines'] as $line) {
    $totalReceived   += (float) $line['quantity_received'];
    $totalAccepted   += (float) $line['quantity_accepted'];
    $totalRefused    += (float) $line['quantity_refused'];
    $totalQuarantine += (float) $line['quantity_quarantine'];
}
?>
<div class="d-flex flex-wrap justify-content-between align-items-start mb-3 gap-2">
    <div>
        <h1 class="h3 mb-1">Réception <?= esc($receipt['reference']) ?> <?= status_badge($receipt['status']) ?></h1>
        <p class="text-muted mb-0">
            BC : <a class="doc-link" href="<?= achat_url('commandes/' . $receipt['purchase_order_id']) ?>"><?= esc($receipt['order_reference']) ?></a>
            · Fournisseur : <?= esc($receipt['supplier_name']) ?>
            · Reçue le <?= date_fr($receipt['received_at'], true) ?>
        </p>
    </div>
    <a class="btn btn-outline-secondary" href="<?= achat_url('receptions') ?>"><i class="bi bi-arrow-left"></i> Liste</a>
</div>

<?php if ($receipt['status'] === 'BROUILLON' && has_role('MAGASINIER')): ?>
    <form method="post" action="<?= achat_url('receptions/' . $receipt['id'] . '/valider') ?>" class="mb-3" data-confirm="Valider cette réception ? Les mouvements de stock seront créés une seule fois.">
        <?= csrf_field() ?>
        <button class="btn btn-success" type="submit"><i class="bi bi-check2-circle"></i> Valider la réception</button>
    </form>
<?php elseif ($receipt['status'] === 'VALIDEE'): ?>
    <div class="alert alert-success">
        Réception validée par <strong><?= esc($receipt['validator_name'] ?? '—') ?></strong> le <?= date_fr($receipt['validated_at'], true) ?>.
        Les mouvements de stock sont enregistrés une seule fois.
    </div>
<?php endif; ?>

<div class="card mb-3">
    <div class="card-header">En-tête</div>
    <div class="card-body row g-3">
        <div class="col-md-4"><div class="small-label">N° BL fournisseur</div><div><?= esc($receipt['supplier_bl_number'] ?: '—') ?></div></div>
        <div class="col-md-4"><div class="small-label">Créée par</div><div><?= esc($receipt['creator_name']) ?></div></div>
        <div class="col-md-4"><div class="small-label">Notes</div><div><?= esc($receipt['notes'] ?: '—') ?></div></div>
    </div>
</div>

<div class="card mb-3">
    <div class="card-header">Lignes réceptionnées</div>
    <div class="table-responsive">
        <table class="table mb-0">
            <thead>
            <tr><th>Article</th><th class="text-end">Reçu</th><th class="text-end">Accepté</th><th class="text-end">Refusé</th><th class="text-end">Quarantaine</th><th>Motifs</th><th></th></tr>
            </thead>
            <tbody>
            <?php foreach ($receipt['lines'] as $line): ?>
                <tr>
                    <td><span class="doc-link"><?= esc($line['product_code']) ?></span> — <?= esc($line['product_label']) ?></td>
                    <td class="text-end"><?= qty_fr($line['quantity_received']) ?></td>
                    <td class="text-end"><?= qty_fr($line['quantity_accepted']) ?></td>
                    <td class="text-end"><?= qty_fr($line['quantity_refused']) ?></td>
                    <td class="text-end"><?= qty_fr($line['quantity_quarantine']) ?></td>
                    <td class="small">
                        <?php if (! empty($line['refusal_reason'])): ?>Refus : <?= esc($line['refusal_reason']) ?><br><?php endif; ?>
                        <?php if (! empty($line['quarantine_reason'])): ?>Quarantaine : <?= esc($line['quarantine_reason']) ?><?php endif; ?>
                        <?php if (empty($line['refusal_reason']) && empty($line['quarantine_reason'])): ?>—<?php endif; ?>
                    </td>
                    <td class="text-end">
                        <?php if ($receipt['status'] === 'VALIDEE' && (float) $line['quantity_quarantine'] > 0 && has_role('MAGASINIER')): ?>
                            <form method="post" action="<?= achat_url('receptions/lignes/' . $line['id'] . '/liberer-quarantaine') ?>" class="mb-1" data-confirm="Libérer la quarantaine de cette ligne ?">
                                <?= csrf_field() ?>
                                <button class="btn btn-sm btn-outline-success" type="submit">Libérer</button>
                            </form>
                            <form method="post" action="<?= achat_url('receptions/lignes/' . $line['id'] . '/refuser-quarantaine') ?>" data-confirm="Refuser définitivement la quarantaine ?">
                                <?= csrf_field() ?>
                                <input class="form-control form-control-sm mb-1" name="reason" placeholder="Motif obligatoire" required>
                                <button class="btn btn-sm btn-outline-danger" type="submit">Refuser</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot>
            <tr>
                <th>Totaux</th>
                <th class="text-end"><?= qty_fr($totalReceived) ?></th>
                <th class="text-end"><?= qty_fr($totalAccepted) ?></th>
                <th class="text-end"><?= qty_fr($totalRefused) ?></th>
                <th class="text-end"><?= qty_fr($totalQuarantine) ?></th>
                <th colspan="2"></th>
            </tr>
            </tfoot>
        </table>
    </div>
</div>

<?php if (! empty($receipt['returns'])): ?>
<div class="card">
    <div class="card-header">Retours fournisseurs liés au BC</div>
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <thead><tr><th>Référence</th><th>Motif</th><th>Statut</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($receipt['returns'] as $return): ?>
                <tr>
                    <td><a class="doc-link" href="<?= achat_url('retours/' . $return['id']) ?>"><?= esc($return['reference']) ?></a></td>
                    <td><?= esc($return['reason']) ?></td>
                    <td><?= status_badge($return['status']) ?></td>
                    <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="<?= achat_url('retours/' . $return['id']) ?>">Ouvrir</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>
