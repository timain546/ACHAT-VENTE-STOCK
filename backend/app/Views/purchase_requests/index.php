<?php
$statuses = ['', 'BROUILLON', 'SOUMIS', 'APPROUVE', 'REJETE', 'COMMANDE', 'ANNULE'];
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h1 class="h3 mb-0">Demandes d'achat</h1>
        <p class="text-muted mb-0">De la demande initiale jusqu'à la commande.</p>
    </div>
    <?php if (has_role('DEMANDEUR')): ?>
        <a class="btn btn-primary" href="<?= achat_url('demandes/creer') ?>"><i class="bi bi-plus-lg"></i> Nouvelle demande</a>
    <?php endif; ?>
</div>

<form class="card card-body mb-3" method="get" action="<?= achat_url('demandes') ?>">
    <div class="row g-2 align-items-end">
        <div class="col-md-3">
            <label class="form-label small-label">Statut</label>
            <select class="form-select" name="status">
                <?php foreach ($statuses as $status): ?>
                    <option value="<?= esc($status) ?>" <?= (($filters['status'] ?? '') === $status) ? 'selected' : '' ?>><?= $status === '' ? 'Tous' : esc($status) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label small-label">Centre de coût</label>
            <select class="form-select" name="cost_center_id">
                <option value="">Tous</option>
                <?php foreach ($costCenters as $center): ?>
                    <option value="<?= (int) $center['id'] ?>" <?= ((string) ($filters['cost_center_id'] ?? '') === (string) $center['id']) ? 'selected' : '' ?>><?= esc($center['code'] . ' — ' . $center['label']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label small-label">Recherche</label>
            <input class="form-control" name="search" value="<?= esc($filters['search'] ?? '') ?>" placeholder="Référence ou description">
        </div>
        <div class="col-md-2">
            <button class="btn btn-outline-dark w-100" type="submit"><i class="bi bi-search"></i> Filtrer</button>
        </div>
    </div>
</form>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
            <tr><th>Référence</th><th>Besoin</th><th>Centre de coût</th><th>Demandeur</th><th>Statut</th><th class="text-end">Total HT</th><th></th></tr>
            </thead>
            <tbody>
            <?php if ($requests === []): ?>
                <tr><td colspan="7" class="text-center text-muted py-4">Aucune demande trouvée.</td></tr>
            <?php endif; ?>
            <?php foreach ($requests as $request): ?>
                <tr>
                    <td><a class="doc-link" href="<?= achat_url('demandes/' . $request['id']) ?>"><?= esc($request['reference']) ?></a></td>
                    <td class="text-truncate" style="max-width: 260px;"><?= esc($request['need_description']) ?></td>
                    <td><?= esc($request['cost_center_code'] . ' — ' . $request['cost_center_label']) ?></td>
                    <td><?= esc($request['requester_name']) ?></td>
                    <td><?= status_badge($request['status']) ?></td>
                    <td class="text-end"><?= money_fr($request['total_ht']) ?></td>
                    <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="<?= achat_url('demandes/' . $request['id']) ?>">Ouvrir</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
