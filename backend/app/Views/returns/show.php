<?php $total = 0.0; foreach ($return['lines'] as $line) { $total += (float) $line['quantity']; } ?>
<div class="d-flex flex-wrap justify-content-between align-items-start mb-3 gap-2">
    <div>
        <h1 class="h3 mb-1">Retour <?= esc($return['reference']) ?> <?= status_badge($return['status']) ?></h1>
        <p class="text-muted mb-0">
            BC : <a class="doc-link" href="<?= achat_url('commandes/' . $return['purchase_order_id']) ?>"><?= esc($return['order_reference']) ?></a>
            · Fournisseur : <?= esc($return['supplier_name']) ?>
            · Créé par <?= esc($return['creator_name']) ?>
        </p>
    </div>
    <a class="btn btn-outline-secondary" href="<?= achat_url('retours') ?>"><i class="bi bi-arrow-left"></i> Liste</a>
</div>

<?php if ($return['status'] === 'BROUILLON' && has_role('MAGASINIER')): ?>
    <form method="post" action="<?= achat_url('retours/' . $return['id'] . '/valider') ?>" class="mb-3" data-confirm="Valider ce retour ? Un mouvement de sortie et un avoir seront générés si applicable.">
        <?= csrf_field() ?>
        <button class="btn btn-success" type="submit"><i class="bi bi-check2-circle"></i> Valider le retour</button>
    </form>
<?php elseif ($return['status'] === 'VALIDEE'): ?>
    <div class="alert alert-success">
        Retour validé par <strong><?= esc($return['validator_name'] ?? '—') ?></strong> le <?= date_fr($return['validated_at'], true) ?>.
        Le mouvement de sortie a été enregistré une seule fois.
    </div>
<?php endif; ?>

<div class="card mb-3">
    <div class="card-header">Motif</div>
    <div class="card-body"><?= nl2br(esc($return['reason'])) ?></div>
</div>

<div class="card">
    <div class="card-header">Lignes retournées</div>
    <div class="table-responsive">
        <table class="table mb-0">
            <thead><tr><th>Article</th><th class="text-end">Quantité retournée</th><th class="text-end">P.U. HT</th><th class="text-end">TVA</th></tr></thead>
            <tbody>
            <?php foreach ($return['lines'] as $line): ?>
                <tr>
                    <td><span class="doc-link"><?= esc($line['product_code']) ?></span> — <?= esc($line['product_label']) ?></td>
                    <td class="text-end"><?= qty_fr($line['quantity']) ?></td>
                    <td class="text-end"><?= money_fr($line['unit_price']) ?></td>
                    <td class="text-end"><?= pct_fr($line['tax_rate']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot><tr><th colspan="1">Total quantités</th><th class="text-end"><?= qty_fr($total) ?></th><th colspan="2"></th></tr></tfoot>
        </table>
    </div>
</div>
