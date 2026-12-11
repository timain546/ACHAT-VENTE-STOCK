<?php
$pretty = static function ($json): string {
    if ($json === null || $json === '') {
        return '—';
    }
    $decoded = json_decode((string) $json, true);
    if ($decoded === null) {
        return (string) $json;
    }

    return json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: (string) $json;
};
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h1 class="h3 mb-0">Journal d'audit</h1>
        <p class="text-muted mb-0">Traçabilité en ajout seul de toutes les actions sensibles (200 dernières entrées).</p>
    </div>
</div>

<form class="card card-body mb-3" method="get" action="<?= achat_url('audit') ?>">
    <div class="row g-2 align-items-end">
        <div class="col-md-3">
            <label class="form-label small-label">Type d'entité</label>
            <input class="form-control" name="entity_type" value="<?= esc($filters['entity_type'] ?? '') ?>" placeholder="purchase_request, supplier_invoice...">
        </div>
        <div class="col-md-2">
            <label class="form-label small-label">Identifiant entité</label>
            <input class="form-control" name="entity_id" value="<?= esc($filters['entity_id'] ?? '') ?>">
        </div>
        <div class="col-md-2">
            <label class="form-label small-label">Action</label>
            <input class="form-control" name="action" value="<?= esc($filters['action'] ?? '') ?>" placeholder="VALIDATION...">
        </div>
        <div class="col-md-3">
            <label class="form-label small-label">Utilisateur</label>
            <select class="form-select" name="user_id">
                <option value="">Tous</option>
                <?php foreach ($users as $user): ?>
                    <option value="<?= (int) $user['id'] ?>" <?= (string) ($filters['user_id'] ?? '') === (string) $user['id'] ? 'selected' : '' ?>>
                        <?= esc($user['username'] . ' — ' . $user['full_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <button class="btn btn-outline-dark w-100" type="submit"><i class="bi bi-funnel"></i> Filtrer</button>
        </div>
    </div>
</form>

<div class="card">
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <thead><tr><th>Date</th><th>Utilisateur</th><th>Action</th><th>Entité</th><th>Anciennes valeurs</th><th>Nouvelles valeurs</th><th>IP</th></tr></thead>
            <tbody>
            <?php if ($logs === []): ?>
                <tr><td colspan="7" class="text-center text-muted py-4">Aucune entrée d'audit.</td></tr>
            <?php endif; ?>
            <?php foreach ($logs as $log): ?>
                <tr>
                    <td class="text-nowrap"><?= date_fr($log['created_at'], true) ?></td>
                    <td><?= esc($log['username'] ?? 'système') ?><?= ! empty($log['full_name']) ? ' — ' . esc($log['full_name']) : '' ?></td>
                    <td><span class="badge text-bg-secondary"><?= esc($log['action']) ?></span></td>
                    <td><?= esc($log['entity_type']) ?><?= $log['entity_id'] !== null ? ' #' . esc((string) $log['entity_id']) : '' ?></td>
                    <td>
                        <details>
                            <summary class="small text-muted">Voir</summary>
                            <pre class="small mb-0 mt-1" style="max-width: 320px; white-space: pre-wrap;"><?= esc($pretty($log['old_values'])) ?></pre>
                        </details>
                    </td>
                    <td>
                        <details>
                            <summary class="small text-muted">Voir</summary>
                            <pre class="small mb-0 mt-1" style="max-width: 320px; white-space: pre-wrap;"><?= esc($pretty($log['new_values'])) ?></pre>
                        </details>
                    </td>
                    <td class="small text-muted"><?= esc($log['ip'] ?? '—') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
