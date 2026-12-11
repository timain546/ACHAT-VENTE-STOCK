<?php
$cheapest = null;
foreach ($request['proformas'] as $proforma) {
    if ($cheapest === null || (float) $proforma['total_ht'] < (float) $cheapest['total_ht']) {
        $cheapest = $proforma;
    }
}
$lineLabels = [];
foreach ($request['lines'] as $line) {
    $lineLabels[(int) $line['id']] = $line['product_code'] . ' — ' . $line['product_label'];
}
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h1 class="h3 mb-0">Comparaison des pro-formas</h1>
        <p class="text-muted mb-0">Demande <?= esc($request['reference']) ?> — <?= esc($request['need_description']) ?></p>
    </div>
    <a class="btn btn-outline-secondary" href="<?= achat_url('demandes/' . $request['id']) ?>">Retour à la demande</a>
</div>

<?php if ($request['proformas'] === []): ?>
    <div class="alert alert-info">Aucune pro-forma saisie pour cette demande.</div>
<?php else: ?>
<div class="row g-3">
    <?php foreach ($request['proformas'] as $proforma): ?>
        <?php
        $isSelected = (int) $request['selected_proforma_id'] === (int) $proforma['id'];
        $isCheapest = $cheapest && (int) $cheapest['id'] === (int) $proforma['id'];
        ?>
        <div class="col-xl-4 col-lg-6">
            <div class="card h-100 <?= $isSelected ? 'border border-2 border-success' : '' ?>">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span><?= esc($proforma['supplier_name']) ?></span>
                    <?php if ($isSelected): ?><span class="badge text-bg-success">Retenue</span><?php elseif ($isCheapest): ?><span class="badge text-bg-info">Moins chère</span><?php endif; ?>
                </div>
                <div class="card-body">
                    <p class="mb-1"><span class="small-label">Référence</span><br><?= esc($proforma['reference']) ?></p>
                    <p class="mb-1"><span class="small-label">Reçue le</span><br><?= date_fr($proforma['received_at']) ?></p>
                    <p class="mb-1"><span class="small-label">Délai</span><br><?= $proforma['delivery_days'] !== null ? (int) $proforma['delivery_days'] . ' jours' : '—' ?></p>
                    <p class="mb-3"><span class="small-label">Total HT</span><br><span class="fs-5 fw-semibold"><?= money_fr($proforma['total_ht']) ?></span></p>

                    <table class="table table-sm">
                        <thead><tr><th>Article</th><th class="text-end">P.U. HT</th><th class="text-end">Total</th></tr></thead>
                        <tbody>
                        <?php foreach ($proforma['lines'] as $line): ?>
                            <tr>
                                <td class="small"><?= esc($lineLabels[(int) $line['purchase_request_line_id']] ?? '—') ?></td>
                                <td class="text-end small"><?= money_fr($line['unit_price']) ?></td>
                                <td class="text-end small"><?= money_fr($line['line_total_ht']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>

                    <?php if (! empty($proforma['quality_note'])): ?>
                        <p class="small text-muted mb-1"><strong>Qualité :</strong> <?= esc($proforma['quality_note']) ?></p>
                    <?php endif; ?>
                    <?php if (! empty($proforma['conditions'])): ?>
                        <p class="small text-muted mb-1"><strong>Conditions :</strong> <?= esc($proforma['conditions']) ?></p>
                    <?php endif; ?>
                </div>
                <?php if ($request['status'] === 'SOUMIS' && has_role('ACHETEUR')): ?>
                    <div class="card-footer">
                        <form method="post" action="<?= achat_url('demandes/' . $request['id'] . '/proformas/selectionner') ?>">
                            <?= csrf_field() ?>
                            <input type="hidden" name="proforma_id" value="<?= (int) $proforma['id'] ?>">
                            <?php if (! $isCheapest): ?>
                                <input class="form-control form-control-sm mb-2" name="justification" placeholder="Justification obligatoire (non la moins chère)" required>
                            <?php endif; ?>
                            <button class="btn btn-sm btn-success w-100" type="submit"><i class="bi bi-check2-circle"></i> Retenir cette pro-forma</button>
                        </form>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>
