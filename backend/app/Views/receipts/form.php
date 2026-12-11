<?php $receivable = old('lines', []); ?>
<?php $quarantineEnabled = app_setting_bool('QUARANTINE_ENABLED', false); ?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h1 class="h3 mb-0">Réception du BC <?= esc($order['reference']) ?></h1>
        <p class="text-muted mb-0">Fournisseur : <?= esc($order['supplier_name']) ?> · Réception <?= status_badge($order['reception_status']) ?></p>
    </div>
    <a class="btn btn-outline-secondary" href="<?= achat_url('commandes/' . $order['id']) ?>">Retour au BC</a>
</div>

<form method="post" action="<?= achat_url('receptions/creer/' . $order['id']) ?>">
    <?= csrf_field() ?>
    <div class="card mb-3">
        <div class="card-header">En-tête</div>
        <div class="card-body row g-3">
            <div class="col-md-3">
                <label class="form-label">N° de BL fournisseur</label>
                <input class="form-control" name="supplier_bl_number" value="<?= esc(old('supplier_bl_number')) ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label">Date de réception</label>
                <input class="form-control" type="datetime-local" name="received_at" value="<?= esc(old('received_at', date('Y-m-d\TH:i'))) ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label">Notes</label>
                <input class="form-control" name="notes" value="<?= esc(old('notes')) ?>">
            </div>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header d-flex justify-content-between">
            <span>Lignes à réceptionner</span>
            <span class="small text-muted">Reçu = accepté + refusé + quarantaine</span>
        </div>
        <div class="table-responsive">
            <table class="table mb-0">
                <thead>
                <tr>
                    <th>Article</th><th class="text-end">Commandé</th><th class="text-end">Déjà accepté</th><th class="text-end">Reliquat</th>
                    <th style="width: 110px;">Reçu</th><th style="width: 110px;">Accepté</th><th style="width: 110px;">Refusé</th>
                    <?php if ($quarantineEnabled): ?><th style="width: 110px;">Quarantaine</th><?php endif; ?>
                    <th style="min-width: 160px;">Motifs</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($lines as $line): ?>
                    <?php $old = $receivable[$line['id']] ?? []; ?>
                    <tr>
                        <td><span class="doc-link"><?= esc($line['product_code']) ?></span> — <?= esc($line['product_label']) ?></td>
                        <td class="text-end"><?= qty_fr($line['quantity_ordered']) ?></td>
                        <td class="text-end"><?= qty_fr($line['received_accepted_qty']) ?></td>
                        <td class="text-end"><?= qty_fr($line['reliquat']) ?></td>
                        <td>
                            <input class="form-control qty-received" type="number" min="0" step="0.001" max="<?= esc($line['reliquat']) ?>"
                                   name="lines[<?= (int) $line['id'] ?>][quantity_received]" value="<?= esc($old['quantity_received'] ?? '') ?>">
                        </td>
                        <td>
                            <input class="form-control qty-accepted" type="number" min="0" step="0.001"
                                   name="lines[<?= (int) $line['id'] ?>][quantity_accepted]" value="<?= esc($old['quantity_accepted'] ?? '') ?>">
                        </td>
                        <td>
                            <input class="form-control" type="number" min="0" step="0.001"
                                   name="lines[<?= (int) $line['id'] ?>][quantity_refused]" value="<?= esc($old['quantity_refused'] ?? '') ?>">
                        </td>
                        <?php if ($quarantineEnabled): ?>
                            <td>
                                <input class="form-control" type="number" min="0" step="0.001"
                                       name="lines[<?= (int) $line['id'] ?>][quantity_quarantine]" value="<?= esc($old['quantity_quarantine'] ?? '') ?>">
                            </td>
                        <?php endif; ?>
                        <td>
                            <input class="form-control form-control-sm mb-1" name="lines[<?= (int) $line['id'] ?>][refusal_reason]" placeholder="Motif refus" value="<?= esc($old['refusal_reason'] ?? '') ?>">
                            <?php if ($quarantineEnabled): ?>
                                <input class="form-control form-control-sm" name="lines[<?= (int) $line['id'] ?>][quarantine_reason]" placeholder="Motif quarantaine" value="<?= esc($old['quarantine_reason'] ?? '') ?>">
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="d-flex gap-2">
        <button class="btn btn-primary" type="submit"><i class="bi bi-check2"></i> Créer la réception (brouillon)</button>
        <a class="btn btn-outline-secondary" href="<?= achat_url('commandes/' . $order['id']) ?>">Annuler</a>
    </div>
</form>

<script>
(function () {
    document.querySelectorAll('.qty-received').forEach(function (input) {
        input.addEventListener('input', function () {
            const accepted = input.closest('tr').querySelector('.qty-accepted');
            if (accepted && (accepted.value === '' || parseFloat(accepted.value) === 0)) {
                accepted.value = input.value;
            }
        });
    });
})();
</script>
