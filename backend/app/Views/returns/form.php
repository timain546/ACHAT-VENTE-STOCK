<?php $oldLines = old('lines', []); ?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h1 class="h3 mb-0">Retour fournisseur — BC <?= esc($order['reference']) ?></h1>
        <p class="text-muted mb-0">Fournisseur : <?= esc($order['supplier_name']) ?></p>
    </div>
    <a class="btn btn-outline-secondary" href="<?= achat_url('commandes/' . $order['id']) ?>">Retour au BC</a>
</div>

<form method="post" action="<?= achat_url('retours/creer/' . $order['id']) ?>">
    <?= csrf_field() ?>
    <div class="card mb-3">
        <div class="card-header">Marchandises à retourner</div>
        <div class="table-responsive">
            <table class="table mb-0">
                <thead><tr><th>Article</th><th class="text-end">Accepté</th><th class="text-end">Déjà retourné</th><th class="text-end">Retournable</th><th style="width: 150px;">Quantité retournée</th></tr></thead>
                <tbody>
                <?php foreach ($lines as $line): ?>
                    <?php $old = $oldLines[$line['id']] ?? []; ?>
                    <tr>
                        <td><span class="doc-link"><?= esc($line['product_code']) ?></span> — <?= esc($line['product_label']) ?></td>
                        <td class="text-end"><?= qty_fr($line['received_accepted_qty']) ?></td>
                        <td class="text-end"><?= qty_fr($line['returned_qty']) ?></td>
                        <td class="text-end"><?= qty_fr($line['returnable']) ?></td>
                        <td>
                            <input class="form-control" type="number" min="0" step="0.001" max="<?= esc($line['returnable']) ?>"
                                   name="lines[<?= (int) $line['id'] ?>][quantity]" value="<?= esc($old['quantity'] ?? '0') ?>">
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-body row g-3">
            <div class="col-md-4">
                <label class="form-label">Réception d'origine (optionnel)</label>
                <select class="form-select" name="receipt_id">
                    <option value="">— Aucune —</option>
                    <?php foreach (($order['receipts'] ?? []) as $receipt): ?>
                        <option value="<?= (int) $receipt['id'] ?>" <?= (string) old('receipt_id') === (string) $receipt['id'] ? 'selected' : '' ?>>
                            <?= esc($receipt['reference'] . ' — ' . date_fr($receipt['received_at']) . ' — ' . $receipt['status']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-8">
                <label class="form-label">Motif du retour <span class="text-danger">*</span></label>
                <textarea class="form-control" name="reason" rows="2" required><?= esc(old('reason')) ?></textarea>
            </div>
        </div>
    </div>

    <div class="d-flex gap-2">
        <button class="btn btn-primary" type="submit"><i class="bi bi-check2"></i> Créer le retour (brouillon)</button>
        <a class="btn btn-outline-secondary" href="<?= achat_url('commandes/' . $order['id']) ?>">Annuler</a>
    </div>
</form>
