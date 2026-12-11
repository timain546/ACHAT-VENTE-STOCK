<?php $roles = current_user()['roles']; ?>
<div class="mb-3">
    <h1 class="h3 mb-0">File d'approbation</h1>
    <p class="text-muted mb-0">Documents en attente de <strong>votre</strong> niveau de validation.</p>
</div>

<?php if ($queue === []): ?>
    <div class="alert alert-success"><i class="bi bi-check2-circle"></i> Aucun document en attente de votre décision.</div>
<?php else: ?>
    <div class="card">
        <div class="table-responsive">
            <table class="table mb-0">
                <thead>
                <tr><th>Type</th><th>Référence</th><th>Objet</th><th>Créateur</th><th class="text-end">Montant</th><th>Niveau</th><th style="min-width: 320px;">Décision</th></tr>
                </thead>
                <tbody>
                <?php foreach ($queue as $item): ?>
                    <?php
                    $canApprove = in_array('APPROBATEUR_N' . (int) $item['next_level'], $roles, true) || in_array('ADMIN', $roles, true);
                    $target = $item['type'] === 'DA' ? 'demandes/' . $item['id'] : 'commandes/' . $item['id'];
                    ?>
                    <tr>
                        <td><span class="badge text-bg-secondary"><?= esc($item['type']) ?></span></td>
                        <td><a class="doc-link" href="<?= achat_url($target) ?>"><?= esc($item['reference']) ?></a></td>
                        <td class="text-truncate" style="max-width: 260px;"><?= esc($item['label']) ?></td>
                        <td><?= esc($item['requester_name']) ?></td>
                        <td class="text-end"><?= money_fr($item['amount']) ?></td>
                        <td>
                            <span class="badge text-bg-warning">N<?= (int) $item['next_level'] ?></span>
                            <div class="small text-muted">Requis : <?= esc(implode(', ', array_map(static fn ($l) => 'N' . $l, $item['required']))) ?></div>
                        </td>
                        <td>
                            <?php if ($canApprove): ?>
                                <div class="d-flex flex-column gap-2">
                                    <form method="post" action="<?= achat_url('approbations/' . strtolower($item['type']) . '/' . $item['id'] . '/approuver') ?>" class="d-flex gap-2">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="level" value="<?= (int) $item['next_level'] ?>">
                                        <input class="form-control form-control-sm" name="motif" placeholder="Commentaire (optionnel)">
                                        <button class="btn btn-sm btn-success text-nowrap" type="submit"><i class="bi bi-check2"></i> Approuver</button>
                                    </form>
                                    <form method="post" action="<?= achat_url('approbations/' . strtolower($item['type']) . '/' . $item['id'] . '/rejeter') ?>" class="d-flex gap-2" data-confirm="Rejeter ce document ?">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="level" value="<?= (int) $item['next_level'] ?>">
                                        <input class="form-control form-control-sm" name="motif" placeholder="Motif de rejet obligatoire" required>
                                        <button class="btn btn-sm btn-outline-danger text-nowrap" type="submit"><i class="bi bi-x-lg"></i> Rejeter</button>
                                    </form>
                                </div>
                            <?php else: ?>
                                <span class="text-muted small">Niveau <?= (int) $item['next_level'] ?> requis.</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>
